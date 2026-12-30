<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index()
    {
        $users = User::where('role', 'customer')
            ->with('profile')
            ->latest()
            ->paginate(15);

        return view('admin.users.index', compact('users'));
    }

    /**
     * Tambah pelanggan manual dari admin (akun + profil sekaligus).
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'max:30'],
            'tier' => ['nullable', 'in:bronze,silver,gold,platinum'],
            'points' => ['nullable', 'integer', 'min:0'],
        ], [
            'name.required' => 'Nama pelanggan wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah terdaftar.',
            'phone.required' => 'Nomor WhatsApp pelanggan wajib diisi.',
            'points.integer' => 'Poin harus berupa angka.',
        ]);

        $password = Str::password(10);
        $name = trim($validated['name']);
        $phone = trim($validated['phone']);
        $emailInput = trim((string) ($validated['email'] ?? ''));
        $email = $emailInput !== '' ? strtolower($emailInput) : null;

        try {
            $attributes = [
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'role' => 'customer',
            ];

            if (Schema::hasColumn('users', 'username')) {
                $attributes['username'] = $this->uniqueUsername($email, $name);
            }

            if (Schema::hasColumn('users', 'email_verified_at')) {
                $attributes['email_verified_at'] = $email ? now() : null;
            }

            $user = DB::transaction(fn () => User::create($attributes));
        } catch (\Throwable $exception) {
            if ($email === null) {
                try {
                    $fallbackEmail = 'pelanggan-'.bin2hex(random_bytes(6)).'@local.invalid';
                    $attributes['email'] = $fallbackEmail;

                    if (Schema::hasColumn('users', 'email_verified_at')) {
                        $attributes['email_verified_at'] = null;
                    }

                    $user = DB::transaction(fn () => User::create($attributes));
                } catch (\Throwable $fallbackException) {
                    Log::error('Customer creation failed', [
                        'message' => $fallbackException->getMessage(),
                        'name' => $name,
                    ]);

                    throw $fallbackException;
                }
            } else {
                Log::error('Customer creation failed', [
                    'message' => $exception->getMessage(),
                    'name' => $name,
                    'email' => $email,
                ]);

                throw $exception;
            }
        }

        if (Schema::hasTable('user_profiles')) {
            try {
                $profileAttributes = [
                    'phone' => $phone,
                ];

                if (Schema::hasColumn('user_profiles', 'membership_tier')) {
                    $profileAttributes['membership_tier'] = $validated['tier'] ?? 'bronze';
                }

                if (Schema::hasColumn('user_profiles', 'loyalty_points')) {
                    $profileAttributes['loyalty_points'] = $validated['points'] ?? 0;
                }

                $user->profile()->updateOrCreate(
                    ['user_id' => $user->id],
                    $profileAttributes,
                );
            } catch (\Throwable $exception) {
                Log::error('Customer profile creation failed', [
                    'message' => $exception->getMessage(),
                    'user_id' => $user->id,
                ]);
            }
        }

        return redirect()->route('admin.users.index')
            ->with('success', 'Pelanggan '.$user->name.' berhasil ditambahkan. Password sementara: '.$password);
    }

    /**
     * Username unik dari email jika tersedia, atau nama pelanggan.
     */
    private function uniqueUsername(?string $email, string $name): string
    {
        $source = $email ? Str::before($email, '@') : $name;
        $base = Str::slug($source, '.') ?: 'pelanggan';
        $base = substr($base, 0, 50);
        $username = $base;
        $i = 2;

        while (User::where('username', $username)->exists()) {
            $suffix = (string) $i++;
            $username = substr($base, 0, 50 - strlen($suffix)).$suffix;
        }

        return $username;
    }

    public function show(User $user)
    {
        if ($user->isAdmin()) {
            abort(403);
        }
        $user->load('profile', 'orders', 'reviews');

        return view('admin.users.show', compact('user'));
    }

    /**
     * Form edit data pelanggan (akun + profil sekaligus).
     */
    public function edit(User $user)
    {
        if ($user->isAdmin()) {
            abort(403);
        }

        $user->load('profile');

        return view('admin.users.edit', compact('user'));
    }

    /**
     * Ubah data akun dan profil pelanggan sekaligus.
     * Email/username boleh dikosongkan; tier dan poin diubah manual oleh admin.
     */
    public function update(Request $request, User $user)
    {
        if ($user->isAdmin()) {
            abort(403);
        }

        $userId = $user->id;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($userId)->whereNotNull('email'),
            ],
            'username' => [
                'nullable',
                'string',
                'max:50',
                'alpha_dash',
                Rule::unique('users', 'username')->ignore($userId),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'gender' => ['nullable', 'in:male,female,other'],
            'tier' => ['nullable', 'in:bronze,silver,gold,platinum'],
            'points' => ['nullable', 'integer', 'min:0'],
        ], [
            'name.required' => 'Nama pelanggan wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah dipakai pelanggan lain.',
            'username.unique' => 'Username ini sudah dipakai.',
            'username.alpha_dash' => 'Username hanya boleh huruf, angka, strip, dan garis bawah.',
            'gender.in' => 'Gender tidak valid.',
            'tier.in' => 'Tier tidak valid.',
            'points.integer' => 'Poin harus berupa angka.',
            'points.min' => 'Poin tidak boleh negatif.',
        ]);

        $name = trim($validated['name']);
        $emailInput = trim((string) ($validated['email'] ?? ''));
        $email = $emailInput !== '' ? strtolower($emailInput) : null;

        $userAttributes = [
            'name' => $name,
            'email' => $email,
        ];

        if (Schema::hasColumn('users', 'email_verified_at')) {
            $userAttributes['email_verified_at'] = $email !== null
                ? ($user->email === $email && $user->email_verified_at ? $user->email_verified_at : now())
                : null;
        }

        if (array_key_exists('username', $validated)) {
            $usernameInput = trim((string) ($validated['username'] ?? ''));
            $userAttributes['username'] = $usernameInput !== '' ? $usernameInput : null;
        }

        DB::transaction(function () use ($user, $userAttributes, $validated) {
            $user->update($userAttributes);

            if (Schema::hasTable('user_profiles')) {
                $profileAttributes = [];

                if (array_key_exists('phone', $validated)) {
                    $phone = trim((string) ($validated['phone'] ?? ''));
                    $profileAttributes['phone'] = $phone !== '' ? $phone : null;
                }

                if (array_key_exists('gender', $validated)) {
                    $profileAttributes['gender'] = $validated['gender'] ?: null;
                }

                if (array_key_exists('tier', $validated) && $validated['tier'] !== null) {
                    $profileAttributes['membership_tier'] = $validated['tier'];
                }

                if (array_key_exists('points', $validated) && $validated['points'] !== null) {
                    $profileAttributes['loyalty_points'] = (int) $validated['points'];
                }

                if ($profileAttributes !== []) {
                    $user->profile()->updateOrCreate(
                        ['user_id' => $user->id],
                        $profileAttributes,
                    );
                }
            }
        });

        return redirect()->route('admin.users.show', $user)
            ->with('success', 'Data pelanggan '.$user->name.' berhasil diperbarui.');
    }

    public function updateRole(Request $request, User $user)
    {
        if ($user->isAdmin()) {
            abort(403);
        }

        $validated = $request->validate(['role' => 'required|in:customer,admin']);
        $user->update(['role' => $validated['role']]);

        return redirect()->back()->with('success', 'Role berhasil diperbarui');
    }

    public function destroy(User $user)
    {
        if ($user->isAdmin()) {
            abort(403);
        }

        $user->delete();

        return redirect()->back()->with('success', 'User berhasil dihapus');
    }
}
