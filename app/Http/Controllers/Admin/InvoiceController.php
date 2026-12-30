<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\User;
use App\Services\InvoicePdfRenderer;
use App\Services\InvoiceRenderCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

class InvoiceController extends Controller
{
    /**
     * Rekapan pesanan (invoice manual dari admin): tabel ledger harian
     * dengan deposit, pelunasan, sisa otomatis, ringkasan, filter, dan export.
     * Order checkout biasa tidak muncul di sini.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Order::class);

        $query = Order::withCount('items')
            ->withSum('items as items_qty', 'quantity')
            ->withSum('payments as payments_sum', 'amount')
            ->where('payment_method', 'manual');

        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('pay_status') && $request->input('pay_status') !== 'all') {
            match ($request->input('pay_status')) {
                'lunas' => $query->whereNotNull('paid_at'),
                'dp' => $query->whereNull('paid_at')->where(fn ($q) => $q->where('down_payment', '>', 0)->orWhereHas('payments')),
                'belum' => $query->whereNull('paid_at')->where('down_payment', 0)->whereDoesntHave('payments'),
                default => null,
            };
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->input('date_to'));
        }

        if ($request->filled('search')) {
            $term = $request->input('search');
            $query->where(function ($q) use ($term) {
                $q->where('order_number', 'like', "%{$term}%")
                    ->orWhere('customer_name', 'like', "%{$term}%")
                    ->orWhere('customer_whatsapp', 'like', "%{$term}%");
            });
        }

        $summary = $this->ledgerSummary(clone $query);

        $invoices = $query->with('items')->orderBy('created_at', 'desc')
            ->paginate(15)
            ->withQueryString();

        $customers = User::query()
            ->where('role', 'customer')
            ->with([
                'profile:id,user_id,phone',
                'addresses' => fn ($query) => $query
                    ->where('is_default', true)
                    ->select('id', 'user_id', 'phone', 'street_address', 'city', 'province', 'postal_code'),
            ])
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(function (User $customer) {
                $address = $customer->addresses->first();
                $addressText = collect([
                    $address?->street_address,
                    $address?->city,
                    $address?->province,
                    $address?->postal_code,
                ])->filter()->implode(', ');

                return [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'email' => $customer->email,
                    'phone' => $customer->profile?->phone ?: $address?->phone,
                    'address' => $addressText,
                    'city' => $address?->city,
                ];
            });

        return view('admin.invoices.index', compact('invoices', 'summary', 'customers'));
    }

    /**
     * Ringkasan ledger dari query yang sudah difilter (tanpa pagination).
     */
    private function ledgerSummary($query): array
    {
        $ids = (clone $query)->pluck('orders.id');

        // select() me-reset kolom bawaan (orders.* + subselect withCount),
        // sehingga query agregat valid di MySQL strict mode (only_full_group_by).
        $base = (clone $query)->select([
            DB::raw('COUNT(*) as orders'),
            DB::raw('COALESCE(SUM(total), 0) as grand'),
            DB::raw('COALESCE(SUM(down_payment), 0) as dp'),
            DB::raw('COUNT(DISTINCT customer_whatsapp) as customers'),
        ])->first();

        $qty = OrderItem::whereIn('order_id', $ids)->sum('quantity');
        $paid = OrderPayment::whereIn('order_id', $ids)->sum('amount');

        $grand = (int) ($base->grand ?? 0);
        $dp = (int) ($base->dp ?? 0);

        return [
            'customers' => (int) ($base->customers ?? 0),
            'orders' => (int) ($base->orders ?? 0),
            'qty' => (int) $qty,
            'grand' => $grand,
            'dp' => $dp,
            'paid' => $dp + (int) $paid,
            'remaining' => max(0, $grand - $dp - (int) $paid),
        ];
    }

    /**
     * Export CSV ledger dengan filter yang sama seperti daftar.
     */
    public function export(Request $request)
    {
        Gate::authorize('viewAny', Order::class);

        $query = Order::withCount('items')
            ->withSum('items as items_qty', 'quantity')
            ->withSum('payments as payments_sum', 'amount')
            ->where('payment_method', 'manual');

        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('pay_status') && $request->input('pay_status') !== 'all') {
            match ($request->input('pay_status')) {
                'lunas' => $query->whereNotNull('paid_at'),
                'dp' => $query->whereNull('paid_at')->where(fn ($q) => $q->where('down_payment', '>', 0)->orWhereHas('payments')),
                'belum' => $query->whereNull('paid_at')->where('down_payment', 0)->whereDoesntHave('payments'),
                default => null,
            };
        }

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->input('date_from'));
        }

        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->input('date_to'));
        }

        if ($request->filled('search')) {
            $term = $request->input('search');
            $query->where(function ($q) use ($term) {
                $q->where('order_number', 'like', "%{$term}%")
                    ->orWhere('customer_name', 'like', "%{$term}%")
                    ->orWhere('customer_whatsapp', 'like', "%{$term}%");
            });
        }

        $rows = $query->with('items')->orderBy('created_at', 'desc')->get();

        $filename = 'rekapan-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['No Pesanan', 'Tanggal', 'Customer', 'WhatsApp', 'Alamat', 'Barang', 'Qty', 'Subtotal', 'Ongkir', 'Fee Jastip', 'Deposit', 'Pelunasan', 'Grand Total', 'Sisa', 'Status Bayar', 'Status Pesanan']);
            foreach ($rows as $order) {
                $paid = (int) $order->down_payment + (int) $order->payments_sum;
                $items = $order->items->map(fn ($i) => trim(($i->product_brand ?? '').' '.$i->product_name).' x'.$i->quantity.' @ '.format_price($i->product_price))->implode('; ');
                fputcsv($out, [
                    '#'.$order->no,
                    $order->created_at->timezone('Asia/Jakarta')->format('Y-m-d H:i'),
                    $order->customer_name,
                    $order->customer_whatsapp,
                    $order->customer_address,
                    $items,
                    $order->items_qty,
                    $order->subtotal,
                    $order->shipping_cost,
                    $order->fee,
                    $order->down_payment,
                    $order->payments_sum,
                    $order->total,
                    max(0, $order->total - $paid),
                    $order->payment_status_label,
                    $order->status_label,
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Halaman invoice siap-cetak untuk satu pesanan.
     *
     * Memakai TEMPLATE YANG SAMA dengan pratinjau (invoices/_template), jadi
     * halaman cetak, pratinjau, dan gambar yang dibagikan lewat WhatsApp identik.
     */
    public function invoice(Request $request, Order $order)
    {
        Gate::authorize('view', $order);

        return view('admin.orders.invoice', [
            'doc' => $this->docFromOrder($order),
            'order' => $order,
            'autoPrint' => $request->boolean('print'),
            'embed' => $request->boolean('embed'),
        ]);
    }

    /**
     * Versi HTML (bukan PDF) dari invoice publik.
     *
     * Dipakai tombol berbagi invoice: dokumen ini dimuat di browser lalu
     * dirender jadi PNG dengan template yang sama seperti pratinjau.
     */
    public function invoiceHtml(string $token)
    {
        $order = Order::where('public_token', $token)->firstOrFail();

        return view('invoices.html', ['doc' => $this->docFromOrder($order)]);
    }

    /**
     * Versi PDF invoice untuk diunduh atau dibagikan.
     *
     * Route PUBLIK tanpa login, diakses lewat token acak pendek (link /i/{token}).
     * Token tak bisa ditebak, jadi data pelanggan tetap aman.
     *
     * Menggunakan Chrome headless (Browsershot) untuk rendering
     * pixel-perfect — font, emoji, gambar, dan layout semua dirender oleh
     * Chrome nyata, sama persis dengan tampilan browser.
     *
     * Rendering dipegang InvoicePdfRenderer: Chrome adalah renderer utama
     * karena hanya itu yang uphold layout flexbox invoice. DomPDF hanya
     * jaring pengaman terakhir dan hasilnya rusak, jadi renderer yang dipakai
     * selalu dikembalikan (header X-Invoice-Renderer) dan dicatat ke log.
     */
    public function invoicePdf(string $token)
    {
        $order = Order::where('public_token', $token)->firstOrFail();
        $doc = $this->docFromOrder($order);

        // Render PDF juga memakai Chrome headless; cache per order + isi
        // dokumen. PDF fallback DomPDF tidak di-cache (lihat InvoiceRenderCache).
        $result = app(InvoiceRenderCache::class)->pdf($order, $doc);

        if ($result['degraded']) {
            Log::warning('Invoice PDF dirender dengan DomPDF (fallback). Layout kemungkinan rusak karena DomPDF tidak mendukung flexbox. Periksa instalasi Node + Chrome di server dan variabel BROWSERSHOT_* di .env.', [
                'order_no' => $order->no,
            ]);
        }

        return response($result['pdf'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="invoice-'.$order->no.'.pdf"',
            // Renderer yang dipakai, supaya bisa dicek tanpa membuka PDF:
            // 'chromium' = layout benar, 'dompdf' = layout fallback (rusak),
            // 'cache' = hasil render sebelumnya.
            'X-Invoice-Renderer' => $result['renderer'],
        ]);
    }

    /**
     * Gambar invoice (PNG) untuk dibagikan ke WhatsApp.
     *
     * Route PUBLIK tanpa login, diakses lewat token acak pendek
     * (link /i/{token}/gambar). Memakai renderer yang SAMA dengan PDF
     * (Chrome headless via Browsershot), jadi hasilnya pixel-perfect:
     * alignment, ikon, font, dan ukuran identik dengan pratinjau.
     *
     * Ini SENGAJA menggantikan tangkapan layar di browser (html2canvas),
     * yang tidak mendukung penuh flexbox/grid/font, sehingga pesan WhatsApp
     * sering berisi tulisan yang tidak sejajar dan ikon yang terpotong.
     */
    public function invoiceImage(string $token)
    {
        $order = Order::where('public_token', $token)->firstOrFail();
        $doc = $this->docFromOrder($order);

        // Render PNG = start Chrome headless tiap request (~5 detik+).
        // Cache per order + isi dokumen supaya klik share berikutnya instan
        // dan otomatis invalid saat invoice/setting berubah.
        $image = app(InvoiceRenderCache::class)->image($order, $doc);

        return response($image['png'], 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="invoice-'.$order->no.'.png"',
            'Cache-Control' => 'private, max-age=60',
            // 'cache' = dari disk, 'chromium' = baru dirender.
            'X-Invoice-Renderer' => $image['cached'] ? 'cache' : InvoicePdfRenderer::RENDERER_CHROMIUM,
        ]);
    }

    /**
     * Pratinjau cetak (modal "Pratinjau Cetak Sampel Invoice").
     *
     * Memakai TEMPLATE YANG SAMA dengan PDF (invoices/_template). Bedanya hanya
     * sumber data: di sini data contoh, di PDF data pesanan nyata. Jadi apa yang
     * dilihat di pratinjau identik dengan hasil PDF.
     */
    public function sample(Request $request)
    {
        Gate::authorize('viewAny', Order::class);

        return view('admin.invoices.sample', [
            'preset' => strtoupper((string) $request->input('preset', 'COMPACT')),
            'doc' => $this->docFromFixture(),
        ]);
    }

    /**
     * Susun view-model dokumen dari pesanan nyata.
     *
     * @return array<string, mixed>
     */
    public function docFromOrder(Order $order): array
    {
        $order->loadMissing(['items.product', 'payments']);

        $itemDeposit = (int) $order->items
            ->sum(fn ($item) => (int) $item->deposit * (int) $item->quantity);
        $depositIn = $itemDeposit > 0 ? $itemDeposit : (int) $order->down_payment;
        $extraPaid = (int) $order->payments->sum('amount');
        $paid = $depositIn + $extraPaid;
        $left = max(0, (int) $order->total - $paid);
        $storeWa = setting('whatsapp');

        $showFee = (bool) $order->show_fee;
        $itemHasFee = $showFee && $order->items->contains(fn ($i) => (int) $i->fee > 0);

        // Subtotal yang dipajang di invoice: kalau fee disembunyikan, fee
        // sudah ditambahkan ke harga dan subtotal per baris/qty, supaya
        // tidak ada lompatan mendadak antara subtotal dan total.
        $subtotalDisplay = $showFee
            ? (int) $order->subtotal
            : (int) $order->subtotal + (int) $order->fee;

        $totals = [
            ['label' => 'Subtotal', 'value' => format_price($subtotalDisplay)],
            ['label' => 'Ongkir', 'value' => format_price($order->shipping_cost)],
        ];

        if ($order->show_fee && (int) ($order->fee ?? 0) > 0) {
            $totals[] = ['label' => 'Total Fee Jastip', 'value' => format_price($order->fee)];
        }

        if ((int) ($order->discount ?? 0) > 0) {
            $totals[] = ['label' => 'Diskon', 'value' => '-'.format_price($order->discount), 'muted' => true];
        }

        // Pembayaran yang sudah masuk dipisah dari $totals: urutannya harus
        // TOTAL BAYAR (grand total) -> potongan deposit/pelunasan -> Sisa Bayar.
        // Dulu deposit tampil DI ATAS total padahal total tidak ikut dikurangi,
        // sehingga angka terlihat tidak nyambung.
        $paidRows = [];

        if ($depositIn > 0) {
            $paidRows[] = ['label' => 'Deposit masuk', 'value' => '-'.format_price($depositIn), 'muted' => true, 'green' => true];
        }

        if ($extraPaid > 0) {
            $paidRows[] = ['label' => 'Pelunasan masuk', 'value' => '-'.format_price($extraPaid), 'muted' => true, 'green' => true];
        }

        $status = $order->is_paid ? 'paid' : ($paid > 0 ? 'dp' : 'unpaid');

        $paidAt = $order->paid_at
            ? $order->paid_at->copy()->setTimezone(config('app.timezone'))
            : null;

        $createdAt = $order->created_at
            ? $order->created_at->copy()->setTimezone(config('app.timezone'))
            : null;

        $payment = $order->is_paid
            ? 'Pembayaran diterima. Terima kasih'.($paidAt ? ', '.$paidAt->format('d M Y, H:i').' WIB' : '').'.'
            : 'Silakan transfer, lalu kirim bukti via WhatsApp'.($storeWa ? ' ('.$storeWa.')' : '').' dengan menyebut nomor invoice #'.$order->no.'.';

        $qrisImage = qris_url();
        if ($qrisImage !== null) {
            $qrisImage = $this->invoiceMedia(setting('qris_image')) ?: $qrisImage;
        }

        return [
            'brand' => setting('brand_name', 'NITIP DI END'),
            'logo' => $this->invoiceMedia(setting('brand_logo')),
            'owner' => setting('brand_owner'),
            'store_wa' => phone_display($storeWa),
            'title' => $paid > 0 && ! $order->is_paid ? 'TAGIHAN' : 'INVOICE',
            'number' => $order->no,
            'date' => $createdAt ? $createdAt->format('d M Y, H:i').' WIB' : '',
            'status' => $status,
            'status_text' => ['paid' => 'LUNAS', 'dp' => 'DP DITERIMA', 'unpaid' => 'BELUM BAYAR'][$status],
            'status_color' => ['paid' => '#15803D', 'dp' => '#1D4ED8', 'unpaid' => '#B45309'][$status],
            'customer' => [
                'name' => $order->customer_name,
                'wa' => phone_display($order->customer_whatsapp),
                'address' => $order->customer_address,
            ],
            'notes' => [
                'customer' => $order->customer_notes ?: null,
                'admin' => $order->admin_notes ?: null,
            ],
            'shipping' => array_values(array_filter([
                ['label' => 'Ekspedisi', 'value' => $order->shipping_method ?: '-'],
                $order->resi ? ['label' => 'Resi', 'value' => $order->resi] : null,
                ['label' => 'Jumlah item', 'value' => $order->items->sum('quantity').' pcs'],
            ])),
            'item_has_fee' => $itemHasFee,
            // Status tiap item (Ready / PO) ikut dicetak supaya pelanggan tahu
            // barang mana yang sudah tangan dan mana yang harus ditunggu.
            'item_statuses' => $order->items
                ->pluck('status')
                ->unique()
                ->filter()
                ->map(fn ($status) => OrderItem::statuses()[$status] ?? $status)
                ->values()
                ->all(),
            'items' => $order->items->map(function ($i) use ($showFee) {
                $qty = (int) $i->quantity;
                $unitFee = (int) $i->fee;
                $name = (string) $i->product_name;
                // Brand snapshot dari item diutamakan; produk tertaut jadi
                // cadangan untuk item lama yang belum punya kolom brand.
                $brand = trim((string) ($i->product_brand ?? ''));
                if ($brand === '') {
                    $brand = trim((string) ($i->product?->brand ?? ''));
                }

                // Brand selalu tampil lebih dulu di invoice. Produk lama
                // sering sudah menyimpan brand di dalam nama, jadi hanya
                // ditempel kalau namanya belum diawali brand.
                if ($brand !== '' && ! str_starts_with(mb_strtolower($name), mb_strtolower($brand))) {
                    $name = $brand.' '.$name;
                }

                // Kalau fee disembunyikan (show_fee=false), fee per unit sudah
                // ditambahkan ke harga dan subtotal per baris supaya angka di
                // invoice tidak jomplang antara subtotal dan total.
                $priceDisplay = (int) $i->product_price + ($showFee ? 0 : $unitFee);

                return [
                    'name' => $name,
                    'unit' => $i->unit,
                    'qty' => $i->quantity,
                    'price' => format_price($priceDisplay),
                    'subtotal' => format_price($showFee ? (int) $i->subtotal : $qty * $priceDisplay),
                    // Fee per baris = fee/unit x qty (mirip DP/unit x qty).
                    'fee' => $showFee && $unitFee > 0 ? format_price($unitFee * $qty) : null,
                    // Status barang per baris (Ready / PO).
                    'status' => OrderItem::statuses()[$i->status] ?? $i->status,
                ];
            })->all(),
            'totals' => $totals,
            'paid_rows' => $paidRows,
            'total' => ['label' => 'TOTAL BAYAR', 'value' => format_price($order->total)],
            // Sisa Bayar hanya bila ada setoran sebelumnya (deposit /
            // pelunasan sebagian). Tanpa itu, Sisa Bayar = Total dan
            // tidak perlu dicetak.
            'left' => $paid > 0 && $left > 0 ? ['label' => 'Sisa Bayar', 'value' => format_price($left)] : null,
            'payment_text' => $payment,
            // QRIS hanya untuk nominal <= batas; di atasnya rekening saja.
            'qris' => qris_allowed_for((int) $order->total)
                ? ['image' => $qrisImage, 'merchant' => setting('qris_merchant_name')]
                : null,
            'bank' => ['lines' => bank_account_lines(), 'accounts' => bank_accounts(), 'text' => bank_account_text()],
            'paid' => (bool) $order->is_paid,
            'paid_at' => $paidAt ? $paidAt->format('d M Y, H:i').' WIB' : null,
            'footer' => 'Terima kasih telah menitip di '.setting('brand_name', 'NITIP DI END').'.',
        ];
    }

    /**
     * Gambar invoice sebagai data URI bila memungkinkan.
     *
     * Chrome headless merender dari file HTML sementara; URL publik yang
     * tidak bisa dijangkau server akan menggantung dan membuat pengiriman
     * invoice lama. Data URI membuat render tidak butuh request HTTP.
     */
    private function invoiceMedia(?string $path): ?string
    {
        return media_data_uri($path) ?: media_url($path);
    }

    /**
     * Contoh data untuk pratinjau. Struktur ini SAMA dengan docFromOrder(),
     * jadi template identik. Angka dihitung dari baris item, bukan hardcode.
     *
     * @return array<string, mixed>
     */
    private function docFromFixture(): array
    {
        $items = [
            ['name' => 'Uniqlo Heattech Extra Warm Thermal', 'unit' => 'pcs', 'qty' => 2, 'price' => 299000, 'status' => 'Ready'],
            ['name' => 'Gentle Monster Her 01 Sunglasses', 'unit' => 'pcs', 'qty' => 1, 'price' => 3200000, 'status' => 'PO'],
        ];

        $qty = 0;
        $subtotal = 0;
        $rows = [];
        foreach ($items as $item) {
            $line = $item['qty'] * $item['price'];
            $qty += $item['qty'];
            $subtotal += $line;
            $rows[] = [
                'name' => $item['name'],
                'unit' => $item['unit'],
                'qty' => $item['qty'],
                'price' => format_price($item['price']),
                'subtotal' => format_price($line),
                'status' => $item['status'],
            ];
        }

        $ongkir = 30000;
        $fee = 320000;

        $qrisImage = qris_url();
        if ($qrisImage !== null) {
            $qrisImage = $this->invoiceMedia(setting('qris_image')) ?: $qrisImage;
        }

        return [
            'brand' => setting('brand_name', 'JASTIP IMOBY BANDUNG BY DANESHA'),
            'logo' => $this->invoiceMedia(setting('brand_logo')),
            'owner' => setting('brand_owner'),
            'store_wa' => setting('whatsapp'),
            'title' => 'INVOICE',
            'number' => 'INV-SAMPLE-2026',
            'date' => '28 Sep 2026, 00:00 WIB',
            'status_text' => 'BELUM BAYAR',
            'status_color' => '#B45309',
            'customer' => [
                'name' => 'Nabila Putri (Sampel Pelanggan)',
                'wa' => '628123456789',
                'address' => 'Jl. Contoh No. 1, Bandung',
            ],
            'shipping' => [
                ['label' => 'Ekspedisi', 'value' => 'JNE YES (Express)'],
                ['label' => 'Jumlah item', 'value' => $qty.' pcs'],
            ],
            'item_statuses' => ['Ready', 'PO'],
            // Catatan pelanggan ikut dicetak di dokumen: pratinjau harus
            // memperlihatkan blok CATATAN yang sama seperti invoice asli.
            'notes' => [
                'customer' => 'Tolong dikirim pakai bubble wrap, ya. Foto barang sebelum dikirim.',
                'admin' => null,
            ],
            'items' => $rows,
            'totals' => [
                ['label' => 'Subtotal', 'value' => format_price($subtotal)],
                ['label' => 'Ongkir', 'value' => format_price($ongkir)],
                ['label' => 'Biaya layanan', 'value' => format_price($fee)],
            ],
            'total' => ['label' => 'TOTAL BAYAR', 'value' => format_price($subtotal + $ongkir + $fee)],
            // Sampel berstatus BELUM BAYAR: Sisa = Total, sehingga tidak
            // perlu dicetak (sejalan dengan docFromOrder).
            'left' => null,
            'payment_text' => 'Silakan transfer, lalu kirim bukti via WhatsApp dengan menyebut nomor invoice #INV-SAMPLE-2026.',
            'qris' => qris_allowed_for($subtotal + $ongkir + $fee)
                ? ['image' => $qrisImage, 'merchant' => setting('qris_merchant_name')]
                : null,
            'bank' => ['lines' => bank_account_lines(), 'accounts' => bank_accounts(), 'text' => bank_account_text()],
            'footer' => 'Terima kasih telah berbelanja jastip bersama Jastip Imoby By Damesha.',
        ];
    }
}
