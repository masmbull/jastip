@extends('layouts.admin')
@section('title', 'Pengaturan | ' . setting('brand_name'))

@section('content')
@php
    $settingsSections = [
        ['branding', 'Brand'],
        ['media', 'Logo'],
        ['colors', 'Warna'],
        ['contact', 'Kontak'],
        ['site', 'Situs'],
        ['seo', 'SEO'],
        ['business', 'Bisnis'],
        ['payment', 'QRIS'],
        ['bank', 'Rekening'],
    ];
@endphp
<div class="space-y-5" x-data="{ activeSection: 'branding' }"
     x-init="
        const ids = {{ Js::from(collect($settingsSections)->pluck(0)->values()) }};
        const io = new IntersectionObserver((entries) => {
            const visible = entries.filter(e => e.isIntersecting).sort((a,b) => b.intersectionRatio - a.intersectionRatio)[0];
            if (visible?.target?.id) activeSection = visible.target.id.replace('settings-', '');
        }, { rootMargin: '-20% 0px -55% 0px', threshold: [0.15, 0.4] });
        ids.forEach(id => { const el = document.getElementById('settings-' + id); if (el) io.observe(el); });
     ">
    <x-page-header title="Pengaturan" subtitle="Identitas brand, kontak, pembayaran, dan konfigurasi toko." class="animate-fade-up">
        <x-btn as="a" :href="route('home')" target="_blank" variant="ghost" icon="external-link">Lihat Toko</x-btn>
    </x-page-header>

    @if($errors->any())
        <div id="settings-errors" role="alert" tabindex="-1"
             class="rounded-[8px] border-2 border-[#991B1B] bg-[#FEE2E2] px-4 py-3 text-sm text-[#7F1D1D] dark:bg-[#7F1D1D] dark:text-[#FECACA] dark:border-[#FAF6EF]">
            <p class="font-bold flex items-center gap-2"><x-icon name="warning" class="h-5 w-5" stroke="2" /> Pengaturan belum disimpan. Periksa pesan berikut:</p>
            <ul class="mt-2 list-inside list-disc space-y-1">
                @foreach($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <nav aria-label="Bagian pengaturan" class="sticky top-0 z-20 -mx-4 overflow-x-auto border-y-2 border-[#141414] bg-[#FAF6EF] px-4 py-2 dark:border-[#FAF6EF] dark:bg-[#121212] sm:mx-0 sm:rounded-[10px] sm:border-2">
        <div class="flex w-max min-w-full gap-2">
            @foreach($settingsSections as [$id, $label])
                <a href="#settings-{{ $id }}"
                   @click="activeSection = '{{ $id }}'"
                   :class="activeSection === '{{ $id }}'
                        ? 'bg-[#FFC800] text-[#141414] border-[#141414] shadow-[2px_2px_0_#141414]'
                        : 'bg-white dark:bg-[#1E1E1E] text-[#141414] dark:text-[#FAF6EF] border-[#141414]/30 dark:border-[#FAF6EF]/30 hover:border-[#141414] dark:hover:border-[#FAF6EF]'"
                   class="inline-flex min-h-[44px] items-center whitespace-nowrap rounded-[8px] border-2 px-3 text-sm font-bold transition-colors touch-manipulation">
                    {{ $label }}
                </a>
            @endforeach
        </div>
    </nav>

    <a href="{{ route('admin.admins.index') }}"
       class="nb-card nb-card-lift flex items-center justify-between gap-3 p-4 text-sm font-bold text-[#141414] dark:text-[#FAF6EF] animate-fade-up">
        <span class="flex items-center gap-3 min-w-0">
            <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-[8px] border-2 border-[#141414] bg-[#FFC800] text-[#141414] dark:border-[#FAF6EF]">
                <x-icon name="shield-check" class="w-5 h-5" stroke="2" />
            </span>
            <span class="min-w-0">
                Kelola Admin dan kata sandi
                <span class="block font-medium text-[#475569] dark:text-[#A8A29E]">Akun yang bisa masuk panel ini</span>
            </span>
        </span>
        <x-icon name="arrow-right" class="w-5 h-5 shrink-0" stroke="2" />
    </a>

    <form id="settings-form" data-settings-form method="POST" action="{{ route('admin.settings.update') }}" enctype="multipart/form-data" class="space-y-5">
        @csrf

        <div class="nb-card sticky top-[58px] z-10 flex flex-col gap-3 bg-white p-4 dark:bg-[#1E1E1E] sm:flex-row sm:items-center sm:justify-between animate-fade-up">
            <p id="settings-save-status" role="status" aria-live="polite" class="flex items-center gap-2 text-sm font-semibold text-[#475569] dark:text-[#D6D3D1]">
                <span id="settings-dirty-dot" class="settings-dirty-dot hidden h-2.5 w-2.5 shrink-0 rounded-full bg-[#FFC800] ring-2 ring-[#141414]" aria-hidden="true"></span>
                <span data-status-text>Semua perubahan sudah disimpan.</span>
            </p>
            <x-btn type="submit" class="settings-submit min-h-[44px] w-full sm:w-auto" icon="check">
                <span data-submit-label>Simpan Pengaturan</span>
            </x-btn>
        </div>

        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">

            {{-- ═══ Branding ═══ --}}
            <x-card id="settings-branding" class="scroll-mt-32 animate-fade-up lg:col-span-2" style="animation-delay: 120ms">
                <x-admin-section-title icon="store" title="Branding" />
                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <x-settings-field for="setting-brand-name" icon="store" label="Nama Brand">
                        <input id="setting-brand-name" type="text" name="brand_name" value="{{ old('brand_name', setting('brand_name')) }}"
                               class="nb-input w-full">
                    </x-settings-field>
                    <x-settings-field for="setting-brand-tagline" icon="tag" label="Tagline">
                        <input id="setting-brand-tagline" type="text" name="brand_tagline" value="{{ old('brand_tagline', setting('brand_tagline')) }}"
                               class="nb-input w-full">
                    </x-settings-field>
                    <x-settings-field for="setting-brand-owner" icon="user" label="Pemilik Brand">
                        <input id="setting-brand-owner" type="text" name="brand_owner" value="{{ old('brand_owner', setting('brand_owner')) }}"
                               class="nb-input w-full">
                    </x-settings-field>
                </div>
            </x-card>

            {{-- ═══ Logo & Favicon ═══ --}}
            <x-card id="settings-media" class="scroll-mt-32 animate-fade-up lg:col-span-2" style="animation-delay: 140ms">
                <x-admin-section-title icon="photo" title="Logo dan Favicon" />
                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <div>
                        <x-settings-field for="setting-brand-logo" icon="photo" label="Logo"
                                          hint="PNG, JPG, SVG, GIF, WEBP, atau ICO. Disarankan PNG transparan 200×60px. Maks. 10 MB.">
                            <input id="setting-brand-logo" type="file" name="brand_logo" accept="image/png,image/jpeg,image/svg+xml,image/gif,image/webp,image/x-icon"
                                   class="nb-input w-full">
                            @error('brand_logo')
                                <p role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                            @enderror
                            @if(setting('brand_logo'))
                                @if($mediaStatus['brand_logo']['public'] ?? false)
                                    <div data-image-preview="brand_logo" class="mt-2 flex items-center gap-3 rounded-[8px] border-2 border-dashed border-[#E2E8F0] dark:border-[#404854] p-2">
                                        <img data-preview-image src="{{ media_url(setting('brand_logo')) }}" class="h-12 w-auto rounded" alt="Pratinjau logo">
                                        <p data-preview-label class="text-xs text-[#64748B] dark:text-[#cbd5e1]">Logo saat ini</p>
                                    </div>
                                @else
                                    <p data-media-warning role="status" class="mt-2 text-sm text-[#991B1B] dark:text-red-300">
                                        @if($mediaStatus['brand_logo']['stored'] ?? false)
                                            File logo ada, tetapi belum bisa diakses publik. Jalankan perbaikan storage melalui deploy terbaru.
                                        @else
                                            File logo tidak ditemukan di server. Upload ulang logo.
                                        @endif
                                    </p>
                                    <div data-image-preview="brand_logo" class="mt-2 hidden items-center gap-3">
                                        <img data-preview-image class="h-12 w-auto rounded" alt="Pratinjau logo yang dipilih">
                                        <p data-preview-label class="text-xs text-[#64748B] dark:text-[#cbd5e1]"></p>
                                    </div>
                                @endif
                            @else
                                <div data-image-preview="brand_logo" class="mt-2 hidden items-center gap-3">
                                    <img data-preview-image class="h-12 w-auto rounded" alt="Pratinjau logo yang dipilih">
                                    <p data-preview-label class="text-xs text-[#64748B] dark:text-[#cbd5e1]"></p>
                                </div>
                            @endif
                        </x-settings-field>
                    </div>
                    <div>
                        <x-settings-field for="setting-brand-favicon" icon="bolt" label="Favicon"
                                          hint="32×32px atau 16×16px, PNG. Maks. 10 MB.">
                            <input id="setting-brand-favicon" type="file" name="brand_favicon" accept="image/png,image/jpeg,image/svg+xml,image/gif,image/webp,image/x-icon"
                                   class="nb-input w-full">
                            @error('brand_favicon')
                                <p role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                            @enderror
                            @if(setting('brand_favicon'))
                                @if($mediaStatus['brand_favicon']['public'] ?? false)
                                    <div data-image-preview="brand_favicon" class="mt-2 flex items-center gap-3 rounded-[8px] border-2 border-dashed border-[#E2E8F0] dark:border-[#404854] p-2">
                                        <img data-preview-image src="{{ media_url(setting('brand_favicon')) }}" class="h-6 w-auto rounded" alt="Pratinjau favicon">
                                        <p data-preview-label class="text-xs text-[#64748B] dark:text-[#cbd5e1]">Favicon saat ini</p>
                                    </div>
                                @else
                                    <p data-media-warning role="status" class="mt-2 text-sm text-red-700 dark:text-red-300">Favicon tidak dapat diakses dari penyimpanan publik. Unggah file baru.</p>
                                    <div data-image-preview="brand_favicon" class="mt-2 hidden items-center gap-3">
                                        <img data-preview-image class="h-6 w-auto rounded" alt="Pratinjau favicon yang dipilih">
                                        <p data-preview-label class="text-xs text-[#64748B] dark:text-[#cbd5e1]"></p>
                                    </div>
                                @endif
                            @else
                                <div data-image-preview="brand_favicon" class="mt-2 hidden items-center gap-3">
                                    <img data-preview-image class="h-6 w-auto rounded" alt="Pratinjau favicon yang dipilih">
                                    <p data-preview-label class="text-xs text-[#64748B] dark:text-[#cbd5e1]"></p>
                                </div>
                            @endif
                        </x-settings-field>
                    </div>
                </div>
            </x-card>

            {{-- ═══ Warna ═══ --}}
            <x-card id="settings-colors" class="scroll-mt-32 animate-fade-up" style="animation-delay: 160ms">
                <x-admin-section-title icon="tag" title="Warna Brand" />
                @php
                    $brandColors = [
                        ['key' => 'primary_color', 'label' => 'Warna Teks Utama', 'fallback' => '#141414'],
                        ['key' => 'secondary_color', 'label' => 'Warna Teks Sekunder', 'fallback' => '#64748B'],
                        ['key' => 'accent_color', 'label' => 'Warna Aksen', 'fallback' => '#FFC800'],
                    ];
                @endphp
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    @foreach ($brandColors as $color)
                        @php
                            $value = (string) old($color['key'], setting($color['key'], $color['fallback']));
                            if (! preg_match('/^#[0-9A-Fa-f]{6}$/', $value)) {
                                $value = $color['fallback'];
                            }
                        @endphp
                        <div>
                            <label for="{{ $color['key'] }}" class="mb-1.5 flex items-center gap-1.5 text-sm font-bold text-[#334155] dark:text-[#CBD5E1]">
                                <x-icon name="tag" class="h-4 w-4 text-[#141414] dark:text-[#FFC800]" stroke="2" />
                                {{ $color['label'] }}
                            </label>
                            <div class="flex items-center gap-3">
                                <input type="color" id="{{ $color['key'] }}" name="{{ $color['key'] }}"
                                       value="{{ $value }}"
                                       class="h-12 w-12 shrink-0 cursor-pointer rounded-[8px] border-2 border-[#141414] dark:border-[#FAF6EF]"
                                       onchange="this.nextElementSibling.style.borderLeftColor = this.value; this.nextElementSibling.textContent = this.value.toUpperCase()">
                                {{-- Chip pakai border kiri, bukan latar, biar teks hex tetap terbaca
                                     berapa pun warna yang dipilih. --}}
                                <span class="rounded border-2 border-[#E2E8F0] border-l-[10px] border-l-[#141414] px-2 py-2 font-mono text-xs text-[#1E293B] dark:border-[#404854] dark:text-[#f1f5f9]"
                                      style="border-left-color: {{ $value }}">{{ strtoupper($value) }}</span>
                            </div>
                        </div>
                    @endforeach
                </div>
                <p class="mt-3 text-xs text-[#64748B] dark:text-[#cbd5e1]">
                    Ketiga warna ini mengganti warna yang sama di seluruh situs. Teks utama dan sekunder
                    berlaku di mode terang karena mode gelap memakai palet kontrasnya sendiri; aksen
                    berlaku di kedua mode. Pilih warna yang kontras dengan latarnya supaya teks tetap
                    terbaca.
                </p>
            </x-card>

            {{-- ═══ Kontak ═══ --}}
            <x-card id="settings-contact" class="scroll-mt-32 animate-fade-up" style="animation-delay: 180ms">
                <x-admin-section-title icon="phone" title="Kontak" />
                <div class="space-y-4">
                    <x-settings-field for="setting-whatsapp" icon="chat" label="Nomor WhatsApp">
                        <input id="setting-whatsapp" type="tel" name="whatsapp" value="{{ old('whatsapp', setting('whatsapp')) }}"
                               inputmode="tel" autocomplete="tel" maxlength="16"
                               placeholder="Contoh: 628123456789"
                               class="nb-input w-full">
                        @error('whatsapp')
                            <p role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                        <p class="mt-1.5 text-xs text-[#64748B] dark:text-[#cbd5e1]">Format negara+angka tanpa spasi atau dash. Nomor ini tampil sebagai kontak; pengirim pesan mengikuti akun WhatsApp yang sedang login di perangkat admin.</p>
                    </x-settings-field>
                    <x-settings-field for="setting-email" icon="envelope" label="Email">
                        <input id="setting-email" type="email" name="email" value="{{ old('email', setting('email')) }}"
                               class="nb-input w-full">
                        @error('email')
                            <p role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                    </x-settings-field>
                    <x-settings-field for="setting-address" icon="map-pin" label="Alamat">
                        <textarea id="setting-address" name="address" rows="2"
                                  class="nb-input w-full">{{ old('address', setting('address')) }}</textarea>
                    </x-settings-field>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-settings-field for="setting-instagram" icon="photo" label="Instagram">
                            <input id="setting-instagram" type="text" name="instagram" value="{{ old('instagram', setting('instagram')) }}"
                                   placeholder="tanpa @"
                                   class="nb-input w-full">
                        </x-settings-field>
                        <x-settings-field for="setting-tiktok" icon="bolt" label="TikTok">
                            <input id="setting-tiktok" type="text" name="tiktok" value="{{ old('tiktok', setting('tiktok')) }}"
                                   placeholder="username"
                                   class="nb-input w-full">
                        </x-settings-field>
                    </div>
                </div>
            </x-card>

            {{-- ═══ Informasi Situs ═══ --}}
            <x-card id="settings-site" class="scroll-mt-32 animate-fade-up" style="animation-delay: 200ms">
                <x-admin-section-title icon="info" title="Informasi Situs" />
                <x-settings-field for="setting-footer-text" icon="clipboard" label="Teks Footer"
                                  hint="Teks yang muncul di footer halaman depan.">
                    <textarea id="setting-footer-text" name="footer_text" rows="3"
                              class="nb-input w-full">{{ old('footer_text', setting('footer_text')) }}</textarea>
                </x-settings-field>
            </x-card>

            {{-- ═══ SEO ═══ --}}
            <x-card id="settings-seo" class="scroll-mt-32 animate-fade-up" style="animation-delay: 220ms">
                <x-admin-section-title icon="search" title="SEO" />
                <div class="space-y-4">
                    <x-settings-field for="setting-meta-description" icon="clipboard" label="Meta Description"
                                      hint="Deskripsi untuk meta tag dan sosial media preview.">
                        <textarea id="setting-meta-description" name="meta_description" rows="3"
                                  class="nb-input w-full">{{ old('meta_description', setting('meta_description')) }}</textarea>
                    </x-settings-field>
                    <x-settings-field for="setting-meta-keywords" icon="tag" label="Meta Keywords">
                        <input id="setting-meta-keywords" type="text" name="meta_keywords" value="{{ old('meta_keywords', setting('meta_keywords')) }}"
                               placeholder="jastip, nitip, parfum, tumbler"
                               class="nb-input w-full">
                    </x-settings-field>
                </div>
            </x-card>

            {{-- ═══ Pengaturan Bisnis ═══ --}}
            <x-card id="settings-business" class="scroll-mt-32 animate-fade-up" style="animation-delay: 240ms">
                <x-admin-section-title icon="wallet" title="Pengaturan Bisnis" />
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-settings-field for="setting-shipping-cost" icon="truck" label="Biaya Ongkir Default (Rp)"
                                      hint="Ongkir perkiraan di halaman keranjang &amp; produk. Ongkir final dari ekspedisi saat checkout.">
                        <input id="setting-shipping-cost" type="number" name="shipping_cost" value="{{ old('shipping_cost', setting('shipping_cost', 0)) }}"
                               min="0" step="1000" inputmode="numeric"
                               class="nb-input w-full">
                        @error('shipping_cost')
                            <p role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                    </x-settings-field>
                    <x-settings-field for="setting-minimum-order" icon="wallet" label="Minimum Order (Rp)">
                        <input id="setting-minimum-order" type="number" name="minimum_order" value="{{ old('minimum_order', setting('minimum_order', 0)) }}"
                               min="0" step="1000" inputmode="numeric"
                               class="nb-input w-full">
                        @error('minimum_order')
                            <p role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                    </x-settings-field>
                    <div class="sm:col-span-2">
                        <x-settings-field for="setting-global-fee" icon="tag" label="Set Biaya Fee Global (Rp)"
                                          hint="Fee layanan global per produk. Dikenakan ke semua order.">
                            <input id="setting-global-fee" type="number" name="setbiaya_fee" value="{{ old('setbiaya_fee', setting('setbiaya_fee', 0)) }}"
                                   min="0" step="500" inputmode="numeric"
                                   class="nb-input w-full">
                            @error('setbiaya_fee')
                                <p role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                            @enderror
                        </x-settings-field>
                    </div>
                </div>
            </x-card>

            {{-- ═══ Pembayaran QRIS ═══ --}}
            <x-card id="settings-payment" class="scroll-mt-32 animate-fade-up" style="animation-delay: 260ms">
                <x-admin-section-title icon="qr-code" title="Pembayaran QRIS" />
                <div class="grid grid-cols-1 gap-4">
                    <div>
                        <label for="setting-qris-enabled" class="-m-2 flex min-h-[52px] cursor-pointer items-center gap-3 rounded-lg p-2 touch-manipulation transition-colors hover:bg-[#F1F5F9] dark:hover:bg-[#2e323b]">
                            <input type="hidden" name="qris_enabled" value="0">
                            <input id="setting-qris-enabled" type="checkbox" name="qris_enabled" value="1"
                                   @checked((string) old('qris_enabled', setting('qris_enabled', '1')) === '1')
                                   class="h-6 w-6 rounded-[4px] border-2 border-[#141414] accent-[#FFC800]">
                            <span>
                                <span class="block text-sm font-bold text-[#1E293B] dark:text-[#f1f5f9]">Aktifkan Pembayaran QRIS</span>
                                <span class="block text-xs text-[#64748B] dark:text-[#A9B4C4]">Mati = QRIS disembunyikan dari konfirmasi, halaman bayar &amp; cetak invoice. Pelanggan konfirmasi via WhatsApp.</span>
                            </span>
                        </label>
                    </div>
                    <x-settings-field for="setting-qris-image" icon="photo" label="Gambar QRIS (Static QR)"
                                      hint="PNG, JPG, GIF, atau WEBP. Statis, tampil saat checkout. Maks. 10 MB.">
                        <input id="setting-qris-image" type="file" name="qris_image" accept="image/png,image/jpeg,image/gif,image/webp"
                               class="nb-input w-full">
                        @error('qris_image')
                            <p role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                        @if(setting('qris_image'))
                            @if($mediaStatus['qris_image']['public'] ?? false)
                                <div data-image-preview="qris_image" class="mt-2 flex items-center gap-3 rounded-[8px] border-2 border-dashed border-[#E2E8F0] dark:border-[#404854] p-2">
                                    <img data-preview-image src="{{ media_url(setting('qris_image')) }}" class="h-24 w-auto rounded border border-[#E2E8F0] dark:border-[#404854]" alt="Pratinjau QRIS">
                                    <p data-preview-label class="text-xs text-[#64748B] dark:text-[#cbd5e1]">QRIS saat ini</p>
                                </div>
                            @else
                                <p data-media-warning role="status" class="mt-2 text-sm text-[#991B1B] dark:text-red-300">
                                    @if($mediaStatus['qris_image']['stored'] ?? false)
                                        File QRIS ada, tetapi belum bisa diakses publik. Jalankan perbaikan storage melalui deploy terbaru.
                                    @else
                                        File QRIS tidak ditemukan di server. Upload ulang gambar QRIS.
                                    @endif
                                </p>
                                <div data-image-preview="qris_image" class="mt-2 hidden items-center gap-3">
                                    <img data-preview-image class="h-24 w-auto rounded border border-[#E2E8F0] dark:border-[#404854]" alt="Pratinjau QRIS yang dipilih">
                                    <p data-preview-label class="text-xs text-[#64748B] dark:text-[#cbd5e1]"></p>
                                </div>
                            @endif
                        @else
                            <div data-image-preview="qris_image" class="mt-2 hidden items-center gap-3">
                                <img data-preview-image class="h-24 w-auto rounded border border-[#E2E8F0] dark:border-[#404854]" alt="Pratinjau QRIS yang dipilih">
                                <p data-preview-label class="text-xs text-[#64748B] dark:text-[#cbd5e1]"></p>
                            </div>
                        @endif
                    </x-settings-field>

                    {{-- QR yang benar-benar dipindai pelanggan: dibuat dari payload
                         merchant, jadi tetap tampil walau gambar statis belum diupload. --}}
                    @php
                        $qrPreview = qris_qr_data_uri();
                    @endphp
                    @if($qrPreview)
                        <div class="flex flex-wrap items-center gap-3 rounded-[8px] border-2 border-dashed border-[#E2E8F0] dark:border-[#404854] p-2">
                            <img src="{{ $qrPreview }}" alt="Pratinjau QR QRIS"
                                 class="h-28 w-28 rounded border border-[#E2E8F0] dark:border-[#404854] bg-white p-1">
                            <div class="min-w-0">
                                <p class="text-xs font-black uppercase tracking-wide text-[#141414] dark:text-[#FAF6EF]">QR yang tampil di invoice &amp; halaman bayar</p>
                                <p class="mt-1 text-xs text-[#64748B] dark:text-[#cbd5e1]">Dibuat dari payload QRIS merchant. Kalau gambar QRIS diganti, perbarui juga payload-nya.</p>
                            </div>
                        </div>
                    @endif

                    <x-settings-field for="setting-qris-merchant" icon="store" label="Nama Merchant (opsional)"
                                      hint="Teks merchant yang ditampilkan di bawah QRIS.">
                        <input id="setting-qris-merchant" type="text" name="qris_merchant_name" value="{{ old('qris_merchant_name', setting('qris_merchant_name', setting('brand_name'))) }}"
                               placeholder="NITIP DI END"
                               class="nb-input w-full">
                    </x-settings-field>

                    <x-settings-field for="qris_max_amount" icon="wallet" label="Batas Nominal QRIS (Rp)"
                                      hint="Invoice dengan total DI ATAS angka ini hanya menampilkan rekening (QRIS disembunyikan). Default Rp 500.000.">
                        <input id="qris_max_amount" type="number" min="0" step="1000" inputmode="numeric" name="qris_max_amount"
                               value="{{ old('qris_max_amount', setting('qris_max_amount', 500000)) }}"
                               class="nb-input w-full">
                        @error('qris_max_amount')
                            <p role="alert" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                        @enderror
                    </x-settings-field>
                </div>
            </x-card>

            {{-- ═══ Rekening Pembayaran ═══ --}}
            <x-card id="settings-bank" class="scroll-mt-32 animate-fade-up" style="animation-delay: 280ms">
                <x-admin-section-title icon="banknotes" title="Rekening Pembayaran" />

                @php
                    $savedAccounts = json_decode((string) setting('bank_accounts', ''), true);
                    $initialAccounts = old('bank_accounts', is_array($savedAccounts) && $savedAccounts !== [] ? $savedAccounts : bank_accounts());
                @endphp

                <div x-data="bankAccountsEditor({{ Js::from($initialAccounts) }})" class="space-y-3">
                    <template x-for="(row, index) in rows" :key="row.key">
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-end rounded-[10px] border-2 border-[#141414]/15 dark:border-[#FAF6EF]/15 p-3">
                            <div class="sm:col-span-4">
                                <label class="block text-xs font-bold text-[#1E293B] dark:text-[#f1f5f9] mb-1" :for="`bank-${row.key}`">Nama Bank</label>
                                <input :id="`bank-${row.key}`" type="text" x-model="row.bank" :name="`bank_accounts[${index}][bank]`"
                                       placeholder="BCA / SeaBank / BluBCA"
                                       class="nb-input w-full px-3 py-2 text-sm">
                            </div>
                            <div class="sm:col-span-4">
                                <label class="block text-xs font-bold text-[#1E293B] dark:text-[#f1f5f9] mb-1" :for="`rek-${row.key}`">Nomor Rekening</label>
                                <input :id="`rek-${row.key}`" type="text" inputmode="numeric" x-model="row.number" :name="`bank_accounts[${index}][number]`"
                                       placeholder="1234567890"
                                       class="nb-input w-full px-3 py-2 text-sm num">
                            </div>
                            <div class="sm:col-span-3">
                                <label class="block text-xs font-bold text-[#1E293B] dark:text-[#f1f5f9] mb-1" :for="`an-${row.key}`">Atas Nama</label>
                                <input :id="`an-${row.key}`" type="text" x-model="row.name" :name="`bank_accounts[${index}][name]`"
                                       placeholder="Nama pemilik"
                                       class="nb-input w-full px-3 py-2 text-sm">
                            </div>
                            <div class="sm:col-span-1 flex sm:justify-end">
                                <button type="button" @click="remove(index)"
                                        class="inline-flex items-center justify-center w-10 h-10 rounded-[8px] text-[#991B1B] dark:text-[#FECACA] hover:bg-[#FEE2E2] dark:hover:bg-[#7F1D1D]"
                                        aria-label="Hapus rekening">
                                    <x-icon name="trash" class="w-4 h-4" />
                                </button>
                            </div>
                        </div>
                    </template>

                    <button type="button" @click="add()"
                            class="nb-btn px-3 py-2 text-sm bg-white dark:bg-[#262626] text-[#141414] dark:text-[#FAF6EF]">
                        <x-icon name="plus" class="w-4 h-4" /> Tambah Rekening
                    </button>

                    @error('bank_accounts')
                        <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                    @enderror
                    @error('bank_accounts.*.bank')
                        <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                    @enderror
                    @error('bank_accounts.*.number')
                        <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $message }}</p>
                    @enderror
                </div>

                <p class="mt-3 text-xs text-[#64748B] dark:text-[#cbd5e1]">Daftar ini muncul di invoice cetak, gambar WhatsApp, dan halaman pembayaran.</p>
            </x-card>

        </div>

        <div class="flex justify-end pt-1">
            <x-btn type="submit" class="settings-submit min-h-[48px] w-full sm:w-auto" icon="check">
                <span data-submit-label>Simpan Semua Pengaturan</span>
            </x-btn>
        </div>
    </form>
</div>
<script>
    // Repeater rekening: baris dikirim sebagai array bank_accounts[i][...].
    function bankAccountsEditor(initial) {
        let seq = 0;
        const rows = (Array.isArray(initial) ? initial : []).map((row) => ({
            key: ++seq,
            bank: String(row?.bank || ''),
            number: String(row?.number || ''),
            name: String(row?.name || ''),
        }));

        return {
            rows,
            init() { if (!this.rows.length) this.add(); },
            add() { this.rows.push({ key: ++seq, bank: '', number: '', name: '' }); },
            remove(index) { this.rows.splice(index, 1); },
        };
    }

    (() => {
        const form = document.querySelector('[data-settings-form]');
        if (!form) return;

        const status = document.getElementById('settings-save-status');
        const statusText = status?.querySelector('[data-status-text]');
        const dirtyDot = document.getElementById('settings-dirty-dot');
        const submitButtons = form.querySelectorAll('.settings-submit');
        let dirty = false;

        const markDirty = () => {
            dirty = true;
            dirtyDot?.classList.remove('hidden');
            if (statusText) statusText.textContent = 'Ada perubahan yang belum disimpan.';
        };

        form.addEventListener('input', markDirty);
        form.addEventListener('change', (event) => {
            markDirty();

            const input = event.target;
            if (!(input instanceof HTMLInputElement) || input.type !== 'file') return;

            const file = input.files?.[0];
            input.setCustomValidity('');
            if (!file) return;

            if (file.size > 10 * 1024 * 1024) {
                input.setCustomValidity('Ukuran file maksimal 10 MB.');
                input.reportValidity();
                return;
            }

            if (!file.type.startsWith('image/')) return;

            const preview = form.querySelector(`[data-image-preview="${input.name}"]`);
            const image = preview?.querySelector('[data-preview-image]');
            if (!preview || !(image instanceof HTMLImageElement)) return;

            if (image.src.startsWith('blob:')) URL.revokeObjectURL(image.src);
            image.src = URL.createObjectURL(file);
            image.hidden = false;
            preview.classList.remove('hidden');
            preview.classList.add('flex');
            const label = preview.querySelector('[data-preview-label]');
            if (label) label.textContent = `File dipilih: ${file.name}`;
            input.closest('div')?.querySelector('[data-media-warning]')?.setAttribute('hidden', '');
        });

        form.querySelectorAll('[data-preview-image]').forEach((image) => {
            image.addEventListener('error', () => {
                image.hidden = true;
                const label = image.parentElement?.querySelector('[data-preview-label]');
                if (label) label.textContent = 'Pratinjau tidak dapat dimuat. Pilih file baru untuk menggantinya.';
            });
        });

        form.addEventListener('submit', (event) => {
            if (!form.reportValidity()) {
                event.preventDefault();
                return;
            }

            dirty = false;
            dirtyDot?.classList.add('hidden');
            if (statusText) statusText.textContent = 'Menyimpan pengaturan...';
            submitButtons.forEach((button) => {
                button.disabled = true;
                const label = button.querySelector('[data-submit-label]');
                if (label) label.textContent = 'Menyimpan...';
            });
        });

        window.addEventListener('beforeunload', (event) => {
            if (!dirty) return;
            event.preventDefault();
            event.returnValue = '';
        });

        if (document.getElementById('settings-errors')) {
            document.getElementById('settings-errors')?.focus();
        }
    })();
</script>
@endsection
