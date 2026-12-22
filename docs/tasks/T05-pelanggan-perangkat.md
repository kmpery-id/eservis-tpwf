# T05 — Pelanggan dan Perangkat (master data)

## Tujuan
Dua halaman master untuk **peran kantor**: `/customers` dan `/devices` (daftar + cari + tambah + ubah + detail dengan riwayat servis). Sekaligus fondasi yang dipakai task berikutnya: normalisasi nomor HP Indonesia dan helper format tanggal/rupiah. Aturan: `docs/SPEC/03-alur-servis.md` (bagian "Pelanggan dan perangkat").

## Baca dulu (hanya baca)
- `_ref/backend/src/server.ts`: `customerSchema`, rute `/api/customers*` dan `/api/devices*` (±baris 1073–1232), `pageQuery`/`paged` (±845).
- `_ref/backend/src/shared/utils/phone.ts` (`normalizeIndonesianPhone`, `formatRupiah`).
- `_ref/frontend/src/lib/api.ts`: `parseApiDate`, `dateText` (format tanggal).
- `_ref/frontend/src/features/customers/CustomersPage.tsx` dan `features/devices/DevicesPage.tsx` (markup + kelas CSS + perilaku).
- Yang sudah ada: model `Customer`, `Device`, `Service` (relasi), factory, middleware `office`, komponen `x-breadcrumbs`, `x-data-table`, `x-status-badge`, view paginasi, `x-confirm-dialog`.

## Kerjakan
1. **Fondasi**
   - `App\Support\Phone::normalize(string): string` — persis `normalizeIndonesianPhone`: ambil digit; kosong → `""`; awalan `62` → tetap; awalan `0` → `62`+sisa; selain itu apa adanya. Validator `Phone::isValidIndonesian()`: hasil normalisasi 10–15 digit dan diawali `62`.
   - `App\Support\Format`: `dateText(?string|Carbon): string` (`-` bila kosong; tanggal saja → `23 Des 2026`; tanggal+jam → `23 Des 2026, 00.59` format locale `id-ID` seperti `Intl dateStyle:"medium" timeStyle:"short"`), `rupiah(int): string` (`Rp 1.234.567`, tanpa desimal). Tambahkan Blade directive/helper bila praktis.
2. **Pelanggan** (`CustomerController`, FormRequest, kelas domain `CustomerService` bila ada aturan; middleware `office`):
   - `GET /customers?q=&page=&selected=`: daftar **20/halaman**, urut `created_at desc, id desc`, pencarian LIKE `%q%` pada `name`, `phone`, `normalized_phone`. `selected={id}` menampilkan panel detail **dan** mengisi form dalam mode ubah.
   - `POST /customers`, `PUT /customers/{customer}`; sukses → redirect ke `?selected=<id>` dengan flash. Tidak ada hapus.
   - Validasi: `name` ≥2, `phone` ≥8 dan valid Indonesia (`Nomor HP harus valid untuk Indonesia.`), `address` opsional. `normalized_phone` diisi otomatis. Duplikat nomor ternormalisasi: **buat** → `Nomor HP sudah terdaftar pada pelanggan lain. Cek data existing sebelum membuat pelanggan baru.`; **ubah** (milik orang lain) → `Nomor HP sudah digunakan pelanggan lain.`
   - Tampilan meniru `CustomersPage.tsx`: heading "Master"/"Pelanggan", `.two-column`: panel form ("Tambah Pelanggan"/"Edit Pelanggan": Nama pelanggan, Nomor HP, Alamat; tombol "Simpan Pelanggan"/"Update Pelanggan" + "Batal"), panel tabel ("Data Pelanggan", form cari "Cari nama / nomor HP", kolom Nama/Nomor HP/Alamat/Aksi→Detail, paginasi). **Petunjuk duplikat** (Alpine, di sisi klien) seperti asli: bila 8 digit terakhir nomor yang diketik cocok dengan pelanggan lain di halaman ini → `error-text` "Nomor mirip/sama ditemukan: <nama> - <nomor>. Cek data existing…" (lihat kalimat penuh di TSX). Panel detail: "Detail Pelanggan" (nama, tombol Refresh), nomor HP, alamat, tabel **Perangkat Milik Pelanggan** (Jenis, Merk/Model, Serial) dan **Histori Service** (10 terbaru: Kode, Perangkat, Status `x-status-badge`, Tanggal `Format::dateText`).
3. **Perangkat** (`DeviceController`, dst.):
   - `GET /devices?q=&customerId=&page=&selected=`: **20/halaman**, `created_at desc, id desc`, `JOIN customers`; pencarian LIKE `%q%` pada `device_type`, `brand`, `model`, `serial_number`, `customers.name`; filter `customerId`.
   - `POST /devices`, `PUT /devices/{device}`; redirect `?selected=<id>`.
   - Validasi: `customer_id` wajib ada di tabel customers, `device_type` ≥2 (default isian "Laptop"), `brand` ≥1, `model` ≥1, `serial_number`/`notes` opsional. Pesan Indonesia (`Pelanggan, jenis perangkat, merk, dan model wajib diisi.` untuk kasus kosong).
   - Tampilan meniru `DevicesPage.tsx`: select pelanggan (semua pelanggan urut nama; tombol simpan nonaktif bila belum ada pelanggan), Jenis perangkat, Merk, Model, Serial number optional, Catatan optional; tabel Pelanggan/Jenis/Merk-Model/Serial/Aksi→Detail; panel detail (Pemilik "<nama> - <HP>", Serial, Catatan, **Histori Service Perangkat** 10 terbaru).
4. Tautan kode servis di riwayat → `url('/services/{id}')` (rute detail belum ada sampai T07; beri komentar `TODO(T07)` dan jangan membuat rutenya). Hapus rute placeholder `/customers` dan `/devices`.
5. Controller tipis; kueri pencarian/urutan di model scope atau service; tidak ada aturan bisnis di Blade.

## Tes
- Unit `Phone`: `0812-3456-7890`, `+62 812 3456 7890`, `62812…`, `812…` (tanpa awalan), kosong, huruf campur; validasi 10–15 digit & awalan 62 (batas bawah/atas).
- Unit `Format`: `dateText` (null → `-`, tanggal saja, tanggal+jam), `rupiah(0)`, `rupiah(1234567)`.
- Feature pelanggan: akses (Teknisi → redirect `/dashboard`, Admin & Kepala boleh, tamu → `/login`); daftar urut + paginasi 20; cari berdasarkan nama/HP/nomor ternormalisasi; buat sukses (normalized terisi); nomor tak valid ditolak; duplikat nomor (format berbeda, hasil normalisasi sama) ditolak dengan pesan buat vs ubah; ubah milik sendiri boleh; `selected` menampilkan detail (perangkat terbaru dulu, ≤10 servis terbaru).
- Feature perangkat: daftar join nama pelanggan; cari tiap kolom + nama pelanggan; filter `customerId`; buat/ubah sukses; pelanggan tak ada ditolak; field wajib ditolak; detail menampilkan pemilik+HP+riwayat servis.

## Batasan file
Boleh: `routes/web.php`, `app/Http/Controllers/{Customer,Device}Controller.php`, `app/Http/Requests/**`, `app/Services/**`, `app/Support/{Phone,Format}.php`, `app/Models/{Customer,Device,Service}.php`, `resources/views/{customers,devices}/**`, `resources/views/placeholder.blade.php`, `resources/js/**`, **append-only** `resources/css/app.css`, `tests/**`. Selain itu → QUESTIONS.md. Jangan menyentuh `.env`.

## Kriteria lulus
- [ ] `php artisan test` hijau, `vendor/bin/pint --test` bersih.
- [ ] Placeholder `/customers` & `/devices` dihapus; kedua halaman berfungsi tanpa JavaScript (petunjuk duplikat = peningkatan JS).
- [ ] `Phone` dan `Format` punya tes unit dan bisa dipakai ulang (tanpa ketergantungan pada controller).
- [ ] Laporan T05 di `docs/STATUS.md` + `scripts/handoff.sh done T05 "…"`.
