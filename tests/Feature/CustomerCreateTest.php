<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomerCreateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_can_create_customer_with_profile(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.users.store'), [
                'name' => 'Budi Pelanggan',
                'email' => 'pelangganbaru@example.com',
                'phone' => '08123456789',
                'tier' => 'silver',
                'points' => 250,
            ])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors();

        $user = User::where('email', 'pelangganbaru@example.com')->firstOrFail();
        $this->assertSame('customer', $user->role);
        $this->assertSame('pelangganbaru', $user->username);
        $this->assertNotNull($user->password);
        $this->assertSame('08123456789', $user->profile->phone);
        $this->assertSame('silver', $user->profile->membership_tier);
        $this->assertSame(250, $user->profile->loyalty_points);
    }

    public function test_username_is_made_unique(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        User::create(['name' => 'X', 'email' => 'dup@example.com', 'username' => 'dup', 'password' => 'secret', 'role' => 'customer']);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Y', 'email' => 'dup2@example.com', 'phone' => '08123456789',
        ])->assertSessionHasNoErrors();

        $this->assertSame('dup2', User::where('email', 'dup2@example.com')->value('username'));
    }

    public function test_long_name_produces_username_that_fits_database_limit(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $longName = str_repeat('Pelanggan Panjang ', 6);

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => $longName,
            'phone' => '08123456789',
        ])->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors();

        $user = User::where('role', 'customer')
            ->latest('id')
            ->firstOrFail();
        $username = $user->username;
        $this->assertNotNull($username);
        $this->assertLessThanOrEqual(50, strlen($username));
    }

    public function test_email_is_optional_when_creating_customer_with_whatsapp(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Pelanggan Tanpa Email',
            'phone' => '08123456789',
        ])->assertRedirect(route('admin.users.index'))
            ->assertSessionHasNoErrors();

        $user = User::where('username', 'pelanggan.tanpa.email')->firstOrFail();
        $this->assertNull($user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertSame('08123456789', $user->profile->phone);
    }

    public function test_multiple_customers_can_be_created_without_email(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Pelanggan Tanpa Email Satu',
            'email' => '',
            'phone' => '08123456780',
        ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Pelanggan Tanpa Email Dua',
            'email' => '',
            'phone' => '08123456781',
        ])->assertSessionHasNoErrors();

        $this->assertSame(2, User::whereIn('name', [
            'Pelanggan Tanpa Email Satu',
            'Pelanggan Tanpa Email Dua',
        ])->count());
        $this->assertSame(0, User::whereIn('name', [
            'Pelanggan Tanpa Email Satu',
            'Pelanggan Tanpa Email Dua',
        ])->whereNotNull('email')->count());
    }

    public function test_whatsapp_is_required_when_creating_customer(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();

        $this->actingAs($admin)->post(route('admin.users.store'), [
            'name' => 'Tanpa WhatsApp',
        ])->assertSessionHasErrors('phone');
    }

    public function test_email_must_be_unique_and_valid(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        User::create(['name' => 'X', 'email' => 'ada@example.com', 'password' => 'secret', 'role' => 'customer']);

        $this->actingAs($admin)->post(route('admin.users.store'), ['name' => 'Y', 'email' => 'ada@example.com'])
            ->assertSessionHasErrors('email');

        $this->actingAs($admin)->post(route('admin.users.store'), ['name' => 'Y', 'email' => 'bukan-email'])
            ->assertSessionHasErrors('email');
    }

    public function test_non_admin_cannot_create_customer(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)
            ->post(route('admin.users.store'), ['name' => 'Z', 'email' => 'z@example.com'])
            ->assertForbidden();
    }

    public function test_admin_can_edit_customer_profile(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $user = User::create(['name' => 'Lama', 'email' => 'lama@example.com', 'username' => 'lama', 'password' => 'secret', 'role' => 'customer']);
        $user->profile()->updateOrCreate(['user_id' => $user->id], ['phone' => '08111111111', 'membership_tier' => 'bronze', 'loyalty_points' => 10]);
        $verifiedAt = $user->email_verified_at ?? now();

        $this->actingAs($admin)
            ->put(route('admin.users.update', $user), [
                'name' => 'Nama Baru',
                'email' => 'baru@example.com',
                'username' => 'namabaru',
                'phone' => '08222222222',
                'gender' => 'female',
                'tier' => 'gold',
                'points' => 5000,
            ])
            ->assertRedirect(route('admin.users.show', $user))
            ->assertSessionHasNoErrors();

        $user = $user->fresh();
        $this->assertSame('Nama Baru', $user->name);
        $this->assertSame('baru@example.com', $user->email);
        $this->assertSame('namabaru', $user->username);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('08222222222', $user->profile->phone);
        $this->assertSame('female', $user->profile->gender);
        $this->assertSame('gold', $user->profile->membership_tier);
        $this->assertSame(5000, $user->profile->loyalty_points);
    }

    public function test_edit_email_can_be_cleared_and_username_conflicts_rejected(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $other = User::create(['name' => 'X', 'email' => 'dipakai@example.com', 'username' => 'dipakai', 'password' => 'secret', 'role' => 'customer']);
        $user = User::create(['name' => 'Y', 'email' => 'y@example.com', 'username' => 'yuser', 'password' => 'secret', 'role' => 'customer']);

        $this->actingAs($admin)
            ->put(route('admin.users.update', $user), ['name' => 'Y', 'username' => 'dipakai'])
            ->assertSessionHasErrors('username');

        $this->actingAs($admin)
            ->put(route('admin.users.update', $user), ['name' => 'Y', 'email' => 'dipakai@example.com'])
            ->assertSessionHasErrors('email');

        $this->actingAs($admin)
            ->put(route('admin.users.update', $user), ['name' => 'Y', 'email' => '', 'phone' => ''])
            ->assertSessionHasNoErrors();

        $user = $user->fresh();
        $this->assertNull($user->email);
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->profile->phone);
        $this->assertNotSame($other->id, $user->id);
    }

    public function test_admin_cannot_edit_admin_account_via_customer_edit(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('admin.users.edit', $admin))
            ->assertForbidden();
    }

    public function test_non_admin_cannot_edit_customer(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $target = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)
            ->put(route('admin.users.update', $target), ['name' => 'Retas'])
            ->assertForbidden();
    }

    #[DataProvider('phoneProvider')]
    public function test_whatsapp_phone_normalization(string $input, string $expected): void
    {
        $this->assertSame($expected, wa_phone($input));
        $this->assertSame('https://wa.me/'.$expected, whatsapp_url($input));
    }

    public static function phoneProvider(): array
    {
        return [
            'leading zero' => ['08123456789', '628123456789'],
            'plus 62 with spaces' => ['+62 812-3456-789', '628123456789'],
            'already 62' => ['628123456789', '628123456789'],
            'missing zero' => ['8123456789', '628123456789'],
            'with parentheses' => ['(0812) 3456 789', '628123456789'],
            'empty' => ['', ''],
        ];
    }
}
