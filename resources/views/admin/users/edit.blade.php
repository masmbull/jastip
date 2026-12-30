@extends('layouts.admin')

@section('title', 'Edit Pelanggan | ' . setting('brand_name'))

@section('content')
<div class="space-y-6 max-w-2xl">
    <x-page-header title="Edit Pelanggan" subtitle="{{ $user->name }}" class="animate-fade-up">
        <x-btn as="a" :href="route('admin.users.show', $user)" variant="ghost" icon="arrow-left">Kembali</x-btn>
    </x-page-header>

    @if($errors->any())
        <div id="customer-edit-errors" role="alert" tabindex="-1"
             class="rounded-[8px] border-2 border-red-800 bg-red-50 px-4 py-3 text-sm text-red-900 dark:bg-red-950 dark:text-red-100">
            <p class="font-bold">Perubahan belum disimpan. Periksa pesan berikut:</p>
            <ul class="mt-2 list-inside list-disc space-y-1">
                @foreach($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <x-card class="animate-fade-up" style="animation-delay: 80ms">
        <x-admin-section-title icon="user" title="Data Pelanggan" />
        <form method="POST" action="{{ route('admin.users.update', $user) }}" class="space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label for="edit-name" class="block text-sm font-medium text-[#64748B] dark:text-[#cbd5e1] mb-1">Nama Lengkap</label>
                <input id="edit-name" type="text" name="name" required maxlength="255"
                       value="{{ old('name', $user->name) }}" autocomplete="name"
                       class="nb-input w-full">
                @error('name')<p class="mt-1 text-sm font-medium text-[#991B1B]">{{ $message }}</p>@enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="edit-email" class="block text-sm font-medium text-[#64748B] dark:text-[#cbd5e1] mb-1">Email</label>
                    <input id="edit-email" type="email" name="email" maxlength="255"
                           value="{{ old('email', $user->email) }}" autocomplete="email"
                           placeholder="nama@email.com"
                           class="nb-input w-full">
                    <p class="mt-1 text-xs font-medium text-[#475569] dark:text-[#94A3B8]">Kosongkan bila pelanggan tanpa email.</p>
                    @error('email')<p class="mt-1 text-sm font-medium text-[#991B1B]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="edit-phone" class="block text-sm font-medium text-[#64748B] dark:text-[#cbd5e1] mb-1">No. WhatsApp</label>
                    <input id="edit-phone" type="tel" name="phone" maxlength="30"
                           value="{{ old('phone', $user->profile->phone) }}" autocomplete="tel"
                           placeholder="08123456789"
                           class="nb-input w-full">
                    @error('phone')<p class="mt-1 text-sm font-medium text-[#991B1B]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="edit-username" class="block text-sm font-medium text-[#64748B] dark:text-[#cbd5e1] mb-1">Username</label>
                    <input id="edit-username" type="text" name="username" maxlength="50"
                           value="{{ old('username', $user->username) }}"
                           class="nb-input w-full font-mono">
                    <p class="mt-1 text-xs font-medium text-[#475569] dark:text-[#94A3B8]">Huruf, angka, strip, dan garis bawah.</p>
                    @error('username')<p class="mt-1 text-sm font-medium text-[#991B1B]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="edit-gender" class="block text-sm font-medium text-[#64748B] dark:text-[#cbd5e1] mb-1">Gender</label>
                    <select id="edit-gender" name="gender"
                            class="nb-input w-full bg-white dark:bg-[#121212] text-[#141414] dark:text-[#FAF6EF]">
                        <option value="" @selected(old('gender', $user->profile->gender) === null)>Tidak diketahui</option>
                        @foreach(['male' => 'Laki-laki', 'female' => 'Perempuan', 'other' => 'Lainnya'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('gender', $user->profile->gender) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('gender')<p class="mt-1 text-sm font-medium text-[#991B1B]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="edit-tier" class="block text-sm font-medium text-[#64748B] dark:text-[#cbd5e1] mb-1">Tier Keanggotaan</label>
                    <select id="edit-tier" name="tier"
                            class="nb-input w-full bg-white dark:bg-[#121212] text-[#141414] dark:text-[#FAF6EF]">
                        @foreach(['bronze' => 'Bronze', 'silver' => 'Silver', 'gold' => 'Gold', 'platinum' => 'Platinum'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('tier', $user->profile->membership_tier ?? 'bronze') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('tier')<p class="mt-1 text-sm font-medium text-[#991B1B]">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="edit-points" class="block text-sm font-medium text-[#64748B] dark:text-[#cbd5e1] mb-1">Poin Loyalitas</label>
                    <input id="edit-points" type="number" name="points" min="0" step="1"
                           value="{{ old('points', $user->profile->loyalty_points ?? 0) }}"
                           class="nb-input w-full num">
                    @error('points')<p class="mt-1 text-sm font-medium text-[#991B1B]">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-[#E2E8F0] dark:border-[#404854]">
                <x-btn as="a" :href="route('admin.users.show', $user)" variant="ghost">Batal</x-btn>
                <x-btn type="submit" variant="brand" icon="check">Simpan Perubahan</x-btn>
            </div>
        </form>
    </x-card>
</div>
@endsection
