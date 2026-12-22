# SPEC 02 — Model data

**Sumber skema final:** `_ref/backend/src/db/database.ts` (baca seluruh file, termasuk fungsi `ensure*` di bawah — itu kolom tambahan yang berlaku). Spek ini adalah koreksi/penyesuaian atas sumber tersebut.

## Tabel yang dibuat (urutan FK)
`users`, `customers`, `devices`, `service_counters`, `services`, `diagnoses`, `service_items`, `customer_approvals`, `customer_approval_items`, `payments`, `service_status_history`, `service_activities`, `service_activity_photos`, `service_reviews`.
Tabel Laravel standar (`sessions`, `cache`, `jobs`, `password_reset_tokens`) tetap ada bila dibutuhkan; `users` ditimpa sesuai di bawah.

## TIDAK dibuat
- `performance_targets` (fitur performa dikeluarkan dari scope).
- `wa_settings`, `wa_outbox` — ditunda ke task WhatsApp (T16). Kolom `services.wa_notify` **dibuat sekarang** (boolean, default true) agar tidak perlu migrasi ulang.

## Penyesuaian terhadap sumber (sqlite → MySQL/Laravel)
| Asli | Di Laravel |
|---|---|
| `users.password_hash` | `users.password` (cast `hashed`) |
| `users.email` | opsional, nullable, unik (tidak dipakai login) |
| `users.is_active` int | `boolean` default true |
| `users.session_version`, `last_login_at`, `session_expires_at`, `session_last_seen_at` | tetap, semua nullable kecuali `session_version` int default 0 |
| `created_at/updated_at TEXT` | `timestamps()` Laravel (nullable) |
| `received_at`, `completed_at`, `picked_up_at`, `paid_at`, `confirmed_at`, `submitted_at`, `reviewed_at` | `dateTime`/nullable; default `useCurrent()` untuk `received_at`, `paid_at`, `confirmed_at` |
| INTEGER uang (`estimated_cost`, `unit_price`, `subtotal`, `amount`, `total_service_cost_snapshot`, snapshot) | `unsignedBigInteger` |
| `*_json` | kolom `json` (cast `array`) |
| CHECK enum | `string` + backed enum PHP; boleh tambah `CHECK` bila didukung |
| `ON DELETE` | pertahankan semantik asli (RESTRICT / CASCADE / SET NULL) |
| `service_counters(year PK)` | tetap, PK `year` |

## Aturan integritas yang HARUS dipertahankan
- `services.service_code` unik, format `SRV-<tahun>-<0001>`, dari `service_counters` di dalam transaksi (kunci baris `lockForUpdate`).
- `services.public_token` string acak 18 karakter alfanumerik, tak bisa ditebak.
- `service_items`: `item_type = COMPONENT` ⇒ `unit_price` dan `subtotal` **NULL**; `SERVICE` ⇒ keduanya wajib dan `subtotal = qty * unit_price`. (Komponen hanya catatan kebutuhan.)
- `customer_approval_items.service_item_id` **RESTRICT** (histori approval tak boleh kehilangan item).
- `service_reviews.service_id` unik (satu ulasan per tiket).
- `customers`: `normalized_phone` (format 62…), cari pelanggan lama berdasarkan itu.
- `service_activity_photos.stored_name` dan `public_token` unik.

## Enum (nilai persis)
- Role: `KEPALA_TOKO`, `ADMIN_SERVICE`, `TEKNISI`
- ServiceStatus: `MASUK`, `DICEK`, `MENUNGGU_REVIEW_ADMIN`, `MENUNGGU_PERSETUJUAN`, `PROSES`, `MENUNGGU_SPAREPART` (label tampil: *Menunggu Komponen*), `SELESAI`, `MENUNGGU_DIAMBIL`, `DIAMBIL`, `DITOLAK_PELANGGAN`, `DIBATALKAN`, `CLAIM_GARANSI`
- DiagnosisSubmission: `DRAFT`, `SUBMITTED`, `REVIEWED`
- ItemType: `COMPONENT`, `SERVICE`; ItemApproval/Decision: `PENDING`, `APPROVED`, `REJECTED`, `REVISION_REQUESTED`
- ApprovalSource: `ADMIN`, `CUSTOMER_TRACKING`
- PaymentType: `DP`, `PAYMENT`, `FINAL_PAYMENT`, `REFUND`; PaymentMethod: `CASH`, `TRANSFER`, `QRIS`
- ActivityType: `INTAKE`, `WORK_PROGRESS`, `HANDOVER`
- ReviewResolution: `RESOLVED`, `PARTIAL`, `UNRESOLVED`; AdminServiceRating: `GOOD`, `FAIR`, `POOR`
- Konstanta: `services.service_type` default `Service Umum`; tipe khusus `Claim Garansi`.
