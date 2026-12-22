@extends('layouts.app')

@section('title', 'Kontak')

@section('content')
<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-14">
    <header class="mb-8 sm:mb-10">
        <span class="nb-badge bg-[#FFC800] text-[#141414]">KONTAK</span>
        <h1 class="font-display text-3xl sm:text-4xl md:text-5xl font-extrabold tracking-tight mt-3 text-[#141414] dark:text-[#FAF6EF]">
            Mau nitip atau tanya dulu?
        </h1>
        <p class="mt-3 max-w-2xl text-base sm:text-lg font-medium text-[#475569] dark:text-[#D6D3D1]">
            Paling cepat lewat WhatsApp. Bisa juga isi form singkat di bawah, lalu lanjutkan dari WhatsApp.
        </p>
    </header>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {{-- Contact Info --}}
        <section class="nb-card p-5 sm:p-7 space-y-6">
            <h2 class="font-display text-2xl font-extrabold text-[#141414] dark:text-[#FAF6EF]">Hubungi Kami</h2>

            <div class="flex items-start gap-4">
                <span class="w-11 h-11 shrink-0 rounded-[10px] border-2 border-[#141414] dark:border-[#FAF6EF] bg-[#FFC800] text-[#141414] flex items-center justify-center">
                    <x-icon name="chat" class="w-5 h-5" stroke="2" />
                </span>
                <div class="min-w-0">
                    <h3 class="font-black text-[#141414] dark:text-[#FAF6EF]">WhatsApp (paling cepat)</h3>
                    <p class="text-sm font-medium text-[#475569] dark:text-[#D6D3D1] mt-1">Admin biasanya membalas dalam beberapa menit di jam operasional.</p>
                    <a href="{{ whatsapp_url(setting('whatsapp', '6285123456789'), 'Halo, saya ingin bertanya tentang jastip') }}"
                       target="_blank" rel="noopener noreferrer"
                       class="nb-btn inline-flex items-center gap-2 mt-3 px-4 py-2.5 min-h-[44px] bg-[#FFC800] text-[#141414] text-sm">
                        <x-icon name="chat" class="w-4 h-4" stroke="2" />
                        Chat via WhatsApp
                    </a>
                </div>
            </div>

            <div class="flex items-start gap-4">
                <span class="w-11 h-11 shrink-0 rounded-[10px] border-2 border-[#141414] dark:border-[#FAF6EF] bg-white dark:bg-[#262626] text-[#141414] dark:text-[#FAF6EF] flex items-center justify-center">
                    <x-icon name="envelope" class="w-5 h-5" stroke="2" />
                </span>
                <div class="min-w-0">
                    <h3 class="font-black text-[#141414] dark:text-[#FAF6EF]">Email</h3>
                    <a href="mailto:{{ setting('email', 'hello@nitipdiend.com') }}"
                       class="text-sm font-medium text-[#475569] dark:text-[#D6D3D1] hover:underline break-all">
                        {{ setting('email', 'hello@nitipdiend.com') }}
                    </a>
                </div>
            </div>

            <div class="flex items-start gap-4">
                <span class="w-11 h-11 shrink-0 rounded-[10px] border-2 border-[#141414] dark:border-[#FAF6EF] bg-white dark:bg-[#262626] text-[#141414] dark:text-[#FAF6EF] flex items-center justify-center">
                    <x-icon name="map-pin" class="w-5 h-5" stroke="2" />
                </span>
                <div class="min-w-0">
                    <h3 class="font-black text-[#141414] dark:text-[#FAF6EF]">Lokasi</h3>
                    <p class="text-sm font-medium text-[#475569] dark:text-[#D6D3D1]">{{ setting('address') ?: 'Jakarta Barat, ID' }}</p>
                </div>
            </div>

            <div class="flex items-start gap-4">
                <span class="w-11 h-11 shrink-0 rounded-[10px] border-2 border-[#141414] dark:border-[#FAF6EF] bg-white dark:bg-[#262626] text-[#141414] dark:text-[#FAF6EF] flex items-center justify-center">
                    <x-icon name="clock" class="w-5 h-5" stroke="2" />
                </span>
                <div class="min-w-0">
                    <h3 class="font-black text-[#141414] dark:text-[#FAF6EF]">Jam Operasional</h3>
                    <p class="text-sm font-medium text-[#475569] dark:text-[#D6D3D1]">Senin - Sabtu, 09:00 - 21:00 WIB</p>
                    <p class="text-sm font-medium text-[#475569] dark:text-[#D6D3D1] mt-1">Minggu: Libur (kecuali hari besar)</p>
                </div>
            </div>
        </section>

        {{-- Quick Inquiry Form (WhatsApp Direct) --}}
        <section class="nb-card p-5 sm:p-7">
            <h2 class="font-display text-2xl font-extrabold text-[#141414] dark:text-[#FAF6EF]">Kirim Pesan Cepat</h2>
            <p class="text-sm font-medium text-[#475569] dark:text-[#D6D3D1] mt-1">Isi form, lalu kirim dari WhatsApp yang terbuka otomatis.</p>

            <form onsubmit="sendToWhatsApp(event)" class="mt-5 space-y-4">
                <div>
                    <label for="inq-name" class="block text-sm font-bold text-[#141414] dark:text-[#FAF6EF] mb-1">Nama</label>
                    <input type="text" id="inq-name" required autocomplete="name"
                           class="nb-input w-full px-4 py-3 text-sm">
                </div>
                <div>
                    <label for="inq-whatsapp" class="block text-sm font-bold text-[#141414] dark:text-[#FAF6EF] mb-1">No. WhatsApp</label>
                    <input type="tel" id="inq-whatsapp" required inputmode="tel" autocomplete="tel"
                           placeholder="Contoh: 08123456789"
                           class="nb-input w-full px-4 py-3 text-sm">
                </div>
                <div>
                    <label for="inq-message" class="block text-sm font-bold text-[#141414] dark:text-[#FAF6EF] mb-1">Pesan</label>
                    <textarea id="inq-message" rows="4" required
                              placeholder="Mau nitip apa? Atau ada yang mau ditanyakan?"
                              class="nb-input w-full px-4 py-3 text-sm"></textarea>
                </div>
                <button type="submit"
                        class="nb-btn w-full inline-flex items-center justify-center gap-2 min-h-[44px] px-6 py-3 bg-[#FFC800] text-[#141414] text-sm">
                    <x-icon name="chat" class="w-4 h-4" stroke="2" />
                    Kirim ke WhatsApp Admin
                </button>
            </form>
        </section>
    </div>
</div>

<script>
    function sendToWhatsApp(e) {
        e.preventDefault();

        const name = document.getElementById('inq-name').value.trim();
        const wa = document.getElementById('inq-whatsapp').value.trim();
        const msg = document.getElementById('inq-message').value.trim();
        const text = 'Halo, saya ' + name + ' (' + wa + ').\n\n' + msg;
        const target = '{{ wa_phone(setting('whatsapp', '6285123456789')) }}';

        window.open('https://wa.me/' + target + '?text=' + encodeURIComponent(text), '_blank', 'noopener');
    }
</script>
@endsection
