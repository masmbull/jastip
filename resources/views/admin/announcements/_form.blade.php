@php
    $announcement = $announcement ?? null;
    $startsValue = old('starts_at', $announcement?->starts_at?->format('Y-m-d\TH:i'));
    $endsValue = old('ends_at', $announcement?->ends_at?->format('Y-m-d\TH:i'));
@endphp

<x-card class="space-y-6">
    <div class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-[#1E293B] dark:text-[#f1f5f9] mb-1" for="an-title">Judul *</label>
                <input id="an-title" type="text" name="title" value="{{ old('title', $announcement?->title) }}" required
                       class="nb-input w-full @error('title') border-red-500 @enderror">
                @error('title') <p class="text-xs text-red-500 dark:text-red-400 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-[#1E293B] dark:text-[#f1f5f9] mb-1" for="an-badge">Label</label>
                <input id="an-badge" type="text" name="badge" value="{{ old('badge', $announcement?->badge) }}"
                       placeholder="EVENT / PROMO / INFO" maxlength="30"
                       class="nb-input w-full @error('badge') border-red-500 @enderror">
                @error('badge') <p class="text-xs text-red-500 dark:text-red-400 mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <label class="block text-sm font-medium text-[#1E293B] dark:text-[#f1f5f9] mb-1" for="an-body">Isi Pengumuman *</label>
            <textarea id="an-body" name="body" rows="4" required
                      placeholder="Contoh: Event parfum diskon 20% sampai Minggu ini. Stok terbatas!"
                      class="nb-input w-full @error('body') border-red-500 @enderror">{{ old('body', $announcement?->body) }}</textarea>
            @error('body') <p class="text-xs text-red-500 dark:text-red-400 mt-1">{{ $message }}</p> @enderror
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-[#1E293B] dark:text-[#f1f5f9] mb-1" for="an-link">Link (opsional)</label>
                <input id="an-link" type="url" name="link_url" value="{{ old('link_url', $announcement?->link_url) }}"
                       placeholder="https://..."
                       class="nb-input w-full @error('link_url') border-red-500 @enderror">
                @error('link_url') <p class="text-xs text-red-500 dark:text-red-400 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-[#1E293B] dark:text-[#f1f5f9] mb-1" for="an-link-label">Teks Link</label>
                <input id="an-link-label" type="text" name="link_label" value="{{ old('link_label', $announcement?->link_label) }}"
                       placeholder="Lihat Event" maxlength="60"
                       class="nb-input w-full @error('link_label') border-red-500 @enderror">
                @error('link_label') <p class="text-xs text-red-500 dark:text-red-400 mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="block text-sm font-medium text-[#1E293B] dark:text-[#f1f5f9] mb-1" for="an-start">Mulai Tampil</label>
                <input id="an-start" type="datetime-local" name="starts_at" value="{{ $startsValue }}"
                       class="nb-input w-full @error('starts_at') border-red-500 @enderror">
                <p class="text-xs text-[#64748B] dark:text-[#cbd5e1] mt-1">Kosong = langsung tampil.</p>
                @error('starts_at') <p class="text-xs text-red-500 dark:text-red-400 mt-1">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-[#1E293B] dark:text-[#f1f5f9] mb-1" for="an-end">Berhenti Tampil</label>
                <input id="an-end" type="datetime-local" name="ends_at" value="{{ $endsValue }}"
                       class="nb-input w-full @error('ends_at') border-red-500 @enderror">
                <p class="text-xs text-[#64748B] dark:text-[#cbd5e1] mt-1">Kosong = tampil terus.</p>
                @error('ends_at') <p class="text-xs text-red-500 dark:text-red-400 mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <label class="flex items-center gap-2 cursor-pointer">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $announcement?->is_active ?? true))
                   class="w-4 h-4 text-[#141414] border-[#E2E8F0] dark:border-[#404854] rounded">
            <span class="text-sm text-[#1E293B] dark:text-[#f1f5f9]">Aktifkan pengumuman ini</span>
        </label>
    </div>

    <div class="flex items-center justify-end gap-3 pt-4 border-t border-[#E2E8F0] dark:border-[#404854]">
        <x-btn as="a" :href="route('admin.announcements.index')" variant="ghost">Batal</x-btn>
        <x-btn type="submit">{{ $submitLabel ?? 'Simpan' }}</x-btn>
    </div>
</x-card>
