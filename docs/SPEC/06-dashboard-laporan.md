# SPEC 06 — Dashboard dan Laporan

> **Performa/target dikeluarkan.** Jangan buat `performance_targets`, `PerformancePanel`, `/laporan/performa`. Field `revenueTarget`, `myIntakeTarget`, `completedTarget` di dashboard asli **dibuang**. **Laporan (ringkasan) tetap ada.**

## Dashboard Teknisi (`dashboard/technician`)
Kartu: Tiket Aktif (status bukan SELESAI/MENUNGGU_DIAMBIL/DIAMBIL/DIBATALKAN/DITOLAK_PELANGGAN), Perlu Diperiksa (`MASUK`,`DICEK`), Menunggu Persetujuan, Dalam Proses (`PROSES`,`MENUNGGU_SPAREPART`), Selesai bulan ini. Di bawahnya tabel **Tiket Ditugaskan ke Saya** (kode tiket, pelanggan, perangkat, status, terakhir diperbarui, tombol Lihat) untuk status `MASUK,DICEK,PROSES,MENUNGGU_SPAREPART`. Tambahan asli: `monthServiceValue`, jumlah dan rata-rata ulasan bulan ini (boleh ikut).

## Dashboard Admin (`dashboard/admin`)
- Lingkup: Admin Service = tiket **miliknya** (`created_by`); Kepala Toko = semua.
- Hitungan: `masuk`, `menungguReview`, `menungguPersetujuan`, `proses` (`DICEK,PROSES,MENUNGGU_SPAREPART`), `selesai`, `menungguDiambil`, `diambil`, `adminActionCount` (`MENUNGGU_REVIEW_ADMIN,SELESAI,MENUNGGU_DIAMBIL`), `monthReceived`, `monthCompleted`, `previousMonthReceived`.
- Antrean tindak lanjut (terlama di atas, hitung "menunggu sejak" dari riwayat status terakhir untuk status itu): review diagnosis (`MENUNGGU_REVIEW_ADMIN`), hubungi pelanggan (`SELESAI`), serah terima (`MENUNGGU_DIAMBIL`); tab "semua".
- Tiket terbaru (5).
- **Kepala Toko** juga melihat pendapatan jasa bulan ini + bulan lalu (net: REFUND dikurangkan). **Admin** melihat capaian pribadi: tiket yang ia terima bulan ini + total pembayaran yang ia terima hari ini (jumlah+banyak transaksi).

## Laporan (`reports/summary`) — **hanya Kepala Toko**
Filter: `dateFrom`, `dateTo` (berdasarkan `received_at` / `paid_at`), `status`, `technicianId`.
Isi: profil usaha, daftar tiket terfilter (+financialSummary), ringkasan ulasan (jumlah, rata-rata, eligible = tiket `DIAMBIL`, distribusi bintang 5..1, hitungan resolution, hitungan adminService), daftar ulasan, ringkasan per teknisi (total, selesai, masih proses), hitung per status, pendapatan bersih (REFUND dikurangkan), pembayaran terbaru (10) dan semua pembayaran terfilter. Tampilan: halaman laporan + versi **cetak**. Sumber tampilan: `_ref/frontend/src/features/reports/ReportsPage.tsx` (abaikan `PerformancePanel.tsx`).
- Profil usaha berasal dari file konfigurasi (`config/business.php` / `.env`), **bukan** halaman edit. Nama, telepon, email, website, alamat. Data uji palsu.
