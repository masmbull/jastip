<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\PackingController;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PackingPhoto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PackingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->admin = User::where('role', 'admin')->firstOrFail();
    }

    private function makeOrder(array $overrides = []): Order
    {
        $order = Order::create(array_merge([
            'order_number' => Order::generateOrderNumber(),
            'customer_name' => 'Siti Rahayu',
            'customer_whatsapp' => '081234567890',
            'customer_address' => 'Jl. Mawar No. 4, Bandung',
            'subtotal' => 100000,
            'shipping_cost' => 10000,
            'total' => 110000,
            'status' => Order::STATUS_CONFIRMED,
            'paid_at' => now(),
        ], $overrides));

        $order->items()->create([
            'product_name' => 'Kopi Susu Gula Aren',
            'unit' => 'pcs',
            'quantity' => 2,
            'product_price' => 50000,
            'subtotal' => 100000,
            'status' => OrderItem::STATUS_READY,
        ]);

        return $order;
    }

    /* ---- Status PACKING otomatis saat LUNAS ---- */

    public function test_order_created_as_lunas_starts_in_packing(): void
    {
        $order = $this->makeOrder();

        $this->assertSame(Order::STATUS_PACKING, $order->status);
        $this->assertSame('Packing', $order->status_label);
    }

    public function test_full_payment_moves_order_from_awaiting_to_packing(): void
    {
        $order = $this->makeOrder(['paid_at' => null, 'status' => Order::STATUS_AWAITING_PAYMENT]);

        $this->actingAs($this->admin)
            ->post(route('admin.orders.payments.store', $order), ['amount' => 110000])
            ->assertSessionHasNoErrors();

        $order->refresh();

        $this->assertTrue($order->is_paid);
        $this->assertSame(Order::STATUS_PACKING, $order->status);
    }

    public function test_payment_proof_verification_moves_order_to_packing(): void
    {
        Storage::fake('public');
        $order = $this->makeOrder(['paid_at' => null, 'status' => Order::STATUS_AWAITING_PAYMENT]);

        $this->actingAs($this->admin)
            ->post(route('admin.payment-proofs.upload'), [
                'order_id' => $order->id,
                'proof' => UploadedFile::fake()->image('bukti.jpg', 100, 100),
            ])
            ->assertSessionHasNoErrors();

        $order->refresh();

        $this->assertTrue($order->is_paid);
        $this->assertSame(Order::STATUS_PACKING, $order->status);
    }

    public function test_late_payment_does_not_demote_shipped_order(): void
    {
        $order = $this->makeOrder(['paid_at' => null, 'status' => Order::STATUS_SHIPPED]);

        $order->update(['paid_at' => now()]);

        $this->assertSame(Order::STATUS_SHIPPED, $order->status);
    }

    /* ---- Menu Packing ---- */

    public function test_packing_menu_lists_packing_orders_only(): void
    {
        $packing = $this->makeOrder();
        $other = $this->makeOrder(['status' => Order::STATUS_SHIPPED, 'paid_at' => now()]);

        $this->actingAs($this->admin)
            ->get(route('admin.packing.index', ['sent' => 'semua']))
            ->assertOk()
            ->assertSee('Belum dikirim')
            ->assertSee($packing->order_number)
            ->assertDontSee($other->order_number);
    }

    public function test_packing_menu_shows_caption_form_and_items(): void
    {
        $order = $this->makeOrder();

        $this->actingAs($this->admin)
            ->get(route('admin.packing.show', $order))
            ->assertOk()
            ->assertSee('Caption WhatsApp')
            ->assertSee('Halo Kak Siti!')
            ->assertSee($order->order_number)
            ->assertSee('Kopi Susu Gula Aren')
            ->assertSee('Belum pernah dikirim');
    }

    public function test_guest_cannot_open_packing_menu(): void
    {
        $order = $this->makeOrder();

        $this->get(route('admin.packing.index'))->assertRedirect();
        $this->get(route('admin.packing.show', $order))->assertRedirect();
    }

    public function test_upload_form_offers_camera_capture_and_gallery(): void
    {
        $order = $this->makeOrder();

        $html = $this->actingAs($this->admin)
            ->get(route('admin.packing.show', $order))
            ->assertOk()
            ->getContent();

        // Tombol ambil foto: input capture langsung membuka kamera belakang
        // di iPhone (Safari) & Android (Chrome).
        $this->assertStringContainsString('capture="environment"', $html);
        $this->assertStringContainsString('Ambil Foto', $html);

        // Opsi galeri tetap ada dan multi-pilih.
        $this->assertStringContainsString('Pilih dari Galeri', $html);
        $this->assertSame(2, substr_count($html, 'name="photos[]"'));
        $this->assertStringContainsString('multiple', $html);
    }

    public function test_sidebar_has_packing_entry(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee(route('admin.packing.index'), false);
    }

    /* ---- Upload & hapus foto ---- */

    public function test_admin_can_upload_multiple_packing_photos(): void
    {
        Storage::fake('public');
        $order = $this->makeOrder(['paid_at' => now(), 'packing_sent_at' => now()]);

        $this->actingAs($this->admin)
            ->post(route('admin.packing.photos.store', $order), [
                'photos' => [
                    UploadedFile::fake()->image('packing-1.jpg', 600, 600),
                    UploadedFile::fake()->image('packing-2.png', 600, 600),
                ],
            ])
            ->assertRedirect(route('admin.packing.show', $order));

        $this->assertSame(2, $order->packingPhotos()->count());
        Storage::disk('public')->assertExists($order->packingPhotos()->first()->file_path);

        // Foto berubah -> penanda "sudah dikirim" direset.
        $this->assertNull($order->fresh()->packing_sent_at);
    }

    public function test_admin_can_delete_packing_photo(): void
    {
        Storage::fake('public');
        $order = $this->makeOrder();

        $photo = PackingPhoto::create([
            'order_id' => $order->id,
            'file_path' => 'packing-photos/lama.jpg',
            'file_name' => 'lama.jpg',
            'file_size' => 1024,
        ]);
        Storage::disk('public')->put($photo->file_path, 'bytes');

        $this->actingAs($this->admin)
            ->delete(route('admin.packing.photos.destroy', $photo))
            ->assertRedirect(route('admin.packing.show', $order));

        $this->assertSame(0, $order->packingPhotos()->count());
        Storage::disk('public')->assertMissing($photo->file_path);
    }

    public function test_non_image_upload_is_rejected(): void
    {
        $order = $this->makeOrder();

        $this->actingAs($this->admin)
            ->post(route('admin.packing.photos.store', $order), [
                'photos' => [UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf')],
            ])
            ->assertSessionHasErrors('photos.0');

        $this->assertSame(0, $order->packingPhotos()->count());
    }

    /* ---- Foto resi / bukti drop-off ---- */

    public function test_admin_can_upload_resi_number_and_photo(): void
    {
        Storage::fake('public');
        $order = $this->makeOrder();

        $this->actingAs($this->admin)
            ->post(route('admin.packing.resi.store', $order), [
                'resi' => 'JNE1234567890',
                'courier' => 'JNE',
                'resi_photo' => UploadedFile::fake()->image('resi.jpg', 600, 800),
            ])
            ->assertRedirect(route('admin.packing.show', $order));

        $order->refresh();

        $this->assertSame('JNE1234567890', $order->resi);
        $this->assertSame('JNE', $order->courier);
        $this->assertNotNull($order->resi_photo_path);
        $this->assertNotNull($order->resi_photo_uploaded_at);
        Storage::disk('public')->assertExists($order->resi_photo_path);

        $this->actingAs($this->admin)
            ->get(route('admin.packing.show', $order))
            ->assertOk()
            ->assertSee('Resi & Bukti Drop-off')
            ->assertSee('JNE1234567890');
    }

    public function test_resi_photo_is_required_when_none_exists(): void
    {
        $order = $this->makeOrder();

        $this->actingAs($this->admin)
            ->post(route('admin.packing.resi.store', $order), ['resi' => 'JNE123'])
            ->assertSessionHasErrors('resi_photo');
    }

    public function test_admin_can_delete_resi_photo(): void
    {
        Storage::fake('public');
        $order = $this->makeOrder([
            'resi' => 'JNE123',
            'resi_photo_path' => 'resi-photos/lama.jpg',
            'resi_photo_uploaded_at' => now(),
        ]);
        Storage::disk('public')->put('resi-photos/lama.jpg', 'bytes');

        $this->actingAs($this->admin)
            ->delete(route('admin.packing.resi-photo.destroy', $order))
            ->assertRedirect(route('admin.packing.show', $order));

        $order->refresh();
        $this->assertNull($order->resi_photo_path);
        $this->assertNull($order->resi_photo_uploaded_at);
        Storage::disk('public')->assertMissing('resi-photos/lama.jpg');
    }

    /* ---- Penanda "sudah dikirim" ---- */

    public function test_mark_sent_records_timestamp(): void
    {
        $order = $this->makeOrder();
        PackingPhoto::create([
            'order_id' => $order->id,
            'file_path' => 'packing-photos/kirim.jpg',
            'file_name' => 'kirim.jpg',
        ]);

        $this->actingAs($this->admin)
            ->postJson(route('admin.packing.mark-sent', $order))
            ->assertOk();

        $this->assertNotNull($order->fresh()->packing_sent_at);

        $this->actingAs($this->admin)
            ->get(route('admin.packing.index', ['sent' => 'belum']))
            ->assertOk()
            ->assertDontSee($order->order_number);
    }

    public function test_mark_sent_without_photos_is_rejected(): void
    {
        $order = $this->makeOrder();

        $this->actingAs($this->admin)
            ->postJson(route('admin.packing.mark-sent', $order))
            ->assertStatus(422);

        $this->assertNull($order->fresh()->packing_sent_at);
    }

    /* ---- Caption otomatis ---- */

    public function test_default_caption_is_friendly_and_complete(): void
    {
        $order = $this->makeOrder();
        $caption = PackingController::defaultCaption($order);

        $this->assertStringContainsString('Halo Kak Siti!', $caption);
        $this->assertStringContainsString($order->order_number, $caption);
        $this->assertStringContainsString('2x Kopi Susu Gula Aren', $caption);
        $this->assertStringContainsString('sudah selesai kami packing', $caption);
        $this->assertStringNotContainsString('<p>', $caption);
    }
}
