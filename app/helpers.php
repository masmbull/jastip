<?php

use App\Models\Setting;

if (! function_exists('setting')) {
    /**
     * Get or set a setting value.
     */
    function setting(string $key, mixed $default = null): mixed
    {
        return Setting::get($key, $default);
    }
}

if (! function_exists('media_url')) {
    /**
     * URL publik untuk file yang diunggah ke disk `public` (logo, favicon,
     * QRIS, dll), lengkap dengan cache-buster (?v=<mtime>).
     *
     * Tanpa cache-buster, browser bisa tetap menampilkan gambar lama setelah
     * admin menggantinya di Pengaturan.
     */
    function media_url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        $relative = 'storage/'.ltrim($path, '/');
        $full = public_path($relative);

        // Missing files must return null so views fall back to the letter mark
        // instead of rendering a broken <img>.
        if (! is_file($full)) {
            return null;
        }

        return asset($relative).'?v='.filemtime($full);
    }
}

if (! function_exists('media_data_uri')) {
    /**
     * Versi data URI dari file media lokal di disk `public`.
     *
     * Invoice dirender Chrome headless dari file HTML sementara. Gambar yang
     * masih berupa URL harus diambil lewat HTTP lagi; kalau server tidak bisa
     * menjangkau URL publiknya sendiri (atau DNS masih menunjuk server lama),
     * request itu menggantung dan render invoice jadi lama. Menanam gambar
     * langsung di HTML menghilangkan ketergantungan itu.
     *
     * File besar / bukan gambar dilewati (return null) supaya HTML tidak
     * membengkak; pemanggil tetap bisa memakai URL aslinya.
     */
    function media_data_uri(?string $path, int $maxBytes = 512_000): ?string
    {
        if (! $path) {
            return null;
        }

        $full = public_path('storage/'.ltrim($path, '/'));

        if (! is_file($full) || filesize($full) > $maxBytes) {
            return null;
        }

        $mime = function_exists('mime_content_type') ? @mime_content_type($full) : null;

        // fileinfo tidak selalu terpasang; tebak dari ekstensi untuk format
        // gambar yang dipakai invoice.
        if (! is_string($mime) || ! str_starts_with($mime, 'image/')) {
            $mime = match (strtolower(pathinfo($full, PATHINFO_EXTENSION))) {
                'png' => 'image/png',
                'jpg', 'jpeg' => 'image/jpeg',
                'gif' => 'image/gif',
                'webp' => 'image/webp',
                'svg' => 'image/svg+xml',
                default => null,
            };
        }

        if ($mime === null) {
            return null;
        }

        $contents = @file_get_contents($full);
        if ($contents === false) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($contents);
    }
}

if (! function_exists('qris_enabled')) {
    /**
     * Status saklar QRIS di Pengaturan -> Pembayaran QRIS.
     */
    function qris_enabled(): bool
    {
        return (bool) setting('qris_enabled', true);
    }
}

if (! function_exists('qris_limit')) {
    /**
     * Batas nominal untuk QRIS. Di atas angka ini QRIS tidak ditampilkan lagi
     * di invoice (hanya rekening), supaya tidak ada transfer besar lewat QRIS.
     */
    function qris_limit(): int
    {
        return (int) setting('qris_max_amount', 500000);
    }
}

if (! function_exists('qris_allowed_for')) {
    /**
     * Apakah QRIS boleh ditampilkan untuk invoice dengan total tertentu.
     * Rule: QRIS aktif DAN total <= batas (di atas batas -> rekening saja).
     */
    function qris_allowed_for(int $total): bool
    {
        return qris_enabled() && $total <= qris_limit();
    }
}

if (! function_exists('bank_accounts')) {
    /**
     * Daftar rekening pembayaran aktif.
     *
     * Sumber utama: setting `bank_accounts` (JSON dari halaman Pengaturan).
     * Kalau belum diatur, pakai config('invoice.accounts') bawaan.
     *
     * @return array<int, array{bank: string, number: string, name: string}>
     */
    function bank_accounts(): array
    {
        $raw = setting('bank_accounts');

        if (is_string($raw) && trim($raw) !== '') {
            $rows = json_decode($raw, true);

            if (is_array($rows)) {
                $clean = [];
                foreach ($rows as $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $bank = trim((string) ($row['bank'] ?? ''));
                    $number = trim((string) ($row['number'] ?? ''));
                    $name = trim((string) ($row['name'] ?? ''));
                    if ($bank !== '' && $number !== '') {
                        $clean[] = ['bank' => $bank, 'number' => $number, 'name' => $name];
                    }
                }

                if ($clean !== []) {
                    return $clean;
                }
            }
        }

        return config('invoice.accounts', []);
    }
}

if (! function_exists('bank_account_lines')) {
    /**
     * Baris rekening pembayaran untuk ditampilkan di invoice.
     *
     * @return array<int, string>
     */
    function bank_account_lines(): array
    {
        $accounts = bank_accounts();
        if (empty($accounts)) {
            return [];
        }

        $lines = [];
        foreach ($accounts as $account) {
            $line = trim(($account['bank'] ?? '').' '.($account['number'] ?? ''));
            if (!empty($account['name'])) {
                $line = trim($line.' a/n '.($account['name'] ?? ''));
            }
            if (trim($line) !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }
}

if (! function_exists('bank_account_text')) {
    /**
     * Rekening dalam satu baris (untuk text WhatsApp, email, dll).
     * Gunakan rekening pertama.
     */
    function bank_account_text(): string
    {
        $accounts = bank_accounts();
        if (empty($accounts)) {
            return '';
        }

        $account = reset($accounts);
        $text = trim(($account['bank'] ?? '').' '.($account['number'] ?? ''));
        if (!empty($account['name'])) {
            $text = trim($text.' a/n '.($account['name'] ?? ''));
        }

        return $text;
    }
}

if (! function_exists('qris_url')) {
    /**
     * URL gambar QRIS publik, atau null kalau QRIS dimatikan / belum diupload.
     *
     * Satu pintu supaya semua halaman (konfirmasi, bayar, cetak invoice,
     * detail admin) patuh pada saklar yang sama.
     */
    function qris_url(): ?string
    {
        $path = setting('qris_image');
        if (! qris_enabled() || ! is_string($path) || $path === '') {
            return null;
        }

        $path = ltrim($path, '/');
        if (str_contains($path, 'qris-placeholder')) {
            return null;
        }

        return media_url($path);
    }
}

if (! function_exists('qris_payload')) {
    /**
     * EMV payload asli QRIS merchant (string yang ter-encode di dalam kode QR).
     *
     * Didapat dengan men-decode gambar QRIS yang di-upload admin di
     * Pengaturan -> Pembayaran QRIS. Invoice me-render QR bersih dari
     * payload ini (bukan dari artwork dekoratif) supaya QR-nya selalu
     * scannabel, tidak terpotong, dan merchant/NMID-nya identik dengan
     * QR asli. Kalau QRIS di-upload ulang, update nilai ini (atau isi
     * setting `qris_payload` di database).
     */
    function qris_payload(): string
    {
        try {
            $payload = setting('qris_payload');
        } catch (\Throwable) {
            $payload = null; // settings DB unreachable — use config default
        }
        if (! is_string($payload) || trim($payload) === '') {
            $payload = (string) config('invoice.qris_payload', '');
        }

        return trim($payload);
    }
}

if (! function_exists('qris_qr_data_uri')) {
    /**
     * QR hitam-putih bersih sebagai SVG data URI yang dibuat langsung dari
     * payload merchant (quiet zone ~4 modul, tanpa logo/teks di dalam QR).
     * Return null kalau payload kosong / library tidak tersedia, supaya
     * caller bisa fallback ke artwork QRIS original.
     */
    function qris_qr_data_uri(?string $payload = null): ?string
    {
        $payload = trim((string) ($payload ?? qris_payload()));
        if ($payload === '' || ! class_exists(\Endroid\QrCode\QrCode::class)) {
            return null;
        }

        try {
            $qr = new \Endroid\QrCode\QrCode(data: $payload, size: 1000, margin: 100);

            return (new \Endroid\QrCode\Writer\SvgWriter())->write($qr)->getDataUri();
        } catch (\Throwable) {
            return null;
        }
    }
}

if (! function_exists('format_price')) {
    /**
     * Format a price as Indonesian Rupiah.
     */
    function format_price(int|float|string|null $amount): string
    {
        return 'Rp '.number_format((int) $amount, 0, ',', '.');
    }
}

if (! function_exists('wa_phone')) {
    /**
     * Normalisasi nomor Indonesia ke format internasional tanpa tanda plus,
     * siap dipakai di wa.me. Menangani input umum: "0812...", "+62 812...",
     * "62812...", "812...", termasuk spasi, tanda hubung, dan tanda kurung.
     *
     * Ini titik tunggal supaya link WhatsApp tidak pernah menunjuk nomor
     * yang salah format (WhatsApp menolaknya sebagai "nomor tidak terdaftar").
     */
    function wa_phone(?string $phone): string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $phone);

        if ($digits === '') {
            return '';
        }

        // 08xxx -> 628xxx
        if (str_starts_with($digits, '0')) {
            return '62'.substr($digits, 1);
        }

        // Sudah 62xxx.
        if (str_starts_with($digits, '62')) {
            return $digits;
        }

        // 8xxx (lupa awalan 0) -> 628xxx.
        if (str_starts_with($digits, '8')) {
            return '62'.$digits;
        }

        return $digits;
    }
}

if (! function_exists('phone_display')) {
    /**
     * Format nomor Indonesia untuk TAMPILAN (bukan untuk link wa.me):
     * "082336534191" / "6282336534191" -> "+62 823-3653-4191".
     * Nomor yang bentuknya tak dikenali dikembalikan apa adanya.
     */
    function phone_display(?string $phone): string
    {
        $raw = trim((string) $phone);
        $wa = wa_phone($raw);

        if ($wa === '' || ! str_starts_with($wa, '62')) {
            return $raw;
        }

        $national = substr($wa, 2);
        if (strlen($national) < 9 || strlen($national) > 12) {
            return $raw;
        }

        return '+62 '.substr($national, 0, 3).'-'.implode('-', str_split(substr($national, 3), 4));
    }
}

if (! function_exists('whatsapp_url')) {
    /**
     * Generate a WhatsApp URL with optional pre-filled message.
     */
    function whatsapp_url(string $phone, string $message = ''): string
    {
        $url = 'https://wa.me/'.wa_phone($phone);

        if ($message) {
            $url .= '?text='.urlencode($message);
        }

        return $url;
    }
}

if (! function_exists('generate_whatsapp_order')) {
    /**
     * Generate a WhatsApp order message from cart data.
     */
    function generate_whatsapp_order(array $cartItems, array $orderData, int $subtotal, int $shippingCost, int $total): string
    {
        $message = 'Halo Kak '.($orderData['owner_name'] ?? '')." 👋\n\n";
        $message .= "Saya mau nitip:\n\n";

        foreach ($cartItems as $item) {
            $message .= $item['name']." x{$item['quantity']}\n";
        }

        $message .= "\nTotal barang: ".format_price($subtotal)."\n";

        if ($shippingCost > 0) {
            $message .= 'Ongkir: '.format_price($shippingCost)."\n";
        }

        $message .= 'Total: '.format_price($total)."\n\n";

        $message .= "Nama:\n".$orderData['name']."\n\n";
        $message .= "WhatsApp:\n".$orderData['whatsapp']."\n\n";
        $message .= "Alamat:\n".$orderData['address']."\n\n";

        if (! empty($orderData['notes'])) {
            $message .= "Catatan:\n".$orderData['notes']."\n\n";
        }

        $message .= 'Terima kasih 🙏';

        return $message;
    }
}

if (! function_exists('format_bytes')) {
    /**
     * Format bytes to human-readable format (KB, MB, GB, etc).
     */
    function format_bytes(int $bytes, int $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));

        return round($bytes, $precision).' '.$units[$pow];
    }
}
