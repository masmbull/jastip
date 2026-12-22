@extends('layouts.admin')
@section('title', 'Foto Packing '.$order->order_number.' - Admin')

@section('content')
<div class="space-y-6">

    <x-page-header :title="'Foto Packing '.$order->order_number" :subtitle="$order->customer_name.' · '.format_price($order->total)" class="animate-fade-up">
        <x-btn as="a" :href="route('admin.packing.index')" variant="ghost" icon="arrow-left">Daftar Packing</x-btn>
    </x-page-header>

    @if($order->status !== \App\Models\Order::STATUS_PACKING)
        <div class="flex items-start gap-3 bg-[#FEF3C7] border-2 border-[#92400E] rounded-[10px] p-4 text-sm font-bold text-[#92400E] animate-fade-up">
            <x-icon name="warning" class="w-5 h-5 shrink-0 mt-0.5" />
            <p>Pesanan ini sudah berstatus {{ $order->status_label }}. Foto tetap bisa dikelola dan dikirim, tapi statusnya tidak lagi di menu Packing.</p>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 animate-fade-up" style="animation-delay: 80ms">
        <x-card>
            <p class="text-xs font-medium text-[#64748B] dark:text-[#cbd5e1] uppercase tracking-wider">Pelanggan</p>
            <p class="mt-1 font-bold text-[#1E293B] dark:text-[#f1f5f9]">{{ $order->customer_name }}</p>
            <p class="text-sm text-[#64748B] dark:text-[#cbd5e1] num">{{ $order->customer_whatsapp }}</p>
        </x-card>
        <x-card>
            <p class="text-xs font-medium text-[#64748B] dark:text-[#cbd5e1] uppercase tracking-wider">Tagihan</p>
            <p class="mt-1 font-black text-[#1E293B] dark:text-[#f1f5f9] num">{{ format_price($order->total) }}</p>
            <p class="text-sm text-[#166534] font-bold">Sudah LUNAS{{ $order->paid_at ? ' · '.$order->paid_at->format('d M Y') : '' }}</p>
        </x-card>
        <x-card>
            <p class="text-xs font-medium text-[#64748B] dark:text-[#cbd5e1] uppercase tracking-wider">Status Kirim</p>
            <p class="mt-1" id="packing-sent-note">
                @if($order->packing_sent_at)
                    <x-badge tone="success"><x-icon name="check" class="w-3.5 h-3.5" /> Dikirim {{ $order->packing_sent_at->format('d M Y, H:i') }}</x-badge>
                @else
                    <x-badge tone="warning"><x-icon name="clock" class="w-3.5 h-3.5" /> Belum pernah dikirim</x-badge>
                @endif
            </p>
        </x-card>
    </div>

    {{-- Resi & bukti drop-off: foto nota kurir, bukan cuma nomor resi. --}}
    <x-card class="animate-fade-up" style="animation-delay: 120ms">
        <x-admin-section-title icon="truck" title="Resi & Bukti Drop-off" />

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div class="lg:col-span-2">
                @if($order->resi_photo_url)
                    <figure class="border-2 border-[#141414] dark:border-[#FAF6EF] rounded-[10px] overflow-hidden bg-white dark:bg-[#1E1E1E]">
                        <img src="{{ $order->resi_photo_url }}" alt="Foto resi {{ $order->order_number }}"
                             class="w-full max-h-80 object-contain bg-[#F8FAFC]">
                        <figcaption class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-xs">
                            <span class="font-bold text-[#1E293B] dark:text-[#f1f5f9]">
                                {{ $order->resi ?: 'Resi belum diisi' }}
                                @if($order->courier) · {{ $order->courier }} @endif
                                @if($order->resi_photo_uploaded_at) · {{ $order->resi_photo_uploaded_at->format('d M Y H:i') }} @endif
                            </span>
                            <form method="POST" action="{{ route('admin.packing.resi-photo.destroy', $order) }}"
                                  data-confirm="Hapus foto resi ini?">
                                @csrf @method('DELETE')
                                <button type="submit" class="inline-flex items-center gap-1 font-bold text-[#991B1B] dark:text-[#FECACA] hover:underline">
                                    <x-icon name="trash" class="w-4 h-4" /> Hapus
                                </button>
                            </form>
                        </figcaption>
                    </figure>
                @else
                    <x-empty-state icon="truck" title="Belum ada foto resi">
                        Foto nota/resi dari kurir setelah paket di-drop off. Nomor resi saja tidak cukup sebagai bukti.
                    </x-empty-state>
                @endif
            </div>

            <form method="POST" action="{{ route('admin.packing.resi.store', $order) }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <div>
                    <label for="resi-number" class="block text-sm font-bold mb-1">No. Resi *</label>
                    <input id="resi-number" type="text" name="resi" value="{{ old('resi', $order->resi) }}" required
                           placeholder="Contoh: JNE1234567890"
                           class="nb-input w-full px-3 py-2 text-sm @error('resi') border-[#991B1B]! @enderror">
                    @error('resi') <p class="text-xs font-bold text-[#991B1B] dark:text-[#FECACA] mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="resi-courier" class="block text-sm font-bold mb-1">Kurir</label>
                    <input id="resi-courier" type="text" name="courier" value="{{ old('courier', $order->courier) }}"
                           placeholder="JNE / J&T / SiCepat"
                           class="nb-input w-full px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="nb-btn relative overflow-hidden px-3 py-3 text-sm bg-[#FFC800] text-[#141414] cursor-pointer w-full justify-center">
                        <x-icon name="camera" class="w-4 h-4" /> Ambil / Pilih Foto Resi
                        <input type="file" name="resi_photo" capture="environment"
                               accept="image/jpeg,image/jpg,image/png,image/webp"
                               onchange="jdResiPhotoPicked(this)"
                               class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                    </label>
                    <p id="resi-scan-note" class="mt-1 text-xs font-bold text-[#475569] dark:text-[#cbd5e1]" aria-live="polite">
                        Foto dibaca otomatis untuk mengambil nomor resi.
                    </p>
                    <p class="mt-1 text-xs text-[#64748B] dark:text-[#cbd5e1]">JPG/PNG/WEBP, maks. 5MB. {{ $order->resi_photo_path ? 'Kosongkan kalau tidak mau ganti foto.' : 'Foto wajib diunggah.' }}</p>
                    @error('resi_photo') <p class="text-xs font-bold text-[#991B1B] dark:text-[#FECACA] mt-1">{{ $message }}</p> @enderror
                </div>
                <x-btn type="submit" variant="brand" icon="upload">Simpan Resi & Foto</x-btn>
            </form>
        </div>
    </x-card>

    <div class="grid grid-cols-1 lg:grid-cols-5 gap-6">

        {{-- Foto packing --}}
        <x-card class="lg:col-span-3 animate-fade-up" style="animation-delay: 140ms">
            <x-admin-section-title icon="photo" title="Foto Hasil Packing" />

            @if($order->packingPhotos->isEmpty())
                <x-empty-state icon="photo" title="Belum ada foto">
                    Unggah foto hasil packing pelanggan di bawah ini (bisa lebih dari satu foto).
                </x-empty-state>
            @else
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                    @foreach($order->packingPhotos as $photo)
                        <figure class="relative border-2 border-[#141414] dark:border-[#FAF6EF] rounded-[10px] overflow-hidden bg-white dark:bg-[#1E1E1E]">
                            <img src="{{ $photo->url }}" alt="Foto packing {{ $order->order_number }}"
                                 class="w-full aspect-square object-cover" loading="lazy">
                            <figcaption class="flex items-center justify-between gap-2 px-2 py-1.5 bg-white dark:bg-[#1E1E1E]">
                                <span class="text-[11px] text-[#64748B] dark:text-[#cbd5e1] truncate">{{ $photo->file_name ?? 'foto' }}</span>
                                <form method="POST" action="{{ route('admin.packing.photos.destroy', $photo) }}"
                                      data-confirm="Hapus foto packing ini?">
                                    @csrf @method('DELETE')
                                    <button type="submit" aria-label="Hapus foto packing"
                                            class="inline-flex items-center justify-center w-7 h-7 rounded-[6px] text-[#991B1B] dark:text-[#FECACA] hover:bg-[#FEE2E2] dark:hover:bg-[#7F1D1D] transition-colors">
                                        <x-icon name="trash" class="w-4 h-4" />
                                    </button>
                                </form>
                            </figcaption>
                        </figure>
                    @endforeach
                </div>
            @endif

            <form method="POST" action="{{ route('admin.packing.photos.store', $order) }}" enctype="multipart/form-data"
                  class="mt-5 border-t border-[#E2E8F0] dark:border-[#404854] pt-4"
                  onsubmit="return jdPackingCheck(event)">
                @csrf

                <div class="grid grid-cols-2 gap-2">
                    {{-- Langsung buka kamera belakang (iPhone & Android) --}}
                    <label class="nb-btn relative overflow-hidden px-3 py-3 text-sm bg-[#FFC800] text-[#141414] cursor-pointer">
                        <x-icon name="camera" class="w-4 h-4" /> Ambil Foto
                        <input id="packing-cam" type="file" name="photos[]" capture="environment"
                               accept="image/jpeg,image/jpg,image/png,image/webp"
                               aria-label="Ambil foto dengan kamera"
                               class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
                               onchange="jdPackingAbsorb()">
                    </label>

                    {{-- Pilih dari galeri / file --}}
                    <label class="nb-btn relative overflow-hidden px-3 py-3 text-sm bg-white dark:bg-[#1E1E1E] text-[#141414] dark:text-[#FAF6EF] cursor-pointer">
                        <x-icon name="photo" class="w-4 h-4" /> Pilih dari Galeri
                        <input id="packing-gal" type="file" name="photos[]" multiple
                               accept="image/jpeg,image/jpg,image/png,image/webp"
                               aria-label="Pilih foto dari galeri"
                               class="absolute inset-0 w-full h-full opacity-0 cursor-pointer"
                               onchange="jdPackingCount()">
                    </label>
                </div>

                <p id="packing-picked" class="mt-3 text-xs font-bold text-[#1E293B] dark:text-[#f1f5f9]" hidden>
                    <span id="packing-picked-text"></span>
                    <button type="button" onclick="jdPackingClear()" class="ml-1.5 underline underline-offset-2 text-[#991B1B] dark:text-[#FECACA]">Kosongkan</button>
                </p>

                @error('photos')
                    <p class="mt-2 text-xs font-bold text-[#991B1B] dark:text-[#FECACA]">{{ $message }}</p>
                @enderror
                <p class="mt-2 text-xs text-[#64748B] dark:text-[#cbd5e1]">
                    Tombol <b>Ambil Foto</b> langsung membuka kamera HP — boleh dipotret berkali-kali, semua terkumpul jadi satu.
                    JPG/PNG/WEBP, maksimal 5MB per foto, maksimal 8 foto sekali unggah.
                </p>
                <x-btn type="submit" variant="brand" icon="upload" class="mt-3">Unggah Foto</x-btn>
            </form>

            <script>
                function jdPackingEls() {
                    return [document.getElementById('packing-cam'), document.getElementById('packing-gal')];
                }

                function jdPackingFiles() {
                    return jdPackingEls().flatMap(function (i) { return Array.from(i.files || []); });
                }

                function jdPackingCount() {
                    var files = jdPackingFiles();
                    var box = document.getElementById('packing-picked');
                    if (!box) return;
                    if (!files.length) { box.hidden = true; return; }
                    box.hidden = false;
                    document.getElementById('packing-picked-text').textContent =
                        files.length + ' foto siap diunggah: ' + files.map(function (f) { return f.name; }).join(', ');
                }

                // Foto dari kamera dipindahkan ke input galeri supaya bisa dipotret
                // berkali-kali sebelum ditekan "Unggah Foto" satu kali.
                function jdPackingAbsorb() {
                    var cam = document.getElementById('packing-cam');
                    var gal = document.getElementById('packing-gal');
                    if (!cam || !cam.files.length) return;
                    try {
                        var dt = new DataTransfer();
                        Array.from(gal.files).forEach(function (f) { dt.items.add(f); });
                        Array.from(cam.files).forEach(function (f) { dt.items.add(f); });
                        gal.files = dt.files;
                        cam.value = '';
                    } catch (e) {
                        // DataTransfer tidak didukung: foto tetap ikut terkirim dari input kamera.
                    }
                    jdPackingCount();
                }

                function jdPackingClear() {
                    jdPackingEls().forEach(function (i) { i.value = ''; });
                    jdPackingCount();
                }

                function jdPackingCheck(e) {
                    var n = jdPackingFiles().length;
                    var box = document.getElementById('packing-picked');
                    var text = document.getElementById('packing-picked-text');
                    if (!n) {
                        e.preventDefault();
                        box.hidden = false;
                        text.textContent = 'Ambil atau pilih foto dulu ya.';
                        return false;
                    }
                    if (n > 8) {
                        e.preventDefault();
                        box.hidden = false;
                        text.textContent = 'Maksimal 8 foto sekali unggah — kosongkan dulu, lalu unggah 8 foto.';
                        return false;
                    }
                    jdPackingCount();
                    return true;
                }
            </script>
        </x-card>

        {{-- Caption + kirim --}}
        <x-card class="lg:col-span-2 animate-fade-up" style="animation-delay: 200ms">
            <x-admin-section-title icon="chat" title="Caption WhatsApp" />

            <p class="-mt-2 mb-3 text-xs text-[#64748B] dark:text-[#cbd5e1]">
                Caption ini otomatis terisi. Boleh diedit dulu sebelum dikirim.
            </p>

            <label for="packing-caption" class="sr-only">Caption WhatsApp</label>
            <textarea id="packing-caption" rows="16"
                      class="nb-input w-full px-3 py-2.5 text-sm leading-relaxed">{{ $caption }}</textarea>

            <div class="mt-4 flex flex-col gap-2">
                <button type="button"
                        @disabled($order->packingPhotos->isEmpty())
                        @click="jdSharePacking($el, { photos: @js($order->packingPhotos->map(fn ($p) => ['url' => $p->url, 'name' => $p->file_name ?? 'foto-packing'])->values()), waBase: @js('https://wa.me/'.wa_phone($order->customer_whatsapp)), captionField: 'packing-caption', markSentUrl: @js(route('admin.packing.mark-sent', $order)) })"
                        class="nb-btn w-full px-4 py-3 text-sm bg-[#FFC800] text-[#141414] disabled:opacity-60 disabled:cursor-not-allowed"
                        title="Pilih WhatsApp dan kontak pelanggan di menu berbagi.">
                    <x-icon name="chat" class="w-4 h-4" /> Kirim ke WhatsApp
                </button>

                <button type="button"
                        @click="navigator.clipboard.writeText(document.getElementById('packing-caption').value).then(() => toast('Caption disalin.', 'success'))"
                        class="nb-btn w-full px-4 py-3 text-sm bg-white dark:bg-[#1E1E1E] text-[#141414] dark:text-[#FAF6EF]">
                    <x-icon name="clipboard" class="w-4 h-4" /> Salin caption
                </button>
            </div>

            <p class="mt-3 text-xs text-[#64748B] dark:text-[#cbd5e1]">
                Semua foto {{ $order->packingPhotos->count() }} dikirim sekaligus dengan caption lewat menu berbagi Android.
                Kalau browser belum mendukung, foto otomatis diunduh dan chat WhatsApp tetap dibuka.
            </p>
        </x-card>

    </div>
</div>
@endsection
