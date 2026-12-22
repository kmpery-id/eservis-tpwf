# T10 — Pembayaran (catat bayar, refund, ringkasan, status bayar)

## Tujuan
Peran kantor (pemilik tiket atau Kepala Toko) dapat **mencatat pembayaran biaya jasa** (Pembayaran / Pelunasan / Refund-Koreksi) lewat modal, melihat **ringkasan pembayaran** dan **riwayat pembayaran** di detail tiket. Status bayar mengikuti `FinancialSummary` (sudah ada) dan otomatis memengaruhi kunci biaya jasa (`ServiceFeeGuard`) dan, di T11, syarat serah terima. Aturan: `docs/SPEC/04-biaya-approval-pembayaran.md` bagian "Pembayaran" dan "Ringkasan keuangan" — **ikuti persis**.

## Baca dulu (hanya baca)
- `docs/SPEC/04-...md` (Ringkasan keuangan + Pembayaran).
- `_ref/backend/src/server.ts`: `paymentSchema` + `GET/POST /api/services/:id/payments` (±1872–1915), `getPayments` (±222), `getFinancialSummary` (±458).
- `_ref/frontend/src/features/services/ServiceDetailPage.tsx`: panel "Pembayaran" (±1593–1612), modal "Catat Pembayaran" (±1860–1925), state & handler `emptyPayment` (±158), `openPaymentModal`/`addPayment`/`fillFinalPayment` (±960–1010), helper `nominalInputValue`/`parseNominalInput`.
- Sudah ada: `FinancialSummary`, `ServiceFeeGuard`, `ServicePolicy`, helper Alpine `nominal` (input uang berformat ribuan di panel estimasi — **pakai ulang**), `x-modal`, `x-data-table`, `x-status-badge`, `Format::rupiah/dateText`, `ActorLabel`, model `Payment`, enum `PaymentType`/`PaymentMethod`.

## Kerjakan
1. **`App\Services\PaymentService::record(Service, User, array)`** — semua di DALAM satu `DB::transaction` dengan **`lockForUpdate` pada baris tiket** (validasi sisa tagihan dihitung ulang dari DB setelah dikunci, bukan dari model basi; pelajaran T09: dua pembayaran bersamaan tidak boleh sama-sama lolos dan melebihi tagihan). Aturan persis asli:
   - Otorisasi: peran kantor dan (pemilik atau Kepala Toko) — policy `operate` (pesan 403 kepemilikan seperti sebelumnya).
   - Tiket `DIAMBIL` → `Service yang sudah diambil tidak dapat ditambah pembayaran baru.`
   - `amount` integer ≥ 1; `payment_type` ∈ `DP|PAYMENT|FINAL_PAYMENT|REFUND` (default `PAYMENT`); `payment_method` ∈ `CASH|TRANSFER|QRIS` (wajib); `note` opsional.
   - **Refund**: `amount ≤ paid` (pembayaran bersih) else `Refund tidak boleh melebihi total pembayaran bersih.`
   - **Non-refund**: biaya jasa harus > 0 else `Belum ada tagihan biaya jasa yang perlu dibayar.`; `amount ≤ remaining` else `Nominal pembayaran melebihi sisa tagihan jasa.`
   - `received_by = actor`, `paid_at = now`. Hasil: pembayaran baru + `FinancialSummary` terbaru.
   - Tidak ada edit/hapus pembayaran (append-only; koreksi lewat REFUND).
2. **Rute** (grup `auth` + `EnsureValidSession` + `office`): `POST /services/{service}/payments`. Controller tipis + `StorePaymentRequest`. Sukses → redirect ke detail dengan flash `Pembayaran berhasil dicatat.`; galat ditampilkan di modal (buka kembali otomatis lewat `old()`/errorBag, atau `?payment=1`).
3. **Tampilan** (hanya peran kantor; meniru TSX + kelas asli `payment-panel`, `payment-summary-strip`, `payment-actions`, `inner-collapse`, `payment-modal*`, `money-input`):
   - Panel **Pembayaran** (setelah panel estimasi): judul + teks bantuan "Ringkasan transaksi biaya jasa." + badge status bayar; strip 4 angka (Total Jasa, Terbayar, Sisa Tagihan, Status); tombol **Catat Pembayaran** (hanya bila tiket bukan `DIAMBIL` dan boleh operasi); tombol "Cetak Ringkasan" **jangan dibuat** (T15); `<details class="inner-collapse">` "Riwayat pembayaran (n)" berisi tabel `Tanggal | Jenis | Metode | Nominal | Penerima | Catatan` (jenis & metode berlabel Indonesia: Pembayaran/Pelunasan/Refund-Koreksi/DP; Tunai/Transfer/QRIS; Penerima pakai `ActorLabel`; refund tampil dengan tanda minus atau penanda yang jelas seperti TSX).
   - **Modal "Catat Pembayaran"** (eyebrow = kode tiket, ikon `Banknote`): ringkasan 3 angka (Total Jasa, Terbayar, Sisa Tagihan); form **Jenis Pembayaran** (Pembayaran / Pelunasan / Refund-Koreksi), **Metode** (Tunai/Transfer/QRIS), **Nominal** (input `Rp` berformat ribuan, helper `nominal`, kirim integer), **Catatan**; tombol **Isi Sisa Tagihan** (mengisi nominal = sisa dan jenis = Pelunasan seperti `fillFinalPayment` di TSX) dan **Simpan Pembayaran** (nonaktif bila nominal ≤ 0). Berfungsi tanpa JS (tanpa format ribuan; modal dibuka lewat `?payment=1`).
   - Panel samping **Detail** (sudah ada) otomatis mengikuti ringkasan terbaru.
4. Setelah pembayaran: tombol/form biaya jasa mengikuti kunci (LUNAS dari item APPROVED) — sudah ditangani `ServiceFeeGuard`; **tambahkan tes lintas-fitur** yang membuktikannya.

## Tes (wajib lengkap)
- `PaymentService` unit/feature: semua pesan galat di atas (diambil, refund melebihi, tanpa tagihan, melebihi sisa, nominal 0/negatif/non-integer, jenis/metode tak valid); pembayaran sebagian → `SEBAGIAN`; pas lunas → `LUNAS`; REFUND mengurangi `paid` dan dapat mengembalikan `SEBAGIAN`/`BELUM_BAYAR`; overpaid tidak mungkin dibuat lewat non-refund; biaya jasa 0 (belum ada item APPROVED & estimasi 0) → ditolak; klaim garansi (TANPA_BIAYA) → ditolak (`Belum ada tagihan…`).
- **Paralel/atomik**: dua `record` berturut-turut yang masing-masing "muat" sendiri-sendiri tetapi melebihi sisa bila digabung → yang kedua ditolak (gunakan instance tiket basi seperti tes regresi `ApprovalService`).
- Lintas-fitur: setelah LUNAS dari biaya disetujui → `ServiceFeeGuard` menolak tambah/ubah/hapus jasa; DP/sebagian tidak mengunci; refund yang membuat tidak lunas membuka kunci lagi.
- Otorisasi: Teknisi ditolak, Admin lain (bukan pemilik) 403, Kepala Toko boleh, tamu → login; riwayat penerima memakai `ActorLabel`.
- Tampilan: panel & modal hanya peran kantor; tombol Catat Pembayaran hilang pada tiket `DIAMBIL`; angka ringkasan benar; riwayat berurutan; input nominal berformat dan terkirim sebagai integer.

## Batasan file
Boleh: `routes/web.php`, `app/Http/Controllers/**`, `app/Http/Requests/**`, `app/Policies/**`, `app/Services/**`, `app/Models/**`, `resources/views/services/**`, `resources/views/components/**`, `resources/js/**`, **append-only** `resources/css/app.css`, `tests/**`. Selain itu → QUESTIONS.md. Jangan menyentuh `.env`, jangan `php artisan serve`.

## Kriteria lulus
- [ ] `php artisan test` hijau, `vendor/bin/pint --test` bersih.
- [ ] Semua validasi & perhitungan di dalam transaksi terkunci (`PaymentService`); controller/Blade tanpa aturan bisnis.
- [ ] Laporan T10 di `docs/STATUS.md` + `scripts/handoff.sh done T10 "…"`.
