# T17 — Data demo, README, dan rapikan akhir

## Tujuan
Menyiapkan proyek untuk dinilai dosen: **data demo palsu yang realistis** yang menunjukkan setiap fitur, **README** lengkap, dan perapian kecil. Tidak ada fitur baru.

## Kerjakan
1. **`Database\Seeders\DemoSeeder`** (dipanggil manual: `php artisan db:seed --class=DemoSeeder`; **tidak** dipanggil `DatabaseSeeder` default). Wajib:
   - **Aditif & idempoten**: tidak menghapus data; bila sudah ada tiket demo (penanda mis. `services.complaint` berawalan atau tabel kecil penanda — pilih yang tidak mengubah skema, mis. cek `customers.normalized_phone` dalam rentang nomor demo `62811000xxxx`), keluar dengan pesan "Data demo sudah ada."
   - Menolak berjalan di `production` kecuali `SEED_DEMO=true`.
   - Memakai **service domain yang sudah ada** (`ServiceIntakeService`, `TicketAssignmentService`, `DiagnosisService`, `EstimateService`, `ApprovalService::recordWithSource`, `PaymentService`, `ActivityService`, `ProgressService`, `ReviewService`) — bukan insert mentah — agar riwayat status, snapshot approval, dan kunci benar. Gunakan `Carbon::setTestNow()` bergeser untuk menyebar tanggal ±45 hari ke belakang (bulan ini & bulan lalu), lalu kembalikan.
   - Foto: buat PNG sederhana dengan **GD** (latar warna + teks "FOTO DEMO" + kode tiket) lalu lewatkan sebagai `UploadedFile` ke service (melalui `PhotoStorage` yang ada).
   - Komposisi (±30 tiket, nama/nomor palsu Indonesia, nomor HP `0811000xxxx`): beberapa di setiap status (MASUK, DICEK, MENUNGGU_REVIEW_ADMIN, MENUNGGU_PERSETUJUAN, PROSES, MENUNGGU_SPAREPART, SELESAI, MENUNGGU_DIAMBIL, DIAMBIL, DITOLAK_PELANGGAN, DIBATALKAN, CLAIM_GARANSI), dibagi ke admin1/admin2 dan teknisi1/teknisi2; ada komponen (tanpa harga) & biaya jasa; satu siklus revisi (APP-1 Minta Revisi → APP-2 Disetujui); satu keputusan pelanggan via tracking; pembayaran DP/sebagian/lunas/refund; serah terima dengan foto; ulasan 1–5 bintang pada sebagian tiket DIAMBIL; data bulan lalu agar dashboard/laporan punya pembanding. Pakai akun seed yang ada (`kepala`, `admin1`, `admin2`, `teknisi1`, `teknisi2`).
   - Tes: `DemoSeederTest` (jalan di DB test: jumlah tiket per status ≥1, approval ada APP-1/APP-2, ulasan ada, foto tersimpan via `Storage::fake`, idempoten — dijalankan 2× tidak menggandakan, ditolak di production).
2. **README.md** (Bahasa Indonesia, ganti total): deskripsi, fitur per peran, tangkapan layar (tautan ke `docs/screenshots/*.png` — orkestrator yang mengisi gambarnya; tulis daftar nama berkas: `login.png, dashboard-kepala.png, daftar-tiket.png, detail-tiket.png, approval.png, pembayaran.png, tracking-hp.png, laporan.png, nota.png, pengaturan-wa.png`), teknologi, **instalasi** (XAMPP/MariaDB, buat DB, `.env`, `composer install`, `npm install && npm run build`, `php artisan migrate --seed`, `php artisan db:seed --class=DemoSeeder`, `php artisan serve`, `php artisan schedule:work` untuk WhatsApp), **akun demo** (username + password `password`, dengan peringatan hanya untuk lokal), **WhatsApp sidecar** (cara `cd sidecar/wa && npm install && SIDECAR_TOKEN=… node server.mjs`, set `.env` `WHATSAPP_ENABLED=true`, scan QR di Pengaturan), **struktur folder & arsitektur** (Controller tipis → FormRequest → Service → Model, Policy, enum), **pengujian** (`php artisan test`), dan bagian "Catatan pengembangan" yang merujuk `docs/PLAN.md`, `docs/SPEC/`, `docs/DECISIONS.md`. Tanpa data rahasia.
3. **Rapikan**: hapus rute & view `/dev/ui` dan `PlaceholderController` bila tak lagi dipakai (perbarui tes terkait), pastikan tidak ada `TODO(Txx)` tersisa untuk task yang sudah selesai (grep), hapus view/komponen yatim yang tidak dirujuk. Jangan mengubah perilaku.

## Batasan file
Boleh: `database/seeders/**`, `tests/**`, `README.md`, `routes/web.php` (hanya menghapus /dev/ui & placeholder), `app/Http/Controllers/PlaceholderController.php` (hapus), `resources/views/**` (hanya menghapus yang yatim / placeholder / dev), `docs/STATUS.md`. Tanpa paket baru. Jangan menyentuh `.env`, jangan npm/composer, jangan `php artisan serve`, **jangan menjalankan seeder pada database utama** (hanya lewat tes).

## Kriteria lulus
- [ ] `php artisan test` hijau, `vendor/bin/pint --test` bersih.
- [ ] Laporan T17 di `docs/STATUS.md` + `scripts/handoff.sh done T17 "…"`.
