# T04 — Manajemen Pengguna (khusus Kepala Toko)

## Tujuan
Ganti placeholder `/users` dengan halaman Manajemen Pengguna yang berfungsi penuh: daftar, tambah, ubah, nonaktifkan. Aturan: `docs/SPEC/01-peran-dan-akses.md` (bagian "Autentikasi dan sesi", "Hapus user").

## Baca dulu (hanya baca)
- `_ref/backend/src/server.ts`: skema `userCreateSchema`/`userUpdateSchema`, rute `/api/users*` (±baris 981–1072), fungsi `ensureKepalaTokoRemains` (±507), helper `requiredText` (pesan validasi).
- `_ref/frontend/src/features/users/UsersPage.tsx` (markup + kelas CSS + dialog konfirmasi perubahan).
- Yang sudah ada: `app/Support/SessionManager.php` (mencabut sesi), middleware `kepala`, `x-confirm-dialog` / store Alpine `confirm`, `x-data-table`, `x-status-badge`, `x-breadcrumbs`, view pagination, `Role` enum + `label()`.

## Kerjakan
1. **Route** (grup `auth` + `EnsureValidSession` + `kepala`): `GET /users` (daftar + `?edit={id}` mengisi form), `POST /users`, `PUT /users/{user}`, `DELETE /users/{user}`. Hapus rute placeholder `/users`.
2. **Controller tipis** `UserController` + FormRequest `StoreUserRequest`/`UpdateUserRequest` + kelas domain `App\Services\UserManager` (logika aturan; controller tidak berisi aturan bisnis). Policy/`authorize()`: hanya `KEPALA_TOKO`.
3. **Aturan** (pesan galat identik asli):
   - Buat: `name` ≥2, `username` ≥3 dan **unik** (`Username sudah digunakan.`), `role` ∈ 3 peran, `password` ≥8, `is_active` default aktif. Hash bcrypt. `email` tidak dipakai.
   - Ubah: `name`, `username` (unik selain dirinya), `role`, `is_active`, `password` **opsional** (bila diisi ≥8: `Password minimal 8 karakter.`).
   - **Penjaga** (`ensureKepalaTokoRemains`): tidak boleh menonaktifkan akun sendiri (`Tidak dapat menonaktifkan akun yang sedang digunakan.`), tidak boleh mengubah role akun sendiri (`Tidak dapat mengubah role akun yang sedang digunakan.`), dan tidak boleh membuat jumlah Kepala Toko aktif menjadi nol (`Harus ada minimal satu Kepala Toko aktif.`).
   - Ganti password user **lain** → cabut semua sesinya (`session_version` naik, `session_expires_at/last_seen_at` dikosongkan). Ganti password diri sendiri lewat halaman ini **tidak** mencabut sesi sendiri.
   - "Hapus" = **nonaktifkan** (`is_active=false`), tidak menghapus baris; sudah nonaktif → tombol Hapus tidak tampil. Penjaga yang sama berlaku. User nonaktif langsung kehilangan akses (sudah ditangani `EnsureValidSession`; tambahkan tes).
4. **Tampilan** `resources/views/users/index.blade.php` meniru `UsersPage.tsx`: Breadcrumbs `Dashboard › Pengguna`; `.two-column`; panel kiri form ("Tambah Pengguna"/"Edit Pengguna", eyebrow "Kepala Toko", input Nama, Username, Role, Status (Aktif/Nonaktif), Password (placeholder "Password awal"/"Password baru optional"), tombol "Simpan Pengguna"/"Simpan Perubahan" + "Batal" saat edit, teks `muted`: "Password di-hash dan tidak pernah ditampilkan kembali."); panel kanan tabel (kolom Nama, Username, Role (label), Status, Aksi) + paginasi **20/halaman**. Urutan: aktif dulu, lalu role, lalu nama. Gunakan `<select>` biasa (custom select ditunda).
   - Badge status: pakai `x-status-badge` dengan kelas `status-approved` / `status-rejected` tetapi **label "Aktif" / "Nonaktif"** (penyimpangan sengaja dari asli yang salah memakai "Disetujui/Ditolak"); tambahkan parameter label opsional di komponen bila perlu.
   - **Konfirmasi** via store Alpine `confirm` (bukan `window.confirm`): saat simpan perubahan, bila ada perubahan role / dinonaktifkan / password diganti, tampilkan daftar perubahan seperti asli (judul `Simpan perubahan <nama>?`, tombol `Ya, Simpan`, nada `danger` bila dinonaktifkan). Saat Hapus: judul `Hapus pengguna?`, isi "Akun <nama> akan dinonaktifkan dan tidak bisa login lagi.", tombol `Hapus Pengguna`, nada `danger`.
   - Pesan galat tampil di `.error-text` dalam panel form; sukses lewat flash (`success-text`). Form berfungsi tanpa JS (konfirmasi hanya peningkatan JS).
5. Tambahkan state factory/helper yang perlu. Seeder tidak berubah.

## Tes (Feature, `RefreshDatabase`, `withoutVite()`)
- Hanya Kepala Toko: Admin Service & Teknisi ke `/users` → redirect `/dashboard`; tamu → `/login`.
- Daftar: urutan (aktif→role→nama), paginasi 20 (buat 25 user → halaman 2 berisi 5+seed sesuai), `?edit=` mengisi form.
- Buat: sukses (password ter-hash, bukan plaintext); username duplikat ditolak (case-sensitive sama seperti asli: lihat `UNIQUE`); name <2, username <3, password <8 ditolak dengan pesan benar; role tak valid ditolak.
- Ubah: tanpa password tidak mengubah hash; dengan password <8 ditolak; username duplikat milik orang lain ditolak, milik sendiri boleh.
- Penjaga: nonaktifkan diri sendiri, ubah role diri sendiri, nonaktifkan/ubah role Kepala Toko terakhir → ditolak dengan pesan tepat; bila ada dua Kepala Toko aktif, boleh.
- Reset password user lain mencabut sesinya (request berikut dari sesi user itu → `?ended=replaced`); diri sendiri tidak.
- Nonaktifkan: `is_active=false`, baris tetap ada, user itu tak bisa login dan sesi aktifnya berakhir `?ended=inactive`.
- Tampilan memuat label "Aktif"/"Nonaktif" dan tombol Hapus hanya untuk user aktif.

## Batasan file
Boleh: `routes/web.php`, `app/Http/Controllers/UserController.php`, `app/Http/Requests/**`, `app/Policies/**`, `app/Services/**`, `app/Models/User.php`, `resources/views/users/**`, `resources/views/components/status-badge.blade.php`, `resources/js/**`, **append-only** `resources/css/app.css`, `database/factories/UserFactory.php`, `tests/**`. Selain itu → QUESTIONS.md. Jangan menyentuh `.env`.

## Kriteria lulus
- [ ] `php artisan test` hijau, `vendor/bin/pint --test` bersih.
- [ ] Rute placeholder `/users` dihapus; menu "Pengguna" membuka halaman baru.
- [ ] Tidak ada aturan bisnis di controller/Blade (semua di `UserManager`/Request).
- [ ] Laporan T04 di `docs/STATUS.md` + `scripts/handoff.sh done T04 "…"`.
