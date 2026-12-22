# eservis-tpwf

Clone **E-Service** — aplikasi manajemen servis perangkat (intake → diagnosis → estimasi biaya jasa → persetujuan pelanggan → pengerjaan → serah terima) — dibangun ulang dengan **Laravel 13 + Blade + Alpine.js + MariaDB/MySQL**. Tugas kampus mata kuliah TPWF.

## Status
Dalam pengerjaan. Peta task dan progres: [`docs/PLAN.md`](docs/PLAN.md), [`docs/STATUS.md`](docs/STATUS.md). Spesifikasi perilaku: [`docs/SPEC/`](docs/SPEC).

## Fitur (target)
- Peran: Kepala Toko, Admin Service, Teknisi (akses dan kepemilikan tiket per peran)
- Tiket servis dengan foto kondisi awal, diagnosis, estimasi biaya jasa, approval pelanggan (append-only), pembayaran, serah terima
- Tracking publik berbasis QR/token + ulasan pelanggan
- Dashboard per peran dan laporan (Kepala Toko)
- Tema coral

## Menjalankan (lokal)
```bash
composer install
cp .env.example .env && php artisan key:generate
# buat database MariaDB/MySQL `eservis_tpwf`, isi DB_* di .env
php artisan migrate --seed
npm install && npm run dev
php artisan serve
```
Data seed adalah **data palsu**. Repo ini tidak memuat data pelanggan nyata.

## Cara kerja tim
Dikerjakan dengan orkestrasi dua model AI: satu bertugas merancang spesifikasi, memecah task, dan me-review; satu lagi menulis kode per task. Aturan kerja ada di [`AGENTS.md`](AGENTS.md).
