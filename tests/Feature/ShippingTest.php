<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\ShippingEstimator;
use App\Services\ShippingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShippingTest extends TestCase
{
    use RefreshDatabase;

    public function test_ongkir_page_renders(): void
    {
        $this->get(route('shipping.index'))->assertOk()->assertSee('Cek Ongkir')->assertSee('Shopee Express');
        $this->get(route('shipping.index', ['city' => 'Bandung', 'weight' => 2]))->assertOk();
        // Unknown city falls back to the default instead of 500.
        $this->get(route('shipping.index', ['city' => 'Atlantis']))->assertOk();
        $this->get(route('shipping.index', ['weight' => 999]))->assertOk();
    }

    public function test_check_endpoint_returns_priced_rows(): void
    {
        $r = $this->getJson(route('shipping.check', ['city' => 'Bandung', 'weight' => 1]))
            ->assertOk()
            ->json();

        $this->assertNotEmpty($r['rows']);

        foreach ($r['rows'] as $row) {
            $this->assertArrayHasKey('code', $row);
            if ($row['ok']) {
                $this->assertIsInt($row['price']);
                $this->assertGreaterThan(0, $row['price']);
            }
        }
    }

    public function test_check_endpoint_validates_input(): void
    {
        $this->getJson(route('shipping.check', ['city' => 'Atlantis', 'weight' => 1]))
            ->assertStatus(422);
        $this->getJson(route('shipping.check', ['city' => 'Bandung', 'weight' => 0]))
            ->assertStatus(422);
    }

    public function test_estimator_pricing_edges(): void
    {
        $svc = new ShippingEstimator;

        $cheap = $svc->estimate('jne', 'Jakarta', 1);
        $far = $svc->estimate('jne', 'Jayapura', 1);
        $this->assertTrue($cheap['ok'] && $far['ok']);
        $this->assertGreaterThan($cheap['price'], $far['price'], 'far zone must cost more');

        $this->assertFalse($svc->estimate('nope', 'Jakarta', 1)['ok']);
        $this->assertFalse($svc->estimate('jne', 'Atlantis', 1)['ok']);

        $heavy = $svc->estimate('jne', 'Jakarta', 100);
        $this->assertTrue($heavy['ok']);
    }

    public function test_tracking_links_include_awb_and_plain_page(): void
    {
        $svc = new ShippingEstimator;
        $jne = $svc->courier('jne');

        $withAwb = $svc->trackingLinks($jne, 'JNE123456789');
        $this->assertNotEmpty($withAwb);
        // The aggregator link must carry the AWB.
        $this->assertTrue(
            collect($withAwb)->contains(fn ($l) => str_contains($l['url'], 'JNE123456789')),
            'tracking links must include the AWB in at least one link'
        );

        // No AWB: no unresolved %s placeholder.
        foreach ($svc->trackingLinks($jne) as $link) {
            $this->assertStringNotContainsString('%s', $link['url']);
        }
    }

    public function test_detect_courier_from_resi_prefix(): void
    {
        $svc = new ShippingEstimator;

        $this->assertSame('jne', $svc->detectCourier('JNE1234567890'));
        $this->assertSame('jnt', $svc->detectCourier('JT1234567890'));
        $this->assertSame('sicepat', $svc->detectCourier('001234567890'));
        $this->assertSame('spx', $svc->detectCourier('SPXID123456789'));
        $this->assertNull($svc->detectCourier(''));
        $this->assertNull($svc->detectCourier('ZZZ999999'));

        // Unknown prefixes never guess a courier that isn't registered.
        foreach (config('ekspedisi.resi_prefixes', []) as $code => $prefixes) {
            $this->assertNotNull($svc->courier($code), "prefix courier {$code} must exist");
        }
    }

    public function test_detect_courier_from_real_world_resi_formats(): void
    {
        $svc = new ShippingEstimator;

        $cases = [
            'CGK1234567890' => 'jne',
            'JP1234567890' => 'jnt',
            'JX1234567890' => 'jnt',
            'SPXID06456690742B' => 'spx',
            'NLIDAP1583920471' => 'ninja',
            '11004678609378' => 'anteraja',
            '034829174625' => 'tiki',
            'RR123456789ID' => 'pos',
            'LP19482716492' => 'lion',
            'PAXEL123456789' => 'paxel',
        ];

        foreach ($cases as $resi => $expected) {
            $this->assertSame($expected, $svc->detectCourier($resi), "deteksi kurir untuk {$resi}");
        }
    }

    public function test_every_courier_tracking_page_is_an_official_url(): void
    {
        foreach ((new ShippingEstimator)->couriers() as $courier) {
            if (! ($courier['tracking'] ?? false)) {
                continue;
            }

            $url = (string) ($courier['tracking_page'] ?? '');

            $this->assertNotSame('', $url, "{$courier['code']} harus punya tracking_page");
            $this->assertNotFalse(filter_var($url, FILTER_VALIDATE_URL), "{$courier['code']} tracking_page bukan URL valid");
            $this->assertStringNotContainsString('cekresi', strtolower($url), "{$courier['code']} tidak boleh pakai aggregator");
        }
    }

    public function test_resi_tab_renders_auto_detect_payload(): void
    {
        $this->get(route('shipping.index'))
            ->assertOk()
            ->assertSee('Lacak Resi')
            ->assertSee('prefixes', false) // Alpine payload present
            ->assertSee(route('tracking.index'), false)
            ->assertDontSee('CekResi', false);
    }

    public function test_refresh_defaults_to_local_estimator_without_api_key(): void
    {
        Cache::flush();
        config(['shipping.provider' => 'local', 'shipping.api_key' => null]);
        Setting::set('shipping_api_provider', 'local', 'string', 'shipping', true);
        Setting::set('shipping_api_key', '', 'string', 'shipping', false);

        $result = app(ShippingService::class)->updateLivePrices();

        $this->assertTrue($result['success']);
        $this->assertSame('local', $result['provider']);
        $this->assertArrayHasKey('jne', $result['prices']);
        $this->assertArrayHasKey('spx', $result['prices']);
        $this->assertGreaterThan(0, $result['prices']['jne']);
        $this->assertNotEmpty($result['changes']);
        $spx = collect($result['changes'])->firstWhere('code', 'spx');
        $this->assertSame('Shopee Express', $spx['name']);
    }

    public function test_live_prices_cache_overrides_estimator_base_rate(): void
    {
        Cache::flush();

        // Simulasi hasil sinkronisasi API: JNE jadi 9.999/kg.
        Cache::put('shipping_prices_cache', ['jne' => 9999], 3600);

        $jne = collect(app(ShippingService::class)->enabledCouriers())
            ->firstWhere('code', 'jne');

        $this->assertSame(9999, (int) $jne['per_kg']);
    }

    public function test_admin_pricing_setting_overrides_live_api_price(): void
    {
        Cache::flush();

        Cache::put('shipping_prices_cache', ['jne' => 9999], 3600);
        Setting::set('courier_per_kg_jne', '7000', 'integer', 'shipping', true);

        $jne = collect(app(ShippingService::class)->enabledCouriers())
            ->firstWhere('code', 'jne');

        // Manual admin selalu menang atas harga API.
        $this->assertSame(7000, (int) $jne['per_kg']);
    }

    public function test_fetch_from_api_caches_prices_and_clears_courier_cache(): void
    {
        Cache::flush();

        Http::fake([
            'use.api.co.id/*' => Http::response([
                'is_success' => true,
                'data' => [
                    'rates' => [
                        ['courier_code' => 'jne', 'total_price' => 12345],
                        ['courier_code' => 'jnt', 'total_price' => 11000],
                    ],
                ],
            ], 200),
        ]);

        Setting::set('shipping_api_provider', 'api.co.id', 'string', 'shipping', true);
        Setting::set('shipping_api_key', 'secret', 'string', 'shipping', true);

        $result = app(ShippingService::class)->updateLivePrices();

        $this->assertTrue($result['success']);
        $this->assertSame(['jne' => 12345, 'jnt' => 11000], $result['prices']);
        $this->assertNull(Cache::get('shipping_couriers_enabled'));
    }

    public function test_disabled_courier_disappears_from_check_rows(): void
    {
        Cache::flush();

        Setting::set('courier_enabled_jne', 'false', 'string', 'shipping', true);

        $rows = $this->getJson(route('shipping.check', ['city' => 'Bandung', 'weight' => 1]))
            ->assertOk()
            ->json('rows');

        $this->assertNotContains('jne', array_column($rows, 'code'), 'disabled courier must not be offered');
    }

    public function test_disabled_courier_disappears_from_ongkir_dropdown(): void
    {
        Cache::flush();

        // Nama tampilan JNE (lihat config/ekspedisi.php) hilang dari <optgroup>.
        Setting::set('courier_enabled_jne', 'false', 'string', 'shipping', true);

        $this->get(route('shipping.index', ['city' => 'Bandung']))
            ->assertOk()
            ->assertDontSee('value="jne"', false);
    }

    public function test_admin_rate_flows_into_check_rows(): void
    {
        Cache::flush();

        // Tarif manual admin jauh di atas default JNE (9.000/kg) => terbukti dipakai.
        Setting::set('courier_per_kg_jne', '50000', 'integer', 'shipping', true);
        Setting::set('courier_enabled_jne', 'true', 'string', 'shipping', true);

        $rows = collect($this->getJson(route('shipping.check', ['city' => 'Jakarta', 'weight' => 1]))
            ->assertOk()
            ->json('rows'));

        $jne = $rows->firstWhere('code', 'jne');
        $this->assertNotNull($jne);
        $this->assertGreaterThanOrEqual(50000, $jne['price']);
    }
}
