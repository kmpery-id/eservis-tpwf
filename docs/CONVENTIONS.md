# Konvensi

## Stack
Laravel 13, PHP 8.3+ (lokal 8.6), Blade, Alpine.js, Vite, MariaDB/MySQL (XAMPP lokal), PHPUnit 12 (bawaan scaffold).
Tanpa Inertia/Livewire/React. **Tailwind hanya dipakai untuk reset bawaan (preflight)** lewat `@import "tailwindcss"` di baris pertama CSS, persis aplikasi asli — **jangan pakai kelas utilitas Tailwind** di Blade. Semua styling = CSS tema asli (`resources/css/app.css`, warna **coral**, ubah lewat token `--c-brand*` di `:root`).

## Struktur
```
app/Enums/            backed enum: Role, ServiceStatus, ItemType, ApprovalStatus, PaymentType, PaymentMethod, ...
app/Models/           Eloquent + relasi + casts enum
app/Http/Controllers/ tipis; logika bisnis di Services
app/Http/Requests/    FormRequest untuk validasi
app/Http/Middleware/  EnsureRole, EnsureSingleSession, ...
app/Policies/         ServicePolicy dsb (kepemilikan tiket)
app/Services/         kelas domain: ServiceStatusService, FinancialSummary, ServiceCodeGenerator, ApprovalService, ...
database/migrations/  satu migration per tabel (urutan sesuai FK)
database/seeders/     data PALSU saja (repo publik)
resources/views/      layouts/, components/, services/, ...
resources/css/        tema (variabel warna coral)
tests/Feature, tests/Unit
```

## Aturan kode
- Controller tipis → Form Request → Service class → Model. Transaksi dengan `DB::transaction`.
- Otorisasi di **server** (middleware/policy/Gate). Menyembunyikan tombol di UI bukan batas keamanan.
- Gunakan helper peran: `User::isOffice()` (KEPALA_TOKO atau ADMIN_SERVICE). **Jangan** membandingkan `role === 'ADMIN_SERVICE'` untuk akses operasional.
- Uang = integer rupiah (kolom `unsignedBigInteger`), tidak ada float.
- Status, tipe, dsb = string + backed enum + cast. Nilai enum persis seperti asli (`MENUNGGU_PERSETUJUAN`, dst).
- Tanggal: kolom `datetime`; zona waktu aplikasi `Asia/Makassar`.
- Pesan error validasi/bisnis dalam Bahasa Indonesia, sama dengan aslinya bila sudah ada di `_ref`.
- Setiap perubahan status memanggil satu pintu (`ServiceStatusService::transition`) yang juga menulis `service_status_history`.

## Verifikasi
```
php artisan migrate:fresh --seed          # DB lokal eservis_tpwf
php artisan test                          # DB test eservis_tpwf_test (lihat phpunit.xml)
vendor/bin/pint --test
```
Test wajib per aturan bisnis penting (lihat kriteria di tiap task). Test memakai database MySQL/MariaDB test, bukan SQLite.

## Git
- Branch `main`. Orkestrator yang commit, satu commit per task: `feat(Txx): ringkasan`.
- Jangan commit: `.env`, `_ref/`, `storage/app/*` (upload), sesi WhatsApp, data asli.
