<?php

namespace App\Services;

use App\Models\Order;

/**
 * Cache gambar invoice (PNG) untuk tombol bagikan ke WhatsApp.
 *
 * Render PNG memakai Chrome headless: start Chrome saja sudah makan
 * beberapa detik (diukur ~5 detik di mesin dev, bisa jauh lebih lama di VPS
 * kecil), jadi tanpa cache setiap klik share menunggu render penuh.
 *
 * Kunci cache diturunkan dari ISI dokumen invoice (semua data yang ikut
 * tercetak, termasuk setting toko). Perubahan order atau setting otomatis
 * menghasilkan kunci baru, jadi gambar lama tidak pernah disajikan.
 */
class InvoiceImageCache
{
    public function __construct(private InvoicePdfRenderer $renderer) {}

    /**
     * Ambil gambar dari cache, atau render lalu simpan.
     *
     * @param  array<string, mixed>  $doc
     * @return array{png: string, cached: bool}
     */
    public function png(Order $order, array $doc): array
    {
        $path = $this->path($order, $doc);

        if (is_file($path)) {
            return ['png' => (string) file_get_contents($path), 'cached' => true];
        }

        $png = $this->render($doc);
        $this->store($order, $doc, $png);

        return ['png' => $png, 'cached' => false];
    }

    /**
     * Siapkan cache di latar belakang (dipanggil setelah response terkirim).
     *
     * @param  array<string, mixed>  $doc
     * @return bool False kalau gambar untuk dokumen ini sudah ada.
     */
    public function warm(Order $order, array $doc): bool
    {
        if (is_file($this->path($order, $doc))) {
            return false;
        }

        $this->store($order, $doc, $this->render($doc));

        return true;
    }

    /**
     * @param  array<string, mixed>  $doc
     */
    private function render(array $doc): string
    {
        $html = view('invoices.share', ['doc' => $doc])->render();

        return $this->renderer->screenshotPng($html);
    }

    /**
     * @param  array<string, mixed>  $doc
     */
    private function path(Order $order, array $doc): string
    {
        $hash = sha1((string) json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));

        return $this->basePath().'/invoice-'.$order->getKey().'-'.$hash.'.png';
    }

    /**
     * @param  array<string, mixed>  $doc
     */
    private function store(Order $order, array $doc, string $png): void
    {
        $dir = $this->basePath();
        if (! is_dir($dir)) {
            // Beberapa request share bisa menyiapkan folder bersamaan.
            @mkdir($dir, 0775, true);
        }

        // Tulis ke file sementara lalu rename: request lain tidak pernah
        // membaca PNG setengah jadi.
        $path = $this->path($order, $doc);
        $tmp = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
        file_put_contents($tmp, $png);
        rename($tmp, $path);

        // Satu gambar per order: versi lama (setelah invoice diedit) dibuang.
        foreach (glob($dir.'/invoice-'.$order->getKey().'-*.png') ?: [] as $old) {
            if ($old !== $path) {
                @unlink($old);
            }
        }
    }

    private function basePath(): string
    {
        $configured = (string) config('invoice.image_cache_path', storage_path('app/invoice-cache'));

        return rtrim($configured, '/\\');
    }
}
