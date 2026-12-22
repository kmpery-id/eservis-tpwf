# T01 — Migration, model, enum, factory

## Tujuan
Membuat seluruh skema database dan lapisan model dasar sesuai `docs/SPEC/02-model-data.md`. Belum ada UI, route, atau logika bisnis.

## Baca dulu
- `docs/SPEC/02-model-data.md` (**utama**), `docs/SPEC/01-peran-dan-akses.md` (kolom users).
- `_ref/backend/src/db/database.ts` **seluruh file** (tabel awal + fungsi `ensure*` di bawah = kolom tambahan). Abaikan `performance_targets`, `wa_settings`, `wa_outbox`.

## Kerjakan
1. **Migration** (satu file per tabel, urutan FK benar), memakai Schema builder Laravel, nama kolom sama dengan `database.ts` kecuali penyesuaian di SPEC 02:
   `users` (ubah migration bawaan: tambah `username` unik, `role`, `is_active`, `session_version`, `last_login_at`, `session_expires_at`, `session_last_seen_at`; `email` nullable; `password`), `customers`, `devices`, `service_counters`, `services` (termasuk `service_type`, `estimated_cost`, `wa_notify`), `diagnoses`, `service_items`, `customer_approvals` (termasuk `proposal_snapshot_json`, `confirmation_source`), `customer_approval_items`, `payments`, `service_status_history` (termasuk `duration_minutes`), `service_activities` (termasuk `duration_minutes`), `service_activity_photos`, `service_reviews` (termasuk `resolution`, `admin_service`).
   Indeks dan FK (`onDelete` restrict/cascade/set null) sama seperti asli. Tambahkan `CHECK` untuk aturan `service_items` (COMPONENT ⇒ harga NULL; SERVICE ⇒ harga wajib dan `subtotal = qty*unit_price`) bila MariaDB mendukung lewat `DB::statement`.
2. **Enum PHP** di `app/Enums/` (backed `string`) untuk semua daftar di SPEC 02 bagian Enum. Tambahkan method `label()` untuk `ServiceStatus` (mis. `MENUNGGU_SPAREPART` → "Menunggu Komponen") dan `Role`.
3. **Model Eloquent** di `app/Models/` untuk semua tabel: `$fillable`/`$guarded` rapi, `casts()` (enum, boolean, datetime, array untuk JSON), relasi dua arah (`Customer hasMany Device/Service`, `Service belongsTo Customer/Device/User(technician)/User(creator)`, `Service hasMany Diagnosis/ServiceItem/CustomerApproval/Payment/StatusHistory/Activity`, `Activity hasMany Photo`, `Service hasOne Review`, `CustomerApproval hasMany ApprovalItem`, dst.). `User`: method `isOffice()`, `isKepalaToko()`, `isTechnician()`.
4. **Factory** untuk semua model (data **palsu** Bahasa Indonesia dari Faker; jangan memakai data nyata).
5. Konfigurasi: `config/app.php`/`.env.example` → `APP_TIMEZONE=Asia/Makassar`, `APP_LOCALE=id`, `APP_FALLBACK_LOCALE=id`; `.env.example` DB: `DB_CONNECTION=mysql`, host/port/db placeholder tanpa kredensial nyata. `phpunit.xml` → pakai MySQL `eservis_tpwf_test` (host/port/user dari env, tanpa password di file).
6. **Test** (`tests/Feature/Database/` dan `tests/Unit/`):
   - `migrate:fresh` sukses dan semua tabel + kolom kunci ada.
   - Constraint: COMPONENT dengan harga ditolak DB; SERVICE dengan `subtotal ≠ qty*unit_price` ditolak; `service_code` unik; satu ulasan per tiket; `customer_approval_items.service_item_id` RESTRICT (hapus item beranggota approval gagal).
   - Relasi: buat satu tiket lengkap via factory dan akses semua relasi.
   - `User::isOffice()` untuk tiga peran.
7. **Jangan** dibuat: route, controller, view, seeder user (T03), tabel performa/WA.

## Batasan file
Boleh: `database/**`, `app/Models/**`, `app/Enums/**`, `tests/**`, `config/app.php`, `.env.example`, `phpunit.xml`. Selain itu hubungi via QUESTIONS.md.

## Kriteria lulus
- [ ] `php artisan migrate:fresh` berhasil di DB `eservis_tpwf` tanpa galat, 14 tabel domain + tabel Laravel yang dipakai.
- [ ] `php artisan test` hijau (termasuk test constraint di atas).
- [ ] `vendor/bin/pint --test` bersih.
- [ ] Tidak ada tabel `performance_targets`/`wa_*`.
- [ ] Tidak ada kredensial di file yang dilacak git.
- [ ] Laporan di `docs/STATUS.md` (bagian T01) terisi sesuai AGENTS.md.

## Perintah verifikasi
```
php artisan migrate:fresh
php artisan test
vendor/bin/pint --test
php artisan model:show Service   # opsional, cek relasi
```
