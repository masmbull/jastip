<?php

namespace App\Services;

use App\Models\Order;

/**
 * Cache hasil render invoice (PNG & PDF) untuk tombol bagikan ke WhatsApp.
 *
 * Render invoice memakai Chrome headless: start Chrome saja sudah makan
 * beberapa detik (diukur ~5 detik di mesin dev, bisa jauh lebih lama di VPS
 * kecil), jadi tanpa cache setiap klik share menunggu render penuh.
 *
 * Kunci cache diturunkan dari ISI dokumen invoice (semua data yang ikut
 * tercetak, termasuk setting toko). Perubahan order atau setting otomatis
 * menghasilkan kunci baru, jadi hasil lama tidak pernah disajikan.
 */
class InvoiceRenderCache
{
    public function __construct(private InvoicePdfRenderer $renderer) {}

    /**
     * Ambil gambar (PNG) dari cache, atau render lalu simpan.
     *
     * @param  array<string, mixed>  $doc
     * @return array{png: string, cached: bool}
     */
    public function image(Order $order, array $doc): array
    {
        $path = $this->path($order, $doc, 'png');

        if (is_file($path)) {
            return ['png' => (string) file_get_contents($path), 'cached' => true];
        }

        $png = $this->renderer->screenshotPng($this->html('invoices.share', $doc));
        $this->store($order, $doc, 'png', $png);

        return ['png' => $png, 'cached' => false];
    }

    /**
     * Siapkan cache gambar di latar belakang (setelah response terkirim).
     *
     * @param  array<string, mixed>  $doc
     * @return bool False kalau gambar untuk dokumen ini sudah ada.
     */
    public function warmImage(Order $order, array $doc): bool
    {
        $path = $this->path($order, $doc, 'png');

        if (is_file($path)) {
            return false;
        }

        $this->store($order, $doc, 'png', $this->renderer->screenshotPng($this->html('invoices.share', $doc)));

        return true;
    }

    /**
     * Ambil PDF dari cache, atau render lalu simpan.
     *
     * PDF hasil fallback DomPDF TIDAK di-cache: layout-nya rusak dan kalau
     * disimpan, perbaikan Chrome di server tidak akan pernah terpakai lagi
     * untuk invoice tersebut.
     *
     * @param  array<string, mixed>  $doc
     * @return array{pdf: string, renderer: string, degraded: bool, cached: bool}
     */
    public function pdf(Order $order, array $doc): array
    {
        $path = $this->path($order, $doc, 'pdf');

        if (is_file($path)) {
            return [
                'pdf' => (string) file_get_contents($path),
                'renderer' => 'cache',
                'degraded' => false,
                'cached' => true,
            ];
        }

        $result = $this->renderer->render($this->html('invoices.pdf', $doc));

        if (! $result['degraded']) {
            $this->store($order, $doc, 'pdf', $result['pdf']);
        }

        return $result + ['cached' => false];
    }

    /**
     * @param  array<string, mixed>  $doc
     */
    private function html(string $view, array $doc): string
    {
        return view($view, ['doc' => $doc])->render();
    }

    /**
     * @param  array<string, mixed>  $doc
     */
    private function path(Order $order, array $doc, string $extension): string
    {
        $hash = sha1((string) json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));

        return $this->basePath().'/invoice-'.$order->getKey().'-'.$hash.'.'.$extension;
    }

    /**
     * @param  array<string, mixed>  $doc
     */
    private function store(Order $order, array $doc, string $extension, string $content): void
    {
        $dir = $this->basePath();
        if (! is_dir($dir)) {
            // Beberapa request share bisa menyiapkan folder bersamaan.
            @mkdir($dir, 0775, true);
        }

        // Tulis ke file sementara lalu rename: request lain tidak pernah
        // membaca hasil setengah jadi.
        $path = $this->path($order, $doc, $extension);
        $tmp = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
        file_put_contents($tmp, $content);
        rename($tmp, $path);

        // Satu file per order per jenis: versi lama (setelah invoice diedit)
        // dibuang.
        foreach (glob($dir.'/invoice-'.$order->getKey().'-*.'.$extension) ?: [] as $old) {
            if ($old !== $path) {
                @unlink($old);
            }
        }
    }

    private function basePath(): string
    {
        $configured = (string) config('invoice.render_cache_path', storage_path('app/invoice-cache'));

        return rtrim($configured, '/\\');
    }
}
