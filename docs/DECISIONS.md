# DECISIONS — keputusan orkestrator (Claude) untuk direview bersama user

Mode otonom sejak 2026-12-23 (user tidur): bila ragu pada desain/perilaku, orkestrator memilih opsi terbaik, mencatatnya di sini, dan lanjut. Format: `D-nn · task · keputusan · alasan · alternatif · dampak bila diubah`. Tandai **[REVIEW]** bila perlu perhatian khusus user.

## Keputusan sebelum mode otonom (sudah disetujui/diketahui user)
- D-01 · T00 · Stack Laravel 13 + Blade + Alpine.js + MariaDB (XAMPP); tanpa Inertia/Livewire. Alasan: syarat kelas dosen.
- D-02 · T02 · Warna coral: merek `#E5533D`, fill tombol `#C9432F` (kontras 4,85:1), hover `#B33A28`, soft `#FDECE8`. CSS asli diwarnai ulang lewat `scripts/recolor-theme.py`; hijau "sukses" & WhatsApp dipertahankan.
- D-03 · T02 · Tailwind dipertahankan **hanya** untuk reset bawaan (preflight), persis aplikasi asli.
- D-04 · T04 · Badge status pengguna berlabel **Aktif/Nonaktif** (asli memakai "Disetujui/Ditolak" — keliru).
- D-05 · T03 · Teks pesan sesi berakhir mengikuti frontend asli (`api.ts`), bukan pesan API server.
- D-06 · T05 · Petunjuk "nomor mirip" aktif setelah ≥8 digit (asli memberi peringatan palsu pada awalan `08`).
- D-07 · T04 · Keunikan `username` mengikuti kolasi MariaDB (tidak peka huruf besar/kecil).
- D-08 · T07 · Opsi status `MENUNGGU_SPAREPART` berlabel **Menunggu Komponen** di semua tempat (asli tidak konsisten).

## Keputusan mode otonom
(diisi di bawah)
- D-09 · T07 · Filter daftar tiket di lebar 1025–1399px: tombol aksi (Tiket saya/Reset) turun ke baris kedua, rata kanan. Alasan: kontrol periode (preset + 2 tanggal) lebih lebar dari versi asli → meluap 90 px di 1280px. Alternatif: perkecil kontrol. Dampak: murni CSS (`app.css`, blok "Koreksi orkestrator (T07)").
- D-10 · T07 · Tautan "Tiket Baru" berupa `<a href="/services/new">` yang di-upgrade JS menjadi modal intake (tetap jalan tanpa JS). Alasan: progressive enhancement. Alternatif: tombol murni JS.
- D-11 · T07 · Detail tiket sengaja belum memuat Perbarui Status/Diagnosis/Estimasi/Approval/Pembayaran/Serah terima/Tanda Terima/WhatsApp — ditambahkan task T08–T15 (kerangka `ticket-workspace`/`ticket-layout` disiapkan).
- D-12 · T09 · **[REVIEW]** Mengubah biaya jasa PENDING saat masih ada diagnosis `SUBMITTED` (estimasi belum disiapkan) **tidak** memindahkan status tiket dan tidak menulis riwayat "merevisi"; langkah "Simpan & Siapkan Approval" tetap wajib. Aplikasi asli memindahkan ke `MENUNGGU_PERSETUJUAN` langsung (melompati langkah, diagnosis tertinggal SUBMITTED). Siklus revisi (diagnosis sudah REVIEWED) tetap seperti asli. Alternatif: tiru asli persis. Dampak bila diubah: 1 blok di `EstimateService::updateServiceFee`.
- D-13 · T09 · **[REVIEW]** Approval & "Siapkan estimasi" divalidasi **di dalam transaksi dengan penguncian baris** (bukan sebelumnya). Alasan: MySQL multi-proses + keputusan pelanggan lewat tracking (T12) bisa bersamaan dengan Admin; asli (SQLite satu proses) tidak mengalami ini. Dibuktikan dengan 3 POST paralel → 1 approval.
- D-14 · T09 · Tombol "Simpan & Siapkan Approval" dan "Catat Approval" memakai dialog konfirmasi (store `confirm`); isi dialog memuat keputusan + total pengajuan.
- D-15 · T11 · **[REVIEW]** Server membatasi perubahan status manual oleh peran kantor ke `DIBATALKAN`, `DITOLAK_PELANGGAN`, `MENUNGGU_DIAMBIL` (dari SELESAI) dan (tiket claim) `SELESAI`/`DIBATALKAN`. Aplikasi asli menerima status apa pun di endpoint (hanya UI yang membatasi) — celah yang memungkinkan lompat status. Alternatif: tiru asli persis.
- D-16 · T02→T16b · Dropdown custom (morph), date picker custom, panel morph/anchor-bubble, dan animasi (jelly, page-slide, press-bounce) ditunda ke task khusus **T16b** setelah semua fitur bisnis selesai. Alasan: perilaku bisnis diuji dulu di kontrol bawaan yang stabil, lalu dipoles tanpa mengubah alur. Sampai T16b: `<select>`/`<input type=date>`/modal biasa.
- D-17 · T16b · **[REVIEW]** Animasi geser antar halaman memakai WAAPI (bukan Cross-Document View Transitions). Alasan: transisi lintas dokumen sering dibatalkan browser → galat konsol berulang; aplikasi asli adalah SPA (transisi satu dokumen) sehingga tak ada padanan langsung. Efek visual setara (geser 28px + fade 260ms).
