{{-- Dipakai halaman Buat & Edit. $action/$method/$isEdit/$submitLabel/$cancel boleh di-override dari view pemanggil. --}}
@php
    $cancel = $cancel ?? null;
    $action = $action ?? route('admin.orders.store');
    $method = strtoupper($method ?? 'POST');
    $isEdit = $isEdit ?? false;
    $submitLabel = $submitLabel ?? 'Simpan dan Buat Invoice';
@endphp
    <form method="POST" action="{{ $action }}" class="space-y-5" @submit="saving = true">
        @csrf
        <input type="hidden" name="mode" x-model="mode">
        @unless($method === 'POST')
            @method($method)
        @endunless

        <div class="nb-card !p-0 overflow-hidden">

            <div class="p-5 border-b-2 border-[#141414] dark:border-[#FAF6EF] bg-[#FAF6EF] dark:bg-[#262626] flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
                <div class="flex items-center gap-3">
                    <div class="h-11 w-11 bg-[#FFC800] border-2 border-[#141414] dark:border-[#FAF6EF] rounded-[10px] flex items-center justify-center text-[#141414] font-black text-xl shrink-0">
                        {{ strtoupper(substr(setting('brand_name', 'NITIP DI END'), 0, 1)) }}
                    </div>
                    <div class="text-sm">
                        <div class="font-black text-[#141414] dark:text-[#FAF6EF] leading-tight">{{ setting('brand_name', 'NITIP DI END') }}</div>
                        @if(setting('brand_owner'))<div class="text-xs font-bold text-[#475569] dark:text-[#D6D3D1]">{{ setting('brand_owner') }}</div>@endif
                        @if(setting('whatsapp'))<div class="text-xs font-medium text-[#475569] num">WA: {{ setting('whatsapp') }}</div>@endif
                    </div>
                </div>
                <div class="sm:text-right">
                    <div class="inline-block bg-[#141414] dark:bg-[#FAF6EF] text-white dark:text-[#141414] font-black tracking-tight text-xl px-3 py-1.5 rounded-[8px]">INVOICE</div>
                    <div class="text-xs font-medium text-[#475569] dark:text-[#D6D3D1] mt-1.5">
                        @if($isEdit && isset($order))
                            Nomor {{ $order->order_number }} · diubah {{ now()->format('d M Y, H:i') }}
                        @else
                            Nomor dan tanggal dibuat otomatis
                        @endif
                    </div>
                </div>
            </div>

            <div class="p-5 space-y-6">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <div class="space-y-3.5">
                        <div class="flex items-center justify-between gap-3">
                            <h2 class="text-[11px] font-black text-[#475569] dark:text-[#D6D3D1] uppercase tracking-[0.12em]">Tagihan untuk</h2>
                            <div class="inline-flex border-2 border-[#141414] dark:border-[#FAF6EF] rounded-[8px] overflow-hidden shrink-0"
                                 role="group" aria-label="Mode invoice">
                                <button type="button" @click="setMode('deposit')" :aria-pressed="mode === 'deposit'"
                                        title="Deposit: pelanggan bayar sebagian dulu (DP), sisanya menyusul."
                                        :class="mode === 'deposit' ? 'bg-[#FFC800] text-[#141414]' : 'bg-white dark:bg-[#1E1E1E] text-[#475569] dark:text-[#D6D3D1]'"
                                        class="px-3 py-1.5 text-[11px] font-black uppercase tracking-wider">Deposit</button>
                                <button type="button" @click="setMode('lunas')" :aria-pressed="mode === 'lunas'"
                                        title="Lunas: pelanggan bayar penuh di awal, tanpa deposit."
                                        :class="mode === 'lunas' ? 'bg-[#FFC800] text-[#141414]' : 'bg-white dark:bg-[#1E1E1E] text-[#475569] dark:text-[#D6D3D1]'"
                                        class="px-3 py-1.5 text-[11px] font-black uppercase tracking-wider border-l-2 border-[#141414] dark:border-[#FAF6EF]">Lunas</button>
                            </div>
                        </div>
                        <p class="text-[11px] font-medium text-[#475569] dark:text-[#D6D3D1] -mt-2"
                           x-text="mode === 'lunas' ? 'Mode Lunas: pelanggan bayar penuh di awal, kolom DP disembunyikan.' : 'Mode Deposit: pelanggan bayar DP dulu, sisanya tercatat sebagai Sisa Bayar.'"></p>
                        @isset($customers)
                            <div>
                                <label class="block text-sm font-bold mb-1" for="mi-customer">Pilih pelanggan terdaftar</label>
                                <select id="mi-customer" name="customer_user_id" @change="fillCustomer($event.target)"
                                        title="Pilih nama di daftar, lalu WA, email, dan alamat default terisi otomatis."
                                        class="nb-input w-full px-3 py-2 text-sm">
                                    <option value="">Isi data pelanggan manual</option>
                                    @foreach($customers as $customer)
                                        <option value="{{ $customer['id'] }}"
                                                data-name="{{ $customer['name'] }}"
                                                data-phone="{{ $customer['phone'] }}"
                                                data-email="{{ $customer['email'] }}"
                                                data-address="{{ $customer['address'] }}"
                                                data-city="{{ $customer['city'] }}"
                                                @selected((string) old('customer_user_id', '') === (string) $customer['id'])>
                                            {{ $customer['name'] }}{{ $customer['phone'] ? ' · '.$customer['phone'] : '' }}
                                        </option>
                                    @endforeach
                                </select>
                                @if($customers->isEmpty())
                                    <p class="mt-1 text-xs font-medium text-[#475569] dark:text-[#D6D3D1]">
                                        Belum ada pelanggan terdaftar.
                                        <a href="{{ route('admin.users.index') }}" class="font-bold underline">Tambah pelanggan</a>
                                    </p>
                                @else
                                    <p class="mt-1 text-xs font-medium text-[#475569] dark:text-[#D6D3D1]">Pilih nama untuk mengisi WhatsApp, email, dan alamat default. Data invoice tetap bisa disesuaikan.</p>
                                @endif
                            </div>
                        @endisset
                        <div>
                            <label class="block text-sm font-bold mb-1" for="mi-name">Nama Pelanggan *</label>
                            <input id="mi-name" type="text" name="customer_name" required value="{{ old('customer_name') }}"
                                   title="Nama pembeli yang dicetak di invoice dan dikirim ke alamat ini."
                                   placeholder="Nama pelanggan, diisi manual"
                                   class="nb-input w-full px-3 py-2 text-sm @error('customer_name') border-[#991B1B]! @enderror">
                            @error('customer_name')<p class="text-xs font-bold text-[#991B1B] mt-1">{{ $message }}</p>@enderror
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-bold mb-1" for="mi-wa">No. WhatsApp *</label>
                                <input id="mi-wa" type="text" name="customer_whatsapp" required value="{{ old('customer_whatsapp') }}"
                                       title="Nomor tujuan tombol kirim invoice via WhatsApp. Format 08... atau 62..."
                                       placeholder="08..."
                                       class="nb-input w-full px-3 py-2 text-sm num @error('customer_whatsapp') border-[#991B1B]! @enderror">
                                @error('customer_whatsapp')<p class="text-xs font-bold text-[#991B1B] mt-1">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-bold mb-1" for="mi-email">Email</label>
                                <input id="mi-email" type="email" name="customer_email" value="{{ old('customer_email') }}"
                                       title="Opsional — hanya arsip, invoice dikirim via WhatsApp."
                                       placeholder="Opsional"
                                       class="nb-input w-full px-3 py-2 text-sm">
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-bold mb-1" for="mi-address">Alamat *</label>
                            <textarea id="mi-address" name="customer_address" rows="2" required
                                      title="Alamat lengkap tujuan pengiriman; dipakai untuk hitung ongkir."
                                      placeholder="Alamat lengkap pelanggan"
                                      class="nb-input w-full px-3 py-2 text-sm @error('customer_address') border-[#991B1B]! @enderror">{{ old('customer_address') }}</textarea>
                            <p class="text-xs font-medium text-[#475569] dark:text-[#D6D3D1] mt-1">Wajib diisi, dipakai untuk hitung ongkir.</p>
                            @error('customer_address')<p class="text-xs font-bold text-[#991B1B] mt-1">{{ $message }}</p>@enderror
                        </div>
                    </div>

                    <div class="space-y-3.5">
                        <h2 class="text-[11px] font-black text-[#475569] dark:text-[#D6D3D1] uppercase tracking-[0.12em]">Pengiriman dan Biaya</h2>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="col-span-2 sm:col-span-1">
                                <label class="block text-sm font-bold mb-1" for="mi-city">Kota Tujuan</label>
                                <select id="mi-city" name="shipping_city" x-model="city"
                                        @change="onCityChange()"
                                        title="Kota tujuan paket; menentukan daftar ongkir."
                                        class="nb-input w-full px-3 py-2 text-sm font-bold">
                                    <option value="">Pilih kota</option>
                                    <template x-for="c in cities" :key="c">
                                        <option :value="c" x-text="c" :selected="c === {{ Js::from(old('shipping_city', '')) }}"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="col-span-2 sm:col-span-1">
                                <label class="block text-sm font-bold mb-1" for="mi-district">Kecamatan</label>
                                <select id="mi-district" name="shipping_district" x-model="district"
                                        @change="onDistrictChange()" :disabled="!districts.length"
                                        title="Kecamatan tujuan; aktif setelah kota dipilih."
                                        class="nb-input w-full px-3 py-2 text-sm font-bold disabled:opacity-60">
                                    <option value="">Pilih kecamatan</option>
                                    <template x-for="d in districts" :key="d">
                                        <option :value="d" x-text="d" :selected="d === {{ Js::from(old('shipping_district', '')) }}"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="col-span-2 sm:col-span-1">
                                <label class="block text-sm font-bold mb-1" for="mi-village">Kelurahan</label>
                                <select id="mi-village" name="shipping_village" x-model="village"
                                        :disabled="!villages.length"
                                        title="Kelurahan tujuan; aktif setelah kecamatan dipilih."
                                        class="nb-input w-full px-3 py-2 text-sm font-bold disabled:opacity-60">
                                    <option value="">Pilih kelurahan</option>
                                    <template x-for="v in villages" :key="v">
                                        <option :value="v" x-text="v" :selected="v === {{ Js::from(old('shipping_village', '')) }}"></option>
                                    </template>
                                </select>
                            </div>
                            <div class="col-span-2 sm:col-span-1">
                                <label class="block text-sm font-bold mb-1" for="mi-weight">
                                    Berat (kg)
                                    <span class="text-[11px] font-medium text-[#475569] dark:text-[#D6D3D1]"
                                          x-text="weightManual ? '(manual)' : '(otomatis dari item)'"></span>
                                </label>
                                <div class="flex gap-2">
                                    <input id="mi-weight" type="number" min="0.1" max="100" step="0.01" name="weight"
                                           x-model.number="weight" @input="onWeightInput(); city && fetchQuotes()"
                                           title="Total berat paket; dasar perhitungan ongkir."
                                           class="nb-input flex-1 min-w-0 px-3 py-2 text-sm num">
                                    <button type="button" @click="weightManual = false; syncWeight(); fetchQuotes()"
                                            x-show="weightManual" x-cloak
                                            class="nb-btn px-3 py-2 text-sm bg-white text-[#141414] shrink-0"
                                            title="Kembalikan berat ke hitungan otomatis dari item">
                                        Auto
                                    </button>
                                    <button type="button" @click="fetchQuotes()" :disabled="quoting || !city"
                                            title="Ambil daftar harga ongkir semua ekspedisi"
                                            class="nb-btn px-3 py-2 text-sm bg-[#FFC800] text-[#141414] shrink-0">
                                        <span x-text="quoting ? 'Mencari...' : 'Cek Ongkir'">Cek Ongkir</span>
                                    </button>
                                </div>
                                <p class="text-[11px] font-medium text-[#475569] dark:text-[#D6D3D1] mt-1"
                                   x-text="'Total berat item: ' + autoWeight().toLocaleString('id-ID') + ' kg'"></p>
                            </div>
                        </div>

                        <div x-show="quoteError" x-cloak class="text-xs font-bold text-[#991B1B] bg-[#FEE2E2] border-2 border-[#141414] rounded-[8px] px-3 py-2" x-text="quoteError"></div>

                        <div x-show="quotes.length" x-cloak>
                            <p class="text-xs font-black uppercase tracking-wider text-[#475569] dark:text-[#D6D3D1] mb-1.5">Pilih ekspedisi</p>
                            <div class="border-2 border-[#141414] dark:border-[#FAF6EF] rounded-[10px] overflow-hidden divide-y divide-[#141414]/15 dark:divide-[#FAF6EF]/15 max-h-52 overflow-y-auto" role="radiogroup" aria-label="Pilihan ekspedisi">
                                <template x-for="q in quotes" :key="q.code">
                                    <button type="button" @click="pickQuote(q)" role="radio" :aria-checked="selectedCourier === q.code"
                                            :class="selectedCourier === q.code
                                                ? 'bg-[#FFC800] ring-2 ring-inset ring-[#141414]'
                                                : 'bg-white dark:bg-[#1E1E1E] hover:bg-[#FAF6EF]'"
                                            class="w-full flex items-center justify-between gap-3 px-3 py-2.5 text-left min-h-[52px]">
                                        <span class="min-w-0 flex items-center gap-2">
                                            <span class="shrink-0 w-5 h-5 rounded-full border-2 border-[#141414] flex items-center justify-center"
                                                  :class="selectedCourier === q.code ? 'bg-[#141414]' : 'bg-transparent'">
                                                <svg x-show="selectedCourier === q.code" class="w-3 h-3 text-[#FFC800]" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                    <path fill-rule="evenodd" d="M16.7 5.3a1 1 0 0 1 0 1.4l-7.5 7.5a1 1 0 0 1-1.4 0L3.3 9.7a1 1 0 1 1 1.4-1.4l3.8 3.8 6.8-6.8a1 1 0 0 1 1.4 0Z" clip-rule="evenodd" />
                                                </svg>
                                            </span>
                                            <span class="min-w-0">
                                                <span class="block text-sm font-black truncate" x-text="q.name"></span>
                                                <span class="block text-[11px] font-bold text-[#475569]" x-text="(q.type_label || '') + (q.etd ? ' · ' + q.etd : '')"></span>
                                            </span>
                                        </span>
                                        <span class="shrink-0 text-right">
                                            <span class="block text-sm font-black num" x-text="q.price_formatted || q.message"></span>
                                            <span class="block text-[10px] font-bold uppercase tracking-wide"
                                                  :class="selectedCourier === q.code ? 'text-[#141414]' : 'text-transparent'">Terpilih</span>
                                        </span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-bold mb-1" for="mi-method">Ekspedisi</label>
                                <input id="mi-method" type="text" name="shipping_method" x-model="shipMethod" value="{{ old('shipping_method') }}" placeholder="mis. JNE Reguler"
                                       title="Nama kurir yang dicetak di invoice; terisi dari pilihan ongkir."
                                       class="nb-input w-full px-3 py-2 text-sm">
                                <p class="text-[11px] font-medium text-[#475569] mt-1">Terisi otomatis, bisa diubah manual.</p>
                            </div>
                            <div>
                                <label class="block text-sm font-bold mb-1" for="mi-cost">Ongkir</label>
                                <input id="mi-cost" type="number" min="0" name="shipping_cost" x-model.number="shipping" value="{{ old('shipping_cost', 0) }}"
                                       title="Biaya kirim yang dibayar pelanggan; terisi dari pilihan ongkir."
                                       class="nb-input w-full px-3 py-2 text-sm num">
                            </div>
                            <div x-show="mode === 'deposit'" x-cloak>
                                <label class="block text-sm font-bold mb-1" for="mi-dp">
                                    Total DP
                                    <span class="text-[11px] font-medium text-[#475569]" x-text="itemDeposit() > 0 ? '(DP/unit × Qty)' : ''"></span>
                                </label>
                                <p class="text-[11px] font-medium text-[#475569] dark:text-[#D6D3D1] mb-1">DP = deposit uang muka. Sisanya tercatat sebagai Sisa Bayar.</p>

                                {{-- Nilai yang dikirim ke server: total DP semua unit. --}}
                                <input type="hidden" name="down_payment" :value="dpAmt">

                                {{-- Kalau ada DP/unit -> tampilkan total otomatis (read-only). --}}
                                <div x-show="itemDeposit() > 0" class="nb-input w-full px-3 py-2 text-sm num bg-[#F1F5F9] dark:bg-[#2e323b]"
                                     x-text="formatRp(dpAmt)"></div>

                                {{-- Fallback manual untuk invoice tanpa DP/unit. --}}
                                <input x-show="itemDeposit() === 0" id="mi-dp" type="number" min="0" x-model.number="manualDp" :disabled="paidNow"
                                       placeholder="0 = tanpa deposit"
                                       class="nb-input w-full px-3 py-2 text-sm num disabled:opacity-50">
                                @error('down_payment')<p class="text-xs font-bold text-[#991B1B] mt-1">{{ $message }}</p>@enderror
                            </div>
                        </div>
                        <div>
                            <label class="block text-sm font-bold mb-1" for="mi-notes">Catatan untuk pelanggan</label>
                            <textarea id="mi-notes" name="customer_notes" rows="2"
                                      class="nb-input w-full px-3 py-2 text-sm">{{ old('customer_notes') }}</textarea>
                        </div>
                        <div>
                            <label class="block text-sm font-bold mb-1" for="mi-admin">Catatan internal (admin)</label>
                            <textarea id="mi-admin" name="admin_notes" rows="2"
                                      class="nb-input w-full px-3 py-2 text-sm">{{ old('admin_notes') }}</textarea>
                        </div>
                    </div>
                </div>

                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="text-[11px] font-black text-[#475569] dark:text-[#D6D3D1] uppercase tracking-[0.12em]">Item</h2>
                        <button type="button" @click="addItem()"
                                title="Tambah baris barang baru ke invoice"
                                class="nb-btn px-3 py-2 text-sm bg-[#FFC800] text-[#141414]">
                            <x-icon name="plus" class="w-4 h-4" /> Tambah Item
                        </button>
                    </div>

                    <div class="hidden lg:grid grid-cols-12 gap-2 px-1 text-[11px] font-black text-[#475569] dark:text-[#D6D3D1] uppercase tracking-wider">
                        <div class="col-span-2" title="Brand dulu, lalu nama barang. Boleh dikosongkan.">Brand / Produk</div>
                        <div class="col-span-1" title="Satuan barang, mis. pcs, pasang, box.">Satuan</div>
                        <div class="col-span-1" title="Ready = stok ada. PO = pre-order, kirim menyusul.">Status</div>
                        <div class="col-span-1 text-center" title="Jumlah unit yang dibeli.">Qty</div>
                        <div class="col-span-2 text-right" title="Harga jual per unit.">Harga</div>
                        <div class="col-span-2 text-right" title="Deposit per unit; dikalikan qty otomatis.">DP/unit</div>
                        <div class="col-span-1 text-right" title="Fee jastip per unit; dikalikan qty otomatis.">Fee/unit</div>
                        <div class="col-span-1 text-right" title="Harga × Qty untuk baris ini.">Subtotal</div>
                        <div class="col-span-1"></div>
                    </div>

                    <div class="space-y-3">
                        <template x-for="(item, idx) in items" :key="item.key">
                            <div class="grid grid-cols-12 gap-2 items-start border-2 border-[#141414]/15 dark:border-[#FAF6EF]/15 rounded-[10px] p-2.5">
                                <div class="col-span-12 sm:col-span-6 lg:col-span-2 relative">
                                    <span class="lg:hidden text-[11px] font-black uppercase text-[#475569]">Brand / Produk *</span>
                                {{-- Brand disimpan terpisah dari nama produk, supaya
                                     invoice bisa menampilkan brand lebih dulu tanpa
                                     menebak dari teks nama. --}}
                                <input type="text" :name="`items[${idx}][product_brand]`" x-model="item.brand"
                                       placeholder="Brand (opsional)" autocomplete="off"
                                       title="Merek barang, dicetak sebelum nama produk di invoice."
                                       class="nb-input w-full px-3 py-2 text-sm mb-1.5">
                                <input type="text" :name="`items[${idx}][product_name]`" x-model="item.name"
                                       @input.debounce.400ms="searchProduct(idx)" @click.away="item.open = false"
                                       @focus="item.suggestions.length && (item.open = true)"
                                       placeholder="Nama barang *" autocomplete="off" required
                                       title="Nama barang; mulai mengetik untuk mencari produk yang sudah tersimpan."
                                       class="nb-input w-full px-3 py-2 text-sm">
                                    <div x-show="item.open && (item.loading || item.suggestions.length)" x-cloak
                                         class="absolute z-20 mt-1 w-full bg-white dark:bg-[#1E1E1E] border-2 border-[#141414] dark:border-[#FAF6EF] rounded-[8px] overflow-hidden max-h-48 overflow-y-auto" style="box-shadow: 3px 3px 0 #141414">
                                        <div x-show="item.loading" class="flex items-center gap-2 px-3 py-2 text-sm font-bold text-[#475569]">
                                            <x-spinner /> Mencari produk...
                                        </div>
                                        <template x-for="s in item.suggestions" :key="s.id">
                                            <button type="button" @click="pickProduct(idx, s)"
                                                    class="w-full text-left px-3 py-2.5 text-sm font-bold hover:bg-[#FFF7D6] min-h-[44px]">
                                                <span x-text="s.display_name || s.name"></span>
                                                <span class="text-[#475569] num" x-text="' · ' + formatRp(s.price)"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                                <div class="col-span-4 sm:col-span-2 lg:col-span-1">
                                    <span class="lg:hidden text-[11px] font-black uppercase text-[#475569]">Satuan</span>
                                    <input type="text" :name="`items[${idx}][unit]`" x-model="item.unit" placeholder="pcs"
                                           title="Satuan barang, mis. pcs, pasang, box."
                                           class="nb-input w-full px-3 py-2 text-sm">
                                </div>
                                <div class="col-span-8 sm:col-span-4 lg:col-span-1">
                                    <span class="lg:hidden text-[11px] font-black uppercase text-[#475569]">Status</span>
                                    <select :name="`items[${idx}][status]`" x-model="item.status"
                                            title="Ready = barang sudah ada di tangan. PO = pre-order, barang masih dipesan dan dikirim menyusul."
                                            aria-label="Status barang: Ready = sudah tangan, PO = pre-order (dikirim menyusul)"
                                            class="nb-input w-full px-2 py-2 text-sm font-bold">
                                        <option value="ready">Ready</option>
                                        <option value="po">PO</option>
                                    </select>
                                    <p class="mt-0.5 text-[10px] font-medium text-[#475569] dark:text-[#D6D3D1] leading-snug"
                                       title="Ready = barang sudah ada di tangan. PO = pre-order, barang masih dipesan dan dikirim menyusul.">
                                        <span class="hidden lg:block">Ready = stok ada · PO = pre-order (kirim menyusul)</span>
                                        <span class="lg:hidden">Ready = stok ada. PO = pre-order, kirim menyusul.</span>
                                    </p>
                                </div>
                                <div class="col-span-4 sm:col-span-2 lg:col-span-1">
                                    <span class="lg:hidden text-[11px] font-black uppercase text-[#475569]">Qty *</span>
                                    <input type="number" min="1" :name="`items[${idx}][quantity]`" x-model.number="item.qty" @input="recalcShipping()" required
                                           title="Jumlah unit yang dibeli; dikalikan harga untuk subtotal."
                                           class="nb-input w-full px-2 py-2 text-sm text-center num">
                                </div>
                                <div class="col-span-8 sm:col-span-4 lg:col-span-2">
                                    <span class="lg:hidden text-[11px] font-black uppercase text-[#475569]">Harga *</span>
                                    <input type="number" min="0" :name="`items[${idx}][product_price]`" x-model.number="item.price" required
                                           title="Harga jual per unit yang dilihat pelanggan."
                                           class="nb-input w-full px-3 py-2 text-sm text-right num">
                                </div>
                                {{-- Deposit per unit — dikalikan qty otomatis. Label mobile menjelaskan ini. --}}
                                <div class="col-span-6 sm:col-span-4 lg:col-span-2">
                                    <span class="lg:hidden text-[11px] font-black uppercase text-[#475569]">DP/unit</span>
                                    <input type="number" min="0" :name="`items[${idx}][deposit]`" x-model.number="item.deposit"
                                           placeholder="0"
                                           title="Deposit per unit — dikalikan qty otomatis. Uang muka yang dibayar pelanggan."
                                           class="nb-input w-full px-3 py-2 text-sm text-right num">
                                    {{-- Tampilkan perhitungan DP/unit × qty supaya total per item jelas. --}}
                                    <div x-show="item.deposit > 0"
                                         class="mt-0.5 text-[10px] font-bold text-[#166534] text-right num"
                                             x-text="formatRp(item.deposit) + ' × ' + item.qty + ' = ' + formatRp(item.deposit * item.qty) + ' total DP'"></div>
                                </div>
                                {{-- Fee per unit — dikalikan qty otomatis. Di bawah kolom
                                     fee/unit, supaya tidak membingungkan bahwa input adalah
                                     total per barang, bukan per baris. --}}
                                <div class="col-span-6 sm:col-span-2 lg:col-span-1">
                                    <span class="lg:hidden text-[11px] font-black uppercase text-[#475569]">Fee/unit</span>
                                    <input type="number" min="0" :name="`items[${idx}][fee]`" x-model.number="item.fee"
                                           placeholder="0" title="Fee jastip per unit — dikalikan qty otomatis; keuntungan admin"
                                           class="nb-input w-full px-2 py-2 text-sm text-right num">
                                    <div x-show="item.fee > 0"
                                         class="mt-0.5 text-[10px] font-bold text-[#92400E] text-right num"
                                         x-text="formatRp(item.fee) + ' × ' + item.qty + ' = ' + formatRp(item.fee * item.qty)"></div>
                                </div>
                                <div class="col-span-4 sm:col-span-2 lg:col-span-1 text-sm font-black text-right py-2.5 num" x-text="formatRp(lineTotal(item))"></div>
                                <div class="col-span-2 sm:col-span-1 lg:col-span-1 text-right">
                                    <button type="button" @click="removeItem(idx)" x-show="items.length > 1"
                                            class="inline-flex items-center justify-center w-11 h-11 text-[#991B1B]" aria-label="Hapus item" title="Hapus item">
                                        <x-icon name="trash" class="w-4 h-4" />
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="flex justify-end pt-1">
                    <div class="w-full sm:w-80 text-sm border-2 border-[#141414] dark:border-[#FAF6EF] rounded-[10px] overflow-hidden bg-white dark:bg-[#1E1E1E]">
                        <div class="p-4 space-y-1.5">
                            <div class="flex justify-between"><span class="font-bold text-[#475569]">Subtotal</span><span class="font-black num" x-text="formatRp(subtotal())"></span></div>
                            <div class="flex justify-between"><span class="font-bold text-[#475569]">Ongkir</span><span class="font-black num" x-text="formatRp(shipping)"></span></div>
                            <input type="hidden" name="legacy_fee" :value="legacyFee">
                            <div class="mt-3 border-t border-[#E2E8F0] pt-3">
                                <input type="hidden" name="show_fee" value="0">
                                <label class="flex items-start gap-2 cursor-pointer min-h-[44px]" for="mi-show-fee"
                                       title="Kalau dicentang, fee jastip tampil sebagai kolom tersendiri di invoice pelanggan. Kalau tidak, fee sudah menyatu dengan harga.">
                                    <input id="mi-show-fee" type="checkbox" name="show_fee" value="1"
                                           x-model="showFeeToCustomer" class="mt-1 w-4 h-4 accent-[#FFC800]">
                                    <span class="text-xs font-bold text-[#475569] dark:text-[#D6D3D1]">Tampilkan fee di invoice pelanggan</span>
                                </label>
                            </div>
                            <div class="flex justify-between" x-show="legacyFee > 0">
                                <span class="font-bold text-[#475569]">Fee lama (belum dialokasikan ke item)</span>
                                <span class="font-black num" x-text="formatRp(legacyFee)"></span>
                            </div>
                            <div class="flex justify-between" x-show="feeTotal() > 0">
                                <span class="font-bold text-[#475569]">
                                    Total Fee Jastip
                                    <span class="text-[10px] font-medium" x-show="!showFeeToCustomer">(internal)</span>
                                </span>
                                <span class="font-black num" x-text="formatRp(feeTotal())"></span>
                            </div>
                            <div class="flex justify-between" x-show="itemDeposit() > 0 && !paidNow" x-cloak>
                                <span class="font-bold text-[#475569]">
                                    Total DP
                                    <span class="text-[10px] font-medium">(DP/unit × Qty)</span>
                                </span>
                                <span class="font-black text-[#166534] num" x-text="formatRp(itemDeposit())"></span>
                            </div>
                            <div class="flex justify-between" x-show="manualDp > 0 && itemDeposit() === 0 && !paidNow" x-cloak>
                                <span class="font-bold text-[#475569]">Deposit</span>
                                <span class="font-black text-[#166534] num" x-text="formatRp(manualDp)"></span>
                            </div>
                            <div class="flex justify-between border-t border-[#E2E8F0] pt-1.5 mt-1" x-show="dpAmt > 0 && !paidNow" x-cloak>
                                <span class="font-bold text-[#475569]">Sisa setelah deposit</span>
                                <span class="font-black text-[#92400E] num" x-text="formatRp(remaining())"></span>
                            </div>
                        </div>
                        <div class="nb-money-strip px-4 py-3 space-y-1">
                            <div class="flex items-center justify-between">
                                <span class="text-sm font-black uppercase tracking-wide">Total</span>
                                <span class="text-lg font-black num" x-text="formatRp(total())"></span>
                            </div>
                            <div class="flex items-center justify-between" x-show="dpAmt > 0 && !paidNow" x-cloak>
                                <span class="text-xs font-black uppercase tracking-wide">Sisa Bayar</span>
                                <span class="text-base font-black num" x-text="formatRp(remaining())"></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3">
            <label class="flex items-center gap-2 cursor-pointer min-h-[44px]" @if($isEdit) hidden @endif>
                <input type="checkbox" name="mark_paid" value="1" x-model="paidNow" class="w-5 h-5 accent-[#FFC800]">
                <span class="text-sm font-bold">Tandai sudah lunas</span>
            </label>
            <div class="flex items-center justify-end gap-2">
                @if($cancel === 'modal')
                    <button type="button" @click="$dispatch('close-manual-invoice')" class="nb-btn px-4 py-2 text-sm bg-white dark:bg-[#1E1E1E]">Batal</button>
                @else
                    <a href="{{ route('admin.invoices.index') }}" class="nb-btn px-4 py-2 text-sm bg-white dark:bg-[#1E1E1E]">Batal</a>
                @endif
                <button type="submit" :disabled="saving"
                        class="nb-btn px-6 py-2.5 bg-[#FFC800] text-[#141414]">
                    <x-spinner x-show="saving" x-cloak />
                    <span data-label="{{ $submitLabel }}"
                          x-text="saving ? 'Menyimpan...' : $el.dataset.label">{{ $submitLabel }}</span>
                </button>
            </div>
        </div>
    </form>
