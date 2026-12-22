# T02 — Shell UI, komponen dasar, tema coral

## Tujuan
Membangun kerangka tampilan (layout Blade + komponen dasar) yang **identik secara struktur dan kelas CSS** dengan aplikasi asli, memakai tema coral yang SUDAH disiapkan. Belum ada auth/halaman bisnis.

## Sudah disiapkan orkestrator (JANGAN diubah/dibuat ulang)
- `resources/css/app.css` — CSS asli (6.8 rb baris) yang sudah diwarnai coral oleh `scripts/recolor-theme.py`. **Jangan ubah warna.** Kamu hanya boleh **menambah** blok `/* === T02 tambahan === */` di akhir file bila ada kelas yang benar-benar belum ada. Semua nama kelas di bawah SUDAH ada di file ini; pakai nama persis dari asli.
- `resources/icons.php` — 45 ikon Fluent (path SVG) untuk komponen ikon.
- Paket npm sudah terpasang: `alpinejs`, `@fontsource-variable/ibm-plex-sans`, `@fontsource/ibm-plex-sans-condensed`. Tailwind dihapus. **Kamu tidak boleh menjalankan npm/composer** (orkestrator yang `npm run build` untuk verifikasi visual).
- `vite.config.js` sudah bersih (input `resources/css/app.css`, `resources/js/app.js`).

## Baca dulu
`docs/CONVENTIONS.md`, `docs/SPEC/01-peran-dan-akses.md` (bagian Peran & Navigasi), lalu sumber asli (hanya baca, di `_ref/frontend/src/`):
`routes/AppLayout.tsx` (**utama**, baca penuh), `components/icons.tsx` (baris 1–30: markup `<svg>` yang harus ditiru), `components/{StatusBadge,Pagination,Breadcrumbs,ModalLayer,ConfirmDialog,SegmentedTabs,StarRating,DataTable,Skeleton}.tsx`, `lib/api.ts` (hanya `roleLabel`, `isOfficeRole`, `isKepalaToko`). Untuk kelas CSS: cari di `resources/css/app.css` (grep nama kelas).

## Kerjakan
1. **`resources/js/app.js`**: `import` font (`@fontsource-variable/ibm-plex-sans`, `@fontsource/ibm-plex-sans-condensed/600.css` dan `/700.css`), muat Alpine (`window.Alpine = Alpine; Alpine.start()`). Tambahkan store/komponen Alpine yang dibutuhkan di bawah. Tanpa jQuery/lib lain.
2. **Komponen ikon** `resources/views/components/icon.blade.php`: `<x-icon name="LayoutDashboard" :filled="false" :size="18" class="..." />`. Baca `resources/icons.php` (cache statis), markup `<svg>` **persis** seperti fungsi `make()` di `icons.tsx` (kelas `fl-icon fl-icon--<slug>`, `data-filled`, `aria-hidden`, `viewBox="0 0 24 24"`, `fill="currentColor"`, path regular/filled). Nama tak dikenal → lempar exception jelas.
3. **Layout** `resources/views/layouts/app.blade.php` dan `layouts/guest.blade.php`:
   - `app`: struktur sama dengan `AppLayout.tsx` — `.app-shell` > `aside` (sidebar: merek, nav, dropdown "Manajemen" `<details class="sidebar-dropdown">` untuk Kepala Toko), `.main-shell` > `header.topbar` (logo+nama/alamat/kontak usaha, tombol profil `.profile-menu*` dengan popover native + fallback Alpine), `main.content.page-view-surface` (`{{ $slot }}`/`@yield`), `footer.app-footer` (teks: `TPWF - Sistem Informasi E-Service`), dan `nav.mobile-bottom-nav` (kapsul aktif `--nav-i`, `--mobile-menu-count`). Menu aktif ditentukan dari URL saat ini.
   - Navigasi per peran persis SPEC 01: semua peran: Dashboard (`/dashboard`) + Tiket Servis (`/services`); Kepala Toko menambah "Manajemen" → Pengguna (`/users`), Laporan (`/reports`); **tautan Pengaturan jangan dibuat dulu**. Menu profil: Profil Saya (`/profile`) dan Keluar (form POST `/logout`, CSRF).
   - Pengguna aktif dibaca dari variabel `$currentUser` (fallback `auth()->user()`), dan **label peran** dari `App\Enums\Role::label()` (tambahkan bila belum ada: Kepala Toko / Admin Service / Teknisi).
   - `<title>`, `@vite`, `<meta csrf>`, `lang="id"`. Tanpa PWA/service worker/manifest.
4. **Profil usaha** dari `config/business.php` (`name`, `phone`, `email`, `website`, `address`; ambil dari `env('BUSINESS_*')` dengan default **data palsu**, mis. "E-Service TPWF", alamat/telepon/email fiktif). Helper/view composer menyediakan `$business` ke layout.
5. **Logo**: buat SVG sederhana (kotak membulat coral `#E5533D` dengan huruf "ES" putih) di `public/images/brand-mark.svg`; dipakai `.topbar-brand-mark`.
6. **Komponen Blade** (`resources/views/components/`), tiap satu meniru TSX asli (markup + kelas):
   - `status-badge` (`<x-status-badge status="MASUK" />`) + kelas PHP `app/Support/StatusLabel.php` berisi **semua** label dari `statusLabels` di `StatusBadge.tsx` (termasuk DRAFT/SUBMITTED/REVIEWED/APPROVED/REJECTED/REVISION_REQUESTED/PENDING/BELUM_BAYAR/SEBAGIAN/LUNAS/TANPA_BIAYA). Kelas: `status-badge status-<lowercase>`.
   - `breadcrumbs`, `segmented-tabs`, `star-rating` (tampilan + mode input radio), `skeleton`.
   - `modal` (Alpine: buka/tutup, ESC, klik latar, fokus, kunci scroll; slot header/body/footer; varian `intake-modal` sesuai `ModalLayer.tsx`) dan **`confirm-dialog`** global (Alpine store `confirm`: `$store.confirm.ask({title,message,confirmLabel,tone})` → Promise; markup sesuai `ConfirmDialog.tsx`).
   - `data-table` (slot header/rows, state kosong, kelas macOS-style dari `DataTable.tsx`).
7. **Paginasi**: view `resources/views/vendor/pagination/app.blade.php` yang meniru `Pagination.tsx` (teks `Menampilkan {start}-{end} dari {total} data`, tombol `‹ Prev` / `Next ›`, jendela halaman 1, terakhir, aktif±1, elipsis). Daftarkan sebagai default di `AppServiceProvider` (`Paginator::defaultView('vendor.pagination.app')`).
8. **Halaman pratinjau lokal** `GET /dev/ui` (hanya terdaftar bila `app()->isLocal()`): menampilkan semua komponen di atas (semua status badge, ikon, modal, confirm, tabel contoh, paginasi contoh, bintang). Parameter `?role=KEPALA_TOKO|ADMIN_SERVICE|TEKNISI` membuat `User` **tidak tersimpan** (`new User([...])`) yang dipakai sebagai `$currentUser` — tidak menyentuh database. Dipakai untuk memeriksa navigasi tiap peran.
9. **Tanpa** (ditunda ke task lain, jangan dikerjakan): custom select/date picker, animasi morph/page-slide/jelly lanjutan, halaman login, rute bisnis. Interaksi dasar (buka/tutup menu, modal, confirm) wajib jalan.
10. `.env.example`: `APP_NAME="E-Service TPWF"`.

## Tes (PHPUnit; panggil `$this->withoutVite()` di test yang merender layout)
- `GET /dev/ui?role=KEPALA_TOKO` berisi: "Dashboard", "Tiket Servis", "Manajemen", "Pengguna", "Laporan", label peran "Kepala Toko", dan **tidak** berisi "Pengaturan".
- `?role=ADMIN_SERVICE` dan `?role=TEKNISI`: ada Dashboard + Tiket Servis, **tidak** ada "Manajemen".
- `<x-icon>`: nama valid menghasilkan `<svg` dengan kelas `fl-icon--layout-dashboard`; `:filled` memakai path filled; nama tak dikenal → exception.
- `StatusLabel`: setiap nilai `ServiceStatus` punya label; `MENUNGGU_SPAREPART` → "Menunggu Komponen".
- Paginasi: halaman 1 dari 10 → "Menampilkan 1-15 dari 150 data"; tombol Prev disabled.
- `/dev/ui` mengembalikan 404 saat `APP_ENV=production`.

## Batasan file
Boleh: `resources/views/**`, `resources/js/**`, **append-only** `resources/css/app.css`, `app/Support/**`, `app/View/**`, `app/Providers/AppServiceProvider.php`, `app/Enums/Role.php`, `config/business.php`, `routes/web.php`, `public/images/brand-mark.svg`, `tests/**`, `.env.example`. Selain itu → QUESTIONS.md.

## Kriteria lulus
- [ ] `php artisan test` hijau, `vendor/bin/pint --test` bersih.
- [ ] Semua kelas CSS di markup ada di `app.css` (verifikasi dengan grep untuk tiap kelas utama; laporkan yang tidak ada).
- [ ] Tidak ada warna hijau/hex hardcoded baru di Blade; warna hanya dari CSS yang ada.
- [ ] `routes/web.php` tidak memuat rute bisnis (hanya `/dev/ui`, dan `/` yang mengarah ke `/dashboard` boleh ditunda).
- [ ] Laporan T02 di `docs/STATUS.md`.

## Verifikasi oleh orkestrator (setelah selesai, bukan tugasmu)
`npm run build`, jalankan server, tangkap screenshot `/dev/ui` tiap peran (desktop + mobile), cek error konsol.
