<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentPageTest extends TestCase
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
            'order_number' => Order::generateOrderNumber(),
            'customer_name' => 'Pelanggan Bayar',
            'customer_whatsapp' => '6281375829461',
            'customer_address' => 'Jl. Bayar No. 1, Bandung',
            'shipping_method' => 'JNE',
            'subtotal' => 100000,
            'shipping_cost' => 0,
            'total' => 100000,
            'status' => Order::STATUS_AWAITING_PAYMENT,
            'payment_method' => 'qris',
        ]);
    }

    public function test_payment_page_shows_qris_and_bank_accounts(): void
    {
        $this->actingAs($this->admin)
            ->get(route('payment.waiting', $this->order))
            ->assertOk()
            ->assertSee('Transfer Rekening')
            ->assertSee('BCA')
            ->assertSee('2700398369')
            ->assertSee('SeaBank')
            ->assertSee('901499244727')
            ->assertSee('BluBCA')
            ->assertSee('001081568345');
    }

    public function test_upload_proof_returns_whatsapp_confirmation_to_admin(): void
    {
        Storage::fake('public');

        $response = $this->actingAs($this->admin)
            ->postJson(route('payment.upload-proof', $this->order), [
                'proof' => UploadedFile::fake()->image('bukti.jpg'),
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $url = (string) $response->json('admin_whatsapp_url');

        $this->assertStringContainsString('wa.me/'.wa_phone((string) setting('whatsapp')), $url);
        $this->assertStringContainsString($this->order->order_number, urldecode($url));
    }
}
