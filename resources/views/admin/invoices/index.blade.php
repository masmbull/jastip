@extends('layouts.admin')
@section('title', 'Rekapan Pesanan | ' . setting('brand_name'))

@section('content')
@php
    $activeStatus = request('status', 'all');
    $activePay = request('pay_status', 'all');
    $payTones = ['belum' => 'neutral', 'dp' => 'warning', 'lunas' => 'success'];
    $payLabels = ['belum' => 'Belum Bayar', 'dp' => 'Deposit', 'lunas' => 'Lunas'];
@endphp
<div class="space-y-5" x-data="{ open: {{ $errors->any() ? 'true' : 'false' }}, sampleOpen: false, sampleLoaded: false, sampleError: false }"
     @close-manual-invoice.window="open = false"
     @keydown.escape.window="open = false; sampleOpen = false">
    <x-page-header title="Rekapan Pesanan" subtitle="Ledger harian: Deposit, pelunasan, dan sisa dihitung otomatis dari data asli.">
        <x-btn as="a" :href="route('admin.orders.index')" variant="ghost">Semua Pesanan</x-btn>
        <x-btn type="button" variant="outline" icon="printer"
               @click="sampleOpen = true; sampleLoaded = false; sampleError = false">Pratinjau Sampel</x-btn>
        <x-btn type="button" variant="outline" icon="plus"
               @click="$dispatch('set-invoice-mode', 'lunas'); open = true">Buat Invoice Lunas</x-btn>
        <x-btn type="button" icon="plus" @click="$dispatch('set-invoice-mode', 'deposit'); open = true">Buat Invoice Deposit</x-btn>
    </x-page-header>

    <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-7 gap-3 nb-rainbow">
        <div class="nb-card p-3.5">
            <p class="text-[11px] font-black uppercase tracking-wider text-[#334155]">Customer</p>
            <p class="text-xl font-black num mt-0.5">{{ number_format($summary['customers'], 0, ',', '.') }}</p>
        </div>
        <div class="nb-card p-3.5">
            <p class="text-[11px] font-black uppercase tracking-wider text-[#334155]">Pesanan</p>
            <p class="text-xl font-black num mt-0.5">{{ number_format($summary['orders'], 0, ',', '.') }}</p>
        </div>
        <div class="nb-card p-3.5">
            <p class="text-[11px] font-black uppercase tracking-wider text-[#334155]">Qty</p>
            <p class="text-xl font-black num mt-0.5">{{ number_format($summary['qty'], 0, ',', '.') }}</p>
        </div>
        <div class="nb-card p-3.5">
            <p class="text-[11px] font-black uppercase tracking-wider text-[#334155]">Grand Total</p>
            <p class="text-[15px] font-black num mt-1">{{ format_price($summary['grand']) }}</p>
        </div>
        <div class="nb-card p-3.5">
            <p class="text-[11px] font-black uppercase tracking-wider text-[#334155]">Total Deposit</p>
            <p class="text-[15px] font-black num mt-1">{{ format_price($summary['dp']) }}</p>
        </div>
        <div class="nb-card p-3.5">
            <p class="text-[11px] font-black uppercase tracking-wider text-[#334155]">Masuk</p>
            <p class="text-[15px] font-black text-[#166534] num mt-1">{{ format_price($summary['paid']) }}</p>
        </div>
        <div class="nb-card p-3.5">
            <p class="text-[11px] font-black uppercase tracking-wider text-[#334155]">Sisa</p>
            <p class="text-[15px] font-black text-[#141414] dark:text-[#FAF6EF] num mt-1">{{ format_price($summary['remaining']) }}</p>
        </div>
    </div>

    <x-card>
        <form method="GET" action="{{ route('admin.invoices.index') }}" class="grid grid-cols-2 lg:grid-cols-12 gap-2.5" role="search">
            <div class="relative col-span-2 lg:col-span-4">
                <x-icon name="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-[#334155] pointer-events-none" />
                <label class="sr-only" for="inv-search">Cari rekapan</label>
                <input id="inv-search" type="search" name="search" value="{{ request('search') }}"
                       placeholder="Cari no. pesanan, nama, atau WA"
                       class="nb-input w-full pl-9 pr-3 py-2 text-sm">
            </div>
            <div class="col-span-1 lg:col-span-2">
                <label class="sr-only" for="inv-status">Filter status pesanan</label>
                <select id="inv-status" name="status" class="nb-input w-full px-3 py-2 text-sm font-bold">
                    <option value="all">Semua status</option>
                    @foreach(\App\Models\Order::statuses() as $value => $label)
                        <option value="{{ $value }}" @selected($activeStatus === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-span-1 lg:col-span-2">
                <label class="sr-only" for="inv-pay">Filter status bayar</label>
                <select id="inv-pay" name="pay_status" class="nb-input w-full px-3 py-2 text-sm font-bold">
                    <option value="all">Semua bayar</option>
                    <option value="belum" @selected($activePay === 'belum')>Belum Bayar</option>
                    <option value="dp" @selected($activePay === 'dp')>Deposit</option>
                    <option value="lunas" @selected($activePay === 'lunas')>Lunas</option>
                </select>
            </div>
            <div class="col-span-1 lg:col-span-2">
                <label class="sr-only" for="inv-from">Dari tanggal</label>
                <input id="inv-from" type="date" name="date_from" value="{{ request('date_from') }}" class="nb-input w-full px-3 py-2 text-sm num">
            </div>
            <div class="col-span-1 lg:col-span-2">
                <label class="sr-only" for="inv-to">Sampai tanggal</label>
                <input id="inv-to" type="date" name="date_to" value="{{ request('date_to') }}" class="nb-input w-full px-3 py-2 text-sm num">
            </div>
            <div class="col-span-2 lg:col-span-12 flex flex-wrap gap-2">
                <button type="submit" class="nb-btn px-4 py-2 text-sm bg-[#FFC800] text-[#141414]">Terapkan</button>
                @if(request()->filled('search') || $activeStatus !== 'all' || $activePay !== 'all' || request()->filled('date_from') || request()->filled('date_to'))
                    <a href="{{ route('admin.invoices.index') }}" class="nb-btn px-4 py-2 text-sm bg-white dark:bg-[#1E1E1E]">Reset</a>
                @endif
                <a href="{{ route('admin.invoices.export', request()->query()) }}" class="nb-btn px-4 py-2 text-sm bg-white dark:bg-[#1E1E1E] ml-auto">
                    <x-icon name="download" class="w-4 h-4" /> Export CSV
                </a>
            </div>
        </form>
    </x-card>

    <div class="nb-table-shell">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[1020px]">
                <thead>
                    <tr class="nb-table-head text-left text-xs uppercase">
                        <th scope="col" class="px-4 py-3 font-black">No. Pesanan</th>
                        <th scope="col" class="px-4 py-3 font-black">Tanggal</th>
                        <th scope="col" class="px-4 py-3 font-black">Customer</th>
                        <th scope="col" class="px-4 py-3 font-black">Barang</th>
                        <th scope="col" class="px-4 py-3 text-right font-black">Deposit</th>
                        <th scope="col" class="px-4 py-3 text-right font-black">Grand Total</th>
                        <th scope="col" class="px-4 py-3 text-right font-black">Sisa</th>
                        <th scope="col" class="px-4 py-3 font-black">Bayar</th>
                        <th scope="col" class="px-4 py-3 font-black">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#141414]/15 dark:divide-[#FAF6EF]/15">
                    @forelse($invoices as $invoice)
                        @php
                            $waPhone = wa_phone($invoice->customer_whatsapp);
                            $paid = (int) $invoice->down_payment + (int) $invoice->payments_sum;
                            $left = max(0, (int) $invoice->total - $paid);
                            $ps = $invoice->paid_at ? 'lunas' : ($paid > 0 ? 'dp' : 'belum');
                            $captionLines = [
                                'Halo '.$invoice->customer_name.', berikut invoice '.$invoice->no.' dari '.setting('brand_name', 'NITIP DI END').'.',
                                '',
                                'Total: '.format_price($invoice->total),
                            ];
                            if ($paid > 0) {
                                $captionLines[] = 'Sudah dibayar: '.format_price($paid);
                            }
                            // Sisa hanya ditampilkan untuk invoice deposit
                            // (ada setoran, belum lunas). Untuk pembayaran
                            // penuh (belum ada setoran), Sisa = Total dan
                            // tidak perlu ditulis ulang; untuk Lunas, ganti
                            // dengan Status: LUNAS (bold: bintang adalah
                            // format tebal bawaan caption WhatsApp).
                            if ($left <= 0) {
                                $captionLines[] = 'Status: *LUNAS*';
                            } elseif ($paid > 0) {
                                $captionLines[] = 'Sisa: '.format_price($left);
                            }
                            $bankAccounts = bank_account_lines();
                            if ($left > 0 && $bankAccounts !== []) {
                                $captionLines[] = '';
                                $captionLines[] = 'TRANSFER HANYA KE:';
                                foreach ($bankAccounts as $bankAccount) {
                                    $captionLines[] = $bankAccount;
                                }
                                $captionLines[] = 'Selain itu di luar tanggung jawab kami.';
                            }
                            $captionLines[] = '';
                            $captionLines[] = 'Terima kasih.';
                            $shareCaption = implode("\n", $captionLines);
                        @endphp
                        <tr class="bg-white dark:bg-[#1E1E1E] hover:bg-[#FFFDF0] dark:hover:bg-[#262626] transition-colors">
                            <td class="px-4 py-3">
                                <span class="font-mono text-sm font-black text-[#141414] dark:text-[#FAF6EF] dark:text-[#22D3EE]">#{{ $invoice->no }}</span>
                            </td>
                            <td class="px-4 py-3 text-xs font-bold text-[#334155] num whitespace-nowrap">{{ $invoice->created_at->format('d M Y') }}<br>{{ $invoice->created_at->format('H:i') }}</td>
                            <td class="px-4 py-3 text-sm">
                                <p class="font-extrabold">{{ $invoice->customer_name }}</p>
                                <p class="text-xs font-medium text-[#334155] num">{{ $invoice->customer_whatsapp }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs font-medium max-w-[220px]">
                                @foreach($invoice->items->take(2) as $it)
                                    <span class="block truncate">{{ trim(($it->product_brand ?? '').' '.$it->product_name) }} <span class="num">x{{ $it->quantity }}</span></span>
                                @endforeach
                                @if($invoice->items->count() > 2)
                                    <span class="font-bold text-[#334155]">+{{ $invoice->items->count() - 2 }} lagi</span>
                                @endif
                                <span class="block font-bold text-[#334155] num mt-0.5">{{ $invoice->items_qty }} pcs</span>
                            </td>
                            <td class="px-4 py-3 text-sm text-right font-bold num">{{ $invoice->down_payment > 0 ? format_price($invoice->down_payment) : '-' }}</td>
                            <td class="px-4 py-3 text-sm text-right font-black num">{{ format_price($invoice->total) }}</td>
                            <td class="px-4 py-3 text-sm text-right font-black num {{ $left > 0 ? 'text-[#92400E]' : 'text-[#166534]' }}">{{ format_price($left) }}</td>
                            <td class="px-4 py-3">
                                <x-badge :tone="$payTones[$ps]">{{ $payLabels[$ps] }}</x-badge>
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-1">
                                    @if(str_starts_with($waPhone, '62') && strlen($waPhone) >= 10)
                                        <button type="button"
                                            data-invoice-share
                                            data-share-url="{{ route('invoice.image', $invoice->public_token) }}"
                                            data-share-filename="invoice-{{ $invoice->no }}.png"
                                            data-share-text="{{ $shareCaption }}"
                                            data-share-wa-url="{{ whatsapp_url($invoice->customer_whatsapp, $shareCaption) }}"
                                            class="inline-flex items-center justify-center w-11 h-11 border-2 border-transparent hover:border-[#141414] dark:hover:border-[#FAF6EF] rounded-[8px] text-[#15803D] disabled:opacity-60"
                                            title="Bagikan gambar invoice dan caption. Pilih WhatsApp dan kontak di menu berbagi."
                                            aria-label="Bagikan invoice {{ $invoice->no }} sebagai gambar dengan caption. Pilih WhatsApp dan kontak pelanggan.">
                                            <svg data-share-icon class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                                <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z"/>
                                            </svg>
                                            <svg data-share-spinner class="hidden w-5 h-5 motion-safe:animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"></circle>
                                                <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path>
                                            </svg>
                                        </button>
                                        {{-- Kirim PDF asli sebagai file (tanpa kompres WhatsApp) --}}
                                        <button type="button"
                                                @click="jdShareInvoicePdf($el, { url: @js(route('invoice.public', $invoice->public_token)), filename: @js('invoice-'.$invoice->no.'.pdf'), text: @js($shareCaption), waUrl: @js(whatsapp_url($invoice->customer_whatsapp, $shareCaption)) })"
                                                class="inline-flex items-center justify-center w-11 h-11 border-2 border-transparent hover:border-[#141414] dark:hover:border-[#FAF6EF] rounded-[8px] text-[#B45309] disabled:opacity-60"
                                                title="Kirim PDF invoice sebagai file. Pilih WhatsApp dan kontak di menu berbagi."
                                                aria-label="Kirim invoice {{ $invoice->no }} sebagai PDF">
                                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/><path d="M8 13h8M8 17h6"/>
                                            </svg>
                                        </button>
                                    @endif
                                    <a href="{{ route('admin.orders.edit', $invoice->id) }}"
                                       class="inline-flex items-center justify-center w-11 h-11 border-2 border-transparent hover:border-[#141414] dark:hover:border-[#FAF6EF] rounded-[8px] text-[#B45309]"
                                       title="Edit invoice" aria-label="Edit invoice {{ $invoice->no }}">
                                        <x-icon name="pencil" class="w-4 h-4" />
                                    </a>
                                    <button type="button"
                                            data-inv-url="{{ route('admin.orders.invoice', $invoice) }}?embed=1"
                                            data-inv-title="Invoice #{{ $invoice->no }}"
                                            @click="$dispatch('jd-invoice', {url:$el.dataset.invUrl, title:$el.dataset.invTitle})"
                                            class="inline-flex items-center justify-center w-11 h-11 border-2 border-transparent hover:border-[#141414] dark:hover:border-[#FAF6EF] rounded-[8px] text-[#141414] dark:text-[#FAF6EF]"
                                            title="Cetak" aria-label="Cetak invoice {{ $invoice->no }}">
                                        <x-icon name="clipboard" class="w-4 h-4" />
                                    </button>
                                    <a href="{{ route('admin.orders.show', $invoice->id) }}#pelunasan"
                                       class="inline-flex items-center min-h-[44px] px-1 text-sm font-bold underline underline-offset-2">
                                        Bayar
                                    </a>
                                    <form method="POST" action="{{ route('admin.orders.destroy', $invoice) }}" class="inline"
                                          data-confirm="Hapus invoice {{ $invoice->no }} ({{ $invoice->customer_name }})? Item dan pelunasan ikut terhapus. Tindakan ini tidak bisa dibatalkan.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="inline-flex items-center justify-center w-11 h-11 border-2 border-transparent hover:border-[#141414] dark:hover:border-[#FAF6EF] rounded-[8px] text-[#991B1B]"
                                                title="Hapus invoice" aria-label="Hapus invoice {{ $invoice->no }}">
                                            <x-icon name="trash" class="w-4 h-4" />
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="bg-white dark:bg-[#1E1E1E]">
                                <x-empty-state icon="clipboard" :title="request()->filled('search') || $activeStatus !== 'all' || $activePay !== 'all' ? 'Tidak ada pesanan yang cocok.' : 'Belum ada pesanan.'">
                                    @if(request()->filled('search') || $activeStatus !== 'all' || $activePay !== 'all')
                                        Coba ubah kata kunci atau filter.
                                        <div class="mt-4">
                                            <x-btn as="a" :href="route('admin.invoices.index')" variant="ghost">Reset filter</x-btn>
                                        </div>
                                    @else
                                        Buat invoice manual untuk mencatat pesanan harian.
                                        <div class="mt-4">
                                            <x-btn type="button" icon="plus" @click="open = true">Buat Invoice</x-btn>
                                        </div>
                                    @endif
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if(method_exists($invoices, 'hasPages') && $invoices->hasPages())
        <div>{{ $invoices->links() }}</div>
    @endif

    @include('admin.invoices._modal')
    @include('admin.invoices._sample-modal')
</div>
@endsection

@include('admin.orders._manual-form-script')
