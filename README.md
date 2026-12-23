# E-Service TPWF (`eservis-tpwf`)

Aplikasi manajemen servis perangkat (**intake → pemeriksaan & diagnosis → estimasi biaya jasa → persetujuan pelanggan → pengerjaan → pembayaran → serah terima → tracking publik & ulasan**) yang dibangun menggunakan **Laravel 13**, **Blade**, **Alpine.js**, dan **MariaDB/MySQL** dengan antarmuka berbahasa Indonesia bertema **coral**.

Proyek ini dibuat sebagai tugas mata kuliah **TPWF** dengan pendekatan *progressive enhancement* (seluruh alur utama tetap bekerja baik dengan maupun tanpa JavaScript) serta perlindungan integritas transaksi di sisi server.

---

## Fitur per Peran

### 1. Kepala Toko (`KEPALA_TOKO`)
- **Dashboard ringkasan**: KPI operasional bulan berjalan & pembanding bulan lalu, sebaran status tiket, tab antrean prioritas, serta akses cepat buat tiket baru.
- **Seluruh operasional tiket**: dapat membuat tiket, melanjutkan tiket milik admin mana pun, mengalihkan teknisi atau mengalihkan ke **Claim Garansi**, menyusun estimasi biaya, mencatat approval, memproses pembayaran/refund, menandai siap diambil, hingga serah terima perangkat.
- **Data master**: kelola **Pelanggan** (normalisasi nomor HP Indonesia & deteksi duplikat) dan **Perangkat** beserta histori servisnya.
- **Manajemen Pengguna** (`/users`): tambah, ubah, reset kata sandi (mencabut sesi perangkat lama), dan nonaktifkan pengguna dengan penjaga minimal 1 Kepala Toko aktif.
- **Laporan** (`/reports`): ringkasan periode (Hari Ini, 7 Hari, 30 Hari, Bulan Ini, rentang kustom), filter status & teknisi, tabel tiket, kinerja teknisi, ringkasan pembayaran, ulasan pelanggan, **ekspor CSV**, dan **cetak laporan A4**.
- **Pengaturan WhatsApp** (`/settings`): hubungkan perangkat via QR sidecar Baileys, aktifkan/matikan kirim otomatis, mode uji (`test_mode`), kirim pesan uji, dan pantau antrean pesan (`wa_outbox`).

### 2. Admin Service (`ADMIN_SERVICE`)
- **Dashboard & Daftar Tiket**: pantau antrean perlu tindakan, filter multi-kriteria (periode, status, preset *Perlu Tindakan Admin*, teknisi, status bayar, pencarian, *Tiket saya*).
- **Penerimaan (Intake)**: formulir tiket baru (halaman penuh atau modal), pilih pelanggan lama/baru, catat perangkat, keluhan, kelengkapan, DP opsional, unggah 1–5 foto kondisi awal privat, serta dukungan langsung tiket **Claim Garansi**.
- **Kepemilikan Tiket**: Admin pembuat tiket memiliki hak penuh melanjutkan tiket miliknya; tiket milik admin lain ditampilkan dalam mode baca (*hanya lihat*) dan dijaga di sisi server lewat Policy.
- **Estimasi & Approval**: catat kebutuhan **Komponen** (tanpa harga — diselesaikan terpisah di kasir) dan **Biaya Jasa**, siapkan approval, catat keputusan pelanggan (*Disetujui*, *Ditolak*, *Minta Revisi*) secara *append-only* (`APP-1`, `APP-2`, …) lengkap dengan snapshot proposal.
- **Pembayaran & Kunci Biaya**: catat DP, Pembayaran sebagian, Pelunasan, dan Refund (Tunai/Transfer/QRIS); biaya jasa otomatis terkunci saat disetujui dan lunas.
- **Dokumen Cetak & Serah Terima**: cetak **Tanda Terima Barang Servis** (A5 portrait + QR tracking) dan **Ringkasan Pembayaran** (A5 portrait), tandai **Siap Diambil**, serta proses **Serah Terima** wajib lunas & bukti foto.
- **WhatsApp Tiket**: kirim ulang notifikasi tahap tiket yang terlewat atau kirim pesan konfirmasi ke pelanggan dari detail tiket.

### 3. Teknisi (`TEKNISI`)
- **Dashboard Teknisi**: ringkasan tugas masuk, perlu dicek, menunggu persetujuan, dan sedang dikerjakan.
- **Pemeriksaan & Diagnosis**: mulai pemeriksaan (`MASUK → DICEK`), simpan diagnosis sebagai `DRAFT`, ubah, lalu ajukan ke Admin (`MENUNGGU_REVIEW_ADMIN`).
- **Progres & Aktivitas Pengerjaan**: catat aktivitas pengerjaan lengkap dengan durasi dan 1–5 foto bukti, ubah status ke **Menunggu Komponen** (wajib alasan & estimasi durasi) atau kembali ke **Dalam Proses**, hingga menandai pekerjaan **Selesai**.
- **Batas Akses**: hanya dapat memodifikasi tiket yang ditugaskan kepadanya; tidak memiliki akses ke biaya, pembayaran, data master, maupun menu Manajemen.

### 4. Pelanggan (Tracking Publik — Tanpa Login)
- Akses via tautan/QR (`/tracking/{kode}?token=...`) atau pencarian kode tiket + nomor HP di `/tracking`.
- Pantau lini masa status beserta foto bertoken privat (`/foto/{token}`), rincian jasa & komponen, serta ringkasan pembayaran.
- Berikan **keputusan persetujuan langsung** (*Setujui* / *Tolak*) saat tiket berada pada status *Menunggu Persetujuan*.
- Kirim **ulasan 1–5 bintang** (satu kali per tiket) setelah perangkat berstatus *Diambil*.

### Keamanan & Autentikasi
- Login menggunakan `username` + kata sandi dengan pembatas percobaan gagal (5 gagal/15 menit per IP+username).
- **Sesi tunggal eksklusif**: login dari perangkat lain menampilkan dialog konfirmasi ambil-alih dan mengeluarkan sesi lama secara otomatis.

---

## Tangkapan Layar

Tangkapan layar disimpan di direktori `docs/screenshots/`:

| Halaman | Berkas | Pratinjau |
|---|---|---|
| Halaman Login | `docs/screenshots/login.png` | ![Halaman Login](docs/screenshots/login.png) |
| Dashboard Kepala Toko | `docs/screenshots/dashboard-kepala.png` | ![Dashboard Kepala Toko](docs/screenshots/dashboard-kepala.png) |
| Daftar Tiket Servis | `docs/screenshots/daftar-tiket.png` | ![Daftar Tiket Servis](docs/screenshots/daftar-tiket.png) |
| Detail Tiket Servis | `docs/screenshots/detail-tiket.png` | ![Detail Tiket Servis](docs/screenshots/detail-tiket.png) |
| Panel & Riwayat Approval | `docs/screenshots/approval.png` | ![Approval Pelanggan](docs/screenshots/approval.png) |
| Panel Pembayaran | `docs/screenshots/pembayaran.png` | ![Pembayaran](docs/screenshots/pembayaran.png) |
| Tracking Publik (Mobile) | `docs/screenshots/tracking-hp.png` | ![Tracking Publik HP](docs/screenshots/tracking-hp.png) |
| Laporan Kepala Toko | `docs/screenshots/laporan.png` | ![Laporan](docs/screenshots/laporan.png) |
| Nota & Ringkasan Cetak (A5) | `docs/screenshots/nota.png` | ![Nota Cetak](docs/screenshots/nota.png) |
| Pengaturan WhatsApp | `docs/screenshots/pengaturan-wa.png` | ![Pengaturan WhatsApp](docs/screenshots/pengaturan-wa.png) |

---

## Teknologi

- **Backend**: PHP 8.3+ (diuji pada PHP 8.6), Laravel 13 (`laravel/framework ^13.17`)
- **Frontend**: Laravel Blade, Alpine.js 3 (`alpinejs ^3.17.6`), Vite 8, CSS tema kustom coral (Tailwind v4 dipakai khusus untuk *preflight* reset, tanpa kelas utilitas di Blade), IBM Plex Sans & IBM Plex Sans Condensed (`@fontsource`)
- **Database**: MariaDB / MySQL (dengan constraint `CHECK` dan transaksi `lockForUpdate`)
- **Integrasi WhatsApp (Opsional)**: Sidecar Node.js lokal dengan Baileys (`sidecar/wa/`)
- **Pengujian & Gaya Kode**: PHPUnit 12, Laravel Pint

---

## Instalasi (Lokal)

> Panduan lengkap langkah demi langkah (termasuk Windows/XAMPP/Laragon dan troubleshooting): **[docs/INSTALL.md](docs/INSTALL.md)**.

### Prasyarat
- PHP 8.3+ dengan ekstensi standar Laravel + **GD** (untuk membuat gambar pada `DemoSeeder`)
- Composer 2
- Node.js 20+ & npm
- MariaDB / MySQL (mis. melalui **XAMPP** atau layanan lokal)

### Langkah Pemasangan

1. **Klon repositori dan pasang dependensi**
   ```bash
   composer install
   npm install && npm run build
   ```

2. **Siapkan database di MariaDB/MySQL (XAMPP)**
   Nyalakan layanan MySQL/MariaDB, lalu buat dua database kosong:
   - `eservis_tpwf` (database aplikasi lokal)
   - `eservis_tpwf_test` (database khusus pengujian PHPUnit)

   ```sql
   CREATE DATABASE eservis_tpwf CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE DATABASE eservis_tpwf_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

3. **Salin dan atur berkas `.env`**
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Sesuaikan kredensial database lokal pada `.env`:
   ```env
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=eservis_tpwf
   DB_USERNAME=root
   DB_PASSWORD=
   ```

4. **Jalankan migrasi & seeder pengguna awal**
   ```bash
   php artisan migrate --seed
   ```
   Perintah ini membuat seluruh tabel dan 5 akun demo standar (`UserSeeder`).

5. **(Opsional) Muat data demo realistis (±30 tiket)**
   ```bash
   php artisan db:seed --class=DemoSeeder
   ```
   `DemoSeeder` bersifat **aditif & idempoten** (aman dijalankan ulang tanpa menghapus data yang ada) serta menghasilkan 30 tiket palsu di seluruh 12 status, lengkap dengan foto kondisi awal/progres/serah terima, komponen & biaya jasa, siklus revisi `APP-1 → APP-2`, persetujuan via tracking publik, pembayaran (DP/sebagian/lunas/refund), ulasan 1–5 bintang, serta data bulan lalu untuk pembanding dashboard dan laporan.

6. **Jalankan aplikasi**
   ```bash
   php artisan serve
   ```
   Buka `http://127.0.0.1:8000` di browser.

7. **(Opsional) Jalankan penjadwalan antrean WhatsApp**
   Jika fitur WhatsApp diaktifkan, jalankan scheduler di terminal terpisah:
   ```bash
   php artisan schedule:work
   ```

---

## Akun Demo

> **Peringatan:** Akun berikut menggunakan kata sandi tetap (`password`) dan **hanya untuk pengembangan/demo lokal**. Baik `UserSeeder` maupun `DemoSeeder` secara bawaan menolak berjalan di lingkungan `production`. Seluruh data pelanggan, perangkat, dan nomor telepon (`0811000xxxx`) adalah **data palsu**.

| Peran | Nama | Username | Password |
|---|---|---|---|
| Kepala Toko | Budi Santoso | `kepala` | `password` |
| Admin Service | Siti Rahmawati | `admin1` | `password` |
| Admin Service | Rina Kusuma | `admin2` | `password` |
| Teknisi | Andi Wijaya | `teknisi1` | `password` |
| Teknisi | Dedi Pratama | `teknisi2` | `password` |

---

## WhatsApp Sidecar (Opsional)

Pengiriman pesan WhatsApp dijalankan oleh layanan sidecar Node.js ringan (`sidecar/wa/`) berbasis Baileys yang hanya mendengarkan di `127.0.0.1`. Laravel tetap memegang seluruh data pengaturan, template, dan antrean (`wa_settings`, `wa_outbox`).

1. **Pasang dependensi dan jalankan sidecar**
   ```bash
   cd sidecar/wa
   npm install
   SIDECAR_TOKEN="ganti-dengan-token-acak-panjang" node server.mjs
   ```
   *(Secara default berjalan di `http://127.0.0.1:3399`; dapat diubah lewat `PORT`.)*

2. **Aktifkan di `.env` Laravel**
   Gunakan token yang sama persis dengan `SIDECAR_TOKEN`:
   ```env
   WHATSAPP_ENABLED=true
   WHATSAPP_SIDECAR_URL=http://127.0.0.1:3399
   WHATSAPP_SIDECAR_TOKEN=ganti-dengan-token-acak-panjang
   ```

3. **Tautkan perangkat & jalankan dispatcher**
   - Login sebagai **Kepala Toko**, buka menu **Manajemen → Pengaturan** (`/settings`).
   - Klik **Hubungkan** lalu pindai kode QR menggunakan WhatsApp di ponsel.
   - Jalankan `php artisan schedule:work` (atau `php artisan wa:dispatch` untuk pengiriman sekali jalan).
   - Disarankan tetap mengaktifkan **Mode Uji (`test_mode`)** dengan nomor uji agar pesan simulasi tidak terkirim ke nomor acak.

Detail endpoint sidecar tersedia di [`sidecar/wa/README.md`](sidecar/wa/README.md).

---

## Struktur Folder & Arsitektur

Aplikasi menerapkan pemisahan lapisan yang tegas: **Controller tipis → FormRequest (validasi) → Service domain (`DB::transaction` + `lockForUpdate`) → Model Eloquent**, dengan otorisasi di sisi server melalui **Middleware** & **Policy** serta tipe status berbasis **Backed Enum**.

```text
app/
├── Console/          # Perintah Artisan (termasuk wa:dispatch)
├── Enums/            # Backed enum: Role, ServiceStatus, ApprovalStatus, PaymentType, dll.
├── Http/
│   ├── Controllers/  # Controller tipis per modul (Auth, Service, Diagnosis, Estimate, Approval, Payment, Progress, Tracking, Report, Settings, dll.)
│   ├── Middleware/   # EnsureValidSession (sesi tunggal), EnsureOfficeRole, EnsureKepalaTokoRole
│   └── Requests/     # FormRequest validasi & pesan Bahasa Indonesia
├── Models/           # 16 model Eloquent + relasi & cast enum
├── Policies/         # ServicePolicy (kepemilikan tiket), UserPolicy
├── Services/         # Logika bisnis & transaksi atomik:
│   │                 # ServiceIntakeService, ServiceStatusService, TicketAssignmentService,
│   │                 # DiagnosisService, EstimateService, ServiceFeeGuard, ApprovalService,
│   │                 # PaymentService, FinancialSummary, ActivityService, ProgressService,
│   │                 # ReviewService, PublicTrackingService, DashboardService, ReportService,
│   │                 # InvoiceService, PhotoStorage, CustomerService, DeviceService, UserManager
│   └── WhatsApp/     # WaOutbox, WaTemplates, WaSidecarClient, WaDispatcher
├── Support/          # Phone, Format, Icons, StatusLabel, QrCodeSvg, SessionManager, LoginLimiter
└── View/             # View composer profil usaha
database/
├── factories/        # Factory data palsu (Faker id_ID)
├── migrations/       # Migrasi berurutan sesuai FK & CHECK constraint MariaDB/MySQL
└── seeders/          # DatabaseSeeder, UserSeeder (5 akun), DemoSeeder (30 tiket)
resources/
├── css/              # Tema coral kustom (variabel --c-brand* di :root)
├── js/               # Alpine.js & komponen UI progresif (CustomSelect, DatePicker, AnchorBubble, animasi)
└── views/            # Layouts (app, guest, print), komponen Blade, dan halaman fitur
sidecar/wa/           # Layanan sidecar Node.js Baileys untuk WhatsApp
tests/
├── Feature/          # Uji integrasi HTTP, peran, alur servis, approval, pembayaran, tracking, seeder
└── Unit/             # Uji unit enum, perhitungan finansial, guard biaya, format, komponen UI
```

---

## Pengujian

Pastikan database pengujian `eservis_tpwf_test` sudah dibuat di MariaDB/MySQL (konfigurasi di `phpunit.xml`), lalu jalankan:

```bash
php artisan test
```

Untuk memeriksa kesesuaian format kode PHP (Laravel Pint):

```bash
vendor/bin/pint --test
```

---

## Catatan Pengembangan

Seluruh perancangan, spesifikasi aturan bisnis, riwayat keputusan teknis, dan laporan pengerjaan terdokumentasi di folder `docs/`:

- **Peta fase & urutan task**: [`docs/PLAN.md`](docs/PLAN.md)
- **Konvensi kode & struktur**: [`docs/CONVENTIONS.md`](docs/CONVENTIONS.md)
- **Spesifikasi aturan bisnis**: [`docs/SPEC/`](docs/SPEC/)
  - [`01-peran-dan-akses.md`](docs/SPEC/01-peran-dan-akses.md)
  - [`02-model-data.md`](docs/SPEC/02-model-data.md)
  - [`03-alur-servis.md`](docs/SPEC/03-alur-servis.md)
  - [`04-biaya-approval-pembayaran.md`](docs/SPEC/04-biaya-approval-pembayaran.md)
  - [`05-tracking-publik-review.md`](docs/SPEC/05-tracking-publik-review.md)
  - [`06-dashboard-laporan.md`](docs/SPEC/06-dashboard-laporan.md)
- **Keputusan arsitektur & perilaku**: [`docs/DECISIONS.md`](docs/DECISIONS.md)
- **Status pengerjaan & tinjauan**: [`docs/STATUS.md`](docs/STATUS.md)
