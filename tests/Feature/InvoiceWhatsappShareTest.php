<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\InvoicePdfRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        $body = $res->getContent();
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $body, 'Response harus PNG.');
        // PNG 1x1 adalah 67 byte; invoice sebenarnya jauh lebih besar.
        $this->assertGreaterThan(10_000, strlen($body), 'PNG invoice terlalu kecil.');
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
