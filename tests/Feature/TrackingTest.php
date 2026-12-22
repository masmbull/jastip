<?php

namespace Tests\Feature;

use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_tracking_page_finds_order_by_resi(): void
    {
        $order = Order::create([
            'order_number' => 'NDTRACK-0001',
            'customer_name' => 'Pelanggan Lacak',
            'customer_whatsapp' => '6281375829461',
            'customer_address' => 'Jl. Lacak No. 1, Jakarta',
            'shipping_method' => 'JNE Reguler',
            'courier' => 'JNE',
            'resi' => '9876543210',
            'subtotal' => 100000,
            'shipping_cost' => 0,
            'total' => 100000,
            'status' => Order::STATUS_SHIPPED,
        ]);

        $this->get(route('tracking.index', ['resi' => '9876543210']))
            ->assertOk()
            ->assertSee('Pesanan ditemukan')
            ->assertSee($order->order_number)
            ->assertSee('Dikirim')
            // Awalan resi tidak dikenali, jadi kurir diambil dari data pesanan.
            ->assertSee('Halaman Resmi JNE Express')
            ->assertDontSee('CekResi');
    }

    public function test_tracking_page_finds_order_by_order_number(): void
    {
        $order = Order::create([
            'order_number' => 'NDTRACK-0002',
            'customer_name' => 'Pelanggan Lacak',
            'customer_whatsapp' => '6281375829461',
            'customer_address' => 'Jl. Lacak No. 2, Jakarta',
            'subtotal' => 50000,
            'shipping_cost' => 0,
            'total' => 50000,
            'status' => Order::STATUS_PROCESSING,
        ]);

        $this->get(route('tracking.index', ['resi' => $order->order_number]))
            ->assertOk()
            ->assertSee('Pesanan ditemukan')
            ->assertSee($order->order_number);
    }

    public function test_unknown_resi_shows_not_registered_message(): void
    {
        $this->get(route('tracking.index', ['resi' => 'UNKNOWN123456']))
            ->assertOk()
            ->assertSee('Resi belum terdaftar')
            ->assertDontSee('CekResi');
    }
}
