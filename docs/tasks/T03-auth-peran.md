# T03 — Autentikasi, sesi tunggal, peran, profil

## Tujuan
Login berbasis username, **satu sesi aktif per akun** (login baru mengambil alih sesi lama, dengan konfirmasi), TTL 10 jam, pembatas percobaan login, gerbang peran (kantor / Kepala Toko), halaman Profil (ganti kata sandi), seeder user palsu, dan **halaman placeholder** agar semua menu navigasi bisa diklik. Aturan: `docs/SPEC/01-peran-dan-akses.md` (**wajib dibaca**).

## Baca dulu (sumber asli, hanya baca)
- `_ref/backend/src/server.ts` baris ±900–980 (login, logout, me, change-password: **salin pesan galat persis**).
- `_ref/backend/src/shared/auth/session.ts` (perilaku sesi) dan `_ref/backend/src/shared/security.ts` (pembatas login).
- `_ref/frontend/src/features/auth/LoginPage.tsx` (markup + kelas CSS + modal ambil-alih) dan `features/profile/ProfilePage.tsx`.
- `_ref/frontend/src/routes/AppLayout.tsx` bagian penjaga rute (office-only / kepala-only) dan polling sesi (`checkSession`, interval 20 dtk).
- Yang sudah ada: `app/Models/User.php` (isOffice dsb), `resources/views/layouts/*`, komponen `x-modal`, `x-breadcrumbs`, `x-icon`, store Alpine `confirm`. Kelas CSS login: `login-page`, `login-card`, `login-brand*`, `login-title`, `password-field`, `password-toggle`, `login-session-notice`, `error-text`, `session-takeover-*` (grep di `resources/css/app.css`).

## Kerjakan
1. **Login** `GET/POST /login` (middleware `guest`):
   - Form Blade (layout `guest`) meniru `LoginPage.tsx`: logo+nama usaha, judul "Masuk", Username, Password (+tombol lihat/sembunyi), tombol "Login" ("Memproses..." saat kirim).
   - Pengiriman **via fetch (Alpine)** dengan `Accept: application/json`; server membalas JSON: sukses `200 {redirect}`; `401 {error:"Username atau password salah."}`; `422` validasi; `429 {error:"Terlalu banyak percobaan login gagal. Coba lagi dalam N menit."}` + header `Retry-After`; `409 {code:"SESSION_ACTIVE_ELSEWHERE", error:"Akun ini sedang login di perangkat atau browser lain.", lastSeenAt}`. Tanpa JavaScript, form biasa tetap berfungsi (redirect + pesan galat) kecuali alur ambil-alih.
   - Alur ambil-alih (409): modal `session-takeover-modal` ("Anda sedang login di perangkat lain", teks aktivitas terakhir format `id-ID`, tombol "Batal, kembali ke login" dan "Lanjutkan & keluarkan perangkat lain" yang mengirim ulang dengan `force=true`). Setelah gagal/batal: kosongkan & sembunyikan password, fokus ke kolom password, username tetap.
   - Hanya user `is_active`; bandingkan hash dengan **hash tiruan** bila user tak ada (anti pemetaan waktu).
   - Pembatas (pakai `RateLimiter`/cache Laravel; hitung gagal saja): **5 gagal / 15 mnt per (IP + username huruf kecil)** → kunci 15 mnt; **20 gagal / 15 mnt per username** (semua IP) → kunci 15 mnt. Sukses mereset hitungan IP+username. Pesan menit = `ceil(retryAfter/60)`.
   - Sukses: `Auth::login`, regenerasi sesi, **naikkan `users.session_version`** (mengakhiri sesi lain), isi `session_expires_at = now+10 jam`, `session_last_seen_at = now`, `last_login_at = now`, simpan `session_version` di sesi (`sv`). "Aktif di tempat lain" = `session_expires_at` di masa depan **dan** sesi request ini bukan milik user itu (lihat `findActiveSessionElsewhere`).
2. **Middleware `EnsureValidSession`** (grup `web` untuk rute terautentikasi): tiap request cek ke DB: user tak ada → `none`; `is_active=false` → `inactive`; `sv` ≠ `users.session_version` → `replaced`; `session_expires_at` lewat → `none`. Bila berakhir: logout, redirect `/login?ended=<replaced|inactive|none>`. Perbarui `session_last_seen_at` paling sering tiap 60 detik. Halaman login menampilkan pesan dari `?ended=`: replaced → "Sesi berakhir karena akun ini login di perangkat atau browser lain."; inactive → "Akun Anda dinonaktifkan. Hubungi Admin Service."; none → "Anda harus login." (kelas `login-session-notice`).
3. **Polling sesi** `GET /session/status` → `{active:bool, reason}`; di layout `app` tambahkan Alpine: cek tiap 20 dtk, saat `focus`, dan `visibilitychange` (hanya bila tab terlihat); bila tidak aktif → `location = /login?ended=<reason>`.
4. **Logout** `POST /logout`: naikkan `session_version`, kosongkan `session_expires_at/last_seen_at`, invalidasi sesi, redirect `/login`. Tombol Keluar di layout sudah mengarah ke sini.
5. **Profil** `GET /profile` + `POST /profile/password` (view meniru `ProfilePage.tsx`: Breadcrumbs Dashboard › Profil, panel "Informasi User" (nama, username, peran via `Role::label()`), panel "Ubah Kata Sandi"). Validasi: sandi lama wajib & cocok, baru ≥ 8 karakter, konfirmasi sama (pesan persis dari `server.ts`). Sukses: simpan hash baru, **mulai sesi eksklusif baru** (perangkat lain keluar, perangkat ini tetap login), tampilkan pesan sukses (`success-text`).
6. **Gerbang peran**: alias middleware `office` (KEPALA_TOKO atau ADMIN_SERVICE via `User::isOffice()`) dan `kepala` (`isKepalaToko()`); salah peran → **redirect ke `/dashboard`** (perilaku asli). Terapkan: `office` untuk `/customers`, `/devices`, `/services/new`; `kepala` untuk `/users`, `/reports`, `/settings`. Alias didaftarkan di `bootstrap/app.php`.
7. **Placeholder** (agar navigasi hidup; akan diganti task berikutnya): `GET /` → redirect `/dashboard`; `/dashboard`, `/services`, `/customers`, `/devices`, `/users`, `/reports` merender satu view `placeholder` (Breadcrumbs + `page-heading` + panel "Halaman ini dikerjakan pada task berikutnya (T13/T07/T05/T04/T14)"). Satu `PlaceholderController` boleh dipakai bersama; beri komentar `TODO(Txx)` per rute. Semua di balik `auth` + `EnsureValidSession`. Jangan membuat tautan ke `/settings`.
8. **Seeder** `UserSeeder` (dipanggil `DatabaseSeeder`): 1 Kepala Toko (`kepala`), 2 Admin Service (`admin1`,`admin2`), 2 Teknisi (`teknisi1`,`teknisi2`); nama fiktif Indonesia; password `password` (di-hash). Seeder menolak berjalan di `production` kecuali `SEED_DEMO_USERS=true`. Factory `UserFactory` tambahkan state `kepalaToko()`, `adminService()`, `teknisi()`, `inactive()`.
9. Layout `app`: pakai `auth()->user()` (fallback pratinjau `/dev/ui` tetap jalan); kirim CSRF di semua fetch (`X-CSRF-TOKEN` dari meta).
10. Konfigurasi: `.env.example` dan `.env` sudah `SESSION_LIFETIME=600`; **jangan sentuh `.env`**.

## Tes (Feature; `RefreshDatabase`; `$this->withoutVite()`)
Wajib ada:
- Login sukses (JSON & form biasa): redirect dashboard, kolom `session_version` naik, `session_expires_at ≈ +10 jam`, `last_login_at` terisi.
- Salah password dan username tak dikenal → pesan sama persis `Username atau password salah.` (401). User nonaktif tak bisa login.
- Pembatas: 5 gagal (IP+username sama) → percobaan ke-6 **429** dengan pesan `Coba lagi dalam 15 menit`; login benar tetap ditolak selama kunci; sukses sebelum batas mereset; 20 gagal per username dari IP berbeda → terkunci.
- Ambil-alih: user sudah punya sesi aktif → login dari klien lain tanpa `force` = **409** `SESSION_ACTIVE_ELSEWHERE` + `lastSeenAt`; dengan `force=true` sukses dan request berikut dari sesi **lama** → redirect `/login?ended=replaced`.
- Sesi kedaluwarsa (`session_expires_at` di masa lalu) → `ended=none`; user dinonaktifkan di tengah sesi → `ended=inactive`.
- `/session/status`: aktif vs berakhir (reason).
- Logout mengakhiri sesi dan menaikkan `session_version`.
- Ganti sandi: sandi lama salah ditolak; baru <8 ditolak; konfirmasi beda ditolak; sukses → sesi perangkat lain berakhir, perangkat ini tetap login.
- Gerbang peran: Teknisi ke `/customers`, `/devices`, `/services/new` → redirect `/dashboard`; Admin Service ke `/users`,`/reports` → redirect `/dashboard`; Kepala Toko membuka semuanya (200). Tamu ke `/dashboard` → `/login`.
- Seeder membuat 5 user dengan peran yang benar; menolak di production tanpa flag.
- Halaman login: berisi nama usaha, tidak berisi menu app; menampilkan pesan `?ended=...`.

## Batasan file
Boleh: `routes/web.php`, `bootstrap/app.php`, `app/Http/**`, `app/Models/User.php`, `app/Providers/**`, `app/Support/**`, `database/seeders/**`, `database/factories/UserFactory.php`, `resources/views/{auth,profile,placeholder.blade.php,layouts,components}`, `resources/js/**`, **append-only** `resources/css/app.css`, `tests/**`, `.env.example`. Selain itu → QUESTIONS.md. **Jangan** menyentuh `.env`.

## Kriteria lulus
- [ ] `php artisan test` hijau (semua tes baru + lama), `vendor/bin/pint --test` bersih.
- [ ] Tidak ada rute bisnis selain yang tertulis di atas; `/dev/ui` tetap berfungsi.
- [ ] Semua pesan galat identik dengan aplikasi asli (kutip sumbernya di laporan bila ada yang berbeda).
- [ ] Laporan T03 di `docs/STATUS.md` + `scripts/handoff.sh done T03 "…"`.

## Verifikasi oleh orkestrator (bukan tugasmu)
Build, `migrate:fresh --seed`, `web-check` halaman login, uji alur login/ambil-alih/ganti sandi di browser sungguhan dengan dua konteks.
