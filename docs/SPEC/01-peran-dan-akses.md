# SPEC 01 — Peran, akses, sesi

## Peran (`users.role`)
| Nilai | Nama | Ringkas |
|---|---|---|
| `KEPALA_TOKO` | Kepala Toko | Semua kemampuan Admin Service **+** eksklusif: Manajemen User dan Laporan. |
| `ADMIN_SERVICE` | Admin Service | Terima tiket (intake), assign teknisi, review diagnosis, biaya jasa, hubungi pelanggan, catat approval, pembayaran, serah terima. |
| `TEKNISI` | Teknisi | Diagnosis dan progres pengerjaan pada tiket yang ditugaskan kepadanya. |

- **Peran kantor (office)** = `KEPALA_TOKO` atau `ADMIN_SERVICE`. Implementasi: `User::isOffice()`. Gerbang operasional **wajib** memakai ini, bukan perbandingan `=== ADMIN_SERVICE`.
- Manajemen User dan Laporan: **hanya `KEPALA_TOKO`**.
- Harus selalu ada **minimal satu Kepala Toko aktif**.

## Kepemilikan tiket
- Pemilik tiket = `services.created_by` (admin yang menerima).
- Tindakan **admin** pada tiket (assign, review diagnosis, item biaya, approval, pembayaran, ready-for-pickup, pickup, status) hanya boleh oleh **pemilik** atau **KEPALA_TOKO**. Admin lain **hanya bisa melihat**. Pesan galat 403: `Tiket ini ditangani <nama pemilik>. Hanya <nama pemilik> atau Kepala Toko yang dapat melanjutkan.`
- Label pelaku aktivitas: bila Kepala Toko melanjutkan tiket milik Admin, tampil `<Admin pemilik> (dilanjutkan Kepala Toko: <nama>)`.

## Visibilitas
- Semua user login dapat **melihat** daftar dan detail semua tiket (Teknisi: baca saja).
- **Teknisi hanya boleh memutasi** tiket dengan `technician_id` = dirinya; selain itu 404 `Service tidak ditemukan atau bukan tugas Anda.`
- **Navigasi** (sidebar desktop + bottom-nav mobile, sumber: `_ref/frontend/src/routes/AppLayout.tsx`):
  - Teknisi dan Admin Service: **Dashboard**, **Tiket Servis**.
  - Kepala Toko: sama + dropdown **Manajemen** berisi **Pengguna** (`/users`), **Laporan** (`/reports`), **Pengaturan** (`/settings`, WhatsApp — ditunda ke T16, tautan disembunyikan sampai ada).
  - Menu profil (topbar): **Profil Saya** (`/profile`) dan **Keluar**.
  - Halaman **Pelanggan** (`/customers`) dan **Perangkat** (`/devices`) ada sebagai rute khusus peran kantor, tetapi **tidak ada di menu utama** (diakses dari tautan di halaman lain / tombol di tiket).
  - Rute khusus peran kantor: lihat `isOfficeOnlyRoute` di AppLayout; rute khusus Kepala Toko: `users`, `reports`, `settings`. Akses salah peran → redirect ke `/dashboard`.

## Autentikasi dan sesi
- Login dengan **username + password** (bcrypt). Hanya user `is_active = 1`.
- Salah kredensial → `Username atau password salah.` Pembatas percobaan: gagal beruntun mengunci 15 menit (per klien dan per username). Batas maksimal: lihat `_ref/backend/src/shared/security.ts`.
- **Satu sesi aktif per akun.** Login baru mengakhiri sesi lama (naikkan `users.session_version`). Bila akun aktif di tempat lain, login pertama menampilkan konfirmasi `Akun ini sedang login di perangkat atau browser lain.` (+ waktu terakhir terlihat); jika user setuju (force) sesi lama diambil alih.
- Pesan di halaman login saat sesi berakhir (sumber: `_ref/frontend/src/lib/api.ts` `sessionEndMessages`, yang dilihat pengguna): digantikan login lain → `Anda otomatis keluar karena akun ini login di perangkat atau browser lain.`; dinonaktifkan → `Akun Anda dinonaktifkan. Hubungi Admin Service.`; kedaluwarsa/tidak login → `Sesi Anda telah berakhir. Silakan login kembali.` (Pesan server di `server.ts` hanya untuk API, tidak ditampilkan ke pengguna.)
- TTL sesi: **10 jam** sejak login/aktivitas (lihat `_ref/backend/src/shared/auth/session.ts`).
- Ganti password sendiri tersedia. Reset password user oleh Kepala Toko mengeluarkan user itu dari semua perangkat (naikkan `session_version`).
- Hapus user = **nonaktifkan** (`is_active = 0`), bukan hapus baris. Tidak boleh menonaktifkan/mengubah role akun sendiri, dan tidak boleh membuat Kepala Toko aktif jadi nol. Username unik (409 `Username sudah digunakan.`).

## Akun seed (data palsu)
Seeder membuat: 1 Kepala Toko, 2 Admin Service, 2 Teknisi. Password uji `password` (hanya lokal/seed).
