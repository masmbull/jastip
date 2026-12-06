<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PackingPhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * Menu Packing: pesanan yang sudah LUNAS menunggu dikemas.
 *
 * Istri mengunggah foto hasil packing per pesanan, lalu tombol share
 * mengirim seluruh foto + caption otomatis lewat Share Sheet Android
 * (pola sama dengan share gambar/PDF invoice).
 */
class PackingController extends Controller
{
    private const MAX_PHOTOS_PER_UPLOAD = 8;

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Order::class);

        $filter = $request->query('sent', 'belum');
        if (! in_array($filter, ['semua', 'belum', 'sudah'], true)) {
            $filter = 'belum';
        }

        $base = Order::where('status', Order::STATUS_PACKING);

        $counts = [
            'semua' => (clone $base)->count(),
            'belum' => (clone $base)->whereNull('packing_sent_at')->count(),
            'sudah' => (clone $base)->whereNotNull('packing_sent_at')->count(),
        ];

        $query = match ($filter) {
            'semua' => (clone $base),
            'sudah' => (clone $base)->whereNotNull('packing_sent_at'),
            default => (clone $base)->whereNull('packing_sent_at'),
        };

        $orders = $query->with('packingPhotos')
            ->withCount('packingPhotos as photos_count')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.packing.index', compact('orders', 'counts', 'filter'));
    }

    public function show(Order $order)
    {
        Gate::authorize('view', $order);

        $order->load('packingPhotos', 'items');

        return view('admin.packing.show', [
            'order' => $order,
            'caption' => self::defaultCaption($order),
        ]);
    }

    public function storePhotos(Request $request, Order $order)
    {
        Gate::authorize('update', $order);

        $validated = $request->validate([
            'photos' => ['required', 'array', 'max:'.self::MAX_PHOTOS_PER_UPLOAD],
            'photos.*' => ['file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
        ], [
            'photos.required' => 'Pilih foto packing yang mau diunggah.',
            'photos.max' => 'Maksimal '.self::MAX_PHOTOS_PER_UPLOAD.' foto sekali unggah.',
            'photos.*.image' => 'File harus berupa gambar.',
            'photos.*.mimes' => 'Format gambar hanya jpg, jpeg, png, atau webp.',
            'photos.*.max' => 'Ukuran tiap foto maksimal 5MB.',
        ]);

        foreach ($validated['photos'] as $file) {
            $path = $file->store('packing-photos', 'public');

            PackingPhoto::create([
                'order_id' => $order->id,
                'file_path' => $path,
                'file_name' => $file->getClientOriginalName(),
                'file_size' => $file->getSize(),
            ]);
        }

        // Foto berubah -> penanda "sudah dikirim" direset supaya pesanan
        // muncul lagi di daftar "Belum dikirim".
        $order->update(['packing_sent_at' => null]);

        return redirect()->route('admin.packing.show', $order)
            ->with('success', count($validated['photos']).' foto packing diunggah. Kirim ulang ke WhatsApp agar pelanggan menerima foto terbaru.');
    }

    public function destroyPhoto(PackingPhoto $packingPhoto)
    {
        $order = $packingPhoto->order;
        Gate::authorize('update', $order);

        Storage::disk('public')->delete($packingPhoto->file_path);
        $packingPhoto->delete();

        return redirect()->route('admin.packing.show', $order)
            ->with('success', 'Foto packing dihapus.');
    }

    /**
     * Dipanggil JS setelah Share Sheet sukses mengirim foto + caption,
     * supaya daftar Packing tidak menampilkan pesanan yang sudah terkirim.
     */
    public function markSent(Order $order)
    {
        Gate::authorize('update', $order);

        if ($order->packingPhotos()->count() === 0) {
            return response()->json(['message' => 'Belum ada foto packing.'], 422);
        }

        $order->update(['packing_sent_at' => now()]);

        return response()->json([
            'sent_at' => $order->packing_sent_at->toIso8601String(),
        ]);
    }

    /**
     * Caption bawaan untuk WhatsApp — ramah, singkat, dan bisa diedit
     * di halaman sebelum dikirim.
     */
    public static function defaultCaption(Order $order): string
    {
        $name = trim((string) $order->customer_name);
        $firstName = $name === '' ? '' : explode(' ', $name)[0];
        $brand = setting('brand_name', 'NITIP DI END');

        $lines = [
            'Halo '.($firstName === '' ? 'Kak' : 'Kak '.$firstName).'! 😊',
            '',
            'Terima kasih ya, pesanan Kakak dengan no. '.$order->order_number.' sudah selesai kami packing 📦✨',
            '',
            'Berikut isi pesanan Kakak:',
        ];

        $items = $order->items;
        foreach ($items->take(6) as $item) {
            $lines[] = '- '.$item->quantity.'x '.$item->product_name;
        }
        if ($items->count() > 6) {
            $lines[] = '- dan '.($items->count() - 6).' item lainnya';
        }

        $lines[] = '';
        $lines[] = 'Pesanan segera kami kirim ke alamat Kakak. Kalau ada yang mau ditanyakan, boleh balas chat ini saja ya.';
        $lines[] = '';
        $lines[] = 'Terima kasih sudah belanja di '.$brand.'! 🙏';

        return implode("\n", $lines);
    }
}
