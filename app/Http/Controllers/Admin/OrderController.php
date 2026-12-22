<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\ManualOrderStoreRequest;
use App\Http\Requests\ManualOrderUpdateRequest;
use App\Http\Requests\OrderUpdateRequest;
use App\Mail\OrderShipped;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\InvoiceRenderCache;
use App\Services\ShippingEstimator;
use App\Services\ShippingService;
use App\Services\StockService;
use App\Services\WilayahService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function __construct(
        protected StockService $stock
    ) {}

    public function index(Request $request)
    {
        $query = Order::withCount('items')
            ->withSum('payments as payments_sum', 'amount');

        if ($request->filled('status') && $request->input('status') !== 'all') {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('order_number', 'like', '%'.$request->input('search').'%')
                    ->orWhere('customer_name', 'like', '%'.$request->input('search').'%')
                    ->orWhere('customer_whatsapp', 'like', '%'.$request->input('search').'%');
            });
        }

        $orders = $query->orderBy('created_at', 'desc')
            ->paginate(15)
            ->withQueryString();

        return view('admin.orders.index', compact('orders'));
    }

    /**
     * Form buat invoice manual: pelanggan + item diketik langsung
     * (tidak lewat checkout). Disimpan sebagai Order biasa.
     */
    public function create()
    {
        Gate::authorize('create', Order::class);

        $customers = $this->invoiceCustomers();

        return view('admin.orders.create', compact('customers'));
    }

    public function store(ManualOrderStoreRequest $request)
    {
        Gate::authorize('create', Order::class);

        $customer = $request->filled('customer_user_id')
            ? User::where('role', 'customer')->find($request->validated('customer_user_id'))
            : null;

        $items = collect($request->validated('items'))->map(fn ($item) => [
            'product_name' => $item['product_name'],
            'product_brand' => trim((string) ($item['product_brand'] ?? '')) ?: null,
            'unit' => ($item['unit'] ?? null) ?: 'pcs',
            'quantity' => (int) $item['quantity'],
            'status' => $item['status'] ?? OrderItem::STATUS_READY,
            'product_price' => (int) $item['product_price'],
            'subtotal' => (int) $item['quantity'] * (int) $item['product_price'],
            'deposit' => max(0, (int) ($item['deposit'] ?? 0)),
            'fee' => max(0, (int) ($item['fee'] ?? 0)),
        ]);

        $subtotal = (int) $items->sum('subtotal');
        $shippingCost = (int) $request->input('shipping_cost', 0);
        $fee = $request->feeTotal();
        $showFee = $request->has('show_fee') ? $request->boolean('show_fee') : true;
        $paid = $request->boolean('mark_paid');
        // Deposit is entered per unit and multiplied by item quantity.
        $itemDeposit = (int) $items->sum(fn ($item) => $item['deposit'] * $item['quantity']);
        // Mode lunas tidak menyimpan deposit apa pun.
        $downPayment = ($paid || $request->input('mode') === 'lunas')
            ? 0
            : ($itemDeposit > 0 ? $itemDeposit : (int) $request->input('down_payment', 0));
        $status = $request->input('status') ?: ($paid ? Order::STATUS_PACKING : Order::STATUS_AWAITING_PAYMENT);

        $order = DB::transaction(function () use ($request, $customer, $items, $subtotal, $shippingCost, $fee, $showFee, $downPayment, $status, $paid) {
            $attributes = [
                'order_number' => Order::generateOrderNumber(),
                'customer_name' => $request->input('customer_name'),
                'customer_whatsapp' => $request->input('customer_whatsapp'),
                'customer_address' => $request->input('customer_address'),
                'customer_notes' => $request->input('customer_notes'),
                'admin_notes' => $request->input('admin_notes'),
                'shipping_method' => $request->input('shipping_method'),
                'subtotal' => $subtotal,
                'shipping_cost' => $shippingCost,
                'total' => $subtotal + $shippingCost + $fee,
                'status' => $status,
            ];

            $optionalColumns = [
                'user_id' => $customer?->id,
                'customer_email' => filled($request->input('customer_email')) ? $request->input('customer_email') : null,
                'city' => $request->input('shipping_city'),
                'district' => $request->input('shipping_district'),
                'village' => $request->input('shipping_village'),
                'fee' => $fee,
                'show_fee' => $showFee,
                'down_payment' => $downPayment,
                'paid_at' => $paid ? now() : null,
                'payment_method' => 'manual',
            ];

            foreach ($optionalColumns as $column => $value) {
                if (Schema::hasColumn('orders', $column)) {
                    $attributes[$column] = $value;
                }
            }

            $order = Order::create($attributes);

            if (Schema::hasColumn('orders', 'payment_hash')) {
                $order->payment_hash = $order->generatePaymentHash();
                $order->save();
            }

            foreach ($items as $item) {
                $itemAttributes = [
                    'order_id' => $order->id,
                    'product_name' => $item['product_name'],
                    'quantity' => $item['quantity'],
                    'product_price' => $item['product_price'],
                    'subtotal' => $item['subtotal'],
                ];

                foreach (['product_brand', 'unit', 'status', 'deposit', 'fee'] as $column) {
                    if (Schema::hasColumn('order_items', $column)) {
                        $itemAttributes[$column] = $item[$column];
                    }
                }

                OrderItem::create($itemAttributes);
            }

            return $order;
        });

        $this->warmInvoiceImage($order);

        return redirect()->route('admin.invoices.index')
            ->with('success', 'Invoice '.$order->order_number.' berhasil dibuat.');
    }

    private function invoiceCustomers()
    {
        return User::query()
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
    }

    /**
     * Form edit invoice manual.
     *
     * Formnya memakai old() di mana-mana (hasil submit yang gagal), jadi
     * isian awal di-flash sekali di sini supaya field keisi otomatis.
     */
    public function edit(Order $order)
    {
        Gate::authorize('update', $order);
        $order->load('items');

        session()->flashInput([
            'customer_name' => $order->customer_name,
            'customer_whatsapp' => $order->customer_whatsapp,
            'customer_email' => $order->customer_email,
            'customer_address' => $order->customer_address,
            'customer_notes' => $order->customer_notes,
            'admin_notes' => $order->admin_notes,
            'shipping_city' => $order->city,
            'shipping_district' => $order->district,
            'shipping_village' => $order->village,
            'shipping_method' => $order->shipping_method,
            'shipping_cost' => $order->shipping_cost,
            'fee' => $order->fee,
            'legacy_fee' => max(0, (int) $order->fee - (int) $order->items->sum(fn ($item) => (int) $item->fee * (int) $item->quantity)),
            'show_fee' => $order->show_fee,
            'down_payment' => $order->down_payment,
            'items' => $order->items->map(fn ($item) => [
                'product_name' => $item->product_name,
                'product_brand' => $item->product_brand,
                'unit' => $item->unit,
                'status' => $item->status,
                'quantity' => $item->quantity,
                'product_price' => $item->product_price,
                'deposit' => $item->deposit,
                'fee' => $item->fee,
            ])->values()->all(),
        ]);

        return view('admin.orders.edit', ['order' => $order]);
    }

    /**
     * Simpan perubahan invoice.
     *
     * status & paid_at sengaja tidak disentuh: status urusan alur pesanan,
     * bukan urusan koreksi isian. "Lunas" sendiri dihitung dari data bayar.
     */
    public function update(ManualOrderUpdateRequest $request, Order $order)
    {
        Gate::authorize('update', $order);

        $items = collect($request->validated('items'))->map(fn ($item) => [
            'product_name' => $item['product_name'],
            'product_brand' => trim((string) ($item['product_brand'] ?? '')) ?: null,
            'unit' => ($item['unit'] ?? null) ?: 'pcs',
            'quantity' => (int) $item['quantity'],
            'status' => $item['status'] ?? OrderItem::STATUS_READY,
            'product_price' => (int) $item['product_price'],
            'subtotal' => (int) $item['quantity'] * (int) $item['product_price'],
            'deposit' => max(0, (int) ($item['deposit'] ?? 0)),
            'fee' => max(0, (int) ($item['fee'] ?? 0)),
        ]);

        $subtotal = (int) $items->sum('subtotal');
        $shippingCost = (int) $request->input('shipping_cost', 0);
        $fee = $request->feeTotal();
        $showFee = $request->has('show_fee') ? $request->boolean('show_fee') : $order->show_fee;
        // Deposit per unit -> total otomatis (fallback ke input manual lama).
        $itemDeposit = (int) $items->sum(fn ($item) => $item['deposit'] * $item['quantity']);

        DB::transaction(function () use ($request, $order, $items, $subtotal, $shippingCost, $fee, $showFee, $itemDeposit) {
            $order->update([
                'customer_name' => $request->input('customer_name'),
                'customer_whatsapp' => $request->input('customer_whatsapp'),
                'customer_email' => filled($request->input('customer_email')) ? $request->input('customer_email') : null,
                'customer_address' => $request->input('customer_address'),
                'customer_notes' => $request->input('customer_notes'),
                'admin_notes' => $request->input('admin_notes'),
                'city' => $request->input('shipping_city'),
                'district' => $request->input('shipping_district'),
                'village' => $request->input('shipping_village'),
                'shipping_method' => $request->input('shipping_method'),
                'subtotal' => $subtotal,
                'shipping_cost' => $shippingCost,
                'fee' => $fee,
                'show_fee' => $showFee,
                'down_payment' => $itemDeposit > 0 ? $itemDeposit : (int) $request->input('down_payment', 0),
                'total' => $subtotal + $shippingCost + $fee,
            ]);

            $order->payment_hash = $order->generatePaymentHash();
            $order->save();

            $order->items()->delete();
            foreach ($items as $item) {
                OrderItem::create($item + ['order_id' => $order->id]);
            }

            return $order;
        });

        $this->warmInvoiceImage($order);

        return redirect()->route('admin.orders.show', $order)
            ->with('success', 'Invoice '.$order->order_number.' berhasil diperbarui.');
    }

    /**
     * Hangatkan cache gambar invoice SETELAH response terkirim.
     *
     * Render PNG memakai Chrome headless dan makan beberapa detik; kalau
     * dijalankan di depan response, simpan invoice jadi lambat. Karena itu
     * pekerjaan ini didaftarkan sebagai terminating callback (jalan setelah
     * body response dikirim). Kegagalan render tidak boleh menggagalkan
     * penyimpanan, jadi exception hanya dilaporkan.
     */
    private function warmInvoiceImage(Order $order): void
    {
        if (! config('invoice.warm_after_save')) {
            return;
        }

        app()->terminating(function () use ($order) {
            try {
                $order = Order::with(['items.product', 'payments'])->find($order->getKey());

                if (! $order) {
                    return;
                }

                // Dokumen disusun oleh builder yang sama dengan endpoint
                // gambar, supaya kunci cache-nya persis sama.
                $doc = app(InvoiceController::class)->docFromOrder($order);
                app(InvoiceRenderCache::class)->warmImage($order, $doc);
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * Daftar kota tujuan + asal pengiriman untuk form invoice manual.
     */
    public function shippingOptions(ShippingEstimator $estimator)
    {
        return response()->json([
            'origin' => $estimator->origin(),
            'cities' => array_keys($estimator->cities()),
        ]);
    }

    /**
     * Dropdown bertingkat wilayah untuk form invoice manual.
     *
     * Tanpa parameter -> daftar kecamatan untuk sebuah kota.
     * Dengan `district` -> daftar kelurahan untuk kota + kecamatan itu.
     */
    public function wilayah(Request $request, WilayahService $wilayah)
    {
        $city = (string) $request->query('city', '');
        $district = (string) $request->query('district', '');

        if ($city === '') {
            return response()->json(['districts' => [], 'villages' => []]);
        }

        if ($district !== '') {
            return response()->json(['villages' => $wilayah->villages($city, $district)]);
        }

        return response()->json(['districts' => $wilayah->districts($city)]);
    }

    /**
     * Estimasi ongkir semua ekspedisi aktif untuk form invoice manual.     */
    public function shippingQuote(Request $request, ShippingEstimator $estimator, ShippingService $shipping)
    {
        $data = $request->validate([
            'city' => ['required', 'string', Rule::in(array_keys($estimator->cities()))],
            'weight' => ['required', 'numeric', 'min:0.1', 'max:100'],
        ]);

        $rows = $shipping->estimateAllEnabled($data['city'], (float) $data['weight']);

        return response()->json([
            'city' => $data['city'],
            'weight' => (float) $data['weight'],
            'rows' => array_map(fn (array $row) => [
                'ok' => $row['ok'],
                'code' => $row['courier']['code'],
                'name' => $row['courier']['name'],
                'type' => $row['courier']['type'],
                'type_label' => $estimator->typeLabel($row['courier']['type']),
                'price' => $row['price'] ?? null,
                'price_formatted' => $row['price_formatted'] ?? null,
                'etd' => $row['etd'] ?? null,
                'message' => $row['message'] ?? null,
            ], $rows),
        ]);
    }

    /**
     * Cari produk untuk prefill baris item (nama, harga, satuan, id).
     */
    public function productSearch(Request $request)
    {
        $term = trim((string) $request->query('q', ''));

        if ($term === '') {
            return response()->json([]);
        }

        $rows = Product::query()
            ->where(fn ($query) => $query
                ->where('name', 'like', "%{$term}%")
                ->orWhere('brand', 'like', "%{$term}%"))
            ->orderBy('name')
            ->limit(8)
            ->get(['id', 'name', 'brand', 'price', 'unit', 'weight'])
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'brand' => $product->brand,
                // Brand di depan, tanpa dobel kalau name sudah memuat brand.
                'display_name' => $product->displayName(),
                'price' => $product->price,
                'unit' => $product->unit,
                'weight' => $product->weight,
            ]);

        return response()->json($rows);
    }

    public function show(Order $order)
    {
        Gate::authorize('view', $order);
        $order->load('items');

        return view('admin.orders.show', [
            'order' => $order,
            'qris_image' => qris_url(),
            'qris_merchant' => setting('qris_merchant_name', setting('brand_name', 'NITIP DI END')),
        ]);
    }

    public function quickView(Order $order)
    {
        Gate::authorize('view', $order);
        $order->load('items');

        return view('admin.orders._detail', [
            'order' => $order,
            'qris_image' => qris_url(),
            'qris_merchant' => setting('qris_merchant_name', setting('brand_name', 'NITIP DI END')),
        ]);
    }

    public function updateStatus(OrderUpdateRequest $request, Order $order)
    {
        Gate::authorize('update', $order);
        $previousStatus = $order->status;
        $order->update($request->validated());

        if ($request->boolean('mark_paid') && ! $order->is_paid) {
            $order->update(['paid_at' => now()]);
        }

        // Catat waktu kirim saat transisi ke shipped (untuk tampilan tracking).
        if ($order->status === Order::STATUS_SHIPPED && $previousStatus !== Order::STATUS_SHIPPED && ! $order->shipped_at) {
            $order->update(['shipped_at' => now()]);
        }

        // Stok: kunci saat lunas/dikirim, lepas saat dibatalkan.
        if ($order->is_paid || in_array($order->status, [Order::STATUS_SHIPPED, Order::STATUS_COMPLETED], true)) {
            $this->stock->commit($order);
        } elseif ($order->status === Order::STATUS_CANCELLED && ! $order->is_paid) {
            $this->stock->release($order);
        }

        // Email pengiriman saat transisi ke shipped (opt-out dihormati).
        if ($order->status === Order::STATUS_SHIPPED && $previousStatus !== Order::STATUS_SHIPPED) {
            $this->sendShippedEmail($order);
        }

        return redirect()->route('admin.orders.show', $order)
            ->with('success', 'Status pesanan berhasil diperbarui!');
    }

    /**
     * Kirim email "pesanan dikirim". Diam-gagal: log saja, jangan batalkan update.
     */
    private function sendShippedEmail(Order $order): void
    {
        if (! $order->customer_email) {
            return;
        }

        if ($order->user_id && $order->user && ! $order->user->notify_email) {
            return;
        }

        try {
            Mail::to($order->customer_email)->send(new OrderShipped($order));
        } catch (\Exception $e) {
            Log::error('Failed to send shipped email', [
                'order_number' => $order->order_number,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function destroy(Request $request, Order $order)
    {
        Gate::authorize('delete', $order);

        $label = $order->no;
        // Item, pelunasan, dan bukti bayar ikut terhapus (FK cascade).
        $order->delete();

        return redirect()
            ->back(fallback: route('admin.invoices.index'))
            ->with('success', 'Invoice #'.$label.' berhasil dihapus.');
    }
}
