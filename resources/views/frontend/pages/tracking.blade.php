@extends('layouts.app')

@section('title', 'Lacak Resi')

@section('content')
<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-14">
    <header class="mb-8">
        <span class="nb-badge bg-[#FFC800] text-[#141414]">LACAK RESI</span>
        <h1 class="font-display text-3xl sm:text-4xl md:text-5xl font-extrabold tracking-tight mt-3 text-[#141414] dark:text-[#FAF6EF]">
            Lacak paketmu di sini
        </h1>
        <p class="mt-3 max-w-2xl text-base sm:text-lg font-medium text-[#475569] dark:text-[#D6D3D1]">
            Masukkan nomor resi atau nomor pesanan. Untuk pesanan dari website ini, statusnya langsung diambil dari data kami.
        </p>
    </header>

    <form method="GET" action="{{ route('tracking.index') }}" class="nb-card p-5 sm:p-7">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
            <div>
                <label for="tr-courier" class="block text-sm font-bold text-[#141414] dark:text-[#FAF6EF] mb-1">Ekspedisi (opsional)</label>
                <select id="tr-courier" name="courier" class="nb-input w-full px-3 py-2.5 text-sm">
                    <option value="">Deteksi otomatis</option>
                    @foreach($couriers as $c)
                        <option value="{{ $c['code'] }}" @selected($courierCode === $c['code'])>{{ $c['name'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label for="tr-resi" class="block text-sm font-bold text-[#141414] dark:text-[#FAF6EF] mb-1">Nomor Resi / Nomor Pesanan</label>
                <div class="flex flex-col sm:flex-row gap-2">
                    <input id="tr-resi" type="text" name="resi" value="{{ $resi }}" required minlength="6"
                           placeholder="Contoh: JNE1234567890 atau ND2026..."
                           class="nb-input flex-1 px-3 py-2.5 text-sm">
                    <button type="submit" class="nb-btn px-5 py-2.5 min-h-[44px] bg-[#FFC800] text-[#141414] text-sm shrink-0">
                        Lacak
                    </button>
                </div>
            </div>
        </div>
    </form>

    @if($resi !== '')
        @if($order)
            @php($tone = match ($order->status) {
                'completed' => 'success',
                'cancelled' => 'danger',
                'awaiting_payment', 'pending' => 'warning',
                'shipped' => 'info',
                default => 'brand',
            })
            <section class="nb-card mt-6 p-5 sm:p-7">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs font-black uppercase tracking-wider text-[#64748B] dark:text-[#cbd5e1]">Pesanan ditemukan</p>
                        <h2 class="font-display text-2xl font-extrabold mt-1 num">{{ $order->order_number }}</h2>
                    </div>
                    <x-badge :tone="$tone">{{ $order->status_label }}</x-badge>
                </div>

                <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 mt-5 text-sm">
                    @if($order->resi)
                        <div class="rounded-[10px] border-2 border-[#141414]/15 dark:border-[#FAF6EF]/15 px-3 py-2.5">
                            <dt class="text-xs font-bold uppercase tracking-wide text-[#64748B] dark:text-[#cbd5e1]">Nomor Resi</dt>
                            <dd class="font-mono font-bold mt-0.5 num">{{ $order->resi }}</dd>
                        </div>
                    @endif
                    @if($order->shipping_method || $order->courier)
                        <div class="rounded-[10px] border-2 border-[#141414]/15 dark:border-[#FAF6EF]/15 px-3 py-2.5">
                            <dt class="text-xs font-bold uppercase tracking-wide text-[#64748B] dark:text-[#cbd5e1]">Ekspedisi</dt>
                            <dd class="font-bold mt-0.5">{{ $order->shipping_method ?: $order->courier }}</dd>
                        </div>
                    @endif
                    <div class="rounded-[10px] border-2 border-[#141414]/15 dark:border-[#FAF6EF]/15 px-3 py-2.5">
                        <dt class="text-xs font-bold uppercase tracking-wide text-[#64748B] dark:text-[#cbd5e1]">Terakhir diperbarui</dt>
                        <dd class="font-bold mt-0.5 num">{{ $order->updated_at->format('d M Y H:i') }} WIB</dd>
                    </div>
                </dl>

                <div class="flex flex-wrap gap-2 mt-5">
                    <a href="{{ route('order.show', $order->order_number) }}" class="nb-btn px-4 py-2.5 bg-[#FFC800] text-[#141414] text-sm">
                        Buka Status Pesanan
                    </a>
                    @if($courier && !empty($courier['tracking_page']))
                        <a href="{{ $courier['tracking_page'] }}" target="_blank" rel="noopener noreferrer"
                           class="nb-btn px-4 py-2.5 bg-white dark:bg-[#262626] text-[#141414] dark:text-[#FAF6EF] text-sm">
                            Halaman Resmi {{ $courier['name'] }}
                        </a>
                    @endif
                </div>
            </section>
        @else
            <section class="nb-card mt-6 p-5 sm:p-7">
                <h2 class="font-display text-2xl font-extrabold text-[#141414] dark:text-[#FAF6EF]">Resi belum terdaftar</h2>
                <p class="mt-2 text-sm font-medium text-[#475569] dark:text-[#D6D3D1]">
                    Belum ada pesanan dengan resi/nomor <strong class="num">{{ $resi }}</strong> di sistem kami.
                    Cek lagi nomornya, atau tanya admin lewat WhatsApp.
                </p>

                <div class="flex flex-wrap gap-2 mt-5">
                    @if($courier && !empty($courier['tracking_page']))
                        <a href="{{ $courier['tracking_page'] }}" target="_blank" rel="noopener noreferrer"
                           class="nb-btn px-4 py-2.5 bg-[#FFC800] text-[#141414] text-sm">
                            Buka Halaman Resmi {{ $courier['name'] }}
                        </a>
                    @endif
                    <a href="{{ whatsapp_url((string) setting('whatsapp', ''), 'Halo, saya mau tanya resi '.$resi) }}"
                       target="_blank" rel="noopener noreferrer"
                       class="nb-btn px-4 py-2.5 bg-white dark:bg-[#262626] text-[#141414] dark:text-[#FAF6EF] text-sm">
                        Tanya Admin via WhatsApp
                    </a>
                </div>
            </section>
        @endif
    @endif
</div>
@endsection
