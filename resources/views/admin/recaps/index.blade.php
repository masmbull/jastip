@extends('layouts.admin')
@section('title', 'Rekapan | ' . setting('brand_name'))

@section('content')
<div class="space-y-6">
    <x-page-header title="Rekapan" subtitle="Rekap otomatis per hari, minggu, atau bulan + lembar rekap manual dengan grand total otomatis.">
        <div class="flex flex-wrap items-center gap-2">
            <x-btn as="a" :href="route('admin.recaps.create')" icon="plus">Buat Rekapan</x-btn>
            <x-btn as="a" :href="route('admin.recaps.create', ['from' => 'all'])" icon="receipt-percent">Rekap Otomatis dari Semua Invoice</x-btn>
        </div>
    </x-page-header>

    {{-- ═══ REKAP PER PERIODE (hari / minggu / bulan) ═══ --}}
    <x-card>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h2 class="font-black text-[15px] text-[#141414] dark:text-[#FAF6EF]">Rekapan per Periode</h2>
                <p class="text-xs font-medium text-[#475569] dark:text-[#D6D3D1] mt-1">
                    Semua invoice pada rentang tanggal dikelompokkan otomatis. Fee = fee jastip yang tercatat di invoice.
                </p>
            </div>
            <div class="flex flex-wrap gap-2" role="group" aria-label="Periode rekapan">
                @foreach(['hari' => 'Harian', 'minggu' => 'Mingguan', 'bulan' => 'Bulanan'] as $key => $label)
                    @php($active = $periode === $key)
                    <a href="{{ route('admin.recaps.index', ['periode' => $key, 'from' => $from, 'to' => $to]) }}"
                       @if($active) aria-current="true" @endif
                       class="nb-btn px-4 py-2 text-sm {{ $active ? 'bg-[#FFC800] text-[#141414]' : 'bg-white dark:bg-[#1E1E1E] text-[#334155] dark:text-[#D6D3D1]' }}">{{ $label }}</a>
                @endforeach
            </div>
        </div>

        <form method="GET" action="{{ route('admin.recaps.index') }}" class="mt-4 grid grid-cols-2 lg:grid-cols-5 gap-2.5" role="search">
            <input type="hidden" name="periode" value="{{ $periode }}">
            <div class="col-span-1">
                <label class="sr-only" for="recap-from">Dari tanggal</label>
                <input id="recap-from" type="date" name="from" value="{{ $from }}" class="nb-input w-full px-3 py-2 text-sm num">
            </div>
            <div class="col-span-1">
                <label class="sr-only" for="recap-to">Sampai tanggal</label>
                <input id="recap-to" type="date" name="to" value="{{ $to }}" class="nb-input w-full px-3 py-2 text-sm num">
            </div>
            <div class="col-span-2 lg:col-span-3 flex flex-wrap gap-2">
                <button type="submit" class="nb-btn px-4 py-2 text-sm bg-[#FFC800] text-[#141414]">Terapkan</button>
                <a href="{{ route('admin.recaps.index', ['periode' => $periode]) }}" class="nb-btn px-4 py-2 text-sm bg-white dark:bg-[#1E1E1E]">Reset</a>
                <span class="ml-auto self-center text-xs font-bold text-[#475569] dark:text-[#D6D3D1] num">
                    {{ \Illuminate\Support\Carbon::parse($from)->format('d M Y') }} — {{ \Illuminate\Support\Carbon::parse($to)->format('d M Y') }}
                </span>
            </div>
        </form>

        {{-- Totalan: termasuk fee yang sudah didapat (fee lunas). --}}
        <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3 nb-rainbow mt-4">
            <div class="nb-card p-3.5">
                <p class="text-[11px] font-black uppercase tracking-wider text-[#334155]">Invoice</p>
                <p class="text-xl font-black num mt-0.5">{{ number_format($periodTotals['orders'], 0, ',', '.') }}</p>
            </div>
            <div class="nb-card p-3.5">
                <p class="text-[11px] font-black uppercase tracking-wider text-[#334155]">Qty</p>
                <p class="text-xl font-black num mt-0.5">{{ number_format($periodTotals['qty'], 0, ',', '.') }}</p>
            </div>
            <div class="nb-card p-3.5">
                <p class="text-[11px] font-black uppercase tracking-wider text-[#334155]">Omzet</p>
                <p class="text-[15px] font-black num mt-1">{{ format_price($periodTotals['total']) }}</p>
            </div>
            <div class="nb-card p-3.5">
                <p class="text-[11px] font-black uppercase tracking-wider text-[#334155]">Total Fee</p>
                <p class="text-[15px] font-black text-[#92400E] num mt-1">{{ format_price($periodTotals['fee']) }}</p>
            </div>
            <div class="nb-card p-3.5">
                <p class="text-[11px] font-black uppercase tracking-wider text-[#334155]">Fee Lunas</p>
                <p class="text-[15px] font-black text-[#166534] num mt-1">{{ format_price($periodTotals['fee_lunas']) }}</p>
            </div>
            <div class="nb-card p-3.5">
                <p class="text-[11px] font-black uppercase tracking-wider text-[#334155]">Masuk</p>
                <p class="text-[15px] font-black text-[#166534] num mt-1">{{ format_price($periodTotals['paid']) }}</p>
            </div>
            <div class="nb-card p-3.5">
                <p class="text-[11px] font-black uppercase tracking-wider text-[#334155]">Sisa</p>
                <p class="text-[15px] font-black text-[#141414] dark:text-[#FAF6EF] num mt-1">{{ format_price($periodTotals['remaining']) }}</p>
            </div>
        </div>

        <div class="nb-table-shell mt-4">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[860px]">
                    <thead>
                        <tr class="nb-table-head text-left text-xs uppercase">
                            <th scope="col" class="px-4 py-3 font-black">Periode</th>
                            <th scope="col" class="px-4 py-3 text-right font-black">Invoice</th>
                            <th scope="col" class="px-4 py-3 text-right font-black">Qty</th>
                            <th scope="col" class="px-4 py-3 text-right font-black">Omzet</th>
                            <th scope="col" class="px-4 py-3 text-right font-black">Fee</th>
                            <th scope="col" class="px-4 py-3 text-right font-black">Masuk</th>
                            <th scope="col" class="px-4 py-3 text-right font-black">Sisa</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#141414]/15 dark:divide-[#FAF6EF]/15">
                        @forelse($periodRows as $row)
                            <tr class="bg-white dark:bg-[#1E1E1E] hover:bg-[#FFFDF0] dark:hover:bg-[#262626] transition-colors">
                                <td class="px-4 py-3 text-sm font-extrabold text-[#141414] dark:text-[#FAF6EF]">{{ $row['label'] }}</td>
                                <td class="px-4 py-3 text-sm text-right font-bold num">{{ $row['orders'] }}</td>
                                <td class="px-4 py-3 text-sm text-right font-bold num">{{ $row['qty'] }}</td>
                                <td class="px-4 py-3 text-sm text-right font-black num">{{ format_price($row['total']) }}</td>
                                <td class="px-4 py-3 text-sm text-right font-black num {{ $row['fee'] > 0 ? 'text-[#92400E]' : 'text-[#475569]' }}">{{ format_price($row['fee']) }}</td>
                                <td class="px-4 py-3 text-sm text-right font-bold text-[#166534] num">{{ format_price($row['paid']) }}</td>
                                <td class="px-4 py-3 text-sm text-right font-bold num {{ $row['remaining'] > 0 ? 'text-[#92400E]' : 'text-[#166534]' }}">{{ format_price($row['remaining']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="bg-white dark:bg-[#1E1E1E]">
                                    <x-empty-state icon="table" title="Belum ada invoice pada rentang ini.">
                                        Ubah tanggal atau pilih periode lain.
                                        <div class="mt-4">
                                            <x-btn as="a" :href="route('admin.recaps.index')" variant="ghost">Reset filter</x-btn>
                                        </div>
                                    </x-empty-state>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($periodRows !== [])
                    <tfoot>
                        <tr class="nb-money-strip text-[#141414]">
                            <td class="px-4 py-3 text-xs font-black uppercase tracking-wider">Total</td>
                            <td class="px-4 py-3 text-sm text-right font-black num">{{ $periodTotals['orders'] }}</td>
                            <td class="px-4 py-3 text-sm text-right font-black num">{{ $periodTotals['qty'] }}</td>
                            <td class="px-4 py-3 text-sm text-right font-black num">{{ format_price($periodTotals['total']) }}</td>
                            <td class="px-4 py-3 text-sm text-right font-black num">{{ format_price($periodTotals['fee']) }}</td>
                            <td class="px-4 py-3 text-sm text-right font-black num">{{ format_price($periodTotals['paid']) }}</td>
                            <td class="px-4 py-3 text-sm text-right font-black num">{{ format_price($periodTotals['remaining']) }}</td>
                        </tr>
                    </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </x-card>

    <h2 class="font-black text-[15px] text-[#141414] dark:text-[#FAF6EF]">Lembar Rekapan</h2>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
        @forelse($recaps as $recap)
            @php($totals = $recap->totals())
            <a href="{{ route('admin.recaps.show', $recap) }}"
               class="nb-card group p-5 flex flex-col gap-3 hover:-translate-x-0.5 hover:-translate-y-0.5 transition-transform">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="font-black text-[16px] leading-snug text-[#141414] dark:text-[#FAF6EF] truncate">{{ $recap->name }}</h2>
                        <p class="text-xs font-bold text-[#475569] dark:text-[#D6D3D1] mt-1.5 num">
                            {{ count($recap->rows ?? []) }} baris, {{ count($recap->columns ?? []) }} kolom
                        </p>
                    </div>
                    <span class="shrink-0 w-9 h-9 border-2 border-[#141414] dark:border-[#FAF6EF] rounded-[8px] flex items-center justify-center bg-white dark:bg-[#262626] text-[#141414] dark:text-[#FAF6EF] group-hover:bg-[#FFC800] group-hover:text-[#141414] transition-colors" aria-hidden="true">
                        <x-icon name="chevron-right" class="w-5 h-5" />
                    </span>
                </div>
                @if(! empty($totals['perColumn']))
                    <div class="mt-1 -mx-5 -mb-5 px-5 py-3 nb-money-strip border-x-0! border-b-0! rounded-b-[10px] flex items-baseline justify-between gap-2">
                        <span class="text-[11px] font-black uppercase tracking-[0.1em]">Grand total</span>
                        <span class="font-black num text-[15px]">{{ format_price((int) $totals['grand']) }}</span>
                    </div>
                @else
                    <p class="text-xs font-bold text-[#475569] dark:text-[#D6D3D1]">Belum ada kolom angka bertanda Total.</p>
                @endif
                <p class="text-[11px] font-medium text-[#475569] dark:text-[#D6D3D1]">Diperbarui {{ $recap->updated_at->diffForHumans() }}</p>
            </a>
        @empty
            <div class="sm:col-span-2 lg:col-span-3">
                <x-card>
                    <x-empty-state icon="table" title="Belum ada rekapan.">
                        Buat lembar pertama untuk mulai merekap pesanan manual.
                        <div class="mt-4">
                            <x-btn as="a" :href="route('admin.recaps.create')" icon="plus">Buat Rekapan</x-btn>
                        </div>
                    </x-empty-state>
                </x-card>
            </div>
        @endforelse
    </div>
</div>
@endsection
