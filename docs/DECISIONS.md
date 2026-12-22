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
