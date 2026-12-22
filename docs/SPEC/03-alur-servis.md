# SPEC 03 — Alur servis dan mesin status

Rujukan kode asli: `_ref/backend/src/server.ts` (rute di bawah). Spek ini merangkum aturannya; bila ragu, ikuti kode asli lalu catat di QUESTIONS.md.

## Alur utama
```
Admin terima servis (MASUK)
→ assign teknisi (opsional saat intake; bisa dialihkan)
→ Teknisi Mulai Pemeriksaan (DICEK)
→ Teknisi tulis diagnosis (DRAFT) → Ajukan (SUBMITTED) ⇒ MENUNGGU_REVIEW_ADMIN
→ Admin catat kebutuhan komponen (needs-only) + biaya jasa → Siapkan estimasi (diagnosis REVIEWED) ⇒ MENUNGGU_PERSETUJUAN
→ Admin hubungi pelanggan → catat approval (atau pelanggan putuskan lewat tracking)
     APPROVED ⇒ PROSES | REJECTED ⇒ DITOLAK_PELANGGAN | REVISION_REQUESTED ⇒ MENUNGGU_REVIEW_ADMIN
→ Teknisi kerjakan: aktivitas pengerjaan (+foto, durasi); PROSES ⇄ MENUNGGU_SPAREPART; lalu SELESAI
→ Admin: Siap Diambil (MENUNGGU_DIAMBIL) → Serahkan Perangkat (DIAMBIL, wajib lunas bila ada biaya)
```

## Transisi dan guard (ringkas)
| Aksi | Siapa | Prasyarat | Hasil |
|---|---|---|---|
| Intake `POST services/intake` | office | data pelanggan+perangkat+keluhan+kondisi; foto kondisi awal (aktivitas `INTAKE`); `estimated_cost` selalu 0 | tiket `MASUK`, kode `SRV-…`, riwayat; DP opsional → pembayaran `DP` |
| Assign/alihkan teknisi | office (pemilik/Kepala Toko) | tiket belum terminal; alasan ≥3 huruf; teknisi aktif. `transfer_type=WARRANTY_CLAIM` → ke Claim Garansi | `technician_id` berubah, riwayat (status tetap) |
| Mulai periksa | teknisi ditugaskan | status `MASUK` | `DICEK` |
| Tambah diagnosis | teknisi ditugaskan | tiket belum terminal; (bila `MASUK` → otomatis `DICEK`) | diagnosis `DRAFT` |
| Ubah diagnosis | teknisi pemilik diagnosis | hanya `DRAFT`, tiket belum terminal | — |
| Ajukan diagnosis | teknisi pemilik | hanya `DRAFT` | diagnosis `SUBMITTED`; tiket `MENUNGGU_REVIEW_ADMIN` |
| Siapkan estimasi (review) | office | diagnosis `SUBMITTED`; ada ≥1 item `SERVICE` berstatus `PENDING` | diagnosis `REVIEWED`; tiket `MENUNGGU_PERSETUJUAN` |
| Catat approval (admin) | office | tiket `MENUNGGU_PERSETUJUAN`, ada item `PENDING` | lihat SPEC 04 |
| Tambah aktivitas pengerjaan | teknisi ditugaskan | status `PROSES` atau `MENUNGGU_SPAREPART`; catatan ≥3 huruf; durasi (jumlah 1–10000 + satuan MINUTE/HOUR/DAY); foto opsional | aktivitas `WORK_PROGRESS` + riwayat |
| Ubah status (teknisi) | teknisi ditugaskan | hanya ke `PROSES`/`MENUNGGU_SPAREPART`/`SELESAI`; asal harus `PROSES`/`MENUNGGU_SPAREPART`; `MENUNGGU_SPAREPART` hanya dari `PROSES` + durasi + catatan≥3; `SELESAI` butuh ≥1 aktivitas `WORK_PROGRESS` | status baru; `completed_at` terisi saat `SELESAI` |
| Siap diambil | office | status `SELESAI` | `MENUNGGU_DIAMBIL` (+antrean WA nanti) |
| Serahkan perangkat | office | status `MENUNGGU_DIAMBIL`; jika biaya jasa > 0 maka pembayaran harus `LUNAS`; foto bukti opsional | `DIAMBIL`, `picked_up_at`, aktivitas `HANDOVER` |
| Ubah status (office) | office | tidak boleh ubah status terminal; `MENUNGGU_DIAMBIL` hanya dari `SELESAI`; `DIAMBIL` **tidak** lewat sini | — |

- Status terminal: `SELESAI`, `MENUNGGU_DIAMBIL`, `DIAMBIL`, `DITOLAK_PELANGGAN`, `DIBATALKAN`, `CLAIM_GARANSI`.
- **Setiap perubahan status** menulis `service_status_history` (status, catatan, durasi bila ada, pelaku).
- `POST /api/services` lama (tanpa foto) **dinonaktifkan** (410); hanya form intake kanonik.

## Claim Garansi
- Intake dengan `service_type = "Claim Garansi"`: tanpa teknisi, tanpa DP, status langsung `CLAIM_GARANSI`, tanpa biaya (`TANPA_BIAYA`).
- Alih tiket ke garansi (`WARRANTY_CLAIM`): `technician_id=NULL`, `status=CLAIM_GARANSI`, `service_type="Claim Garansi"`, `estimated_cost=0`.
- Tiket `CLAIM_GARANSI` dikerjakan **office**: aktivitas boleh dicatat office; status hanya ke `SELESAI` (butuh ≥1 aktivitas `WORK_PROGRESS`) atau `DIBATALKAN`; tidak bisa dialihkan ke teknisi.

## Daftar tiket
- Filter: pencarian `q`, `status` (boleh beberapa dipisah koma, maks 12), `technicianId`, `paymentStatus` (`BELUM_BAYAR|SEBAGIAN|LUNAS|TANPA_BIAYA`), `dateFrom/dateTo`, `owner=me` (office). Paginasi (lihat `pageQuery` di asli). Tiap baris menyertakan `financialSummary`.

## Pelanggan dan perangkat
- Pelanggan dicari lewat `normalized_phone`; intake memakai pelanggan lama bila ada (alamat diperbarui bila diisi) atau membuat baru. Perangkat dibuat baru per intake (tipe, merek, model, serial opsional, catatan).
- CRUD Pelanggan dan Perangkat: daftar+cari, tambah, ubah, lihat detail (riwayat servis). Hapus tidak ada (RESTRICT).
- Normalisasi telepon Indonesia: lihat `_ref/backend/src/shared/utils/phone.ts`.

## Foto
- Foto kondisi awal (intake), progres, dan bukti serah terima disimpan di storage non-publik; akses publik hanya lewat token foto (`/foto/{token}`). Batas jumlah/ukuran/tipe mime: lihat `readPhotoForm`/`persistPhotoFiles` di asli.
