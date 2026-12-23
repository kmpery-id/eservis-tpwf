# T16b — Poles UI interaktif (paritas rasa dengan aplikasi asli)

## Tujuan
Membawa "rasa" aplikasi asli ke versi Laravel **tanpa mengubah perilaku bisnis**: dropdown custom, date picker custom, panel morph/anchor-bubble, animasi navigasi & tombol. Semua **progresif**: kontrol bawaan (`<select>`, `<input type=date>`, form biasa) tetap ada dan tetap jadi sumber nilai yang dikirim; JS hanya membungkus. Hormati `prefers-reduced-motion`. Keputusan: `docs/DECISIONS.md` D-16.

## Baca dulu (hanya baca; port perilakunya ke vanilla JS/Alpine, bukan menyalin React)
- `_ref/frontend/src/lib/morph.ts` (simulasi pegas + FLIP clip-path), `lib/bubble.ts`, `lib/useAnchorBubble.ts` (posisi panel terhadap tombol), `lib/pageSlide.ts`, `lib/pressBounce.ts`, `lib/scrollbarAutohide.ts`.
- `_ref/frontend/src/components/CustomSelect.tsx`, `CustomDatePicker.tsx`, `DateRangeFilter.tsx`, `Skeleton.tsx`, `ModalLayer.tsx`, `routes/AppLayout.tsx` (bubble aktif sidebar, kapsul jelly bottom-nav, morph menu profil).
- Kelas CSS terkait **sudah ada** di `resources/css/app.css` (`custom-select*`, `custom-date*`, `anchor-bubble*`, `morph*`, `mobile-bottom-nav__indicator/jelly`, `sidebar-active-bubble`, `press-bounce`, `page-slide`, skeleton) — grep dulu; tambah CSS hanya bila benar-benar tidak ada (append-only).
- Sudah ada: Alpine store/komponen di `resources/js/app.js`, komponen Blade `x-modal`, `x-confirm-dialog`, form & halaman semua fitur (T02–T16).

## Kerjakan
1. **Struktur JS**: pecah `resources/js/app.js` seperlunya ke modul `resources/js/ui/{spring.js,morph.js,anchor-bubble.js,custom-select.js,date-picker.js,page-slide.js,press-bounce.js,scrollbar.js}` yang diimpor `app.js` (Vite). Jangan merusak komponen Alpine yang ada; patuhi "Jebakan Alpine" di AGENTS.md.
2. **CustomSelect**: komponen Blade `<x-select name=… :options=… :value=… aria-label=…>` yang merender `<select>` asli (tersembunyi visual tapi tetap di form, tetap `required`/`disabled`/validasi) + pemicu custom dengan panel opsi (keyboard: ↑↓ Enter Esc Home End + ketik-cari; klik luar menutup; `aria-expanded`, `role=listbox/option`, fokus kembali ke pemicu), animasi island/morph seperti asli. Event `change` di `<select>` asli tetap dipicu (filter otomatis T07, Alpine `x-model` harus tetap jalan). **Ganti semua `<select>`** di halaman aplikasi (filter tiket, intake, perangkat, pengguna, approval, pembayaran, status, alih tiket, laporan, pengaturan) dengan komponen ini.
3. **CustomDatePicker** + **DateRangeFilter**: komponen Blade yang membungkus `<input type=date>` asli (nilai `YYYY-MM-DD` tetap dikirim) dengan kalender berbahasa Indonesia (nama bulan/hari, Senin awal minggu), tombol hari ini/hapus, keyboard; DateRangeFilter dengan preset (Hari ini, Kemarin, 7 hari, 30 hari, Bulan ini, pilih sendiri) seperti asli. Pakai di filter daftar tiket, laporan, intake (estimasi selesai).
4. **Panel morph/anchor-bubble**: menu profil topbar, panel **Approval** (hero), **WhatsApp** (hero), dan **QR Tracking** mengembang dari tombolnya (FLIP + pegas dari `morph.ts`), menutup dengan efek terisap; di layar sempit tetap modal biasa. Fallback tanpa JS = modal/halaman yang ada.
5. **Navigasi & mikro-interaksi**: bubble aktif sidebar yang meluncur (`sidebar-active-bubble`), kapsul jelly bottom-nav (`--nav-i`), **page-slide** antar halaman (View Transitions API bila didukung, `data-page-slide="push|pop"` pada tautan detail/Kembali), **press-bounce** tombol, **scrollbar autohide**, **skeleton** saat tabel memuat ulang via filter.
6. Tidak ada perubahan pada controller/service/route kecuali bila wajib untuk komponen (jelaskan di laporan). Tanpa paket npm baru.

## Tes
- Feature: semua halaman utama masih 200 untuk tiap peran; form yang memakai `<x-select>`/`<x-date-picker>` tetap mengirim nilai yang sama (uji POST intake, pembayaran, alih tiket, filter GET); markup memuat `<select name=…>`/`<input type=date name=…>` asli; atribut ARIA ada.
- Unit (bila memungkinkan dengan PHP): rendering komponen Blade (opsi terpilih, disabled, placeholder).
- Laporkan daftar halaman yang `<select>`-nya sudah diganti.

## Batasan file
Boleh: `resources/js/**`, `resources/views/**`, **append-only** `resources/css/app.css`, `app/View/**`, `tests/**`. Selain itu hanya bila wajib (jelaskan). Tanpa paket baru. Jangan menyentuh `.env`, jangan npm/composer, jangan `php artisan serve`.

## Kriteria lulus
- [ ] `php artisan test` hijau, `vendor/bin/pint --test` bersih.
- [ ] Tidak ada perubahan perilaku bisnis; tanpa JS semua form tetap berfungsi.
- [ ] Laporan T16b di `docs/STATUS.md` + `scripts/handoff.sh done T16b "…"`.
