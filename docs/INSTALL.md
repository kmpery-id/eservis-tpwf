# Panduan Clone & Menjalankan di Komputer Lain

Panduan langkah demi langkah untuk menjalankan **E-Service TPWF** di komputer baru (Windows, macOS, atau Linux).

## 1. Prasyarat

| Kebutuhan | Keterangan |
|---|---|
| Git | untuk clone repo |
| **PHP 8.3+** | cek dengan `php -v`. XAMPP versi lama memakai PHP 8.2, dan itu **tidak cukup** |
| Ekstensi PHP | `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `zip` |
| Composer 2 | pengelola paket PHP |
| Node.js (LTS) + npm | untuk build CSS/JS |
| MySQL / MariaDB | misalnya dari XAMPP, Laragon, atau Herd. phpMyAdmin opsional |

> **Windows:** paling mudah pakai **Laragon** (PHP 8.3+). Kalau memakai XAMPP, pilih versi dengan PHP 8.3+, lalu di `php.ini` hapus tanda `;` di depan `extension=gd`, `extension=zip`, dan `extension=pdo_mysql`.

## 2. Clone & install dependensi

```bash
git clone https://github.com/kmpery-id/eservis-tpwf.git
cd eservis-tpwf
composer install
npm install
npm run build
```

## 3. Buat file `.env`

```bash
cp .env.example .env        # macOS / Linux
copy .env.example .env      # Windows (CMD)
php artisan key:generate
```

## 4. Buat database

Buat database baru (lewat phpMyAdmin atau konsol MySQL):

- Nama: `eservis_tpwf`
- Collation: `utf8mb4_unicode_ci`

```sql
CREATE DATABASE eservis_tpwf CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Lalu isi kredensial database di `.env`:

```dotenv
DB_DATABASE=eservis_tpwf
DB_USERNAME=root
DB_PASSWORD=          # password MySQL di komputer tersebut (XAMPP bawaannya kosong)
```

## 5. Buat tabel & isi data

```bash
php artisan migrate --seed
php artisan db:seed --class=DemoSeeder    # opsional: 30 tiket contoh + foto
```

`DemoSeeder` aman dijalankan berulang (tidak menduplikasi data) dan menolak berjalan di `APP_ENV=production` kecuali `SEED_DEMO=true`.

## 6. Jalankan

```bash
php artisan serve
```

Buka **http://127.0.0.1:8000**

### Akun demo

Password semua akun: `password`

| Username | Peran |
|---|---|
| `kepala` | Kepala Toko |
| `admin1`, `admin2` | Admin |
| `teknisi1`, `teknisi2` | Teknisi |

> Akun ini hanya untuk demo lokal. Ganti password sebelum aplikasi dipakai sungguhan.

## Yang tidak ikut ter-clone (memang disengaja)

- `.env`: dibuat sendiri di tiap komputer (langkah 3)
- `vendor/` dan `node_modules/`: dibuat ulang oleh `composer install` / `npm install`
- Foto upload: foto demo dibuat ulang oleh `DemoSeeder`
- Sesi WhatsApp: scan QR ulang di komputer baru

## Opsional: WhatsApp

```bash
cd sidecar/wa
npm install
```

1. Di `.env`, set `WHATSAPP_ENABLED=true` dan isi `WHATSAPP_SIDECAR_TOKEN=` dengan teks acak.
2. Jalankan sidecar dengan token yang sama:
   - macOS / Linux: `SIDECAR_TOKEN=tokenmu node server.mjs`
   - Windows PowerShell: `$env:SIDECAR_TOKEN="tokenmu"; node server.mjs`
3. Di terminal lain (folder project): `php artisan schedule:work`
4. Di aplikasi: **Manajemen → Pengaturan**, lalu scan QR dengan WhatsApp di HP.

Detail lengkap ada di bagian *WhatsApp Sidecar* di [README](../README.md).

## Opsional: Menjalankan test

1. Buat database kedua: `eservis_tpwf_test` (collation `utf8mb4_unicode_ci`). Test memakai user & password DB dari `.env`.
2. Jalankan:

```bash
php artisan test
```

## Troubleshooting

| Gejala | Solusi |
|---|---|
| `Your PHP version … requires >= 8.3` | Upgrade PHP ke 8.3+ |
| `could not find driver` | Aktifkan `extension=pdo_mysql` di `php.ini` |
| `ext-gd` / `ext-zip` missing saat `composer install` | Aktifkan ekstensi tersebut di `php.ini` |
| `Access denied for user` | Cek `DB_USERNAME` / `DB_PASSWORD` di `.env` |
| `Unknown database` | Database `eservis_tpwf` belum dibuat (langkah 4) |
| Tampilan polos / tanpa CSS | Jalankan `npm run build` |
| Port 8000 sudah terpakai | `php artisan serve --port=8001` |
| `.env` error di baris `APP_NAME` | Nilai yang mengandung spasi wajib diberi tanda kutip: `APP_NAME="E-Service TPWF"` |
| Setelah mengubah `.env` tidak berpengaruh | `php artisan config:clear` |
