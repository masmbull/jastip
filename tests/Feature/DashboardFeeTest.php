<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Kartu fee di dashboard: total fee jastip + fee dari invoice lunas. */
class DashboardFeeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::where('role', 'admin')->firstOrFail();
    }

    private function order(array $override = []): Order
    {
        return Order::create(array_merge([
            'order_number'      => 'DSH-'.strtoupper(bin2hex(random_bytes(4))),
            'customer_name'     => 'Pelanggan Dashboard',
            'customer_whatsapp' => '08120000'.random_int(10, 99),
            'customer_address'  => 'Jl. Contoh No. 2, Bandung',
            'shipping_method'   => 'JNE',
            'subtotal'          => 100_000,
            'shipping_cost'     => 0,
            'fee'               => 0,
            'total'             => 100_000,
            'status'            => Order::STATUS_CONFIRMED,
            'payment_method'    => 'manual',
        ], $override));
    }

    public function test_dashboard_shows_total_and_earned_fee_cards(): void
    {
        $this->order(['fee' => 150_000, 'paid_at' => now()]);
        $this->order(['fee' => 50_000, 'paid_at' => null]);

        $res = $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk();

        $res->assertSee('Total Fee Jastip');
        $res->assertSee('Fee dari Invoice Lunas');

        // Angkanya dihitung dari data asli, bukan hardcode.
        $res->assertSee(format_price((int) Order::sum('fee')), false);
        $res->assertSee(
            format_price((int) Order::whereNotNull('paid_at')->sum('fee')),
            false
        );
    }

    public function test_fee_cards_link_to_the_period_recap(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.recaps.index', ['periode' => 'bulan']), false);
    }

    public function test_customer_cannot_open_dashboard(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)->get(route('admin.dashboard'))->assertForbidden();
    }
}
