@extends('layouts.admin')
@section('title', 'Packing - Admin')

@section('content')
<div class="space-y-6">

    <x-page-header title="Packing" subtitle="Pesanan yang sudah LUNAS: unggah foto packing, lalu kirim fotonya beserta caption ke WhatsApp pelanggan" class="animate-fade-up">
        <div class="text-right">
            <p class="text-2xl font-bold text-[#141414] dark:text-[#FFC800] num">{{ $counts['belum'] }}</p>
            <p class="text-xs text-[#64748B] dark:text-[#cbd5e1]">Belum dikirim</p>
        </div>
    </x-page-header>

    <div class="flex gap-1 sm:gap-2 overflow-x-auto border-b border-[#E2E8F0] dark:border-[#404854] animate-fade-up" style="animation-delay: 80ms">
        @foreach (['belum' => 'Belum dikirim', 'sudah' => 'Sudah dikirim', 'semua' => 'Semua'] as $key => $label)
            <a href="{{ route('admin.packing.index', ['sent' => $key]) }}"
               class="px-3 sm:px-4 py-2 text-sm font-medium whitespace-nowrap border-b-2 transition-colors {{ $filter === $key ? 'border-[#141414] dark:border-[#FFC800] text-[#141414] dark:text-[#FFC800]' : 'border-transparent text-[#64748B] dark:text-[#cbd5e1] hover:text-[#1E293B] dark:hover:text-[#f1f5f9]' }}"
               @if($filter === $key) aria-current="page" @endif>
                {{ $label }} ({{ $counts[$key] }})
            </a>
        @endforeach
    </div>

    <x-card padded="false" class="animate-fade-up" style="animation-delay: 140ms">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[760px]">
                <thead class="bg-[#F1F5F9] dark:bg-[#2e323b] border-b border-[#E2E8F0] dark:border-[#404854]">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-medium text-[#64748B] dark:text-[#cbd5e1] uppercase tracking-wider">No. Pesanan</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-[#64748B] dark:text-[#cbd5e1] uppercase tracking-wider">Pelanggan</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-[#64748B] dark:text-[#cbd5e1] uppercase tracking-wider">Foto</th>
                        <th class="px-4 py-3 text-left text-xs font-medium text-[#64748B] dark:text-[#cbd5e1] uppercase tracking-wider">Status Kirim</th>
                        <th class="px-4 py-3 text-right text-xs font-medium text-[#64748B] dark:text-[#cbd5e1] uppercase tracking-wider">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0] dark:divide-[#404854] stagger">
                    @forelse($orders as $order)
                        <tr class="hover:bg-[#f8fafc] dark:hover:bg-[#2e323b] transition-colors">
                            <td class="px-4 py-3 text-sm">
                                <a href="{{ route('admin.packing.show', $order) }}"
                                   class="font-mono font-bold text-[#141414] dark:text-[#FFC800] hover:underline">{{ $order->order_number }}</a>
                                <span class="block text-xs text-[#64748B] dark:text-[#cbd5e1] num mt-0.5">{{ format_price($order->total) }}</span>
                            </td>
                            <td class="px-4 py-3 text-sm">
                                <div class="text-[#1E293B] dark:text-[#f1f5f9] font-medium">{{ $order->customer_name }}</div>
                                <div class="text-[#64748B] dark:text-[#cbd5e1] text-xs num">{{ $order->customer_whatsapp }}</div>
                            </td>
                            <td class="px-4 py-3 text-sm">
                                @if($order->packingPhotos->isEmpty())
                                    <span class="text-xs font-bold text-[#92400E]">Belum ada foto</span>
                                @else
                                    <div class="flex items-center gap-1.5">
                                        @foreach($order->packingPhotos->take(3) as $photo)
                                            <img src="{{ $photo->url }}" alt="" class="w-9 h-9 object-cover rounded-[6px] border-2 border-[#141414] dark:border-[#FAF6EF]" loading="lazy">
                                        @endforeach
                                        <span class="text-xs text-[#64748B] dark:text-[#cbd5e1] num">{{ $order->photos_count }} foto</span>
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if($order->packing_sent_at)
                                    <x-badge tone="success"><x-icon name="check" class="w-3.5 h-3.5" /> Terkirim</x-badge>
                                    <span class="block text-[11px] text-[#64748B] dark:text-[#cbd5e1] num mt-1">{{ $order->packing_sent_at->format('d M Y H:i') }}</span>
                                @else
                                    <x-badge tone="warning"><x-icon name="clock" class="w-3.5 h-3.5" /> Belum dikirim</x-badge>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('admin.packing.show', $order) }}"
                                   class="inline-flex items-center gap-1.5 text-sm font-medium text-[#141414] dark:text-[#FFC800] hover:underline rounded focus:outline-none focus:ring-2 focus:ring-[#FFC800]">
                                    <x-icon name="photo" class="w-4 h-4" /> Kelola foto
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                <x-empty-state icon="cube" title="Tidak ada pesanan packing">
                                    @if($filter === 'belum')
                                        Semua pesanan sudah dikirim ke pelanggan. Kerja bagus! 🎉
                                    @else
                                        Pesanan otomatis masuk ke sini begitu pembayarannya LUNAS.
                                    @endif
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>

    @if($orders->hasPages())
        <div>{{ $orders->links() }}</div>
    @endif

</div>
@endsection
