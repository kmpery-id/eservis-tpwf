# T14 — Laporan (khusus Kepala Toko): ringkasan, ekspor CSV, cetak

## Tujuan
Ganti placeholder `/reports` dengan halaman Laporan seperti aplikasi asli, **tanpa tab/panel Performa & target** (SPEC 06). Aturan: `docs/SPEC/06-dashboard-laporan.md` bagian Laporan.

## Baca dulu (hanya baca)
- `_ref/backend/src/server.ts`: `GET /api/reports/summary` (±2291–2424).
- `_ref/frontend/src/features/reports/ReportsPage.tsx` (**utama**; abaikan semua yang terkait `PerformancePanel`/tab performance): filter (rentang tanggal, status, teknisi, Reset, ringkasan filter), kartu statistik, `report-bar-row`, seksi **Laporan Service**, **Service per Teknisi**, **Pembayaran / Pendapatan Jasa** (Total), **Rekap Ulasan Pelanggan** (skor, sebaran bintang, masalah teratasi, pelayanan admin, tabel ulasan), menu **Ekspor CSV** (`csvValue`, nama berkas, kolom), tombol **Cetak** (dokumen A4 portrait dengan kop usaha `report-print-source`).
- Sudah ada: `FinancialSummary`, `ServiceListQuery`, `Format`, `ActorLabel`, `ReviewMeta`, `x-data-table`, `x-status-badge`, `x-star-rating`, `config/business.php`, logo `public/images/brand-mark.svg`, middleware `kepala`.

## Kerjakan
1. **`App\Services\ReportService::summary(array $filters)`** — filter `dateFrom`/`dateTo` (tiket: `received_at`; pembayaran: `paid_at`), `status`, `technicianId`; hasil: daftar tiket terfilter (+ status bayar), ringkasan ulasan (total, rata-rata 1 desimal, eligible = tiket DIAMBIL terfilter, distribusi 5..1, hitungan resolution & admin_service, daftar ulasan), ringkasan per teknisi (total, selesai = SELESAI/MENUNGGU_DIAMBIL/DIAMBIL, masih proses = bukan selesai/ditolak/dibatalkan; **semua teknisi termasuk yang 0**), hitung per status, pendapatan bersih (REFUND negatif), pembayaran terfilter (penerima via `ActorLabel`). Kueri agregat tanpa N+1; validasi tanggal (`dateFrom` ≤ `dateTo`).
2. **Rute** (`auth` + `valid.session` + `kepala`): `GET /reports` (halaman; filter via query string, paginasi tabel tiket 20/hal jika perlu), `GET /reports/export/{type}` dengan `type` ∈ `services|technicians|payments|reviews` → **CSV** (UTF-8 + BOM agar Excel benar, pemisah koma, escape `"` seperti `csvValue`, nama berkas `laporan-<type>-<YYYYMMDD>.csv`, kolom berbahasa Indonesia seperti TSX, uang integer), `GET /reports/print` → halaman cetak A4 portrait (layout cetak sendiri: kop usaha + logo, periode filter, semua seksi, `@media print`, otomatis `window.print()` dengan JS, tanpa JS tetap bisa dicetak manual). Hapus placeholder `/reports`.
3. **Tampilan** `resources/views/reports/{index,print}.blade.php` meniru TSX (kelas `report-*`): heading "Manajemen / Laporan", aksi **Cetak** dan **Ekspor CSV** (menu dropdown 4 jenis; tanpa JS → daftar tautan), panel filter (tanggal mulai/akhir + preset periode bila komponen sudah ada, status, teknisi, Reset, ringkasan filter aktif), kartu statistik, 4 seksi di atas. Tanpa segmented tab performa.

## Tes
- `ReportService`: tiap filter (tanggal tiket vs tanggal bayar terpisah), pendapatan bersih dengan REFUND, rekap ulasan (rata-rata, distribusi, eligible), per teknisi termasuk teknisi tanpa tiket, hitung status; tanpa data → nol, bukan galat.
- CSV: header `text/csv`, BOM, escape koma/kutip/baris baru, kolom benar, menghormati filter, hanya Kepala Toko.
- Akses: Admin & Teknisi → redirect `/dashboard`; tamu → login.
- Halaman cetak memuat kop usaha + periode; tidak ada kata "Target"/"Performa".

## Batasan file
Boleh: `routes/web.php`, `app/Http/**`, `app/Services/**`, `app/Support/**`, `app/Models/**`, `resources/views/reports/**`, `resources/views/layouts/**` (hanya tambah layout cetak), `resources/views/components/**`, `resources/views/placeholder.blade.php`, `resources/js/**`, **append-only** `resources/css/app.css`, `tests/**`. Tanpa paket baru. Jangan menyentuh `.env`, jangan `php artisan serve`.

## Kriteria lulus
- [ ] `php artisan test` hijau, `vendor/bin/pint --test` bersih.
- [ ] Laporan T14 di `docs/STATUS.md` + `scripts/handoff.sh done T14 "…"`.
