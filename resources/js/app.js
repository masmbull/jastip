/*
 | Nitip UI — shared: top progress, async forms (data-async),
 | confirm bridge (data-confirm), client toasts, cart badge. Vanilla JS.
 |--------------------------------------------------------------------------
 */
/* Alpine is bundled (not CDN) so the admin sidebar, modals and dark-mode
   toggles work offline / behind a blocked CDN. Must be defined before Alpine
   walks the DOM — hence the import at the very top. */
import Alpine from 'alpinejs';
window.Alpine = Alpine;

(() => {
    "use strict";

    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const isJson = (r) => (r.headers.get('content-type') || '').includes('application/json');

    /* ---- top progress bar ---- */
    let busy = 0;
    function progressBar() {
        let b = document.getElementById('jd-progress');
        if (!b) {
            b = document.createElement('div');
            b.id = 'jd-progress';
            b.className = 'fixed inset-x-0 top-0 h-1 bg-[#FFC800] scale-x-0 origin-left transition-transform duration-[250ms] ease-out z-[200]';
            document.body.prepend(b);
        }
        return b;
    }
    function progress(on) {
        busy += on ? 1 : -1;
        if (busy < 0) busy = 0;
        const b = progressBar();
        b.classList.toggle('scale-x-100', busy > 0);
        b.classList.toggle('scale-x-0', busy === 0);
    }

    /* ---- toasts ---- */
    function toastHost() {
        let h = document.getElementById('jd-toasts');
        if (!h) {
            h = document.createElement('div');
            h.id = 'jd-toasts';
            h.className = 'fixed bottom-6 left-4 sm:left-6 z-[200] flex flex-col gap-2 w-[calc(100%-2rem)] max-w-sm';
            document.body.prepend(h);
        }
        return h;
    }
    function toast(message, type = 'success', duration = 3800) {
        const host = toastHost();
        const el = document.createElement('div');
        const tone = ({ success: 'nb-toast-success', error: 'nb-toast-error', info: 'nb-toast-info' })[type] || 'nb-toast-success';
        el.className = `nb-toast ${tone} opacity-0 translate-y-2 transition-all duration-300`;
        el.innerHTML = '<span class="flex-1 break-words"></span>';
        el.firstElementChild.textContent = message;
        host.prepend(el);
        requestAnimationFrame(() => {
            el.classList.replace('opacity-0', 'opacity-100');
            el.classList.replace('translate-y-2', 'translate-y-0');
        });
        setTimeout(() => {
            el.classList.replace('opacity-100', 'opacity-0');
            el.classList.replace('translate-y-0', 'translate-y-2');
            el.addEventListener('transitionend', () => el.remove());
        }, duration);
    }
    window.toast = toast; // inline page scripts (reviews, payment) reuse the toast host

    /* ---- confirm modal bridge ---- */
    function confirmAction(message, title = 'Konfirmasi', okLabel = 'Ya, lanjutkan') {
        return new Promise((resolve) => {
            window.dispatchEvent(new CustomEvent('jd-confirm', {
                detail: { title, message, okLabel, resolve },
            }));
        });
    }

    /* ---- navbar badge ---- */
    function updateCartBadge(count) {
        const el = document.getElementById('cart-count');
        if (!el) return;
        el.textContent = count;
        el.classList.toggle('hidden', !count || count === 0);
        el.classList.remove('is-pop');
        // Retrigger one-shot pop so the eye lands on the new count.
        void el.offsetWidth;
        el.classList.add('is-pop');
    }
    
    /* ---- submit button spinner ---- */
    function setBusy(btn, on) {
        if (!btn) return;
        if (on) {
            btn.disabled = true;
            btn.dataset.saved = btn.innerHTML;
            btn.innerHTML = '<span class="inline-flex items-center justify-center gap-2">' +
                '<svg class="animate-spin h-4 w-4" viewBox="0 0 24 24" fill="none">' +
                '<circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>' +
                '<path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8V0C5.37 0 0 5.37 0 12h4z"></path></svg>Menyimpan…</span>';
        } else {
            btn.disabled = false;
            if (btn.dataset.saved) { btn.innerHTML = btn.dataset.saved; delete btn.dataset.saved; }
        }
    }

    async function submitForm(form) {
        const btn = form.querySelector('button[type="submit"]') || form.querySelector('input[type="submit"]');
        const isCartMutation = /update|hapus|clear/.test(form.action);
        progress(true);
        setBusy(btn, true);
        try {
            const res = await fetch(form.action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf(),
                    'Accept': 'application/json, text/html, */*',
                },
                body: new FormData(form),
            });
            if (isJson(res)) {
                const data = await res.json();
                toast(data.message || (data.success ? 'Berhasil' : 'Gagal'),
                    data.success === false ? 'error' : 'success');
                if (typeof data.count === 'number') updateCartBadge(data.count);
                if (isCartMutation) setTimeout(() => location.reload(), 900);
            } else {
                setTimeout(() => location.reload(), 600);
            }
        } catch (err) {
            toast('Gagal menghubungi server.', 'error');
        } finally {
            setBusy(btn, false);
            progress(false);
        }
    }

    document.addEventListener('submit', (e) => {
        const form = e.target.closest('form[data-async], form[data-confirm]');
        if (!form) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        const msg = form.dataset.confirm;
        if (form.target === '_blank' && msg) {
            // Keep the new-tab submission in the click so browsers do not block it.
            if (window.confirm(msg)) HTMLFormElement.prototype.submit.call(form);
            return;
        }
        if (msg) {
            confirmAction(msg).then((ok) => { if (ok) submitForm(form); });
        } else {
            submitForm(form);
        }
    });

    /* ---- wishlist toggle ---- */
    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('[data-wishlist-toggle]');
        if (!btn) return;
        e.preventDefault();
        btn.disabled = true;
        progress(true);
        try {
            const res = await fetch(btn.dataset.url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf(),
                    'Accept': 'application/json',
                },
            });
            if (res.status === 401) {
                toast('Silakan masuk untuk menyimpan wishlist', 'info');
                return;
            }
            const data = await res.json();
            btn.classList.toggle('text-red-500', data.wishlisted);
            const fill = data.wishlisted ? 'currentColor' : 'none';
            btn.querySelectorAll('svg path').forEach((p) => p.setAttribute('fill', fill));
            const label = btn.querySelector('[data-wishlist-label]');
            if (label) label.textContent = data.wishlisted ? 'Hapus dari Wishlist' : 'Tambah ke Wishlist';
            toast(data.message || 'Berhasil');
            // Wishlist page: the item row is now gone.
            if (window.location.pathname.includes('/wishlist') && !data.wishlisted) {
                setTimeout(() => location.reload(), 700);
            }
        } catch (err) {
            toast('Gagal menghubungi server.', 'error');
        } finally {
            btn.disabled = false;
            progress(false);
        }
    });

    /* ---- progress on full-page navigation ---- */
    let navigating = false;
    document.addEventListener('click', (e) => {
        const a = e.target.closest('a[href]');
        if (!a || a.target === '_blank' || a.origin !== location.origin) return;
        navigating = true;
        progress(true);
    });
    const stopProgress = () => { progress(false); navigating = false; };
    window.addEventListener('load', stopProgress);
    window.addEventListener('pageshow', stopProgress);

    /* ---- Alpine data for the confirm modal ---- */
    window.jdConfirm = function (t, m, ok) {
        return {
            open: false, title: t, message: m, okLabel: ok, resolver: null,
            ask(d) {
                if (d) {
                    this.title = d.title || this.title;
                    this.message = d.message || this.message;
                    this.okLabel = d.okLabel || this.okLabel;
                    this.resolver = d.resolve || this.resolver;
                }
                this.open = true;
            },
            ok() { this.open = false; const r = this.resolver; this.resolver = null; if (r) r(true); },
            cancel() { this.open = false; const r = this.resolver; this.resolver = null; if (r) r(false); },
        };
    };

    /* ---- counters (dashboard) ---- */
        window.JDnum = function (to) {
    return {
        n: 0,
        start() {
            const target = Number(to) || 0;
            if (this.n >= target) return;
            const step = Math.max(1, Math.ceil(target / 60));
            const t = setInterval(() => {
                this.n = Math.min(this.n + step, target);
                if (this.n >= target) { clearInterval(t); this.n = target; }
            }, 16);
        },
    };
};

/* ---- quick-view modal (orders) ---- */
    window.jdQuickview = function () {
        return {
            show: false, title: 'Detail', html: '',
            open(d) {
                this.title = d.title || 'Detail';
                this.html = '<p class="p-3 text-sm text-[#999999]">Memuat...</p>';
                this.show = true;
                const t = this;
                fetch(d.url, { headers: { 'X-Requested-With': 'true' }, credentials: 'same-origin' })
                    .then(r => r.ok ? r.text() : Promise.reject(r.status))
                    .then(h => { t.html = h; })
                    .catch(() => { t.html = '<p class="p-3 text-sm text-red-600">Gagal memuat detail.</p>'; });
            },
        };
    };

    /* ---- invoice modal (print) ----
       Invoice ditampilkan dalam <iframe> supaya cetak (Ctrl+P / window.print)
       hanya mencetak lembar invoice-nya, bukan seluruh panel admin. */
    window.jdInvoiceModal = function () {
        return {
            show: false, url: '', title: 'Invoice',
            open(d) {
                this.url = d.url;
                this.title = d.title || 'Invoice';
                this.show = true;
            },
            close() { this.show = false; this.url = ''; },
            print() {
                const f = this.$refs.frame;
                if (f && f.contentWindow) {
                    f.contentWindow.focus();
                    f.contentWindow.print();
                }
            },
        };
    };

    /* ---- Helper berbagi file ke WhatsApp ----
       wa.me TIDAK bisa melampirkan file, dan window.open setelah await sering
       diblokir popup blocker (transient user activation habis / hilang).
       Karena itu dukungan share file dicek SINKRON sebelum fetch, dan chat
       WhatsApp dibuka selagi klik pengguna masih aktif. */
    const canShareFile = (name, type) => {
        try {
            const probe = new File([], name, { type });
            return !!(navigator.canShare && navigator.canShare({ files: [probe] }));
        } catch (e) {
            return false;
        }
    };

    const openChat = (waUrl) => {
        if (waUrl) window.open(waUrl, '_blank', 'noopener');
    };

    // Link invoice ikut di teks wa.me supaya pelanggan tetap menerima invoice
    // walau browser tidak bisa melampirkan file ke WhatsApp.
    const chatWithInvoiceLink = (waUrl, invoiceUrl) => {
        if (!waUrl) return '';
        try {
            const u = new URL(waUrl);
            const text = u.searchParams.get('text') || '';
            const link = new URL(invoiceUrl, location.origin).href;
            u.searchParams.set('text', (text ? text + '\n\n' : '') + 'Invoice: ' + link);
            return u.toString();
        } catch (e) {
            return waUrl;
        }
    };

    const downloadBlob = (blob, filename) => {
        const objectUrl = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = objectUrl;
        a.download = filename;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(objectUrl), 4000);
    };

    /* ---- Kirim invoice PDF sebagai FILE ke WhatsApp (Web Share) ----
       Link wa.me TIDAK bisa melampirkan file, itu sebabnya sebelumnya cuma
       terkirim link. Di sini PDF asli (dirender server) diambil sebagai blob,
       dibungkus File, lalu dibagikan lewat Share Sheet dengan file terlampir.
       Fallback (browser tanpa file sharing): chat WhatsApp dibuka LEBIH DULU
       (sinkron, tidak kena popup blocker) dengan link invoice, lalu PDF
       diunduh untuk dilampirkan manual. Tidak mengklaim terkirim. */
    window.jdShareInvoicePdf = async function (btn, opts) {
        const { url, filename, text, waUrl } = opts;
        if (btn && btn.dataset.busy === '1') return;

        const setBusy = (on) => {
            if (!btn) return;
            btn.dataset.busy = on ? '1' : '';
            btn.disabled = !!on;
            if (on) btn.setAttribute('aria-busy', 'true');
            else btn.removeAttribute('aria-busy');
        };

        const canShare = canShareFile('invoice.pdf', 'application/pdf');
        // Buka chat sekarang, bukan setelah fetch: setelah await, browser
        // menganggapnya popup dan memblokirnya.
        if (!canShare) openChat(chatWithInvoiceLink(waUrl, url));

        setBusy(true);
        try {
            const res = await fetch(url, { credentials: 'same-origin' });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const blob = await res.blob();
            if (!blob.size) throw new Error('kosong');

            const file = new File([blob], filename || 'invoice.pdf', { type: 'application/pdf' });

            if (canShare) {
                try {
                    await navigator.share({ files: [file], title: filename || 'Invoice', text: text || '' });
                } catch (err) {
                    // Batal share = bukan kegagalan.
                    if (err && err.name === 'AbortError') return;
                    openChat(chatWithInvoiceLink(waUrl, url));
                    downloadBlob(blob, filename || 'invoice.pdf');
                    if (typeof window.toast === 'function') {
                        window.toast('File tidak bisa dibagikan. Chat WhatsApp dibuka, PDF diunduh: lampirkan manual.', 'info');
                    }
                }
            } else {
                downloadBlob(blob, filename || 'invoice.pdf');
                if (typeof window.toast === 'function') {
                    window.toast('Browser ini belum bisa lampirkan file. Chat WhatsApp dibuka dengan link invoice; PDF juga diunduh untuk dilampirkan manual.', 'info');
                }
            }
        } catch (e) {
            console.error('[jdShareInvoicePdf]', e);
            if (typeof window.toast === 'function') window.toast('Gagal menyiapkan PDF invoice. Coba lagi.', 'error');
        } finally {
            setBusy(false);
        }
    };

    /* ---- Kirim foto packing + caption ke WhatsApp (Web Share) ----
       Semua foto pesanan diambil ulang dari server sebagai File, lalu dikirim
       sekaligus lewat Share Sheet Android: pelanggan menerima foto + caption
       dalam satu langkah. Setelah share sukses, server dicatat waktu kirimnya
       supaya pesanan keluar dari daftar "Belum dikirim" (bila di-cancel user,
       status tidak diubah — memang belum terkirim). */
    window.jdSharePacking = async function (btn, opts) {
        const { photos, waBase, captionField, markSentUrl } = opts;
        if (btn && btn.dataset.busy === '1') return;

        if (!photos || !photos.length) {
            if (typeof window.toast === 'function') window.toast('Unggah foto packing dulu ya.', 'info');
            return;
        }

        const captionEl = captionField ? document.getElementById(captionField) : null;
        const text = (captionEl ? captionEl.value : (opts.text || '')).trim();
        const waUrl = waBase
            ? waBase + (waBase.includes('?') ? '&' : '?') + 'text=' + encodeURIComponent(text)
            : '';

        const canShare = canShareFile('foto-packing.jpg', 'image/jpeg');
        // Buka chat sebelum fetch foto: window.open setelah await diblokir
        // popup blocker, dan fallback-nya cuma jadi unduhan foto.
        if (!canShare) openChat(waUrl);

        const setBusy = (on) => {
            if (!btn) return;
            btn.dataset.busy = on ? '1' : '';
            btn.disabled = !!on;
            if (on) btn.setAttribute('aria-busy', 'true');
            else btn.removeAttribute('aria-busy');
        };

        setBusy(true);
        try {
            const files = [];
            for (const p of photos) {
                const res = await fetch(p.url, { credentials: 'same-origin' });
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const blob = await res.blob();
                if (!blob.size) throw new Error('kosong');
                files.push(new File([blob], p.name || 'foto-packing.jpg', { type: blob.type || 'image/jpeg' }));
            }

            if (canShare) {
                try {
                    await navigator.share({ files, text });
                    await jdMarkPackingSent(markSentUrl);
                } catch (err) {
                    // Batal share = bukan kegagalan.
                    if (err && err.name !== 'AbortError' && typeof window.toast === 'function') {
                        window.toast('Gagal membagikan foto packing. Coba lagi.', 'error');
                    }
                }
            } else {
                // Fallback: chat sudah dibuka di atas (sinkron). Unduh foto
                // satu per satu untuk dilampirkan manual dengan caption.
                for (let i = 0; i < files.length; i++) {
                    const objectUrl = URL.createObjectURL(files[i]);
                    const a = document.createElement('a');
                    a.href = objectUrl;
                    a.download = files[i].name;
                    document.body.appendChild(a);
                    a.click();
                    a.remove();
                    setTimeout(() => URL.revokeObjectURL(objectUrl), 4000);
                    if (i < files.length - 1) await new Promise((r) => setTimeout(r, 600));
                }
                if (typeof window.toast === 'function') {
                    window.toast('Browser ini belum bisa lampirkan file. Foto diunduh dan chat WhatsApp sudah dibuka: lampirkan fotonya manual ya.', 'info');
                }
            }
        } catch (e) {
            console.error('[jdSharePacking]', e);
            if (typeof window.toast === 'function') window.toast('Gagal menyiapkan foto packing. Coba lagi.', 'error');
        } finally {
            setBusy(false);
        }
    };

    async function jdMarkPackingSent(url) {
        if (!url) return;

        try {
            const res = await fetch(url, {
                method: 'POST',
                keepalive: true,
                credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': csrf(), 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);

            const note = document.getElementById('packing-sent-note');
            if (note) {
                note.innerHTML = '<span class="nb-badge bg-[#DCFCE7] text-[#166534]">Dikirim ' + new Date().toLocaleString('id-ID') + '</span>';
            }
            if (typeof window.toast === 'function') window.toast('Foto packing ditandai sudah dikirim.', 'success');
        } catch (e) {
            // Share sudah terkirim; kegagalan pencatatan tidak perlu mengganggu.
            console.error('[jdMarkPackingSent]', e);
        }
    }

    /* ---- Baca barcode resi dari foto (menu Packing) ----
       BarcodeDetector bawaan browser dipakai kalau ada; kalau tidak,
       polyfill zxing-wasm dimuat on-demand supaya bundle utama tetap ringan.
       Hasilnya cuma nomor resi (kandidat barcode terbaik), bukan seluruh teks foto. */
    const JD_COURIER_LABELS = {
        jne: 'JNE', jnt: 'J&T', sicepat: 'SiCepat', spx: 'SPX',
        ninja: 'Ninja Xpress', anteraja: 'AnterAja', tiki: 'TIKI',
        pos: 'POS Indonesia', lion: 'Lion Parcel', idexpress: 'ID Express',
        paxel: 'Paxel', wahana: 'Wahana', sap: 'SAP Express',
    };

    // Pola resi yang umum dipakai ekspedisi Indonesia. Dipakai untuk memilih
    // barcode yang paling mungkin nomor resi (bukan kode internal / barcode lain).
    const JD_RESI_PATTERNS = [
        { code: 'spx', re: /^SPX(ID)?[A-Z0-9]{8,}$/ },
        { code: 'spx', re: /^TO[0-9A-Z]{8,}$/ },
        { code: 'jnt', re: /^(JT|JP|JX|JZ|JD|JS)[0-9]{10,14}$/ },
        { code: 'jne', re: /^(JNE|CGK)[A-Z0-9]{7,14}$/ },
        { code: 'jne', re: /^(CM|TLJ|TKP)[0-9]{9,14}$/ },
        { code: 'jne', re: /^[0-9]{15,16}$/ },
        { code: 'sicepat', re: /^(00[0-9]{10}|SCP?[0-9A-Z]{8,})$/ },
        { code: 'anteraja', re: /^(1[01]00[0-9]{10}|TSA[A-Z0-9]{7,})$/ },
        { code: 'ninja', re: /^(NLIDAP|NVID|NV|NINJA)[0-9A-Z]{8,}$/ },
        { code: 'tiki', re: /^(03|66)[0-9]{10}$/ },
        { code: 'pos', re: /^(P[0-9]{10,14}|RR[0-9]{9}ID|POS[0-9A-Z]+)$/ },
        { code: 'lion', re: /^(LP|99)[0-9]{9,14}$/ },
        { code: 'idexpress', re: /^ID[0-9]{10,}$/ },
        { code: 'paxel', re: /^PAXEL[0-9A-Z]+$/ },
    ];

    function jdCourierKey(value) {
        const v = String(value || '').toLowerCase();
        if (!v) return '';

        const map = {
            'j&t': 'jnt', jnt: 'jnt', jne: 'jne', sicepat: 'sicepat',
            spx: 'spx', shopee: 'spx', ninja: 'ninja', anteraja: 'anteraja',
            tiki: 'tiki', pos: 'pos', lion: 'lion', 'id express': 'idexpress',
            idexpress: 'idexpress', paxel: 'paxel', wahana: 'wahana', sap: 'sap',
        };

        for (const [needle, code] of Object.entries(map)) {
            if (v.includes(needle)) return code;
        }

        return '';
    }

    // Detector di-cache per halaman: modul 50KB + WASM 959KB hanya dimuat
    // sekali, tidak setiap kali foto dipilih.
    let jdResiDetectorPromise = null;

    async function jdGetResiDetector() {
        if (!jdResiDetectorPromise) {
            jdResiDetectorPromise = (async () => {
                let Detector = window.BarcodeDetector;

                if (!Detector) {
                    const mod = await import('barcode-detector/ponyfill');

                    // WASM zxing disajikan dari server sendiri (public/vendor/zxing),
                    // bukan CDN, supaya tetap jalan offline dan lolos CSP.
                    mod.prepareZXingModule?.({
                        overrides: {
                            locateFile: (path, prefix) => path.endsWith('.wasm')
                                ? '/vendor/zxing/zxing_reader.wasm'
                                : prefix + path,
                        },
                    });

                    Detector = mod.BarcodeDetector;
                }

                const supported = typeof Detector.getSupportedFormats === 'function'
                    ? await Detector.getSupportedFormats()
                    : [];
                const formats = ['code_128', 'code_39', 'code_93', 'itf', 'codabar', 'qr_code', 'data_matrix', 'pdf417']
                    .filter((f) => !supported.length || supported.includes(f));

                return new Detector(formats.length ? { formats } : undefined);
            })().catch((error) => {
                jdResiDetectorPromise = null;
                throw error;
            });
        }

        return jdResiDetectorPromise;
    }

    /**
     * Foto HP bisa 12MP; barcode tetap terbaca di 1600px, tapi WASM tidak
     * perlu memproses puluhan juta piksel (hemat memori & waktu di HP).
     */
    async function jdShrinkResiImage(file, maxSide = 1600) {
        if (!window.createImageBitmap) return file;

        try {
            const bitmap = await createImageBitmap(file);
            const scale = Math.min(1, maxSide / Math.max(bitmap.width, bitmap.height));

            if (scale >= 1) {
                bitmap.close?.();
                return file;
            }

            const canvas = document.createElement('canvas');
            canvas.width = Math.round(bitmap.width * scale);
            canvas.height = Math.round(bitmap.height * scale);
            canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);
            bitmap.close?.();

            return await new Promise((resolve) => {
                canvas.toBlob((blob) => resolve(blob || file), 'image/jpeg', 0.9);
            });
        } catch {
            return file;
        }
    }

    window.jdReadResiBarcode = async function (file, courierHint = '') {
        if (!file) return null;

        try {
            const detector = await jdGetResiDetector();
            const source = await jdShrinkResiImage(file);
            const codes = await detector.detect(source);

            return jdPickResi(codes.map((c) => c.rawValue), courierHint);
        } catch (error) {
            console.error('[jdReadResiBarcode]', error);
            return null;
        }
    };

    function jdPickResi(values, courierHint = '') {
        const hint = jdCourierKey(courierHint);

        const candidates = values
            .map((v) => String(v || '').trim().toUpperCase())
            .filter(Boolean)
            .map((v) => {
                const match = JD_RESI_PATTERNS.find((p) => p.re.test(v));
                let score = match ? 5 : 0;

                // Kalau kurir pesanan sudah diketahui, barcode dengan pola
                // kurir itu menang atas barcode lain di foto yang sama.
                if (match && hint && match.code === hint) score += 5;

                if (/^[A-Z0-9-]{8,32}$/.test(v)) score += 1;
                if (/[A-Z]/.test(v) && /\d/.test(v)) score += 1;
                if (/\d{6,}/.test(v)) score += 1;

                return { value: v, courier: match?.code || '', score };
            })
            .sort((a, b) => b.score - a.score);

        return candidates[0]?.score >= 2 ? candidates[0] : null;
    }

    window.jdResiPhotoPicked = async function (input) {
        const note = document.getElementById('resi-scan-note');
        const field = document.getElementById('resi-number');
        const courierField = document.getElementById('resi-courier');
        const file = input.files?.[0];

        if (!file || !note || !field) return;

        note.textContent = 'Membaca barcode resi...';
        const picked = await window.jdReadResiBarcode(file, courierField?.value || '');

        if (!picked) {
            note.textContent = 'Barcode tidak terbaca. Isi nomor resi manual ya.';
            return;
        }

        const previous = field.value.trim();
        field.value = picked.value;

        if (picked.courier && courierField && !courierField.value.trim()) {
            courierField.value = JD_COURIER_LABELS[picked.courier] || picked.courier.toUpperCase();
        }

        const label = picked.courier ? ' (' + (JD_COURIER_LABELS[picked.courier] || picked.courier) + ')' : '';
        note.textContent = previous && previous !== picked.value
            ? 'Resi terbaca: ' + picked.value + label + ' (mengganti isian lama ' + previous + ')'
            : 'Resi terbaca: ' + picked.value + label;
    };

    /* ---- Bagikan gambar invoice ke WhatsApp ----
       Gambar dibuat di SERVER dengan Chrome headless, bukan di browser
       admin via html2canvas. Kenapa: hasil server-side identik dengan
       PDF (alignment, ikon, font, ukuran semua benar), sedangkan
       html2canvas tidak mendukung penuh flexbox/grid/font sehingga
       pesan WhatsApp sering berisi tulisan yang tidak sejajar.
       Alur tetap sama: klik tombol -> fetch gambar -> Web Share API ->
       sheet share -> pilih WhatsApp -> kirim. */
    window.jdShareInvoiceImage = async function (btn) {
        if (!btn || btn.dataset.busy === '1') return;

        const { shareUrl, shareFilename, shareText, shareWaUrl } = btn.dataset;
        const shareIcon = btn.querySelector('[data-share-icon]');
        const shareSpinner = btn.querySelector('[data-share-spinner]');
        const originalLabel = btn.getAttribute('aria-label');
        const setBusy = (busy) => {
            btn.dataset.busy = busy ? '1' : '';
            btn.disabled = busy;
            if (busy) {
                btn.setAttribute('aria-busy', 'true');
                btn.setAttribute('aria-label', 'Menyiapkan gambar invoice...');
            } else {
                btn.removeAttribute('aria-busy');
                if (originalLabel) btn.setAttribute('aria-label', originalLabel);
            }
            shareIcon?.classList.toggle('hidden', busy);
            shareSpinner?.classList.toggle('hidden', !busy);
        };

        const canShare = canShareFile('invoice.png', 'image/png');
        // Chat dibuka sebelum fetch supaya tidak diblokir popup blocker.
        if (!canShare) openChat(shareWaUrl);

        setBusy(true);

        try {
            const response = await fetch(shareUrl, { credentials: 'same-origin' });
            if (!response.ok) throw new Error('HTTP ' + response.status);

            const blob = await response.blob();
            if (!blob.size) throw new Error('Gambar invoice kosong');

            const file = new File([blob], shareFilename || 'invoice.png', { type: 'image/png' });
            if (canShare) {
                try {
                    await navigator.share({ files: [file], title: shareFilename || 'Invoice', text: shareText || '' });
                    if (typeof window.toast === 'function') {
                        window.toast('Menu berbagi dibuka. Pilih WhatsApp, akun pengirim, dan kontak sebelum mengirim.', 'info');
                    }
                } catch (error) {
                    if (error?.name === 'AbortError') return;
                    openChat(shareWaUrl);
                    downloadBlob(blob, shareFilename || 'invoice.png');
                }
            } else {
                downloadBlob(blob, shareFilename || 'invoice.png');
                if (typeof window.toast === 'function') {
                    window.toast('Gambar invoice diunduh. Chat WhatsApp sudah dibuka: lampirkan gambar lalu periksa dan kirim caption.', 'info');
                }
            }
        } catch (error) {
            console.error('[jdShareInvoiceImage]', error);
            if (typeof window.toast === 'function') {
                window.toast('Gagal menyiapkan gambar invoice. Coba lagi.', 'error');
            }
        } finally {
            setBusy(false);
        }
    };

    /* ---- Bagikan invoice baris Rekapan via WhatsApp (PNG + Web Share) ----
       Alur: susun invoice sebagai DOM (warna hex inline supaya html2canvas
       tidak tersandung color(oklch) milik Tailwind v4) -> render ke PNG ->
       bagikan lewat Web Share API (Android: muncul sheet, pilih WhatsApp).
       Kalau file sharing tak didukung (umumnya desktop), fallback: unduh PNG
       + buka chat WhatsApp berisi teks. TIDAK mengklaim terkirim otomatis:
       pengiriman tetap butuh aksi pengguna di WhatsApp. */
    window.waPhone = function (input) {
        let d = String(input || '').replace(/[^0-9]/g, '');
        if (!d) return '';
        if (d.startsWith('0')) return '62' + d.slice(1);
        if (d.startsWith('62')) return d;
        if (d.startsWith('8')) return '62' + d;
        return d;
    };

    (function defineRecapInvoice() {
        const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

        function buildNode(doc) {
            const wrap = document.createElement('div');
            wrap.style.cssText = 'position:fixed;left:-10000px;top:0;width:720px;background:#FFFFFF;color:#141414;font-family:Arial,Helvetica,sans-serif;font-size:12px;padding:36px;box-sizing:border-box;';

            const row = (l, r, strong) => `<tr><td style="padding:2px 0;color:${strong ? '#141414' : '#475569'};${strong ? 'font-weight:bold;' : ''}">${esc(l)}</td><td style="padding:2px 0;text-align:right;${strong ? 'font-weight:bold;' : ''}">${esc(r)}</td></tr>`;
            const items = (doc.items || []).map((it) => `
                <tr>
                    <td style="border-bottom:1px solid #E2E8F0;padding:7px 8px;">${esc(it.name)}</td>
                    <td style="border-bottom:1px solid #E2E8F0;padding:7px 8px;text-align:center;">${esc(it.qty)}</td>
                    <td style="border-bottom:1px solid #E2E8F0;padding:7px 8px;text-align:right;">${esc(it.price)}</td>
                    <td style="border-bottom:1px solid #E2E8F0;padding:7px 8px;text-align:right;font-weight:bold;">${esc(it.subtotal)}</td>
                </tr>`).join('');

            const brand = esc(doc.brand || 'NITIP DI END');
            wrap.innerHTML = `
                <table style="width:100%;border-collapse:collapse;">
                    <tr>
                        <td style="vertical-align:top;">
                            <div style="font-size:20px;font-weight:bold;">${brand}</div>
                            <div style="color:#475569;">Invoice Rekapan</div>
                        </td>
                        <td style="vertical-align:top;text-align:right;">
                            <div style="font-size:20px;font-weight:bold;">INVOICE</div>
                            <div style="font-weight:bold;">#${esc(doc.row)}</div>
                            <div style="color:#475569;">${esc(doc.date)}</div>
                            <div style="margin-top:6px;display:inline-block;padding:3px 9px;border:2px solid #B45309;color:#B45309;font-weight:bold;font-size:10px;">${esc(doc.status)}</div>
                        </td>
                    </tr>
                </table>
                <div style="border-top:3px solid #141414;margin:6px 0 14px;"></div>
                <table style="width:100%;border-collapse:collapse;">
                    <tr><td style="vertical-align:top;">
                        <div style="color:#475569;font-size:10px;font-weight:bold;">DITAGIHKAN KEPADA</div>
                        <div style="font-weight:bold;padding-top:2px;">${esc(doc.customer_name)}</div>
                        ${doc.wa ? `<div style="color:#475569;">WA: ${esc(doc.wa)}</div>` : ''}
                    </td>
                    <td style="vertical-align:top;text-align:right;">
                        <div style="color:#475569;font-size:10px;font-weight:bold;">REKAPAN</div>
                        <div style="font-weight:bold;padding-top:2px;">${esc(doc.number)}</div>
                    </td></tr>
                </table>
                ${items ? `<table style="width:100%;border-collapse:collapse;margin-top:14px;">
                    <tr>
                        <td style="background:#141414;color:#FFFFFF;font-weight:bold;padding:7px 8px;">Barang</td>
                        <td style="background:#141414;color:#FFFFFF;font-weight:bold;padding:7px 8px;text-align:center;">Qty</td>
                        <td style="background:#141414;color:#FFFFFF;font-weight:bold;padding:7px 8px;text-align:right;">Harga</td>
                        <td style="background:#141414;color:#FFFFFF;font-weight:bold;padding:7px 8px;text-align:right;">Subtotal</td>
                    </tr>${items}</table>` : ''}
                <table style="width:100%;border-collapse:collapse;margin-top:14px;">
                    <tr><td style="width:55%;"></td><td><table style="width:100%;border-collapse:collapse;">
                        ${row('Total', doc.total, true)}
                        ${row('Deposit', doc.dp)}
                        ${row('Sisa', doc.sisa, true)}
                    </table></td></tr>
                </table>
                <div style="border-top:1px solid #E2E8F0;margin:16px 0 8px;"></div>
                <div style="text-align:center;color:#475569;">${esc(doc.footer || '')}</div>`;
            return wrap;
        }

        window.jdRecapInvoice = async function (btn, docsJson, index) {
            if (btn && btn.dataset.busy === '1') return; // guard double-click
            let docs;
            try {
                docs = typeof docsJson === 'string' ? JSON.parse(docsJson) : docsJson;
            } catch (e) {
                if (typeof window.toast === 'function') window.toast('Data invoice tidak terbaca.', 'error');
                return;
            }
            const doc = (docs || [])[index];
            if (!doc) {
                if (typeof window.toast === 'function') window.toast('Data baris tidak ditemukan.', 'error');
                return;
            }

            const wa = window.waPhone(doc.wa);
            if (!wa) {
                if (typeof window.toast === 'function') window.toast('Nomor WhatsApp baris ini kosong atau tidak valid. Isi dulu di Rekapan.', 'error');
                return;
            }

            const shareText = `Halo ${doc.customer_name}, ini invoice #${doc.row} (${doc.number}). Total ${doc.total}, deposit ${doc.dp}, sisa ${doc.sisa}. Terima kasih.`;
            const waTarget = `https://wa.me/${wa}`;

            const canShare = canShareFile('invoice-rekap.png', 'image/png');
            // Buka chat sebelum render: import html2canvas + render butuh waktu,
            // dan window.open setelah await bisa diblokir popup blocker.
            if (!canShare) openChat(`${waTarget}?text=${encodeURIComponent(shareText)}`);

            if (btn) { btn.dataset.busy = '1'; btn.setAttribute('aria-busy', 'true'); }
            let node = null;
            try {
                const { default: html2canvas } = await import('html2canvas');

                node = buildNode(doc);
                document.body.appendChild(node);

                const canvas = await html2canvas(node, { backgroundColor: '#FFFFFF', scale: 3, logging: false });
                const blob = await new Promise((res) => canvas.toBlob(res, 'image/png'));
                if (!blob) throw new Error('render gagal');

                const file = new File([blob], `invoice-rekap-${doc.row}.png`, { type: 'image/png' });

                if (canShare) {
                    try {
                        await navigator.share({ files: [file], text: shareText });
                    } catch (err) {
                        // Pengguna membatalkan sheet = bukan kegagalan.
                        if (err && err.name !== 'AbortError') {
                            openChat(`${waTarget}?text=${encodeURIComponent(shareText)}`);
                            downloadBlob(blob, `invoice-rekap-${doc.row}.png`);
                        }
                    }
                } else {
                    // Chat sudah dibuka di atas (sinkron). Unduh gambar untuk
                    // dilampirkan manual; wa.me tidak bisa melampirkan file.
                    downloadBlob(blob, `invoice-rekap-${doc.row}.png`);
                    if (typeof window.toast === 'function') {
                        window.toast('Gambar invoice diunduh. Chat WhatsApp sudah dibuka: lampirkan gambarnya manual.', 'info');
                    }
                }
            } catch (e) {
                console.error('[jdRecapInvoice]', e);
                if (typeof window.toast === 'function') window.toast('Gagal membuat gambar invoice. Coba lagi.', 'error');
            } finally {
                if (node && node.parentNode) node.parentNode.removeChild(node);
                if (btn) { btn.dataset.busy = ''; btn.removeAttribute('aria-busy'); }
            }
        };
    })();

    /* ---- reveal on scroll (progressive enhancement) ----
       Elemen `.reveal` muncul halus saat masuk viewport. Kalau
       IntersectionObserver tidak ada atau user minta reduced motion, kita
       tidak menyalakan mode reveal sama sekali: konten tetap tampil normal. */
    (function initReveal() {
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduce || !('IntersectionObserver' in window)) return;
        document.documentElement.setAttribute('data-reveal', 'on');
        const io = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    io.unobserve(entry.target);
                }
            });
        }, { rootMargin: '0px 0px -8% 0px', threshold: 0.05 });
        const observe = () => document.querySelectorAll('.reveal:not(.is-visible)').forEach((el) => io.observe(el));
        observe();
    })();

    /* ---- PWA: service worker + installability ---- */
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            // Self-heal: a legacy cache-first SW (/service-worker.js) may still
            // control scope "/" on existing clients and serve stale HTML
            // pointing at old build hashes (kills styles + Alpine). Purge it.
            navigator.serviceWorker.getRegistrations().then(function (regs) {
                regs.forEach(function (reg) {
                    if (reg.active && reg.active.scriptURL.indexOf('/service-worker.js') !== -1) {
                        reg.unregister();
                    }
                });
            });
            navigator.serviceWorker.register('/sw.js').catch(function () {});
        });
    }
    let deferredPrompt = null;
    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferredPrompt = e;
        window.__pwaReady = true;
        window.dispatchEvent(new CustomEvent('pwa:ready'));
    });
    window.addEventListener('appinstalled', function () { deferredPrompt = null; });
    window.installApp = function () {
        if (deferredPrompt) {
            deferredPrompt.prompt();
            deferredPrompt.userChoice.then(function () { deferredPrompt = null; });
        }
    };

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-invoice-share]');
        if (button) window.jdShareInvoiceImage(button);
    });

    /* ---- Web Push: request permission + register subscription ---- */
    function urlB64ToUint8Array(base64) {
        const padding = '='.repeat((4 - (base64.length % 4)) % 4);
        const raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));
        return Uint8Array.from([].map.call(raw, (c) => c.charCodeAt(0)));
    }

    window.JastipPush = {
        // Returns true when the browser is now subscribed.
        enable: function () {
            if (!('serviceWorker' in navigator) || !('PushManager' in window)) {
                return Promise.resolve(false);
            }
            return Notification.requestPermission().then(function (permission) {
                if (permission !== 'granted') return false;

                return navigator.serviceWorker.ready.then(function (reg) {
                    return fetch('/push/key', { headers: { 'X-Requested-With': 'true' }, credentials: 'same-origin' })
                        .then(function (r) { return r.json(); })
                        .then(function (json) {
                            if (!json.publicKey) return false;
                            return reg.pushManager.subscribe({
                                userVisibleOnly: true,
                                applicationServerKey: urlB64ToUint8Array(json.publicKey),
                            });
                        })
                        .then(function (sub) {
                            if (!sub) return false;
                            return fetch('/push/subscribe', {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': csrf(),
                                    'X-Requested-With': 'true',
                                },
                                body: JSON.stringify(sub),
                            }).then(function (r) { return r.ok; });
                        });
                });
            }).catch(function () { return false; });
        },
        disable: function () {
            if (!('serviceWorker' in navigator)) return Promise.resolve();
            return navigator.serviceWorker.ready.then(function (reg) {
                return reg.pushManager.getSubscription();
            }).then(function (sub) {
                if (!sub) return;
                var endpoint = sub.endpoint;
                return sub.unsubscribe().then(function () {
                    return fetch('/push/unsubscribe', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrf(),
                            'X-Requested-With': 'true',
                        },
                        body: JSON.stringify({ endpoint: endpoint }),
                    });
                });
            }).catch(function () {});
        },
    };
})();

/* Kick off Alpine after all page scripts (including @push('scripts') blocks
   like manualInvoice()) have registered. */
Alpine.start();
