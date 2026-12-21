<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AnnouncementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Cache::flush();
    }

    public function test_admin_can_announce_and_homepage_shows_it(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();

        $this->actingAs($admin)->get(route('admin.announcements.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.announcements.create'))->assertOk();

        $this->actingAs($admin)
            ->post(route('admin.announcements.store'), [
                'title' => 'Event Parfum',
                'body' => 'Diskon 20% minggu ini. Stok terbatas!',
                'badge' => 'event',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.announcements.index'));

        $announcement = Announcement::firstOrFail();
        $this->assertSame('EVENT', $announcement->badge);
        $this->assertTrue($announcement->is_active);

        $this->actingAs($admin)
            ->get(route('admin.announcements.edit', $announcement))
            ->assertOk()
            ->assertSee('Event Parfum');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Event Parfum')
            ->assertSee('Diskon 20% minggu ini. Stok terbatas!');
    }

    public function test_inactive_scheduled_and_expired_announcements_are_hidden(): void
    {
        Announcement::create(['title' => 'Nonaktif XYZ', 'body' => 'x', 'is_active' => false]);
        Announcement::create(['title' => 'Terjadwal XYZ', 'body' => 'x', 'starts_at' => now()->addDay()]);
        Announcement::create(['title' => 'Berakhir XYZ', 'body' => 'x', 'ends_at' => now()->subDay()]);
        Announcement::create(['title' => 'Tampil Sekarang XYZ', 'body' => 'x']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Tampil Sekarang XYZ')
            ->assertDontSee('Nonaktif XYZ')
            ->assertDontSee('Terjadwal XYZ')
            ->assertDontSee('Berakhir XYZ');
    }

    public function test_customer_cannot_manage_announcements(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)
            ->get(route('admin.announcements.index'))
            ->assertForbidden();
    }
}
