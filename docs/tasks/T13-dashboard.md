# T13 — Dashboard (Admin/Kepala Toko dan Teknisi)

## Tujuan
Ganti placeholder `/dashboard` dengan dashboard per peran yang setia ke aplikasi asli. Aturan: `docs/SPEC/06-dashboard-laporan.md` (**performa/target dikeluarkan**: tidak ada field target/progress target, tidak ada `performance_targets`).

## Baca dulu (hanya baca)
- `_ref/backend/src/server.ts`: `GET /api/dashboard/admin` (±2211–2262), `GET /api/dashboard/technician` (±2264–2290), `adminQueueRows` + `waitingSinceSql` (±2190–2210), `netIncomeFor`, `monthPeriod`, `serviceFeeSql` (cari definisinya).
- `_ref/frontend/src/features/dashboard/DashboardPage.tsx` (**utama**: `DashboardHighlight`, `DashboardStatus`, susunan Teknisi ±158–240, Admin ±242–410, tab antrean `queue-tabs`, label menunggu & `is-late` ≥2 hari, "Service Terbaru", `monthLabel`).
- Sudah ada: `FinancialSummary`, `ServiceListQuery`, `Format`, `x-status-badge`, `x-icon`, `x-segmented-tabs`, `ActorLabel`.

## Kerjakan
1. **`App\Services\DashboardService`** dengan dua metode `forOffice(User)` dan `forTechnician(User)` — semua angka lewat kueri agregat (tanpa N+1), zona waktu `Asia/Makassar`, "bulan ini/lalu" dari kalender lokal.
   - **Kantor** (Admin Service = hanya tiket miliknya `created_by`; Kepala Toko = semua): `masuk`, `menungguReview`, `menungguPersetujuan`, `proses` (DICEK, PROSES, MENUNGGU_SPAREPART), `selesai`, `menungguDiambil`, `diambil`, `adminActionCount` (MENUNGGU_REVIEW_ADMIN, SELESAI, MENUNGGU_DIAMBIL), `monthReceived`, `monthCompleted`, `previousMonthReceived`; antrean tindak lanjut (terlama di atas, maks 8, tab: Semua / Review Diagnosis (`MENUNGGU_REVIEW_ADMIN`) / Hubungi Pelanggan (`SELESAI`) / Serah Terima (`MENUNGGU_DIAMBIL`)) dengan `waiting_since` = waktu riwayat terakhir untuk status itu (fallback `updated_at`) dan lama menunggu; 5 tiket terbaru. **Kepala Toko**: pendapatan jasa bersih bulan ini & bulan lalu (REFUND dikurangkan). **Admin Service**: tiket yang ia terima bulan ini + pembayaran yang ia terima hari ini (total bersih + jumlah transaksi). Tanpa target.
   - **Teknisi** (tiket `technician_id`=dirinya): `activeTickets` (status bukan SELESAI/MENUNGGU_DIAMBIL/DIAMBIL/DIBATALKAN/DITOLAK_PELANGGAN), `needsCheck` (MASUK, DICEK), `waitingApproval`, `inProgress` (PROSES, MENUNGGU_SPAREPART), `monthCompleted`, `monthServiceValue` (jumlah biaya jasa disetujui tiket yang selesai bulan ini), jumlah & rata-rata ulasan bulan ini; tabel **Tiket Ditugaskan ke Saya** (MASUK, DICEK, PROSES, MENUNGGU_SPAREPART): kode, pelanggan, perangkat, status, terakhir diperbarui, tombol Lihat.
2. **Tampilan** `resources/views/dashboard/{office,technician}.blade.php` meniru TSX (kelas `dashboard-heading`, `dashboard-highlight*`, `dashboard-status-strip`, `dashboard-main-grid`, `dashboard-panel*`, `queue-tabs`, `queue-waiting` + `is-late`, `queue-footer`, `dashboard-latest-*`): kartu sorotan (tanpa progress target), strip status yang menaut ke `/services?status=…`, tab antrean (Alpine; tanpa JS semua tab tampil berurutan atau lewat `?queue=`), daftar terbaru, tautan "Buka semua tiket". Teks bulan berbahasa Indonesia (`Desember 2026`). Angka uang `Format::rupiah`. Kosong → pesan ramah seperti asli.
3. Hapus placeholder dashboard; `/dashboard` memilih view berdasarkan peran.

## Tes
- Unit/Feature `DashboardService`: lingkup Admin vs Kepala (tiket admin lain tidak terhitung untuk Admin), tiap hitungan status, bulan ini vs bulan lalu (buat data dengan tanggal lampau via `Carbon::setTestNow`), pendapatan bersih dengan REFUND, pembayaran hari ini milik admin, antrean urut terlama + tab + `waiting_since` dari riwayat, batas 8, terbaru 5; Teknisi: hanya tiketnya, tiap hitungan, nilai jasa bulan ini hanya item SERVICE APPROVED, ulasan bulan ini; tidak ada field target di payload/HTML.
- Tampilan per peran: Kepala melihat pendapatan, Admin melihat capaian pribadi (tanpa pendapatan toko), Teknisi melihat tabel tugasnya; jumlah kueri konstan.

## Batasan file
Boleh: `routes/web.php`, `app/Http/Controllers/**`, `app/Services/**`, `app/Support/**`, `app/Models/**`, `resources/views/dashboard/**`, `resources/views/components/**`, `resources/views/placeholder.blade.php`, `resources/js/**`, **append-only** `resources/css/app.css`, `tests/**`. Jangan menyentuh `.env`, jangan `php artisan serve`, tanpa paket baru.

## Kriteria lulus
- [ ] `php artisan test` hijau, `vendor/bin/pint --test` bersih.
- [ ] Laporan T13 di `docs/STATUS.md` + `scripts/handoff.sh done T13 "…"`.
