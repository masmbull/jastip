<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Setting;
use App\Models\User;
use App\Services\InvoicePdfRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class InvoiceWhatsappShareTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::where('role', 'admin')->firstOrFail();

        $this->order = Order::create([
            'order_number' => 'NDTEST-WA001',
            'customer_name' => 'Siti Rahma',
            'customer_whatsapp' => '081234567890',
            'customer_address' => 'Jl. Asia Afrika No. 1, Bandung',
            'shipping_method' => 'JNE',
            'subtotal' => 200000,
            'shipping_cost' => 15000,
            'total' => 215000,
            'status' => Order::STATUS_AWAITING_PAYMENT,
            'payment_method' => 'manual',
        ]);

        OrderItem::create([
            'order_id' => $this->order->id,
            'product_name' => 'Kaos',
            'product_price' => 100000,
            'quantity' => 2,
            'unit' => 'pcs',
            'subtotal' => 200000,
        ]);
    }

    /**
     * Renderer palsu: tidak menjalankan Chrome, hanya menghitung berapa kali
     * render diminta dan mengembalikan isi berbeda per render.
     */
    private function fakeRenderer(): InvoicePdfRenderer
    {
        $renderer = new class extends InvoicePdfRenderer
        {
            public int $calls = 0;

            public bool $degraded = false;

            public function screenshotPng(string $html): string
            {
                return 'PNG-'.(++$this->calls);
            }

            public function render(string $html): array
            {
                $this->calls++;

                return [
                    'pdf' => 'PDF-'.$this->calls,
                    'renderer' => $this->degraded ? self::RENDERER_DOMPDF : self::RENDERER_CHROMIUM,
                    'degraded' => $this->degraded,
                ];
            }
        };

        $this->app->instance(InvoicePdfRenderer::class, $renderer);

        return $renderer;
    }

    public function test_invoice_image_is_rendered_once_and_served_from_cache_afterwards(): void
    {
        $renderer = $this->fakeRenderer();
        $url = route('invoice.image', $this->order->public_token);

        $first = $this->get($url);
        $first->assertOk();
        $first->assertHeader('X-Invoice-Renderer', 'chromium');
        $this->assertSame('PNG-1', $first->getContent());

        $second = $this->get($url);
        $second->assertOk();
        $second->assertHeader('X-Invoice-Renderer', 'cache');
        $this->assertSame('PNG-1', $second->getContent());

        $this->assertSame(1, $renderer->calls);
    }

    public function test_invoice_image_cache_is_invalidated_when_order_changes(): void
    {
        $renderer = $this->fakeRenderer();
        $url = route('invoice.image', $this->order->public_token);

        $this->get($url)->assertOk();
        $this->get($url)->assertHeader('X-Invoice-Renderer', 'cache');

        $this->order->update(['customer_name' => 'Nama Baru']);

        $second = $this->get($url);
        $second->assertOk();
        $second->assertHeader('X-Invoice-Renderer', 'chromium');
        $this->assertSame('PNG-2', $second->getContent());
        $this->assertSame(2, $renderer->calls);

        // Versi lama dipangkas: satu gambar cache per order.
        $this->assertCount(1, File::files($this->invoiceCacheDir));
    }

    public function test_invoice_image_cache_is_invalidated_when_settings_change(): void
    {
        $renderer = $this->fakeRenderer();
        $url = route('invoice.image', $this->order->public_token);

        $this->get($url)->assertOk();
        $this->get($url)->assertHeader('X-Invoice-Renderer', 'cache');

        Setting::set('brand_name', 'NAMA TOKO BARU', 'string', 'branding', true);

        $second = $this->get($url);
        $second->assertOk();
        $second->assertHeader('X-Invoice-Renderer', 'chromium');
        $this->assertSame('PNG-2', $second->getContent());
        $this->assertSame(2, $renderer->calls);
    }

    public function test_invoice_image_is_warmed_after_manual_invoice_creation(): void
    {
        config(['invoice.warm_after_save' => true]);
        $renderer = $this->fakeRenderer();

        $this->actingAs($this->admin)->post(route('admin.orders.store'), [
            'customer_name' => 'Pelanggan Manual',
            'customer_whatsapp' => '081200009999',
            'customer_address' => 'Jl. Contoh 1',
            'items' => [
                ['product_name' => 'Barang A', 'quantity' => 1, 'product_price' => 50000],
            ],
        ])->assertRedirect(route('admin.invoices.index'));

        // Warm berjalan setelah response: satu render, bukan nol dan bukan dua.
        $this->assertSame(1, $renderer->calls);

        $order = Order::where('customer_whatsapp', '081200009999')->firstOrFail();

        $res = $this->get(route('invoice.image', $order->public_token));
        $res->assertOk();
        $res->assertHeader('X-Invoice-Renderer', 'cache');
        $this->assertSame('PNG-1', $res->getContent());
        $this->assertSame(1, $renderer->calls);
    }

    public function test_invoice_pdf_is_rendered_once_and_served_from_cache_afterwards(): void
    {
        $renderer = $this->fakeRenderer();
        $url = route('invoice.public', $this->order->public_token);

        $first = $this->get($url);
        $first->assertOk();
        $first->assertHeader('X-Invoice-Renderer', 'chromium');
        $this->assertSame('PDF-1', $first->getContent());

        $second = $this->get($url);
        $second->assertOk();
        $second->assertHeader('X-Invoice-Renderer', 'cache');
        $this->assertSame('PDF-1', $second->getContent());

        $this->assertSame(1, $renderer->calls);
    }

    public function test_invoice_pdf_cache_is_invalidated_when_order_changes(): void
    {
        $renderer = $this->fakeRenderer();
        $url = route('invoice.public', $this->order->public_token);

        $this->get($url)->assertOk();
        $this->get($url)->assertHeader('X-Invoice-Renderer', 'cache');

        $this->order->update(['customer_name' => 'Nama Baru']);

        $second = $this->get($url);
        $second->assertOk();
        $second->assertHeader('X-Invoice-Renderer', 'chromium');
        $this->assertSame('PDF-2', $second->getContent());
        $this->assertSame(2, $renderer->calls);
    }

    public function test_degraded_pdf_from_dompdf_fallback_is_not_cached(): void
    {
        $renderer = $this->fakeRenderer();
        $renderer->degraded = true;
        $url = route('invoice.public', $this->order->public_token);

        // Layout DomPDF rusak: jangan pernah disajikan ulang dari cache,
        // supaya klik berikutnya tetap mencoba Chrome lagi.
        $this->get($url)->assertOk()->assertHeader('X-Invoice-Renderer', 'dompdf');
        $this->get($url)->assertOk()->assertHeader('X-Invoice-Renderer', 'dompdf');

        $this->assertSame(2, $renderer->calls);
    }

    public function test_invoice_list_offers_browser_sharing_with_customer_caption(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.invoices.index'))
            ->assertOk()
            ->assertSee('data-invoice-share', false)
            ->assertSee('data-share-url="'.route('invoice.image', $this->order->public_token).'"', false)
            ->assertSee('https://wa.me/6281234567890?text=', false)
            ->assertSee('Halo Siti Rahma, berikut invoice NDTEST-WA001', false)
            ->assertSee('BCA 2700398369 a/n Nabila Adriyana')
            ->assertSee('SeaBank 901499244727 a/n Nabila Adriyana')
            ->assertSee('BluBCA 001081568345 a/n Nabila Adriyana')
            ->assertSee('Pilih WhatsApp dan kontak pelanggan', false)
            ->assertSee('data-share-spinner', false)
            ->assertDontSee('send-wa')
            ->assertDontSee('wa_gateway');
    }

    public function test_share_caption_shows_sisa_only_for_deposit_orders(): void
    {
        // Belum ada setoran: Sisa = Total, jadi baris Sisa tidak dicetak.
        $this->actingAs($this->admin)
            ->get(route('admin.invoices.index'))
            ->assertOk()
            ->assertDontSee('Sisa: ', false);

        // Deposit sebagian: caption memuat Sudah dibayar + Sisa.
        $this->order->update(['down_payment' => 50000]);
        $this->actingAs($this->admin)
            ->get(route('admin.invoices.index'))
            ->assertOk()
            ->assertSee('Sudah dibayar: ', false)
            ->assertSee('Sisa: ', false);

        // Lunas: baris Sisa diganti Status: LUNAS (bold di caption WhatsApp).
        $this->order->update(['down_payment' => 215000, 'paid_at' => now(), 'status' => Order::STATUS_CONFIRMED]);
        $this->actingAs($this->admin)
            ->get(route('admin.invoices.index'))
            ->assertOk()
            ->assertSee('Status: *LUNAS*', false)
            ->assertDontSee('Sisa: ', false);
    }

    public function test_public_invoice_image_source_renders_for_browser_sharing(): void
    {
        $this->get(route('invoice.html', $this->order->public_token))
            ->assertOk()
            ->assertSee('class="invoice-doc"', false)
            ->assertSee('Siti Rahma')
            ->assertSee('NDTEST-WA001');
    }

    public function test_public_invoice_image_returns_png_for_sharing_to_whatsapp(): void
    {
        // Route ini yang dipakai tombol share ke WhatsApp: harus berupa
        // PNG yang dirender Chrome headless, identik dengan versi PDF.
        if (! app(InvoicePdfRenderer::class)->selfTest()['ok']) {
            $this->markTestSkipped(
                'Chrome headless tidak tersedia di environment ini, sehingga gambar invoice tidak bisa dirender.',
            );
        }

        $res = $this->get(route('invoice.image', $this->order->public_token));

        $res->assertOk();
        $res->assertHeader('Content-Type', 'image/png');
        $res->assertHeader('X-Invoice-Renderer', 'chromium');
        $body = $res->getContent();
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $body, 'Response harus PNG.');
        // PNG 1x1 adalah 67 byte; invoice sebenarnya jauh lebih besar.
        $this->assertGreaterThan(10_000, strlen($body), 'PNG invoice terlalu kecil.');

        // Request kedua tidak boleh menjalankan Chrome lagi: isi sama,
        // tapi dilayani dari cache.
        $again = $this->get(route('invoice.image', $this->order->public_token));
        $again->assertOk();
        $again->assertHeader('X-Invoice-Renderer', 'cache');
        $this->assertSame($body, $again->getContent());
    }

    public function test_settings_no_longer_expose_gateway_configuration(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertDontSee('wa_gateway')
            ->assertDontSee('Gateway WhatsApp');
    }

    public function test_gateway_send_route_is_removed(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/invoice/'.$this->order->id.'/kirim-wa')
            ->assertNotFound();
    }
}
