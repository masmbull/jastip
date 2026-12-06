<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Recap;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class RecapController extends Controller
{
    /** Periode rekap otomatis: per hari, per minggu (mulai Senin), per bulan. */
    private const PERIODS = ['hari', 'minggu', 'bulan'];

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Order::class);

        $recaps = Recap::orderByDesc('updated_at')->get();

        $periode = in_array($request->input('periode'), self::PERIODS, true)
            ? $request->input('periode')
            : 'hari';

        $from = $request->input('from') ?: now()->subDays(30)->format('Y-m-d');
        $to = $request->input('to') ?: now()->format('Y-m-d');

        // Rentang kebalik (dari > sampai) dibalik saja, bukan error.
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        [$periodRows, $periodTotals] = $this->periodSummary($periode, $from, $to);

        return view('admin.recaps.index', compact(
            'recaps',
            'periodRows',
            'periodTotals',
            'periode',
            'from',
            'to',
        ));
    }

    /**
     * Rekap per hari / minggu / bulan dari SEMUA invoice pada rentang tanggal.
     *
     * Pengelompokan dilakukan di PHP (bukan SQL) supaya identik di MySQL
     * produksi maupun SQLite saat test, dan minggu bisa dimulai dari Senin
     * tanpa bergantung fungsi tanggal tiap engine.
     *
     * @return array{0: list<array<string, mixed>>, 1: array<string, int>}
     */
    private function periodSummary(string $periode, string $from, string $to): array
    {
        $orders = Order::query()
            ->withSum('items as items_qty', 'quantity')
            ->withSum('payments as payments_sum', 'amount')
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->orderBy('created_at')
            ->get(['id', 'created_at', 'total', 'fee', 'down_payment', 'paid_at']);

        $buckets = [];

        foreach ($orders as $order) {
            $start = match ($periode) {
                'minggu' => $order->created_at->copy()->startOfWeek(),
                'bulan' => $order->created_at->copy()->startOfMonth(),
                default => $order->created_at->copy()->startOfDay(),
            };

            $key = $start->toDateString();

            // Uang yang benar-benar masuk: DP + pembayaran yang tercatat.
            // Invoice yang sudah LUNAS (paid_at terisi) dihitung penuh
            // sebesar totalnya, walau DP/pembayarannya tidak dicatat satu-satu.
            $recorded = (int) $order->down_payment + (int) $order->payments_sum;
            $paid = $order->paid_at
                ? max($recorded, (int) $order->total)
                : $recorded;

            if (! isset($buckets[$key])) {
                $buckets[$key] = [
                    'label' => $this->periodLabel($periode, $start),
                    'orders' => 0,
                    'qty' => 0,
                    'total' => 0,
                    'fee' => 0,
                    'fee_lunas' => 0,
                    'paid' => 0,
                    'remaining' => 0,
                ];
            }

            $buckets[$key]['orders']++;
            $buckets[$key]['qty'] += (int) $order->items_qty;
            $buckets[$key]['total'] += (int) $order->total;
            $buckets[$key]['fee'] += (int) $order->fee;
            $buckets[$key]['fee_lunas'] += $order->paid_at ? (int) $order->fee : 0;
            $buckets[$key]['paid'] += $paid;
            $buckets[$key]['remaining'] += max(0, (int) $order->total - $paid);
        }

        // Terbaru di atas, seperti ledger invoice.
        $rows = collect($buckets)->sortKeysDesc()->values()->all();

        $totals = [
            'orders' => array_sum(array_column($rows, 'orders')),
            'qty' => array_sum(array_column($rows, 'qty')),
            'total' => array_sum(array_column($rows, 'total')),
            'fee' => array_sum(array_column($rows, 'fee')),
            'fee_lunas' => array_sum(array_column($rows, 'fee_lunas')),
            'paid' => array_sum(array_column($rows, 'paid')),
            'remaining' => array_sum(array_column($rows, 'remaining')),
        ];

        return [$rows, $totals];
    }

    /**
     * Label periode dalam bahasa Indonesia (locale aplikasi default 'en',
     * jadi nama hari/bulan ditulis manual supaya "Mon, 01 Dec" tidak bocor).
     */
    private function periodLabel(string $periode, Carbon $start): string
    {
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $monthFull = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        $days = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
        $month = $months[(int) $start->format('n') - 1];

        return match ($periode) {
            'bulan' => $monthFull[(int) $start->format('n') - 1].' '.$start->format('Y'),
            'minggu' => $start->format('d').' – '.$start->copy()->addDays(6)->format('d').' '.$month.' '.$start->format('Y'),
            default => $days[(int) $start->format('N') - 1].', '.$start->format('d').' '.$month.' '.$start->format('Y'),
        };
    }

    /**
     * Lembar rekapan baru: kolom & baris default dari request (?order=invoice
     * atau ?from=all), supaya admin bisa rekap pesanan dengan sekali klik.
     * Mode ?from=all membuat baris otomatis dari SEMUA invoice yang ada.
     */
    public function create(Request $request)
    {
        Gate::authorize('create', Order::class);

        // Mode otomatis: generate baris rekap dari SEMUA invoice (pesanan)
        // yang sudah ada, tanpa input manual.
        if ($request->filled('from') && $request->input('from') === 'all') {
            return view('admin.recaps.form', $this->autoFromInvoices());
        }

        $columns = [
            ['key' => 'pelanggan', 'label' => 'Pelanggan', 'type' => 'text', 'total' => false],
            ['key' => 'produk', 'label' => 'Produk', 'type' => 'text', 'total' => false],
            ['key' => 'qty', 'label' => 'Qty', 'type' => 'number', 'total' => true],
            ['key' => 'po_hari', 'label' => 'PO (hari)', 'type' => 'text', 'total' => false],
            ['key' => 'harga', 'label' => 'Harga', 'type' => 'number', 'total' => true],
        ];

        $rows = [];
        $name = 'Rekapan '.now()->format('d M Y');

        if ($request->filled('order')) {
            $order = Order::with('items')->findOrFail($request->integer('order'));
            Gate::authorize('view', $order);

            $name = 'Rekapan #'.$order->order_number;
            foreach ($order->items as $i => $item) {
                $rows[] = [
                    'key' => 'r'.($i + 1),
                    'cells' => [
                        'pelanggan' => $order->customer_name,
                        'produk' => $item->product_name,
                        'qty' => (string) $item->quantity,
                        'po_hari' => '',
                        'harga' => (string) $item->subtotal,
                    ],
                ];
            }
        }

        return view('admin.recaps.form', [
            'recap' => new Recap(['name' => $name, 'columns' => $columns, 'rows' => $rows]),
            'editing' => false,
        ]);
    }

    public function store(Request $request)
    {
        Gate::authorize('create', Order::class);

        [$data, $err] = $this->payload($request);
        if ($err) {
            return $err;
        }

        $recap = Recap::create($data);

        return redirect()->route('admin.recaps.show', $recap)
            ->with('success', 'Rekapan berhasil dibuat.');
    }

    public function show(Recap $recap)
    {
        Gate::authorize('viewAny', Order::class);

        return view('admin.recaps.show', compact('recap'));
    }

    public function edit(Recap $recap)
    {
        Gate::authorize('viewAny', Order::class);

        return view('admin.recaps.form', ['recap' => $recap, 'editing' => true]);
    }

    public function update(Request $request, Recap $recap)
    {
        Gate::authorize('viewAny', Order::class);

        [$data, $err] = $this->payload($request);
        if ($err) {
            return $err;
        }

        $recap->update($data);

        return redirect()->route('admin.recaps.show', $recap)
            ->with('success', 'Rekapan berhasil disimpan.');
    }

    public function destroy(Recap $recap)
    {
        Gate::authorize('viewAny', Order::class);
        $recap->delete();

        return redirect()->route('admin.recaps.index')
            ->with('success', 'Rekapan berhasil dihapus.');
    }

    /**
     * Validasi + normalisasi payload form jadi atribut model.
     *
     * @return array{0: array<string, mixed>, 1: RedirectResponse|null}
     */
    private function payload(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'columns' => ['required', 'array', 'min:1'],
            'columns.*.label' => ['nullable', 'string', 'max:100'],
            'columns.*.key' => ['nullable', 'string', 'max:100'],
            'columns.*.type' => ['nullable', 'in:text,number,currency'],
            'columns.*.total' => ['nullable'],
            'rows' => ['nullable', 'array'],
        ], [
            'name.required' => 'Judul rekapan wajib diisi.',
            'columns.required' => 'Tambahkan minimal satu kolom.',
            'columns.min' => 'Tambahkan minimal satu kolom.',
        ]);

        // Data kolom/baris bersarang dibaca mentah: struktur `cells` dinamis
        // sehingga tidak bisa dideklarasikan satu-satu di rules.
        $columns = Recap::normalizeColumns($validated['columns']);

        if (empty($columns)) {
            return [[], back()->withInput()->withErrors(['columns' => 'Minimal satu kolom harus punya nama.'])];
        }

        $rows = Recap::normalizeRows($columns, (array) $request->input('rows', []));

        return [['name' => $validated['name'], 'columns' => $columns, 'rows' => $rows], null];
    }

    /**
     * Mode otomatis: generate lembar rekap dari SEMUA invoice (pesanan)
     * yang ada di database, satu baris per item invoice. Dipakai tombol
     * "Rekap Otomatis dari Semua Invoice" di /admin/recaps.
     *
     * @return array<string, mixed>
     */
    private function autoFromInvoices(): array
    {
        $columns = [
            ['key' => 'pelanggan', 'label' => 'Pelanggan', 'type' => 'text', 'total' => false],
            ['key' => 'produk', 'label' => 'Produk', 'type' => 'text', 'total' => false],
            ['key' => 'qty', 'label' => 'Qty', 'type' => 'number', 'total' => true],
            ['key' => 'po_hari', 'label' => 'PO (hari)', 'type' => 'text', 'total' => false],
            ['key' => 'harga', 'label' => 'Harga', 'type' => 'number', 'total' => true],
            ['key' => 'dp', 'label' => 'DP', 'type' => 'currency', 'total' => false],
        ];

        $rows = [];
        $index = 0;

        foreach (Order::with('items')->orderBy('created_at', 'desc')->get() as $order) {
            foreach ($order->items as $item) {
                $index++;
                $rows[] = [
                    'key' => 'r'.$index,
                    'cells' => [
                        'pelanggan' => $order->customer_name,
                        'produk' => $item->product_name,
                        'qty' => (string) $item->quantity,
                        'po_hari' => $order->created_at?->format('Y-m-d') ?? '',
                        'harga' => (string) (int) $item->product_price,
                        'dp' => (string) (int) ($item->deposit > 0 ? $item->deposit * $item->quantity : $order->down_payment),
                    ],
                ];
            }
        }

        return [
            'recap' => new Recap([
                'name' => 'Rekapan '.now()->format('d M Y'),
                'columns' => $columns,
                'rows' => $rows,
            ]),
            'editing' => false,
            'autoFromInvoices' => true,
        ];
    }
}
