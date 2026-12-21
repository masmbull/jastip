<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Nomor WhatsApp Indonesia yang masuk akal.
 *
 * Bukan verifikasi kepemilikan (itu butuh OTP lewat gateway WhatsApp),
 * tapi menolak format salah dan nomor yang jelas-jelas karangan:
 * angka berulang, berurutan, atau nomor toko sendiri.
 */
class WhatsappNumber implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $raw = trim((string) $value);

        if ($raw === '') {
            return; // required menangani input kosong
        }

        $digits = wa_phone($raw);

        // 62 + 8 + digit kedua 1-9 + 6..10 digit berikutnya.
        if (! preg_match('/^628[1-9][0-9]{6,10}$/', $digits)) {
            $fail('Nomor WhatsApp tidak valid. Gunakan nomor Indonesia aktif, contoh 081234567890.');

            return;
        }

        $local = substr($digits, 2); // 8xxxxxxxxx
        $tail = substr($local, 1);

        if (preg_match('/^(\d)\1+$/', $local) || preg_match('/^(\d)\1+$/', $tail)) {
            $fail('Nomor WhatsApp terlihat palsu (angka berulang).');

            return;
        }

        // Tolak nomor yang seluruh bagian setelah "8" berurutan naik/turun.
        $ascending = '01234567890123456789';
        if (strlen($tail) >= 6 && (str_contains($ascending, $tail) || str_contains(strrev($ascending), $tail))) {
            $fail('Nomor WhatsApp terlihat palsu (angka berurutan).');

            return;
        }

        $store = wa_phone((string) setting('whatsapp', ''));
        if ($store !== '' && $digits === $store) {
            $fail('Gunakan nomor WhatsApp kamu sendiri, bukan nomor toko.');
        }
    }
}
