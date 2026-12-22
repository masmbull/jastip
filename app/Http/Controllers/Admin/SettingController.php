<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\SettingUpdateRequest;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SettingController extends Controller
{
    public function index()
    {
        $mediaStatus = [];
        foreach (['brand_logo', 'brand_favicon', 'qris_image'] as $key) {
            $path = ltrim((string) Setting::get($key, ''), '/');
            if ($path === '') {
                continue;
            }

            $mediaStatus[$key] = [
                'stored' => Storage::disk('public')->exists($path),
                'public' => is_file(public_path('storage/'.$path)),
            ];
        }

        return view('admin.settings.index', compact('mediaStatus'));
    }

    public function update(SettingUpdateRequest $request)
    {
        $this->rejectOversizedRequest($request);

        foreach (config('settings.groups', []) as $group => $meta) {
            foreach ($meta['settings'] ?? [] as $key => $definition) {
                $type = $definition['type'] ?? 'text';

                if ($type === 'accounts') {
                    $rows = collect($request->input($key, []))
                        ->filter(fn ($row) => is_array($row) && filled($row['bank'] ?? null) && filled($row['number'] ?? null))
                        ->map(fn ($row) => [
                            'bank' => trim((string) $row['bank']),
                            'number' => trim((string) $row['number']),
                            'name' => trim((string) ($row['name'] ?? '')),
                        ])
                        ->values()
                        ->all();

                    // Disimpan sebagai JSON supaya urutan & jumlah rekening bebas.
                    Setting::set($key, json_encode($rows, JSON_UNESCAPED_UNICODE), 'string', $group, true);

                    continue;
                }

                if ($type === 'image') {
                    $this->storeImage($request, $key, $group);

                    continue;
                }

                // API key sengaja tidak pernah ditampilkan ulang di form.
                // Kosong = "jangan diubah", jadi kredensial lama tidak terhapus
                // hanya karena admin menyimpan halaman Pengaturan.
                if ($type === 'password' && ! $request->filled($key)) {
                    continue;
                }

                if ($request->has($key)) {
                    // Tipe disimpan sama seperti SettingSeeder supaya cara baca
                    // nilainya tidak berubah setelah admin mengedit satu field.
                    $storageType = match ($type) {
                        'boolean' => 'boolean',
                        'number' => 'integer',
                        default => 'string',
                    };

                    Setting::set($key, $request->input($key), $storageType, $group, $type !== 'password');
                }
            }
        }

        return redirect()->route('admin.settings.index')
            ->with('success', 'Pengaturan berhasil diperbarui!');
    }

    private function storeImage(Request $request, string $key, string $group): void
    {
        if (! $request->hasFile($key)) {
            return;
        }

        try {
            $file = $request->file($key);

            if ($key === 'qris_image') {
                $this->validateQrisResolution($file);
            }

            $path = $key === 'qris_image'
                ? $this->storeQrisAsPng($file)
                : $file->store('settings', 'public');
            if (! is_string($path) || $path === '') {
                throw new \RuntimeException('Storage did not return a file path.');
            }

            Setting::set($key, $path, 'string', $group, true);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            \Log::error('Failed to upload setting image: '.$key, [
                'error' => $e->getMessage(),
                'key' => $key,
            ]);

            throw ValidationException::withMessages([
                $key => ['Gagal mengunggah file gambar. Silakan coba lagi.'],
            ]);
        }
    }

    private function validateQrisResolution(\Illuminate\Http\UploadedFile $file): void
    {
        $size = @getimagesize($file->getRealPath());
        if ($size === false || $size[0] < 300 || $size[1] < 300) {
            throw ValidationException::withMessages([
                'qris_image' => ['Resolusi QRIS minimal 300 x 300 piksel agar tetap tajam saat dicetak.'],
            ]);
        }
    }

    private function storeQrisAsPng(\Illuminate\Http\UploadedFile $file): string
    {
        $source = @imagecreatefromstring(file_get_contents($file->getRealPath()));
        if ($source === false) {
            throw new \RuntimeException('Unable to decode QRIS image.');
        }

        ob_start();
        imagepng($source, null, 9);
        imagedestroy($source);
        $png = ob_get_clean();

        $path = 'settings/qris/'.uniqid('qris-', true).'.png';
        Storage::disk('public')->put($path, $png);

        return $path;
    }

    private function rejectOversizedRequest(Request $request): void
    {
        $contentLength = (int) $request->server('CONTENT_LENGTH', 0);
        $postLimit = $this->iniSizeInBytes((string) ini_get('post_max_size'));

        if ($contentLength > 0 && $postLimit > 0 && $contentLength > $postLimit) {
            throw ValidationException::withMessages([
                'settings' => ['Ukuran total formulir melebihi batas server. Gunakan gambar maksimal 10 MB.'],
            ]);
        }
    }

    private function iniSizeInBytes(string $value): int
    {
        if (! preg_match('/^\s*(\d+(?:\.\d+)?)\s*([KMG]?)\s*$/i', $value, $matches)) {
            return 0;
        }

        $power = match (strtoupper($matches[2])) {
            'K' => 1,
            'M' => 2,
            'G' => 3,
            default => 0,
        };

        return (int) ((float) $matches[1] * (1024 ** $power));
    }
}
