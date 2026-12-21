@extends('layouts.admin')

@section('title', 'Pengumuman | ' . setting('brand_name'))

@section('content')
<div class="space-y-6">
    <x-page-header title="Pengumuman & Event" subtitle="Tampil di homepage storefront" class="animate-fade-up">
        <x-btn as="a" :href="route('admin.announcements.create')" icon="plus">Tambah Pengumuman</x-btn>
    </x-page-header>

    <x-card padded="false" class="animate-fade-up" style="animation-delay: 120ms">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[640px]">
                <thead>
                    <tr class="nb-table-head text-left text-xs uppercase">
                        <th class="px-4 py-3">Pengumuman</th>
                        <th class="px-4 py-3">Jadwal</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0] dark:divide-[#404854]">
                    @forelse($announcements as $announcement)
                        <tr class="hover:bg-[#f8fafc] dark:hover:bg-[#2e323b] transition-colors">
                            <td class="px-4 py-3 max-w-[420px]">
                                <div class="flex items-start gap-3">
                                    @if($announcement->badge)
                                        <x-badge tone="brand" class="shrink-0">{{ $announcement->badge }}</x-badge>
                                    @endif
                                    <div class="min-w-0">
                                        <p class="font-bold text-[#1E293B] dark:text-[#f1f5f9]">{{ $announcement->title }}</p>
                                        <p class="text-xs text-[#64748B] dark:text-[#cbd5e1] line-clamp-2">{{ \Illuminate\Support\Str::limit($announcement->body, 120) }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs text-[#475569] dark:text-[#cbd5e1] whitespace-nowrap">
                                {{ $announcement->starts_at?->format('d M Y H:i') ?? 'Sekarang' }}
                                <span class="text-[#94A3B8]">→</span>
                                {{ $announcement->ends_at?->format('d M Y H:i') ?? 'Tanpa batas' }}
                            </td>
                            <td class="px-4 py-3">
                                @php($status = $announcement->statusLabel())
                                <x-badge :tone="$status === 'Tampil' ? 'success' : ($status === 'Terjadwal' ? 'info' : 'neutral')">{{ $status }}</x-badge>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-1">
                                    <a href="{{ route('admin.announcements.edit', $announcement) }}"
                                       class="text-[#64748B] dark:text-[#cbd5e1] hover:text-[#141414] dark:hover:text-[#FFC800] p-1.5 rounded-lg hover:bg-[#F1F5F9] dark:hover:bg-[#2e323b] transition-colors" title="Ubah" aria-label="Ubah">
                                        <x-icon name="pencil" class="w-4 h-4" />
                                    </a>
                                    <form method="POST" action="{{ route('admin.announcements.destroy', $announcement) }}"
                                          data-confirm="Hapus pengumuman ini?" class="inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="text-[#64748B] dark:text-[#cbd5e1] hover:text-red-600 dark:hover:text-red-400 p-1.5 rounded-lg hover:bg-red-50 dark:hover:bg-red-500/10 transition-colors" title="Hapus" aria-label="Hapus">
                                            <x-icon name="trash" class="w-4 h-4" />
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                <x-empty-state icon="bell" title="Belum ada pengumuman.">
                                    <a href="{{ route('admin.announcements.create') }}" class="text-[#141414] dark:text-[#FFC800] font-medium hover:underline">Buat pengumuman pertama</a>
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($announcements->hasPages())
            <div class="p-4 border-t border-[#E2E8F0] dark:border-[#404854]">{{ $announcements->links() }}</div>
        @endif
    </x-card>
</div>
@endsection
