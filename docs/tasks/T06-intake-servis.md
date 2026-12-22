# T06 — Terima Servis (Intake) + foto kondisi awal

## Tujuan
Admin/Kepala Toko membuat tiket servis baru lewat form **Buat Tiket Servis** (`/services/new`): data pelanggan, perangkat, keluhan, 1–5 foto kondisi awal, jenis servis, teknisi opsional. Menghasilkan tiket `MASUK` dengan kode `SRV-<tahun>-<nnnn>`, token publik, riwayat status, aktivitas `INTAKE` + foto. Aturan: `docs/SPEC/03-alur-servis.md` ("Intake", "Claim Garansi", "Foto"), `docs/SPEC/02-model-data.md`.

## Baca dulu (hanya baca)
- `_ref/backend/src/server.ts`: `serviceIntakeSchema` (±baris 1330), rute `POST /api/services/intake` (±1330–1465), `makeServiceCode` (±163), `readPhotoForm`/`persistPhotoFiles`/`insertServiceActivity` (±308–390), konstanta `CLAIM_SERVICE_TYPE`, `generatePublicToken` (`_ref/backend/src/db/database.ts`), `GET /api/users/technicians`.
- `_ref/frontend/src/features/services/ServiceFormPage.tsx` (**utama**: markup, kelas CSS, daftar opsi, pesan validasi per kolom) dan `components/PhotoUploader.tsx`.
- Yang sudah ada: model `Service`, `Customer`, `Device`, `ServiceCounter`, `ServiceActivity(Photo)`, `ServiceStatusHistory`, enum `ServiceStatus`/`ActivityType`, `App\Support\Phone`, `CustomerService`, middleware `office`, `x-breadcrumbs`, `x-status-badge`, `x-icon`.

## Kerjakan
1. **Rute** (grup `auth` + `EnsureValidSession` + `office`): `GET /services/new` (form), `POST /services` (simpan, multipart), `GET /services/{service}` (**halaman detail SEMENTARA**: kode, status badge, pelanggan, perangkat, keluhan, jumlah foto; komentar `TODO(T07)` — T07 menggantinya). Rute `/services` (daftar) tetap placeholder. Tambahan publik: `GET /foto/{token}` menyajikan berkas foto lewat `service_activity_photos.public_token` (404 bila token tak ada; header `Content-Type` sesuai mime, `Cache-Control: private, max-age=3600`).
2. **Kelas domain** (controller tipis, tanpa aturan bisnis di controller/Blade): 
   - `App\Services\ServiceIntakeService::create(User $actor, array $data, array $photos): Service` — satu transaksi DB; bila gagal, berkas yang sudah ditulis dihapus.
   - `App\Services\ServiceCodeGenerator::next(?int $year): string` — pakai `service_counters` dengan `lockForUpdate`, format `SRV-<tahun>-<4 digit>`; hitung ulang per tahun.
   - `App\Support\PublicToken::generate(int $length = 18)` (alfanumerik acak aman secara kriptografi) dipakai untuk `services.public_token`; token foto = 48 karakter hex (`bin2hex(random_bytes(24))`).
   - `App\Services\PhotoStorage` — simpan di **disk privat** (`storage/app/private/service-photos`), nama berkas `uuid.ext` (jpg/png/webp), tidak pernah memakai nama asli di disk.
   - `StoreServiceIntakeRequest` (FormRequest, nested `customer.*`, `device.*`, `service.*`, `photos`).
3. **Aturan intake** (persis asli):
   - Pelanggan: cari `normalized_phone`; ada → pakai (alamat diperbarui bila diisi), tidak → buat baru. Nomor wajib valid Indonesia (`Nomor HP harus valid untuk Indonesia.`). Perangkat: **selalu baris baru** (jenis, merk, model, serial, `notes` = isi "Masa Garansi").
   - Tiket: status `MASUK`, `estimated_cost` **selalu 0**, `condition_received` = `Diterima sesuai informasi awal pelanggan.`, `accessories` = isian Kelengkapan, `wa_notify=true`, `created_by` = pengguna, `estimated_completion` (tanggal opsional).
   - Teknisi opsional: harus `TEKNISI` aktif (`Teknisi tidak ditemukan.`).
   - `service_type` ∈ {Pemeriksaan, Perbaikan, Instalasi, Maintenance, Claim Garansi}; jenis perangkat ∈ {Laptop, Printer, PC, Monitor, Lainnya}.
   - **Claim Garansi**: teknisi dipaksa kosong, DP > 0 ditolak (`Tiket claim garansi tidak memakai DP karena tanpa biaya.`), status langsung `CLAIM_GARANSI` + satu catatan riwayat tambahan `Tiket claim garansi: perangkat diproses melalui service center resmi.`.
   - DP (didukung backend, **tanpa field di form** seperti asli): `dp_amount` > 0 wajib `dp_method` (`Metode pembayaran DP wajib diisi jika DP lebih dari 0.`) → buat `payments` tipe `DP` (catatan `Pembayaran DP saat penerimaan service.`).
   - Riwayat: `MASUK` / `Perangkat diterima dan tiket servis dibuat.`; aktivitas `INTAKE` catatan `Foto kondisi awal saat perangkat diterima.` memuat semua foto.
   - Foto: minimal 1 (`Minimal satu foto wajib diunggah.`), maks 5, JPG/PNG/WebP (`Foto harus berformat JPG, PNG, atau WebP.`), ≤5 MB per foto, tidak boleh kosong.
   - Pesan per-kolom di form (di bawah input, kelas `field-error`) **sama persis** dengan `validateForm()` di TSX (mis. `Nomor telepon pelanggan wajib diisi.`, `Minimal satu foto kondisi awal wajib diunggah.`).
4. **Tampilan** `resources/views/services/create.blade.php` + partial `services/_intake-form.blade.php` (dipakai ulang T07 di modal) meniru `ServiceFormPage.tsx` (kelas `intake-page`, `intake-shell panel`, `intake-section`, `section-dot`, `intake-grid*`, `span-full`, `intake-footer`, dst.): Breadcrumbs `Dashboard › Tiket Servis › Buat Baru`, 3 seksi (Informasi Pelanggan, Informasi Perangkat, Detail Servis), uploader foto (pratinjau, hapus, hitungan `n/5`, pesan "Gunakan JPG, PNG, atau WebP maksimal 5 MB per foto." via Alpine), tombol Batal/"Buat Tiket" ("Membuat..." saat kirim). Pilih Claim Garansi → pilihan teknisi nonaktif berisi "Claim Garansi" + hint "Dikerjakan service center resmi". Gunakan `<select>`/`<input type="date">` biasa (custom select/date picker ditunda). Validasi sisi klien (Alpine) memakai pesan yang sama sebelum kirim; validasi server tetap sebagai pengaman (nilai input dipertahankan via `old()`).
   - Sukses → redirect ke `/services/{id}` dengan flash sukses.
5. Pilihan teknisi dari `User` TEKNISI aktif urut nama (scope di model).
6. **Tanpa** WhatsApp (tidak ada `wa_outbox`; `wa_notify` cukup tersimpan).

## Tes
- Unit: `ServiceCodeGenerator` (urutan 0001, 0002; tahun berbeda mulai 0001 lagi; format), `PublicToken` (panjang, hanya alfanumerik, unik), `PhotoStorage` (nama berkas acak, ekstensi benar).
- Feature (`Storage::fake`, `UploadedFile::fake()`): sukses membuat pelanggan baru + perangkat baru + tiket `MASUK` + riwayat + aktivitas INTAKE + foto (record + berkas); pelanggan lama (nomor beda format) dipakai ulang dan alamat diperbarui; perangkat selalu baru; teknisi tak valid/bukan teknisi/nonaktif ditolak; Claim Garansi (status, teknisi null, DP ditolak, 2 riwayat); DP valid membuat payment, DP tanpa metode ditolak; estimated_cost selalu 0; validasi: nomor tak valid, foto 0/6 buah, mime salah, >5 MB, kolom wajib; **rollback**: bila penyimpanan gagal, tidak ada baris tersisa dan berkas dihapus; akses: Teknisi → redirect `/dashboard`, tamu → `/login`; `GET /foto/{token}` 200 + mime benar, token palsu 404; halaman `create` merender semua kolom; token publik 18 karakter dan unik.

## Batasan file
Boleh: `routes/web.php`, `app/Http/Controllers/{Service,Photo}Controller.php`, `app/Http/Requests/Services/**`, `app/Services/**`, `app/Support/**`, `app/Models/**` (scope/relasi saja), `resources/views/services/**`, `resources/js/**`, **append-only** `resources/css/app.css`, `tests/**`, `config/filesystems.php` (hanya bila perlu disk privat — utamakan disk `local` bawaan). Selain itu → QUESTIONS.md. Jangan menyentuh `.env`.

## Kriteria lulus
- [ ] `php artisan test` hijau, `vendor/bin/pint --test` bersih.
- [ ] Form berfungsi dengan dan tanpa JavaScript (tanpa JS: validasi server + `old()`).
- [ ] Tidak ada nama berkas asli/pengguna di disk; foto tak dapat diakses tanpa token.
- [ ] Laporan T06 di `docs/STATUS.md` + `scripts/handoff.sh done T06 "…"`.
