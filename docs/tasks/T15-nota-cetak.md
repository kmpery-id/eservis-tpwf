# T15 — Tanda Terima Barang Servis + Ringkasan Pembayaran (cetak)

## Tujuan
Dua dokumen cetak per tiket untuk peran kantor, persis aplikasi asli: **Tanda Terima Barang Servis** (saat intake; dengan QR tracking) dan **Ringkasan Pembayaran Servis** (nota: biaya jasa disetujui, pembayaran, sisa; komponen di bagian **"Biaya Terpisah di Kasir"** tanpa harga dan **tidak** masuk total). Aturan: `docs/SPEC/04` bagian "Nota/Invoice".

## Baca dulu (hanya baca)
- `_ref/backend/src/server.ts`: `getInvoiceData` (±549), `GET /api/services/:id/receipt` (±2135) dan `/invoice` (±2151).
- `_ref/frontend/src/features/services/ServiceDetailPage.tsx`: `ReportBrandHeader`, `ReportWatermark`, `printA5Report` (±206–234), bubble **Tanda Terima** (±1940–2015: isi, "Keluhan & Kondisi Awal", "Ketentuan Servis", tanda tangan, QR), pemanggilan `PaymentSummaryDocument` (±2020).
- `_ref/frontend/src/components/PaymentSummaryDocument.tsx` (**utama nota**), `_ref/frontend/src/lib/printDocument.ts` (ukuran halaman A5).
- Sudah ada: `QrCodeSvg` (terverifikasi bisa dipindai), `FinancialSummary`, `Format`, `ActorLabel`, layout `layouts/print` (dari T14), logo `public/images/brand-mark.svg`, `config/business.php`, tombol hero (T07) dan panel Pembayaran (T10).

## Kerjakan
1. **Rute** (`auth` + `valid.session` + `office`; policy `view`): `GET /services/{service}/receipt` dan `GET /services/{service}/invoice` → halaman cetak **A5 portrait** (`@page { size: A5 portrait; margin: … }`) memakai `layouts/print` (toolbar layar: Kembali + Cetak; auto `window.print()` saat `?autoprint=1`).
2. **`App\Services\InvoiceService`** menyusun data (setara `getInvoiceData`): tiket + pelanggan + perangkat, diagnosis, biaya jasa APPROVED (nama, qty, harga, subtotal), komponen APPROVED (nama, qty, catatan; **tanpa harga**), pembayaran (tanggal, jenis, metode, nominal, penerima `ActorLabel`; REFUND tampil sebagai pengurang), `FinancialSummary` (Total Jasa, Terbayar, Sisa, Status).
3. **Tampilan** `resources/views/services/print/{receipt,invoice}.blade.php` meniru markup + kelas asli (`receipt-*`, kop usaha `ReportBrandHeader`, watermark logo samar, judul `Tanda Terima Barang Servis` / `Ringkasan Pembayaran Servis`): tanda terima memuat kode tiket, tanggal masuk, pelanggan, perangkat (+serial, kelengkapan), keluhan & kondisi awal, estimasi selesai, **Ketentuan Servis** (salin teks asli), tanda tangan pelanggan & petugas, **QR tracking** (`QrCodeSvg`) + URL tracking. Nota memuat tabel biaya jasa, **Biaya Terpisah di Kasir** (komponen + kalimat bahwa kasir menangani di luar E-Service), riwayat pembayaran, total/terbayar/sisa/status.
4. **Tombol**: di hero detail tiket tambahkan **Tanda Terima** (`secondary-button icon-button`, ikon Printer) → buka receipt di tab baru; di panel Pembayaran tambahkan **Cetak Ringkasan** (`primary-button`) → invoice di tab baru. Setelah intake sukses, flash sukses menautkan "Cetak tanda terima".
5. Tidak ada paket baru (PDF dibuat oleh dialog cetak browser).

## Tes
- `InvoiceService`: komponen tidak pernah punya harga dan tidak masuk total; total = FinancialSummary; refund mengurangi terbayar; tiket tanpa item.
- Akses: Admin pemilik/lain (view boleh), Kepala boleh, Teknisi → redirect `/dashboard`, tamu → login; 404 tiket tak ada.
- Halaman: receipt memuat judul, Ketentuan Servis, SVG QR yang berisi URL tracking+token (cek atribut/teks), `size: A5`; invoice memuat "Biaya Terpisah di Kasir" saat ada komponen dan tidak menampilkan harga komponen; tombol di hero & panel tampil untuk kantor saja.

## Batasan file
Boleh: `routes/web.php`, `app/Http/**`, `app/Services/**`, `app/Support/**`, `resources/views/services/**`, `resources/views/layouts/print.blade.php`, `resources/views/components/**`, `resources/js/**`, **append-only** `resources/css/app.css`, `tests/**`. Tanpa paket baru. Jangan menyentuh `.env`, jangan `php artisan serve`.

## Kriteria lulus
- [ ] `php artisan test` hijau, `vendor/bin/pint --test` bersih.
- [ ] Laporan T15 di `docs/STATUS.md` + `scripts/handoff.sh done T15 "…"`.
