<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Nama pelanggan yang terlihat seperti nama asli, bukan isian asal-asalan.
 */
class RealName implements ValidationRule
{
    /** Isian yang jelas bukan nama orang. */
    private const FAKE = [
        'test', 'tes', 'testing', 'coba', 'contoh', 'sample',
        'asdf', 'asd', 'qwerty', 'admin', 'administrator',
        'customer', 'pelanggan', 'user', 'guest', 'nama',
        'nama lengkap', 'xxx', 'abc', 'abcdef',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        if ($name === '') {
            return; // required menangani input kosong
        }

        if (mb_strlen($name) < 2) {
            $fail('Nama terlalu pendek. Isi nama lengkap kamu.');

            return;
        }

        if (! preg_match('/^[\p{L}][\p{L}\s.\'’\-]*$/u', $name)) {
            $fail('Nama hanya boleh berisi huruf, spasi, titik, apostrof, atau tanda hubung. Tanpa angka atau simbol lain.');

            return;
        }

        $lower = mb_strtolower($name);

        if (in_array($lower, self::FAKE, true)
            || preg_match('/\b(test|testing|asdf|qwerty|admin|guest)\b/', $lower)) {
            $fail('Masukkan nama asli kamu, bukan nama contoh atau kata asal-asalan.');

            return;
        }

        if (preg_match('/^(.)\1+$/u', $name)) {
            $fail('Masukkan nama asli kamu.');
        }
    }
}
