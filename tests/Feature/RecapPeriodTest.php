<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Rekapan per periode (harian / mingguan / bulanan) di halaman Rekapan,
 * termasuk totalan fee yang sudah didapat.
 */
class RecapPeriodTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::where('role', 'admin')->firstOrFail();
    }

    /**
     * Invoice dengan waktu buat digeser lewat query mentah (Eloquent menolak
     * perubahan created_at). Tanggal dipilih di masa lalu supaya tidak
     * bertabrak dengan invoice buatan seeder (yang selalu "sekarang").
     */
    private function orderAt(string $when, array $override = []): Order
    {
        $order = Order::create(array_merge([
            'order_number'      => 'RP-'.strtoupper(bin2hex(random_bytes(4))),
            'customer_name'     => 'Pelanggan Rekap',
            'customer_whatsapp' => '08120000'.random_int(10, 99),
            'customer_address'  => 'Jl. Contoh No. 1, Bandung',
            'shipping_method'   => 'JNE',
            'subtotal'          => 100_000,
            'shipping_cost'     => 0,
            'fee'               => 0,
            'total'             => 100_000,
            'status'            => Order::STATUS_CONFIRMED,
            'payment_method'    => 'manual',
        ], $override));

        DB::table('orders')->where('id', $order->id)->update(['created_at' => $when]);

        return $order->refresh();
    }

    public function test_recap_groups_orders_by_day(): void
    {
        // Senin 2 Juni (dua invoice) + Selasa 3 Juni (satu invoice).
        $this->orderAt('2025-06-02 10:00:00');
        $this->orderAt('2025-06-02 15:30:00');
        $this->orderAt('2025-06-03 09:00:00');

        $res = $this->actingAs($this->admin)->get(route('admin.recaps.index', [
            'periode' => 'hari',
            'from' => '2025-06-01',
            'to' => '2025-06-05',
        ]))->assertOk();

        $rows = $res->viewData('periodRows');
        // Urutan terbaru dulu.
        $this->assertCount(2, $rows);
        $this->assertSame('Sel, 03 Jun 2025', $rows[0]['label']);
        $this->assertSame(1, $rows[0]['orders']);
        $this->assertSame('Sen, 02 Jun 2025', $rows[1]['label']);
        $this->assertSame(2, $rows[1]['orders']);

        $totals = $res->viewData('periodTotals');
        $this->assertSame(3, $totals['orders']);

        $res->assertSee('Rekapan per Periode')
            ->assertSee('Sen, 02 Jun 2025')
            ->assertSee('Total Fee');
    }

    public function test_recap_groups_orders_by_week_starting_monday(): void
    {
        // Minggu yang sama: Sen 2 Jun s/d Min 8 Jun 2025.
        $this->orderAt('2025-06-02 08:00:00');
        $this->orderAt('2025-06-08 20:00:00');
        // Minggu berikutnya.
        $this->orderAt('2025-06-09 08:00:00');

        $res = $this->actingAs($this->admin)->get(route('admin.recaps.index', [
            'periode' => 'minggu',
            'from' => '2025-06-01',
            'to' => '2025-06-15',
        ]))->assertOk();

        $rows = $res->viewData('periodRows');

        $this->assertCount(2, $rows);
        $this->assertSame('02 – 08 Jun 2025', $rows[1]['label']);
        $this->assertSame(2, $rows[1]['orders']);
        $this->assertSame('09 – 15 Jun 2025', $rows[0]['label']);
        $this->assertSame(1, $rows[0]['orders']);
    }

    public function test_recap_groups_orders_by_month(): void
    {
        $this->orderAt('2025-06-30 23:00:00');
        $this->orderAt('2025-07-01 00:30:00');

        $res = $this->actingAs($this->admin)->get(route('admin.recaps.index', [
            'periode' => 'bulan',
            'from' => '2025-06-01',
            'to' => '2025-07-31',
        ]))->assertOk();

        $rows = $res->viewData('periodRows');

        $this->assertCount(2, $rows);
        $this->assertSame('Juli 2025', $rows[0]['label']);
        $this->assertSame('Juni 2025', $rows[1]['label']);
    }

    public function test_recap_sums_fee_and_counts_fee_earned_from_paid_orders(): void
    {
        $this->orderAt('2025-06-02 10:00:00', [
            'fee' => 50_000, 'paid_at' => now(), 'total' => 150_000,
        ]);
        $this->orderAt('2025-06-02 11:00:00', [
            'fee' => 30_000, 'paid_at' => null, 'total' => 130_000,
        ]);

        $res = $this->actingAs($this->admin)->get(route('admin.recaps.index', [
            'periode' => 'hari',
            'from' => '2025-06-01',
            'to' => '2025-06-05',
        ]))->assertOk();

        $row = $res->viewData('periodRows')[0];
        $this->assertSame(80_000, $row['fee']);
        // Fee yang "sudah didapat" hanya dihitung dari invoice LUNAS.
        $this->assertSame(50_000, $row['fee_lunas']);

        $totals = $res->viewData('periodTotals');
        $this->assertSame(80_000, $totals['fee']);
        $this->assertSame(50_000, $totals['fee_lunas']);
        $this->assertSame(280_000, $totals['total']);
        $this->assertSame(150_000, $totals['paid']);
        $this->assertSame(130_000, $totals['remaining']);

        $res->assertSee(format_price(80_000));
    }

    public function test_recap_period_defaults_to_harian_and_renders_today(): void
    {
        $res = $this->actingAs($this->admin)->get(route('admin.recaps.index'))->assertOk();

        $this->assertSame('hari', $res->viewData('periode'));
        $res->assertSee('Harian');
    }

    public function test_recap_empty_range_shows_empty_state(): void
    {
        $res = $this->actingAs($this->admin)->get(route('admin.recaps.index', [
            'periode' => 'bulan',
            'from' => '2020-01-01',
            'to' => '2020-01-31',
        ]))->assertOk();

        $this->assertSame([], $res->viewData('periodRows'));
        $res->assertSee('Belum ada invoice pada rentang ini.');
    }

    public function test_customer_cannot_open_recap_page(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)->get(route('admin.recaps.index'))->assertForbidden();
    }
}
