# SPEC 04 — Biaya, approval, pembayaran (BAGIAN PALING RAWAN — review ketat)

## Item (`service_items`)
- **COMPONENT** = hanya **catatan kebutuhan komponen** (nama, qty, catatan). `unit_price`/`subtotal` selalu NULL. Tidak masuk total, pembayaran, atau sisa tagihan. Dicatat **office** saja, wajib terkait diagnosis, hanya setelah diagnosis `SUBMITTED`/`REVIEWED`, tidak pada tiket terminal.
- **SERVICE** = **biaya jasa**: `unit_price` wajib, `subtotal = qty * unit_price`. Dicatat office. Teknisi **tidak** boleh mencatat item apa pun (403).
- Ubah biaya jasa (`PUT`): hanya item `SERVICE`; setelah ubah → `approval_status=PENDING`, `is_locked=0`, tiket kembali `MENUNGGU_PERSETUJUAN` (riwayat `Admin Service merevisi estimasi biaya jasa.`). Item `is_locked` yang bukan `REVISION_REQUESTED` tidak bisa diubah.
- Hapus item (`DELETE`): office pemilik; **hanya** item `PENDING`, tidak `is_locked`, dan **belum pernah** muncul di `customer_approval_items`; biaya jasa tunduk pada guard kunci biaya; komponen ditolak pada tiket terminal. Setelah hapus: `services.updated_at` diperbarui + riwayat (status sama) `Kebutuhan komponen|Biaya jasa dihapus: <nama>.` Tidak ada hard-delete item yang punya histori approval.

## Guard kunci biaya jasa (`ensureServiceFeeMutable`)
Tambah/ubah/hapus **biaya jasa** ditolak (400) bila:
1. status tiket ∈ {`SELESAI`, `MENUNGGU_DIAMBIL`, `DIAMBIL`, `DITOLAK_PELANGGAN`, `DIBATALKAN`, `CLAIM_GARANSI`} → `Biaya jasa tidak dapat ditambah atau diubah setelah tiket selesai/ditutup.`
2. sumber biaya = `APPROVED` **dan** status bayar = `LUNAS` → `Biaya jasa tidak dapat ditambah atau diubah setelah transaksi lunas.`
DP/bayar sebagian **tidak** mengunci biaya.

## Ringkasan keuangan (`getFinancialSummary`) — satu-satunya sumber hitungan
```
approvedCost   = SUM(subtotal) item SERVICE berstatus APPROVED ; approvedCount = jumlahnya
estimatedCost  = services.estimated_cost (legacy; intake baru selalu 0)
serviceCost    = approvedCount > 0 ? approvedCost : estimatedCost
costSource     = approvedCount > 0 ? "APPROVED" : "ESTIMATE"
paid           = SUM(amount; REFUND dihitung negatif)
remaining      = max(serviceCost - paid, 0) ; overpaid = max(paid - serviceCost, 0)
noCharge       = serviceCost <= 0
paymentStatus  = serviceCost <= 0 ? (service_type=="Claim Garansi" ? TANPA_BIAYA : BELUM_BAYAR)
                 : paid >= serviceCost ? LUNAS : paid > 0 ? SEBAGIAN : BELUM_BAYAR
```
Biaya nol/belum ditentukan **tidak pernah** `LUNAS` (agar tak melewati guard serah terima).
Implementasi: kelas `App\Services\FinancialSummary` + test unit untuk tiap cabang.

## Approval (append-only)
- Admin mencatat approval (office pemilik/Kepala Toko): tiket harus `MENUNGGU_PERSETUJUAN`; item target = semua item `PENDING` (atau subset `item_ids` yang `PENDING`); minimal 1 item. Status ∈ `APPROVED|REJECTED|REVISION_REQUESTED`, `note` opsional.
- Dalam **satu transaksi**: buat `customer_approvals` (`approval_code = APP-<n+1>` per tiket, `proposal_snapshot_json`, `total_service_cost_snapshot` = jumlah subtotal item `SERVICE`, `confirmed_by`, `confirmation_source=ADMIN`), buat `customer_approval_items` (snapshot nama, qty, catatan, harga/subtotal hanya untuk SERVICE, keputusan), ubah tiap item (`approval_status` = keputusan; `is_locked = 1` kecuali `REVISION_REQUESTED` → 0), ubah status tiket (`APPROVED→PROSES`, `REJECTED→DITOLAK_PELANGGAN`, `REVISION_REQUESTED→MENUNGGU_REVIEW_ADMIN`), tulis riwayat `Approval pelanggan dicatat: <STATUS>.`
- Revisi/kerusakan tambahan = approval **baru**, tidak menimpa yang lama. Riwayat approval tak pernah diubah.
- Tabel riwayat approval menampilkan: kode, keputusan, total jasa, ringkasan proposal, catatan, label **Dicatat Oleh** (netral, bukan "Admin" bila pelanggan yang memutuskan), waktu. Baris lama tanpa catatan → penanda kosong.
- Keputusan pelanggan lewat tracking: lihat SPEC 05.

## Pembayaran (`payments`)
- Hanya office pemilik/Kepala Toko. Tidak boleh pada tiket `DIAMBIL` (`Service yang sudah diambil tidak dapat ditambah pembayaran baru.`).
- Tipe `DP|PAYMENT|FINAL_PAYMENT|REFUND`, metode `CASH|TRANSFER|QRIS`, `amount ≥ 1`, catatan opsional.
- Non-refund: `serviceCost > 0` (`Belum ada tagihan biaya jasa yang perlu dibayar.`) dan `amount ≤ remaining` (`Nominal pembayaran melebihi sisa tagihan jasa.`).
- Refund: `amount ≤ paid` (`Refund tidak boleh melebihi total pembayaran bersih.`).
- DP boleh dicatat saat intake (sebelum biaya final). Tiket garansi tidak boleh DP.
- Setelah transaksi, respons memuat daftar pembayaran + `financialSummary` terbaru.

## Nota/Invoice
- `receipt` dan `invoice` (cetak): data dari `getInvoiceData` di asli. Daftar komponen disetujui ditampilkan di bagian **"Biaya Terpisah di Kasir"** (nama, qty, catatan) dan **dikecualikan** dari Total Jasa/terbayar/sisa.
