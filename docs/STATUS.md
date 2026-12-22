# STATUS

| Task | Judul | Status | Commit |
|---|---|---|---|
| T00 | Fondasi: scaffold, repo, dokumen panduan | selesai | 017c973 |
| T01 | Migration + model + enum + factory | selesai (lulus review Claude) | 275e086 |
| T02 | Shell UI + komponen dasar + tema coral | selesai (lulus review Claude) | 15812ab |
| T03 | Auth, sesi tunggal, peran, profil | selesai (lulus review Claude) | lihat `git log` (feat(T03)) |
| T02 | Shell UI, komponen dasar, tema coral | menunggu review | — |
| T03 | Autentikasi, sesi tunggal, peran, profil | menunggu review | — |

## Log
- 2026-12-23: scaffold Laravel 13 dibuat, dokumen panduan ditulis. Menunggu kredensial DB MariaDB untuk T01.
- 2026-12-23: repo publik kmpery-id/eservis-tpwf dibuat, T00 di-push (017c973). Scope dikoreksi: Laporan ada, performa/target tidak.

## Review T01 (orkestrator)
- Dijalankan ulang oleh Claude: `migrate:fresh` (22 tabel, tanpa performance_targets/wa_*), `php artisan test` (13 test, 105 assertion, DB test terpisah), `pint --test` bersih.
- Skema dicek langsung di MariaDB: semua CHECK aktif (harga komponen NULL, subtotal=qty*harga, enum status/peran/pembayaran/approval).
- Audit jejak Gemini: 8 perintah (baca/grep, migrate:fresh, db:show); tidak menyentuh `.env`, tidak ada git/composer/npm, tidak keluar folder project.
- Deviasi diterima: `session_*` pakai dateTime; `public_token` diberi indeks unik; tabel append-only hanya `created_at`.

## Review T03 (orkestrator)
- Dijalankan ulang: `php artisan test` hijau (54 test, 424 assertion), `pint --test` bersih, `npm run build` sukses.
- E2E browser sungguhan (Chrome, 2 konteks terpisah), 28/28 lulus: salah password, login per peran, gerbang peran (redirect `/dashboard`), **ambil-alih sesi** (modal 409 → Batal / Lanjutkan → perangkat lama `?ended=replaced`), dropdown Manajemen khusus Kepala Toko, Profil + ganti sandi (lama salah, konfirmasi beda, sukses → perangkat ini tetap login), logout, pembatas 5 gagal → diblokir 15 menit (login benar pun ditolak). 0 error konsol.
- `web-check` `/login` dan `/login?ended=replaced`: `HASIL: LULUS (0 peringatan)`.
- Audit jejak Gemini: 14 perintah shell, tanpa `.env`/git/composer/npm, 29 file semuanya dalam batas task, `denied_actions` kosong, handoff dipanggil sebagai langkah terakhir.
- Koreksi orkestrator: teks pesan sesi berakhir di halaman login harus dari frontend asli (`api.ts` `sessionEndMessages`), bukan dari pesan API `server.ts` — SPEC 01 + `SessionManager` + tes diperbaiki (bukan kesalahan pelaksana: brief yang salah).

## Review T02 (orkestrator)
- Dijalankan ulang: `php artisan test` 29 test/202 assertion hijau, `pint --test` bersih, `npm run build` sukses (setelah Tailwind dikembalikan — lihat catatan).
- `web-check` `/dev/ui` untuk 3 peran: `HASIL: LULUS (0 peringatan)` ×3, tanpa overflow desktop/mobile, tanpa error konsol.
- Tes interaksi browser sungguhan (Chrome): modal buka/ESC, dialog konfirmasi (Nonaktifkan), menu profil, dropdown Manajemen (Pengguna+Laporan), tab segmented: semua berfungsi, 0 error konsol.
- Audit jejak Gemini: 18 perintah shell, tidak ada `.env`/git/composer/npm, semua file ditulis dalam batas task. Handoff dipanggil sebagai langkah terakhir (0 langkah sesudahnya).
- Catatan: run pertama T02 berhenti dini karena loop shell ditolak izin → aturan shell ditambahkan di AGENTS.md, dispatcher melaporkan `denied_actions`. Run T02r1 (resume) menyelesaikan task.
- Koreksi orkestrator: CSS asli ternyata memuat `@import "tailwindcss"` (hanya untuk preflight, tanpa utilitas). Tailwind + @tailwindcss/vite dikembalikan; CONVENTIONS diperbarui.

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


## Laporan T02 (pelaksana)
- **Yang dibuat:**
  - **Konfigurasi, Logo, & Support:** `config/business.php` (profil usaha dari `env('BUSINESS_*')` dengan default fiktif `E-Service TPWF`), `public/images/brand-mark.svg` (kotak membulat coral `#E5533D` dengan huruf "ES" putih), `app/Support/Icons.php` (cache statis `resources/icons.php`, slug Fluent, lempar `InvalidArgumentException` untuk nama tak dikenal), `app/Support/StatusLabel.php` (semua 23 label persis `StatusBadge.tsx`), `app/View/Composers/BusinessComposer.php`, update `app/Providers/AppServiceProvider.php` (`Paginator::defaultView('vendor.pagination.app')` + composer `$business` untuk `layouts.app` & `layouts.guest`), update `.env.example` (`APP_NAME="E-Service TPWF"`).
  - **JS & CSS:** `resources/js/app.js` (import `@fontsource-variable/ibm-plex-sans`, `@fontsource/ibm-plex-sans-condensed/600.css`, `/700.css`, Alpine.js, store `confirm`, komponen `modalLayer`, `confirmDialogLayer`, `profileMenu` native Popover API + fallback Alpine, `sidebarBubble`, `segmentedTabs`, `starRatingInput`); append-only blok `/* === T02 tambahan === */` (+95 baris, 0 hapus) di akhir `resources/css/app.css` untuk `[x-cloak]`, `html.modal-open`, `.profile-menu-list form`, `.intake-modal-body`, `.intake-modal-footer`, `html .pagination-controls a`, dan grid utilitas netral `.dev-ui-*` tanpa warna hex baru.
  - **Layouts:** `resources/views/layouts/app.blade.php` (struktur `.app-shell`, sidebar + `<details class="sidebar-dropdown">` Manajemen khusus `KEPALA_TOKO` tanpa tautan Pengaturan, `.topbar` + `.profile-menu` Profil Saya & Keluar POST `/logout` CSRF, footer `TPWF - Sistem Informasi E-Service`, `nav.mobile-bottom-nav`, `<x-confirm-dialog />`, `lang="id"`, tanpa PWA) dan `resources/views/layouts/guest.blade.php`.
  - **Komponen Blade & Paginasi:** `resources/views/components/{icon,status-badge,breadcrumbs,segmented-tabs,star-rating,skeleton,modal,confirm-dialog,data-table}.blade.php` dan `resources/views/vendor/pagination/app.blade.php`.
  - **Pratinjau Lokal & Route:** `resources/views/dev/ui.blade.php` dan `routes/web.php` (`GET /dev/ui` hanya terdaftar untuk `local`/`testing`, memakai `new User([...])` tanpa menyentuh DB, mengembalikan 404 saat `APP_ENV=production`; tanpa rute bisnis).
  - **Test:** `tests/Feature/UiShellTest.php`, `tests/Feature/PaginationViewTest.php`, `tests/Unit/IconComponentTest.php`, `tests/Unit/StatusLabelTest.php`.
- **Verifikasi:**
  - `php artisan test` → **LULUS** (29 tests, 29 passed, 202 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `git diff --stat resources/css/app.css` → **LULUS** (+95 insertions, 0 deletions, murni append-only).
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/layouts resources/views/components resources/views/dev resources/views/vendor` → **0 temuan** (tidak ada warna hex hardcoded di Blade T02).
  - Verifikasi grep kelas CSS utama di `resources/css/app.css`: 97 dari 99 kelas yang dicek ada di `app.css`; 2 kelas yang tidak memiliki rule tersendiri adalah `.sidebar-menu-item` dan `.page-view-surface` — keduanya merupakan kelas penanda struktural yang disalin persis dari `AppLayout.tsx` (styling berada pada `.nav-link` dan `.content`).
- **Catatan / hal yang belum/perlu diverifikasi orkestrator:**
  - Route `/dev/ui` didaftarkan dengan `app()->environment(['local', 'testing'])` (bukan hanya `isLocal()`) plus guard runtime `abort_unless(app()->environment(['local', 'testing']), 404)` agar berjalan di lingkungan lokal maupun PHPUnit (`APP_ENV=testing` di `phpunit.xml`), dan tetap 404 / tidak terdaftar saat `APP_ENV=production`.
  - Verifikasi visual (`npm run build` + screenshot `/dev/ui` desktop/mobile + cek konsol browser) belum dijalankan sesuai batasan task (diserahkan ke orkestrator).

## Laporan T03 (pelaksana)
- **Yang dibuat:**
  - **Support (`app/Support/`):** `SessionManager.php` (evaluasi sesi terhadap DB, TTL 10 jam, throttle `session_last_seen_at` maksimal 1x/60 dtk, deteksi sesi aktif di perangkat lain `findActiveSessionElsewhere`, `startExclusiveSession` menaikkan `session_version` + regenerasi sesi + simpan `sv`, `revokeUserSessions`, pemetaan pesan `?ended=`), `LoginLimiter.php` (pembatas gagal login berbasis Cache Laravel: 5 gagal/15 mnt per IP+username huruf kecil dan 20 gagal/15 mnt per username lintas IP → kunci 15 mnt, sukses mereset IP+username).
  - **Middleware & Alias:** `app/Http/Middleware/EnsureValidSession.php`, `EnsureOfficeRole.php` (`User::isOffice()`), `EnsureKepalaTokoRole.php` (`User::isKepalaToko()`), didaftarkan di `bootstrap/app.php` (alias `valid.session`, `office`, `kepala`, redirect guest `/login`, redirect user `/dashboard`).
  - **Controller & FormRequest:** `app/Http/Controllers/Auth/LoginController.php` (JSON & form biasa, timing-safe dummy hash untuk user tak ditemukan/nonaktif, 401/409/422/429 + `Retry-After`, logout mencabut sesi & naikkan `session_version`), `SessionStatusController.php` (`GET /session/status` → `{active, reason}`), `ProfileController.php` (`GET /profile`, `POST /profile/password` ganti kata sandi + sesi eksklusif baru), `PlaceholderController.php` (halaman placeholder ber-TODO untuk `/dashboard`, `/services`, `/services/new`, `/customers`, `/devices`, `/users`, `/reports`, `/settings`), `app/Http/Requests/Auth/LoginRequest.php`, `app/Http/Requests/Profile/ChangePasswordRequest.php`.
  - **Rute, Factory, Seeder:** `routes/web.php` (rute auth, profil, session status, placeholder dengan gerbang `office`/`kepala`, `/` → `/dashboard`, `/dev/ui` tetap utuh), `database/factories/UserFactory.php` (menambahkan state `teknisi()` berdampingan dengan `technician()`, `kepalaToko()`, `adminService()`, `inactive()`), `database/seeders/UserSeeder.php` (5 user demo: `kepala`, `admin1`, `admin2`, `teknisi1`, `teknisi2`, password `password`, menolak berjalan di `production` tanpa `SEED_DEMO_USERS=true`), `database/seeders/DatabaseSeeder.php`.
  - **Views & Alpine JS:** `resources/views/auth/login.blade.php` (layout `guest`, form login fetch Alpine + fallback no-JS, toggle lihat/sembunyi password, modal ambil-alih `session-takeover-modal` dengan format waktu `id-ID`), `resources/views/profile/show.blade.php`, `resources/views/placeholder.blade.php`, update `resources/views/layouts/app.blade.php` (`sessionWatcher` aktif khusus user terautentikasi, fallback `/dev/ui` tetap aman), update `resources/js/app.js` (`appFetch` dengan `X-CSRF-TOKEN`, komponen Alpine `loginForm` & `sessionWatcher` interval 20 dtk + `focus` + `visibilitychange`). `resources/css/app.css` tidak diubah karena seluruh kelas sudah tersedia.
  - **Test:** `tests/TestCase.php` (helper `actingAsActiveUser`), update `tests/Feature/ExampleTest.php`, baru: `tests/Feature/Auth/LoginTest.php`, `tests/Feature/Auth/SessionManagementTest.php`, `tests/Feature/ProfileTest.php`, `tests/Feature/RoleAccessTest.php`, `tests/Feature/UserSeederTest.php`.
- **Verifikasi:**
  - `php artisan test` → **LULUS** (54 tests, 54 passed, 424 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan route:list` → seluruh rute T03 terdaftar dengan benar, `/dev/ui` tetap aktif di lokal/testing, tidak ada tautan navigasi ke `/settings`.
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/auth resources/views/profile resources/views/placeholder.blade.php` → **0 temuan**.
- **Catatan paritas pesan & hal yang perlu dicermati reviewer:**
  - Semua pesan galat auth & ubah sandi identik dengan `_ref/backend/src/server.ts` & `_ref/backend/src/shared/security.ts`.
  - Khusus pesan `?ended=` pada halaman login: di `_ref/frontend/src/lib/api.ts:48-50` tertulis `"Anda otomatis keluar karena akun ini login di perangkat atau browser lain."` dan `"Sesi Anda telah berakhir. Silakan login kembali."`, sedangkan `docs/SPEC/01-peran-dan-akses.md` dan `docs/tasks/T03-auth-peran.md` menetapkan `"Sesi berakhir karena akun ini login di perangkat atau browser lain."` (`replaced`), `"Akun Anda dinonaktifkan. Hubungi Admin Service."` (`inactive`), dan `"Anda harus login."` (`none`). Implementasi mengikuti SPEC/T03 sesuai aturan `AGENTS.md`.
  - `npm run build`, `migrate:fresh --seed`, dan uji interaksi 2 browser konteks diserahkan ke orkestrator sesuai batasan task.
