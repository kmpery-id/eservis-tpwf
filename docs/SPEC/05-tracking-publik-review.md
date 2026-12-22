# SPEC 05 — Tracking publik, keputusan pelanggan, ulasan

## Akses tracking
- URL publik: `/tracking/{service_code}?token=<public_token>` (QR) atau `?phone=<nomor HP pelanggan>`.
- Tampilan boleh dibuka dengan **token valid ATAU nomor HP cocok** (dinormalisasi). Selain itu 403 `Kode tracking membutuhkan token QR atau nomor HP pelanggan.`; kode tak ada → 404 `Data tracking tidak ditemukan.`
- **Aksi** (keputusan, ulasan) **wajib token**; nomor HP saja tidak cukup.
- Halaman mobile-first, tanpa login. Memuat status/timeline, perangkat, estimasi biaya jasa, foto aktivitas (via token foto), kontak usaha. Lihat `publicServicePayload` dan `_ref/frontend/src/features/tracking/TrackingPage.tsx` untuk isi dan susunan.

## Keputusan pelanggan (`POST tracking/{code}/approval`)
- Body: `token` (≥12), `status` ∈ `APPROVED|REJECTED` (**hanya dua ini**), `note` opsional.
- Guard: token valid (403 `Token tracking tidak valid.`); status tiket **harus** `MENUNGGU_PERSETUJUAN` (409 `Pengajuan ini sudah diputuskan atau tidak lagi menunggu konfirmasi.`); ada item `PENDING` (409). Ulang keputusan ditolak.
- Transaksi sama dengan approval admin, tetapi: `confirmation_source = CUSTOMER_TRACKING`, `confirmed_by = services.created_by`, semua item `is_locked=1`, catatan default `Keputusan pelanggan melalui halaman tracking.`, riwayat `Pelanggan menyetujui|menolak pengajuan melalui tracking.` `APPROVED→PROSES`, `REJECTED→DITOLAK_PELANGGAN`.
- UI: tampilkan proposal sebelum ACC/tolak; wajib klik konfirmasi; setelah sukses segarkan data dan hilangkan tombol keputusan.
- Detail Admin yang sedang terbuka pada `MENUNGGU_PERSETUJUAN` me-refresh data berkala (hanya saat tab terlihat, dan saat fokus kembali) sampai status berubah.

## Ulasan (`POST tracking/{code}/review`)
- Token wajib; status tiket harus `DIAMBIL` (409 `Ulasan dapat diberikan setelah perangkat diambil.`); satu ulasan per tiket (409 `Ulasan untuk tiket ini sudah dikirim.`).
- Field: `rating` 1–5, `resolution` (`RESOLVED|PARTIAL|UNRESOLVED`), `adminService` (`GOOD|FAIR|POOR`), `comment` ≤500 (opsional). Simpan `technician_id` tiket saat itu.
- Pesan validasi: `Rating minimal 1 bintang.` / `Rating maksimal 5 bintang.` / `Pilih apakah masalah perangkat sudah teratasi.` / `Pilih penilaian pelayanan admin.` / `Komentar maksimal 500 karakter.`

## Foto publik
- `GET /foto/{token}` mengirim berkas foto aktivitas berdasarkan `service_activity_photos.public_token`. Berkas tersimpan di disk privat; tidak ada URL langsung ke storage.
