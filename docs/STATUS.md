# STATUS

| Task | Judul | Status | Commit |
|---|---|---|---|
| T00 | Fondasi: scaffold, repo, dokumen panduan | selesai | 017c973 |
| T01 | Migration + model + enum + factory | selesai (lulus review Claude) | lihat `git log` (feat(T01)) |

## Log
- 2026-12-23: scaffold Laravel 13 dibuat, dokumen panduan ditulis. Menunggu kredensial DB MariaDB untuk T01.
- 2026-12-23: repo publik kmpery-id/eservis-tpwf dibuat, T00 di-push (017c973). Scope dikoreksi: Laporan ada, performa/target tidak.

## Review T01 (orkestrator)
- Dijalankan ulang oleh Claude: `migrate:fresh` (22 tabel, tanpa performance_targets/wa_*), `php artisan test` (13 test, 105 assertion, DB test terpisah), `pint --test` bersih.
- Skema dicek langsung di MariaDB: semua CHECK aktif (harga komponen NULL, subtotal=qty*harga, enum status/peran/pembayaran/approval).
- Audit jejak Gemini: 8 perintah (baca/grep, migrate:fresh, db:show); tidak menyentuh `.env`, tidak ada git/composer/npm, tidak keluar folder project.
- Deviasi diterima: `session_*` pakai dateTime; `public_token` diberi indeks unik; tabel append-only hanya `created_at`.

## Laporan T01 (pelaksana)
- **Yang dibuat:**
  - **Konfigurasi:** `config/app.php` (timezone `Asia/Makassar`, locale/fallback `id`, faker `id_ID`), `.env.example` (MySQL placeholder tanpa kredensial), `phpunit.xml` (`DB_CONNECTION=mysql`, `DB_DATABASE=eservis_tpwf_test`, host/port/user dari env).
  - **Migration (14 tabel domain sesuai urutan FK + tabel standar Laravel):** `users` (dimodifikasi: `username`, `role`, `is_active`, `session_version`, `last_login_at`, `session_expires_at`, `session_last_seen_at`, `email` nullable), `customers`, `devices`, `service_counters`, `services` (termasuk `service_type`, `estimated_cost`, `wa_notify` default true), `diagnoses`, `service_items` (dengan `CHECK` harga COMPONENT null / SERVICE `subtotal = qty * unit_price`), `customer_approvals` (termasuk `proposal_snapshot_json`, `confirmation_source`), `customer_approval_items` (`service_item_id` RESTRICT + `CHECK` snapshot), `payments`, `service_status_history` (termasuk `duration_minutes`), `service_activities` (termasuk `duration_minutes`), `service_activity_photos`, `service_reviews` (unik `service_id`, termasuk `resolution`, `admin_service`). Tanpa `performance_targets`, `wa_settings`, `wa_outbox`.
  - **Enum (`app/Enums/`):** `Role`, `ServiceStatus`, `DiagnosisSubmission`, `ItemType`, `ApprovalStatus`, `ApprovalSource`, `PaymentType`, `PaymentMethod`, `ActivityType`, `ReviewResolution`, `AdminServiceRating` (semuanya backed string + method `label()`).
  - **Model (`app/Models/`):** 14 model Eloquent dengan `$fillable`, `casts()`, relasi dua arah lengkap, serta `User::isOffice()`, `User::isKepalaToko()`, `User::isTechnician()`.
  - **Factory (`database/factories/`):** 14 factory data palsu Faker `id_ID`.
  - **Test:** `tests/Unit/UserRoleTest.php`, `tests/Feature/Database/SchemaMigrationTest.php`, `tests/Feature/Database/DatabaseConstraintTest.php`, `tests/Feature/Database/ModelRelationshipTest.php`.
- **Verifikasi:**
  - `php artisan migrate:fresh` → **LULUS** (16 migration selesai di MariaDB `eservis_tpwf`).
  - `php artisan test` → **LULUS** (13 tests, 13 passed, 105 assertions di `eservis_tpwf_test`).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan model:show Service` → **LULUS** (atribut, cast, dan 11 relasi terverifikasi).
- **Catatan / hal yang perlu dicermati reviewer:**
  - `users.session_expires_at` dan `users.session_last_seen_at` dibuat sebagai `dateTime` nullable (cast `datetime`) mengikuti konvensi tanggal Laravel di CONVENTIONS.md (di `_ref` SQLite memakai epoch ms integer).
  - `services.public_token` diberi indeks `unique()` (di `_ref` hanya `NOT NULL`).
  - Tabel append-only (`diagnoses`, `customer_approvals`, `payments`, `service_status_history`, `service_activities`, `service_activity_photos`, `service_reviews`) hanya memiliki `created_at` (`UPDATED_AT = null`), `service_counters` hanya `updated_at` (`CREATED_AT = null`), dan `customer_approval_items` tanpa timestamps (`$timestamps = false`) agar persis mengikuti `database.ts`.
