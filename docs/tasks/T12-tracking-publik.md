# T12 — Tracking publik, keputusan pelanggan, ulasan, QR tracking

## Tujuan
Halaman publik **tanpa login** `/tracking` dan `/tracking/{serviceCode}` (mobile-first) persis aplikasi asli: cari tiket, lihat progres, foto aktivitas, ringkasan biaya, **keputusan pelanggan (ACC/Tolak)** atas pengajuan biaya, dan **ulasan** setelah perangkat diambil. Aturan: `docs/SPEC/05-tracking-publik-review.md` (**utama**), `docs/SPEC/04` (approval append-only).

## Baca dulu (hanya baca)
- `_ref/backend/src/server.ts`: `publicServicePayload` (±618–700), `isPublicTokenValid` (±450), `GET /api/public/tracking/:serviceCode` (±2660), `POST …/approval` (±2682–2770), `POST …/review` (±2772–2828), `publicReviewSchema`, `reviewResolutions`/`adminServiceRatings` (±424).
- `_ref/frontend/src/features/tracking/TrackingPage.tsx` (**utama**, 594 baris: langkah progres `resolveStepIndex`, label publik `publicStatusText`, kartu tiket, progres, kartu approval, nota pembayaran, aktivitas+foto, riwayat log, panel ulasan + overlay). `components/StarRating.tsx`.
- Sudah ada: `ApprovalService::recordWithSource` (sumber `CUSTOMER_TRACKING`; dikunci dalam transaksi), `FinancialSummary`, `Phone::normalize`, `PhotoController` `/foto/{token}`, komponen `x-star-rating`, `x-status-badge`, layout `guest`, `config/business.php`, model `ServiceReview`.

## Kerjakan
1. **Rute publik** (tanpa `auth`, dengan throttle mis. `throttle:30,1` untuk GET dan `throttle:10,1` untuk POST): `GET /tracking`, `GET /tracking/{serviceCode}`, `POST /tracking/{serviceCode}/approval`, `POST /tracking/{serviceCode}/review`.
2. **Akses** (SPEC 05): tampil bila `token` valid (`hash_equals`) **atau** `phone` cocok setelah normalisasi; kode tak ada → `Data tracking tidak ditemukan.` (404); tanpa bukti → `Kode tracking membutuhkan token QR atau nomor HP pelanggan.` (403). Form cari di `/tracking`: input kode tiket + nomor HP → redirect ke `/tracking/{kode}?phone=…`. **Aksi (approval/ulasan) wajib token** (`Token tracking tidak valid.` 403); akses via HP saja tidak menampilkan tombol aksi. Jangan bocorkan data apa pun saat akses gagal.
3. **`PublicTrackingService`** menyusun data setara `publicServicePayload` (tanpa id internal pengguna, tanpa nama staf; aktivitas cukup peran). Foto lewat `/foto/{token}` yang sudah ada.
4. **Keputusan pelanggan** — pakai `ApprovalService::recordWithSource(..., ApprovalSource::CUSTOMER_TRACKING, historyNote)`: `status` hanya `APPROVED|REJECTED`; tiket harus `MENUNGGU_PERSETUJUAN` + ada item PENDING, kalau tidak 409 `Pengajuan ini sudah diputuskan atau tidak lagi menunggu konfirmasi.` / `Tidak ada pengajuan pending yang dapat diputuskan.`; `confirmed_by = services.created_by`; semua item `is_locked=true`; catatan default `Keputusan pelanggan melalui halaman tracking.`; riwayat `Pelanggan menyetujui pengajuan melalui tracking.` / `Pelanggan menolak pengajuan melalui tracking.` (sesuaikan `recordWithSource` bila perlu agar kunci item & aktor sesuai, tanpa merusak tes Admin). Replay ditolak. UI: kartu approval di langkah "Menunggu Konfirmasi" menampilkan proposal (diagnosis, komponen tanpa harga, biaya jasa, total) + tombol Setuju/Tolak dengan konfirmasi eksplisit; setelah sukses halaman dimuat ulang tanpa tombol.
5. **Ulasan** (`ReviewService`): token wajib; status harus `DIAMBIL` (409 `Ulasan dapat diberikan setelah perangkat diambil.`); sekali saja (409 `Ulasan untuk tiket ini sudah dikirim.`, juga tangani pelanggaran unik DB); `rating` 1–5, `resolution` RESOLVED/PARTIAL/UNRESOLVED, `admin_service` GOOD/FAIR/POOR, `comment` ≤500 — pesan validasi persis SPEC 05; simpan `technician_id` tiket. UI panel ulasan + overlay "Bagaimana layanan kami?" seperti TSX (boleh disederhanakan animasinya), hasil ulasan tampil setelah terkirim.
6. **Detail tiket internal**: (a) blok samping **Ulasan Pelanggan** untuk tiket `DIAMBIL` (rating bintang, label, resolusi, pelayanan admin, komentar, tanggal `· via tracking`; atau `Pelanggan belum memberikan ulasan.`) seperti TSX ±1273–1300; (b) pada `MENUNGGU_PERSETUJUAN`, detail Admin **me-refresh otomatis** (polling 15–20 dtk hanya saat tab terlihat + saat fokus kembali; berhenti bila status berubah) agar keputusan dari tracking terlihat tanpa reload manual; (c) tautan **Lihat Tracking** (link `/tracking/{kode}?token=…`, buka tab baru) + **QR** tracking untuk peran kantor di hero — QR dibuat **tanpa paket baru**: gunakan SVG yang dihasilkan di server oleh kelas PHP kecil buatan sendiri **atau** tampilkan URL saja bila terlalu rumit (catat pilihan di laporan; jangan menambah dependensi).
7. Halaman publik memakai layout `guest`, judul `Lacak Servis`, nama/kontak usaha dari `config/business.php`, tombol WhatsApp ke nomor usaha (`https://wa.me/<62…>?text=…` pesan persis `publicServicePayload`). Mobile-first; tidak ada data staf.

## Tes
- Akses: token valid/invalid, HP cocok (format berbeda), tanpa bukti 403, kode tak ada 404, akses HP tidak menampilkan aksi, throttle terpasang.
- Keputusan: APPROVED → PROSES, REJECTED → DITOLAK_PELANGGAN, sumber CUSTOMER_TRACKING, `confirmed_by` = pemilik tiket, item terkunci, riwayat kalimat persis, replay 409, token salah 403, status lain 409, hanya 2 nilai status diterima; label "Dicatat Oleh" di riwayat approval internal = `Pelanggan (Tracking)`.
- Ulasan: semua pesan validasi; status bukan DIAMBIL 409; kedua kalinya 409; `technician_id` tersimpan; detail internal menampilkan ulasan.
- Payload publik tidak memuat nama/username staf, token foto benar, harga komponen tidak pernah muncul.

## Batasan file
Boleh: `routes/web.php`, `app/Http/**`, `app/Services/**`, `app/Support/**`, `app/Models/**`, `app/Policies/**`, `resources/views/**`, `resources/js/**`, **append-only** `resources/css/app.css`, `tests/**`, `bootstrap/app.php` (hanya bila perlu throttle/alias). Tanpa paket baru. Jangan menyentuh `.env`, jangan `php artisan serve`.

## Kriteria lulus
- [ ] `php artisan test` hijau, `vendor/bin/pint --test` bersih.
- [ ] Keputusan pelanggan & ulasan atomik (pakai transaksi terkunci yang sudah ada).
- [ ] Laporan T12 di `docs/STATUS.md` + `scripts/handoff.sh done T12 "…"`.
