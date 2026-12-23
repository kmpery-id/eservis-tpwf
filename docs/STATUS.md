# STATUS

| Task | Judul | Status | Commit |
|---|---|---|---|
| T00 | Fondasi: scaffold, repo, dokumen panduan | selesai | 017c973 |
| T01 | Migration + model + enum + factory | selesai (lulus review Claude) | 275e086 |
| T02 | Shell UI + komponen dasar + tema coral | selesai (lulus review Claude) | 15812ab |
| T03 | Auth, sesi tunggal, peran, profil | selesai (lulus review Claude) | a124396 |
| T04 | Manajemen Pengguna (Kepala Toko) | selesai (lulus review Claude) | 0381d38 |
| T05 | Pelanggan + Perangkat (+ Phone, Format) | selesai (lulus review Claude) | 85eef47 |
| T06 | Intake servis + foto kondisi awal | selesai (lulus review Claude) | d42d7a6 |
| T07 | Daftar tiket + detail (kerangka) + Alihkan Tiket + FinancialSummary | selesai (lulus review Claude) | 2c8e669 |
| T08 | Pemeriksaan & diagnosis oleh Teknisi | selesai (lulus review Claude) | 34f3113 |
| T09 | Estimasi & Biaya Servis + Approval (Admin) | selesai (lulus review Claude, +2 koreksi orkestrator) | 73b97e1 |
| T10 | Pembayaran (catat, pelunasan, refund) | selesai (lulus review Claude) | 9137610 |
| T11 | Aktivitas, progres, siap diambil, serah terima, Claim Garansi | selesai (lulus review Claude, +2 bug diperbaiki) | 162efed, 0075c05 |
| T12 | Tracking publik, keputusan pelanggan, ulasan, QR | selesai (lulus review Claude) | 3776076 |
| T13 | Dashboard per peran | selesai (lulus review Claude) | 811b95c |
| T14 | Laporan (ringkasan, CSV, cetak) | selesai (lulus review Claude) | c5dee35 |
| T15 | Tanda Terima + Ringkasan Pembayaran (cetak A5) | selesai (lulus review Claude) | 40181c9 |
| T16 | WhatsApp (antrean Laravel + sidecar Baileys) | selesai (lulus review Claude; kirim nyata menunggu scan QR user) | 1686541 |
| T16b | Poles UI interaktif (CustomSelect, DatePicker, morph, animasi) | selesai (lulus review Claude, +2 koreksi) | 913d367 |
| T17 | Data demo, README, screenshot, rapikan | selesai (lulus review Claude, +1 koreksi) | lihat `git log` (feat(T17)) |
| T17 | Data demo, README, dan rapikan akhir | menunggu review | — |
| T16b | Poles UI interaktif (CustomSelect, DatePicker, anchor-bubble, animasi) | menunggu review | — |
| T16 | WhatsApp: antrean Laravel + sidecar Baileys (Node) | menunggu review | — |
| T15 | Tanda Terima Barang Servis + Ringkasan Pembayaran (cetak) | menunggu review | — |
| T14 | Laporan (Kepala Toko): ringkasan, ekspor CSV, cetak | menunggu review | — |
| T13 | Dashboard per peran (Admin/Kepala Toko & Teknisi) | menunggu review | — |
| T12 | Tracking publik, keputusan pelanggan, ulasan, QR tracking | menunggu review | — |
| T11 | Aktivitas pengerjaan, progres teknisi, status manual Admin, siap diambil, serah terima | menunggu review | — |
| T10 | Pembayaran + FinancialSummary | menunggu review | — |
| T09 | Estimasi & Biaya Servis + Approval (dicatat Admin) | menunggu review | — |
| T08 | Pemeriksaan & Diagnosis oleh Teknisi | menunggu review | — |
| T02 | Shell UI, komponen dasar, tema coral | menunggu review | — |
| T03 | Autentikasi, sesi tunggal, peran, profil | menunggu review | — |
| T04 | Manajemen Pengguna (khusus Kepala Toko) | menunggu review | — |

## Log
- 2026-12-23: scaffold Laravel 13 dibuat, dokumen panduan ditulis. Menunggu kredensial DB MariaDB untuk T01.
- 2026-12-23: repo publik kmpery-id/eservis-tpwf dibuat, T00 di-push (017c973). Scope dikoreksi: Laporan ada, performa/target tidak.

## Review T01 (orkestrator)
- Dijalankan ulang oleh Claude: `migrate:fresh` (22 tabel, tanpa performance_targets/wa_*), `php artisan test` (13 test, 105 assertion, DB test terpisah), `pint --test` bersih.
- Skema dicek langsung di MariaDB: semua CHECK aktif (harga komponen NULL, subtotal=qty*harga, enum status/peran/pembayaran/approval).
- Audit jejak Gemini: 8 perintah (baca/grep, migrate:fresh, db:show); tidak menyentuh `.env`, tidak ada git/composer/npm, tidak keluar folder project.
- Deviasi diterima: `session_*` pakai dateTime; `public_token` diberi indeks unik; tabel append-only hanya `created_at`.

## Review T10 (orkestrator)
- Dijalankan ulang: `php artisan test` hijau (195 test, 2070 assertion), `pint --test` bersih, `npm run build` sukses. Kode `PaymentService` dibaca langsung: seluruh validasi + hitung sisa di dalam transaksi dengan `lockForUpdate` + pembacaan ulang item/pembayaran terkunci.
- E2E browser (DB test terpisah) **29/29** secara substansi (4 ✖ awal hanya regex peka huruf: label strip tampil kapital via CSS; angka diverifikasi ulang): panel + strip, modal (3 jenis, Tunai/Transfer/QRIS), dialog konfirmasi berisi nominal, bayar sebagian (Sebagian, tidak mengunci), melebihi sisa ditolak (pesan persis), **Isi Sisa Tagihan** (250.000 + Pelunasan), LUNAS + hint kunci biaya, bayar lagi saat lunas ditolak, refund > bersih ditolak, refund sah (Terbayar turun, kunci terbuka lagi), riwayat 3 baris + penerima + catatan, tiket tanpa biaya ditolak, **DIAMBIL tak bisa dibayar** (tombol hilang + server menolak), validasi nominal 0/desimal/metode, **3 pembayaran paralel pada sisa 250.000 → `200,422,422`, total tepat 200.000**, otorisasi (admin lain 403, Teknisi tanpa panel, Kepala boleh), filter daftar `paymentStatus=SEBAGIAN`. 0 error konsol.
- `web-check` terautentikasi (admin1, teknisi1, kepala): `HASIL: LULUS (0 peringatan)` ×3.
- Audit Gemini: 17 perintah shell, tanpa pelanggaran, 14 file, `denied_actions` kosong, handoff langkah terakhir.

## Review T09 (orkestrator)
- Dijalankan ulang: `php artisan test` hijau (**184 test**, 1.9k+ assertion), `pint --test` bersih, `npm run build` sukses.
- Tinjauan kode langsung (`ApprovalService`, `ServiceFeeGuard`, `EstimateService`) terhadap SPEC 04. Ditemukan 2 hal yang **dikoreksi orkestrator**:
  1. **Celah konkurensi**: validasi status/pengambilan item approval dan validasi `prepare()` dilakukan *sebelum* transaksi dibuka → dua keputusan bersamaan (Admin + tracking publik di T12, klik ganda) bisa sama-sama lolos. Diperbaiki: seluruh validasi + penulisan di dalam `DB::transaction` dengan `lockForUpdate` pada baris tiket, item, dan diagnosis. Tes regresi ditambah (instance tiket basi). Dibuktikan di browser: **3 POST approval paralel → status `200,422,422`, tepat 1 approval**.
  2. **Perilaku asli yang melompati langkah** (lihat D-12): mengedit biaya jasa PENDING saat diagnosis masih `SUBMITTED` memindahkan tiket ke `MENUNGGU_PERSETUJUAN` tanpa "Siapkan Approval". Diperbaiki + tes.
- E2E browser (Chrome, DB test terpisah) **39/39** (satu "gagal" semu: POST Teknisi dialihkan gerbang `office` ke dashboard, 0 item tercipta): panel estimasi, komponen **tanpa harga**, input harga memformat ribuan (`150.000` → 150000), subtotal=qty×harga, edit, hapus komponen (+riwayat status sama), dialog konfirmasi "Siapkan approval pelanggan?", Siapkan Approval → diagnosis REVIEWED + `MENUNGGU_PERSETUJUAN`, modal Approval, **siklus revisi** (REVISION_REQUESTED → APP-1, item tidak terkunci → edit → kembali `MENUNGGU_PERSETUJUAN` → APPROVED → `PROSES`, APP-2, item APPROVED+terkunci, **APP-1 utuh**), snapshot JSON 7 kunci + total benar, "Dicatat Oleh" benar, Total Jasa dari biaya disetujui, **kunci saat LUNAS** (hint + form hilang + server menolak 422 pesan persis), **DP sebagian tidak mengunci**, pesan galat persis, REJECTED → DITOLAK_PELANGGAN, otorisasi (admin lain 403, Teknisi ditolak, Kepala melanjutkan). 0 error konsol.
- `web-check` terautentikasi (admin1, teknisi1, kepala × 4 halaman desktop+mobile): `HASIL: LULUS (0 peringatan)` ×3.
- Audit Gemini: 13 perintah shell, tanpa pelanggaran, 21 file, `denied_actions` kosong, handoff langkah terakhir.

## Review T08 (orkestrator)
- Dijalankan ulang: `php artisan test` hijau (159 test, 1578 assertion), `pint --test` bersih, `npm run build` sukses.
- E2E browser (Teknisi/Admin/teknisi lain, DB test terpisah) **28/28**: Mulai Pemeriksaan → DICEK (+riwayat), validasi diagnosis <3 huruf, simpan DRAFT, Edit mengisi form, update draft, **dialog konfirmasi "Ajukan diagnosis ke Admin?"** → SUBMITTED + tiket `MENUNGGU_REVIEW_ADMIN` + riwayat, tombol Edit/Ajukan hilang setelah diajukan, tambah diagnosis dari MASUK → otomatis DICEK + riwayat, teknisi lain "Mode lihat saja" (POST ditolak 404), Admin tak melihat panel & POST ditolak 403, tiket terminal menolak (422 pesan persis), start-check bukan dari MASUK ditolak, label "Diagnosis Tambahan" setelah REVIEWED. 0 error konsol.
- `web-check` terautentikasi (teknisi1, admin1, kepala; 4 halaman × desktop+mobile): `HASIL: LULUS (0 peringatan)` ×3.
- Audit Gemini: 13 perintah shell, tanpa pelanggaran, 13 file, `denied_actions` kosong, handoff langkah terakhir.

## Review T07 (orkestrator)
- Dijalankan ulang: `php artisan test` hijau (145 test, 1360 assertion), `pint --test` bersih, `npm run build` sukses.
- E2E browser (Chrome, DB test terpisah, 29 tiket berstatus/pemilik/teknisi/pembayaran beragam), **49/49 lulus**: kolom per peran, 10/halaman + total, filter otomatis (status tunggal & preset "Perlu Tindakan Admin", pembayaran LUNAS/SEBAGIAN/TANPA_BIAYA/BELUM_BAYAR menjumlah 29, cari merk & kode persis, Tiket saya, teknisi, periode "Hari ini"), paginasi mempertahankan filter, tautan baris `?back=` dan Kembali memulihkan filter, detail (hero, info, Riwayat Status panah + "Terbaru", panel Detail, Alihkan), `back` jahat → `/services`, 404, **alih teknisi** (alasan <3 ditolak, status tak berubah, riwayat kalimat asli), **alih ke Claim Garansi**, terminal & klaim tanpa blok Alihkan, **kepemilikan** (admin lain "Hanya lihat" + POST langsung ditolak 419; Kepala "Anda melanjutkan tiket milik…"), Teknisi (kolom beda, lihat semua tiket, tanpa pembayaran/Alihkan), **modal Tiket Baru** (tautan `<a href=/services/new>` di-upgrade JS) → tiket baru dengan foto di panah "Masuk" → lightbox, mobile. 0 error konsol.
- `web-check` terautentikasi (admin1, kepala, teknisi1; 6 halaman × desktop+mobile): `HASIL: LULUS (0 peringatan)` ×3.
- Koreksi orkestrator: filter tiket Admin meluap 90 px di lebar 1280 px (Tiket saya/Reset terpotong) → aturan CSS responsif 1025–1399px (tombol aksi turun baris, rata kanan); diukur ulang di 7 lebar layar: tanpa meluap.
- Audit Gemini: 20 perintah shell, tanpa pelanggaran, 29 file, `denied_actions` kosong, handoff langkah terakhir.

## Review T06 (orkestrator)
- Dijalankan ulang: `php artisan test` hijau (108 test, 985 assertion), `pint --test` bersih, `npm run build` sukses.
- E2E browser dengan unggah foto sungguhan (DB test terpisah): semua pesan validasi sisi klien persis aslinya (11 pesan), tidak ada request terkirim saat validasi gagal, uploader (hitung n/5, pratinjau, hapus, tanpa duplikat), klik ganda hanya membuat 1 tiket, kode `SRV-2026-0001/0002`, token publik 18 alfanumerik, riwayat MASUK, aktivitas INTAKE + foto, berkas bernama UUID di disk privat, `/foto/{token}` 200 image/png (+`Cache-Control: private`), token palsu 404, `/storage/...` 403, pelanggan lama dipakai ulang (alamat diperbarui) + perangkat selalu baru, Claim Garansi (teknisi nonaktif + hint, status CLAIM_GARANSI, 2 riwayat), daftar teknisi hanya TEKNISI aktif, gerbang peran.
- Tanpa JavaScript (fallback form biasa), 9/9: login, server menolak file palsu (isi bukan gambar), foto >5 MB, tanpa foto, 6 foto; `old()` mempertahankan isian; tidak ada berkas yatim; tiket valid berhasil.
- Catatan perilaku (sama dengan aplikasi asli): pengecekan sisi klien hanya melihat tipe/ukuran file; isi file diperiksa server.
- `web-check` terautentikasi: admin1/kepala (`/dashboard`, `/services/new`, `/services/{id}`, `/customers`, `/devices`) dan teknisi1 — `HASIL: LULUS (0 peringatan)` (satu GAGAL sementara adalah artefak pembersihan berkas oleh skrip tes saya sendiri, terbukti hilang saat berkas ada).
- Audit Gemini: 16 perintah shell, tanpa pelanggan, 19 file dalam batas task, `denied_actions` kosong, handoff langkah terakhir.

## Review T05 (orkestrator)
- Dijalankan ulang: `php artisan test` hijau (87 test, 767 assertion), `pint --test` bersih, `npm run build` sukses.
- E2E browser (Chrome, DB test terpisah) 26/26 setelah dua regex tes saya yang salah (teks eyebrow tampil uppercase via CSS) diverifikasi ulang tak peka huruf: paginasi 20/halaman, tambah pelanggan, duplikat nomor beda format ditolak (pesan BUAT vs UBAH sesuai asli), nomor tak valid, petunjuk "nomor mirip" (Alpine), cari nama/HP/nomor ternormalisasi, tambah/ubah perangkat (default "Laptop", pemilik+HP di detail), field wajib, cari tiap kolom, gerbang peran (teknisi → `/dashboard`, tamu → `/login`). 0 error konsol.
- `web-check` terautentikasi: admin1 (4 hal), kepala (5 hal), teknisi1 (3 hal) — semuanya `HASIL: LULUS (0 peringatan)`.
- Audit Gemini: 11 perintah shell, tanpa pelanggaran, 22 file dalam batas task, `denied_actions` kosong, handoff langkah terakhir. Catatan: Gemini sempat menyalakan `php artisan serve` (port 8000) sebagai bagian verifikasinya — dimatikan orkestrator.
- Penyimpangan diterima: petunjuk "nomor mirip" baru aktif setelah ≥8 digit (aplikasi asli memicu peringatan palsu pada awalan `08`).

## Review T04 (orkestrator)
- Dijalankan ulang: `php artisan test` hijau (67 test, 555 assertion), `pint --test` bersih, `npm run build` sukses.
- E2E browser (Chrome, 17/17 lulus): urutan daftar, tambah user, username duplikat & sandi <8 ditolak, `?edit` mengisi form, dialog konfirmasi perubahan role (teks asli), penjaga "ubah role diri sendiri", reset sandi user lain mencabut sesinya (`?ended=replaced`), nonaktifkan (baris tetap, badge Nonaktif, tombol Hapus hilang, user tak bisa login), Admin ke `/users` → redirect. 0 error konsol.
- `web-check` terautentikasi (konfigurasi baru `web-check.json` + `scripts/web-check-env.sh`, DB test terpisah, port 8768): kepala 5 halaman, admin1 3 halaman, teknisi1 3 halaman — semuanya `HASIL: LULUS (0 peringatan)`.
- Audit Gemini: 19 perintah shell, tanpa pelanggaran, 13 file dalam batas task, `denied_actions` kosong, handoff langkah terakhir. Lapisan bersih (controller 75 baris, aturan di `UserManager`).
- Catatan: unik `username` mengikuti kolasi MariaDB (`utf8mb4_unicode_ci`, tidak peka huruf besar/kecil) — beda dari SQLite asli, diterima.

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

## Laporan T04 (pelaksana)
- **Yang dibuat:**
  - **Rute & Policy:** `routes/web.php` (mengganti placeholder `/users` dengan `GET /users`, `POST /users`, `PUT /users/{user}`, `DELETE /users/{user}` di dalam middleware `auth`, `valid.session`, `kepala`), `app/Policies/UserPolicy.php` (hanya `KEPALA_TOKO` untuk `viewAny`, `create`, `update`, `delete`).
  - **Controller, FormRequest, & Domain Service:** `app/Http/Controllers/UserController.php` (tipis, delegasi penuh ke `Gate::authorize` + `UserManager`), `app/Http/Requests/Users/StoreUserRequest.php` & `UpdateUserRequest.php` (validasi trim nama ≥2, username ≥3 unik, role 3 enum, password ≥8 / opsional saat ubah, pesan galat Bahasa Indonesia identik asli), `app/Services/UserManager.php` (daftar urut `is_active DESC, role ASC, name ASC` paginasi 20/halaman, buat tanpa `email` dengan hash bcrypt, ubah dengan penjaga `ensureKepalaTokoRemains`, cabut sesi via `SessionManager::revokeUserSessions` saat reset password user lain dan tidak mencabut sesi diri sendiri, nonaktifkan tanpa menghapus baris, seluruh mutasi di dalam `DB::transaction`).
  - **Tampilan, Komponen, JS, CSS:** `resources/views/components/status-badge.blade.php` (menambahkan prop opsional `label` agar `status-approved`/`status-rejected` bisa menampilkan label `"Aktif"`/`"Nonaktif"` tanpa mematahkan penggunaan lain), `resources/views/users/index.blade.php` (Breadcrumbs `Dashboard › Pengguna`, `.two-column`, panel form Tambah/Edit + `?edit={id}`, panel tabel `x-data-table` + paginasi, tombol Hapus hanya untuk user aktif, tetap berfungsi tanpa JS), `resources/js/app.js` (komponen Alpine `userForm` untuk konfirmasi daftar perubahan role/nonaktif/password dan `confirmSubmit` untuk konfirmasi hapus lewat `$store.confirm`), `resources/css/app.css` (append-only `/* === T04 tambahan === */`, +11 baris, 0 hapus, tanpa warna hex baru).
  - **Test:** `tests/Feature/UserManagementTest.php` (12 skenario: akses tamu/Admin/Teknisi, urutan daftar, paginasi 20, `?edit=`, buat + hash + validasi/duplikat, ubah tanpa/dengan password + keunikan username, penjaga nonaktifkan/ubah role diri sendiri & Kepala Toko terakhir + skenario 2 Kepala Toko aktif, reset password user lain `?ended=replaced` vs diri sendiri, nonaktifkan tetap menyimpan baris + blokir login + `?ended=inactive`, badge Aktif/Nonaktif & visibilitas tombol Hapus) dan tambahan tes prop `label` di `tests/Unit/StatusLabelTest.php`.
- **Verifikasi:**
  - `php artisan test` → **LULUS** (67 tests, 67 passed, 555 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `git diff --stat resources/css/app.css` → **LULUS** (+11 insertions, 0 deletions, murni append-only).
  - `php artisan route:list` → rute `/users` (`GET`, `POST`, `PUT`, `DELETE`) menunjuk ke `UserController`, placeholder `/users` terhapus.
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/users` → **0 temuan**.
- **Catatan / hal yang perlu dicermati reviewer:**
  - Kolom `users.username` di MariaDB memakai kolasi bawaan tabel `utf8mb4_unicode_ci` (case-insensitive) dengan indeks unik `users_username_unique`, konsisten dengan kueri login di `LoginController`. Validasi keunikan memakai `WHERE username = ?` / `Rule::unique` sehingga duplikat ditolak bersih dengan pesan `Username sudah digunakan.` tanpa memicu SQL error 1062.
  - Komponen `confirm-dialog.blade.php` berada di luar daftar file izin T04 dan merender pesan lewat `x-text`, sehingga daftar perubahan pada konfirmasi Edit ditampilkan sebagai daftar berpoin multi-baris (`• ...`) dengan `white-space: pre-line` pada `.confirm-modal-message` di `app.css`.
  - `npm run build` dan uji interaksi dialog konfirmasi di browser diserahkan ke orkestrator sesuai batasan task.

## Laporan T05 (pelaksana)
- **Yang dibuat:**
  - **Fondasi (`app/Support/`):** `Phone.php` (`normalize` persis `normalizeIndonesianPhone` dan `isValidIndonesian` 10–15 digit berawalan `62` tanpa ketergantungan controller) dan `Format.php` (`dateText` locale `id-ID` tanggal saja `23 Des 2026` / tanggal+jam `23 Des 2026, 00.59` di zona waktu aplikasi `Asia/Makassar` / `-` saat kosong, serta `rupiah` integer tanpa desimal `Rp 1.234.567`).
  - **Model Scopes (`app/Models/`):** menambahkan scope `search`/`latestFirst` pada `Customer`, `withCustomerName`/`search`/`forCustomer`/`latestFirst` pada `Device`, dan `latestReceived` pada `Service`.
  - **Domain Services (`app/Services/`):** `CustomerService.php` (paginasi 20/halaman urut `created_at DESC, id DESC`, detail beserta perangkat terbaru dulu dan maks 10 riwayat servis terbaru, create/update dalam `DB::transaction` dengan pengisian `normalized_phone` otomatis serta pengecekan duplikat terpisah untuk buat vs ubah) dan `DeviceService.php` (paginasi 20/halaman dengan `JOIN customers`, pencarian 5 kolom termasuk `customers.name`, filter `customerId`, detail beserta pemilik + HP dan maks 10 riwayat servis terbaru, create/update dalam `DB::transaction`).
  - **FormRequest & Controller:** `StoreCustomerRequest`, `UpdateCustomerRequest`, `StoreDeviceRequest`, `UpdateDeviceRequest` (validasi + pesan Bahasa Indonesia persis asli, termasuk pesan duplikat dan `Pelanggan, jenis perangkat, merk, dan model wajib diisi.`), serta controller tipis `CustomerController` dan `DeviceController` (redirect `?selected=<id>` + flash status).
  - **Rute (`routes/web.php`):** menghapus placeholder `/customers` dan `/devices`, mendaftarkan `GET`/`POST`/`PUT` untuk `/customers` dan `/devices` di bawah middleware `office` (tanpa rute hapus).
  - **Views & Alpine JS:** `resources/views/customers/index.blade.php` (heading Master/Pelanggan, `.two-column`, form Tambah/Edit + petunjuk duplikat 8 digit terakhir via Alpine `customerForm`, tabel cari + paginasi, panel Detail Pelanggan + tombol Refresh + Perangkat Milik Pelanggan + Histori Service dengan tautan `url('/services/{id}')` bertanda `TODO(T07)`), `resources/views/devices/index.blade.php` (select pelanggan urut nama dengan tombol simpan nonaktif jika belum ada pelanggan, default jenis `"Laptop"`, tabel cari + dukungan filter `customerId` + paginasi, panel Detail Perangkat + Pemilik + Histori Service Perangkat), dan komponen `customerForm` di `resources/js/app.js`. Kedua halaman berfungsi penuh tanpa JavaScript. `resources/css/app.css` tidak perlu diubah karena seluruh kelas gaya asli sudah tersedia.
  - **Test:** `tests/Unit/PhoneTest.php`, `tests/Unit/FormatTest.php`, `tests/Feature/CustomerManagementTest.php`, `tests/Feature/DeviceManagementTest.php`.
- **Verifikasi:**
  - `php artisan test` → **LULUS** (87 tests, 87 passed, 767 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan route:list` → rute `/customers` dan `/devices` (`GET`, `POST`, `PUT`) menunjuk ke `CustomerController`/`DeviceController`, placeholder terhapus, tidak ada rute `DELETE`.
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/customers resources/views/devices` → **0 temuan** (tidak ada warna hex hardcoded di Blade).
- **Catatan / hal yang perlu dicermati reviewer:**
  - Tautan kode servis di tabel Histori Service memakai `url('/services/' . $service->id)` bertanda `TODO(T07)` karena rute detail servis baru dibuat di T07.
  - Petunjuk duplikat nomor HP pada form pelanggan (Alpine `customerForm`) mengecek 8 digit terakhir setelah minimal 8 digit diketik terhadap `phone` maupun `normalized_phone` pelanggan lain di halaman aktif, agar tidak memunculkan peringatan palsu saat baru mengetik awalan `08`.
  - `npm run build` dan verifikasi visual/interaksi browser diserahkan ke orkestrator sesuai batasan task.

## Laporan T08 (pelaksana)
- **Yang dibuat:**
  - **Domain Service, FormRequest, Controller, & Rute:**
    - `app/Services/DiagnosisService.php` — satu pintu aksi teknisi (`ensureTechnicianAssigned`, `startCheck`, `create`, `update`, `submit`) seluruhnya dalam transaksi DB dan seluruh transisi status lewat `ServiceStatusService::transition`:
      - Non-Teknisi (`ADMIN_SERVICE`/`KEPALA_TOKO`) → 403 `Akses tidak diizinkan.`; Teknisi bukan penugasan → 404 `Service tidak ditemukan atau bukan tugas Anda.`; diagnosis bukan milik teknisi → 403 `Diagnosis bukan milik teknisi ini.`.
      - `startCheck`: khusus status `MASUK` (selain itu `Pemeriksaan hanya dapat dimulai dari status MASUK.`) → `DICEK` + riwayat `Teknisi mulai pemeriksaan.`.
      - `create`: tolak tiket terminal (`Tiket sudah tidak dapat ditambahkan diagnosis baru.`), simpan `DRAFT`; bila status tiket `MASUK` otomatis pindah ke `DICEK` + riwayat `Teknisi menambahkan diagnosis dan mulai pemeriksaan.`; mengizinkan diagnosis tambahan setelah ada diagnosis `REVIEWED`.
      - `update`: tolak tiket terminal (`Tiket selesai tidak dapat mengubah diagnosis.`), cek pemilik, tolak non-`DRAFT` (`Diagnosis yang sudah diajukan tidak dapat diedit langsung.`).
      - `submit`: cek pemilik, tolak non-`DRAFT` (`Hanya diagnosis DRAFT yang dapat diajukan.`) → `SUBMITTED` + `submitted_at`, tiket → `MENUNGGU_REVIEW_ADMIN` + riwayat `Diagnosis dikirim ke Admin Service.`.
    - `app/Http/Requests/Services/DiagnosisRequest.php` — otorisasi peran/penugasan/kepemilikan, trim input, `diagnosis` wajib ≥3 huruf, 3 kolom opsional nullable, error bag `diagnosis`.
    - `app/Http/Controllers/DiagnosisController.php` — controller tipis untuk `startCheck`, `store`, `update`, `submit` (mempertahankan `?back=` yang tervalidasi).
    - `routes/web.php` — menambahkan `POST /services/{service}/start-check`, `POST /services/{service}/diagnoses`, `PUT /diagnoses/{diagnosis}`, `POST /diagnoses/{diagnosis}/submit` di grup `auth` + `valid.session`.
    - `app/Http/Controllers/ServiceController.php` — eager-load `diagnoses` terurut `created_at ASC, id ASC` (tanpa N+1) serta menyiapkan state `isAssignedTechnician`, `isTerminalService`, `isDoneForTechnician`, `canTechnicianAddDiagnosis`, `latestDiagnosis`, `hasReviewedDiagnosis`, `editingDiagnosis` (`?edit_diagnosis=` & `old`), dan `openDiagnosisForm` (`?add_diagnosis=1` / `?edit_diagnosis=` / gagal validasi).
  - **Komponen, Tampilan, & Alpine JS:**
    - `resources/views/components/collapsible-section.blade.php` — komponen Blade `x-collapsible-section` berbasis `<details class="collapse-panel">` + `<summary>` + `.collapse-content`.
    - `resources/views/services/partials/_sidebar.blade.php` — blok samping `Progress Pengerjaan` khusus peran `TEKNISI` (`Status Pengerjaan`, `Status Diagnosis` dengan fallback `Belum ada diagnosis`, hint mode lihat saja untuk teknisi lain, tombol `Mulai Pemeriksaan` saat ditugaskan & `MASUK`; tanpa tombol progres lanjutan T11).
    - `resources/views/services/partials/_diagnosis-panel.blade.php` & `resources/views/services/show.blade.php` — panel `Diagnosis` (collapsible, default buka, meta `n data`) khusus peran `TEKNISI`, tombol `Tambah Diagnosis` / `Diagnosis Tambahan`, form tambah/edit berfungsi penuh tanpa JS (`?add_diagnosis=1`, `?edit_diagnosis={id}`, `_method` PUT dinamis), tabel `Diagnosis | Rekomendasi | Status | Aksi` dengan tombol `Edit` dan `Ajukan ke Admin` (plus dialog konfirmasi via `confirmSubmit`) hanya untuk `DRAFT` milik sendiri pada tiket non-terminal.
    - `resources/js/app.js` — komponen Alpine `diagnosisPanel` untuk peningkatan interaksi buka/edit/batal form tanpa reload. `resources/css/app.css` tidak diubah karena seluruh kelas gaya asli sudah tersedia.
  - **Test:**
    - `tests/Unit/DiagnosisServiceTest.php` (7 test mencakup seluruh cabang aturan bisnis, transisi, riwayat, diagnosis tambahan pasca-review, dan otorisasi `DiagnosisService`).
    - `tests/Feature/DiagnosisTest.php` (6 test mencakup otorisasi tamu/office/teknisi lain/alih tugas, alur lengkap HTTP + riwayat status, auto-`DICEK` saat tambah diagnosis dari `MASUK`, validasi `diagnosis` kosong/<3, seluruh guard bisnis HTTP, tampilan per peran termasuk `?edit_diagnosis=` dan penyembunyian tombol pada tiket selesai).
- **Verifikasi:**
  - `php artisan test` → **LULUS** (159 tests, 159 passed, 1578 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan route:list --path=diagnoses` & `--path=services` → keempat rute T08 terdaftar benar.
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/services resources/views/components/collapsible-section.blade.php` → **0 temuan**.
- **Catatan / hal yang perlu dicermati reviewer:**
  - Di `_ref/frontend/src/features/services/ServiceDetailPage.tsx` baris 1410 kondisi tombol Edit/Ajukan memakai `!isDoneForTechnician` (`status !== SELESAI`); di sini diselaraskan dengan guard backend `DiagnosisService::update` & brief T08 (`$canTechnicianAddDiagnosis && $row->technician_id === $currentUser->id && $row->submission_status === DRAFT`) sehingga juga menyembunyikan tombol pada seluruh status terminal maupun draft milik teknisi sebelumnya setelah pengalihan tiket.
  - `npm run build` dan uji interaksi browser diserahkan ke orkestrator sesuai batasan task.

## Laporan T09 (pelaksana)
- **Yang dibuat:**
  - **Domain Services (`app/Services/`):**
    - `ServiceFeeGuard.php` — satu pintu guard kunci biaya jasa sesuai SPEC 04 (`assertMutable` & `isMutable`): menolak 6 status terminal (`SELESAI`, `MENUNGGU_DIAMBIL`, `DIAMBIL`, `DITOLAK_PELANGGAN`, `DIBATALKAN`, `CLAIM_GARANSI`) serta transaksi dengan `costSource === APPROVED` dan `paymentStatus === LUNAS`; DP/bayar sebagian, biaya 0, maupun estimasi awal (`ESTIMATE`) tidak mengunci.
    - `EstimateService.php` — transaksi DB + `ServicePolicy::operate` + `ServiceStatusService`:
      - `addItem`: blokir Teknisi (403 `Teknisi hanya menangani diagnosis dan progress pengerjaan.`), komponen wajib dikaitkan diagnosis `SUBMITTED`/`REVIEWED` pada tiket non-terminal dengan `unit_price`/`subtotal` selalu `NULL`, biaya jasa wajib `unit_price` + lolos `ServiceFeeGuard` + `subtotal = qty * unit_price`, `created_by_role = ADMIN_SERVICE` untuk seluruh peran kantor (termasuk Kepala Toko).
      - `updateServiceFee`: khusus item `SERVICE`, lolos `ServiceFeeGuard`, tolak item terkunci non-`REVISION_REQUESTED`, reset ke `PENDING` + `is_locked = false`, pindahkan tiket ke `MENUNGGU_PERSETUJUAN` + riwayat `Admin Service merevisi estimasi biaya jasa.`.
      - `deleteItem`: tolak item terkunci / bukan `PENDING` / pernah masuk `customer_approval_items` (`Item yang sudah masuk histori approval tidak dapat dihapus.`), biaya jasa lewat `ServiceFeeGuard`, komponen ditolak pada tiket terminal, perbarui `services.updated_at` + riwayat status sama `Kebutuhan komponen|Biaya jasa dihapus: <nama>.`.
      - `prepare`: diagnosis wajib `SUBMITTED` + minimal 1 item `SERVICE` berstatus `PENDING` → `REVIEWED` + `reviewed_at`, tiket `MENUNGGU_PERSETUJUAN`, riwayat `Admin Service menyiapkan estimasi biaya jasa.`.
    - `ApprovalService.php` — transaksi atomik append-only (`record` + `recordWithSource` siap dipakai ulang T12 untuk sumber `ADMIN|CUSTOMER_TRACKING`): guard status `MENUNGGU_PERSETUJUAN`, target item `PENDING` (semua atau subset `item_ids`), `approval_code = APP-<n+1>`, `proposal_snapshot_json` 7 kunci persis `buildApprovalSnapshot` (komponen tanpa harga), `customer_approval_items` per item, update status & lock item (`is_locked = false` khusus `REVISION_REQUESTED`), transisi tiket (`APPROVED→PROSES`, `REJECTED→DITOLAK_PELANGGAN`, `REVISION_REQUESTED→MENUNGGU_REVIEW_ADMIN`) + riwayat `Approval pelanggan dicatat: <STATUS>.`.
  - **FormRequest, Controller, & Rute:**
    - `StoreServiceItemRequest.php`, `UpdateServiceItemRequest.php` (termasuk normalisasi angka berpemisah ribuan), `RecordApprovalRequest.php`.
    - `EstimateController.php`, `ApprovalController.php` (tipis, menjaga `?back=` tersanitasi), pembaruan `ServiceController::show` (eager load `items` + `withExists('approvalItems as has_approval_history')` dan `approvals` beserta `confirmer` & `items` untuk peran kantor tanpa N+1).
    - `routes/web.php`: menambahkan `POST /services/{service}/items`, `PUT /service-items/{item}`, `DELETE /service-items/{item}`, `POST /diagnoses/{diagnosis}/review`, `POST /services/{service}/approvals` pada grup `auth` + `valid.session` + `office`.
  - **Views, Komponen, Alpine JS, & CSS:**
    - `resources/views/services/partials/_estimate-panel.blade.php` — panel `Estimasi & Biaya Servis` khusus peran kantor (read-only bagi admin lain), diagnosis strip, seksi `1. Kebutuhan Komponen` (form `?add_component=1` + tabel + konfirmasi hapus), seksi `2. Biaya Jasa` (form dengan prefiks `Rp`, helper Alpine `nominal` kirim integer, fallback tanpa JS via `?edit_item={id}`, tabel + Edit/Hapus, hint kunci biaya), dan `.estimate-submit-bar` (`Simpan & Siapkan Approval` dengan dialog konfirmasi / badge status approval).
    - `resources/views/services/partials/_approval-modal.blade.php` + tombol `Approval` di hero `resources/views/services/show.blade.php` (ikon `ClipboardCheck`, khusus operator non-garansi), prop `:open` di `resources/views/components/modal.blade.php`, ringkasan pengajuan + 3 kolom detail + form keputusan dengan konfirmasi berisi keputusan & total + tabel `Riwayat Approval` (label `Dicatat Oleh` menampilkan `Pelanggan (Tracking)` untuk `CUSTOMER_TRACKING` atau `ActorLabel`).
    - `resources/js/app.js` — helper `nominal`, `estimatePanel`, `approvalForm`, dan dukungan `initialOpen` di `modalLayer`.
    - `resources/css/app.css` — append-only `/* === T09 tambahan === */` (+12 baris, 0 hapus, tanpa warna hex).
  - **Test:**
    - `tests/Unit/ServiceFeeGuardTest.php` (6 test — seluruh aturan kunci SPEC 04 termasuk terminal, APPROVED+LUNAS, DP/sebagian, biaya 0, ESTIMATE lunas, dan refund membuka kunci).
    - `tests/Unit/EstimateServiceTest.php` (6 test — seluruh pesan galat SPEC 04, DB CHECK constraint komponen tanpa harga, subtotal, `created_by_role`, otorisasi Teknisi/Admin lain/Kepala Toko, revisi, hapus + histori approval, dan `prepare`).
    - `tests/Unit/ApprovalServiceTest.php` (6 test — APPROVED/REJECTED/REVISION_REQUESTED, snapshot 7 kunci + komponen tanpa harga, siklus revisi append-only `APP-1`/`APP-2`, subset `item_ids`, pesan galat, rollback transaksi atomik saat gagal di tengah, dan `recordWithSource` untuk `CUSTOMER_TRACKING`).
    - `tests/Feature/EstimateAndApprovalTest.php` (3 test — otorisasi 5 rute & 404 pesan persis, alur HTTP lengkap + update panel Detail `FinancialSummary`, dan visibilitas Blade per peran, mode tanpa JS `?add_component=1`/`?edit_item=`, label `Dicatat Oleh`, dan hint kunci).
- **Verifikasi:**
  - `php artisan test` → **LULUS** (182 tests, 182 passed, 1851 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan route:list --path=service` & `--path=diagnoses` → seluruh 5 rute T09 terdaftar di grup `office`.
  - `git diff --stat resources/css/app.css` → **LULUS** (+12 insertions, 0 deletions, append-only).
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/services resources/views/components/modal.blade.php` → **0 temuan**.
- **Catatan / hal yang perlu dicermati reviewer:**
  - Kondisi tombol Tambah/Hapus komponen di tampilan (`$canAdminAddComponent`) menyelaraskan dengan guard backend SPEC 04 (`! ServiceStatusService::isTerminal($service->status)`, mencakup `SELESAI` & `MENUNGGU_DIAMBIL`) agar tombol tidak muncul pada tiket selesai yang pasti ditolak backend.
  - `npm run build` dan uji interaksi browser diserahkan ke orkestrator sesuai batasan task.

## Laporan T06 (pelaksana)
- **Yang dibuat:**
  - **Support & Domain Services:** `app/Support/PublicToken.php` (`generate(18)` alfanumerik aman via `random_int` + `generatePhotoToken()` 48 hex), `app/Services/ServiceCodeGenerator.php` (`service_counters` + `lockForUpdate`, format `SRV-<tahun>-<0001>`, reset per tahun), `app/Services/PhotoStorage.php` (simpan di disk privat `local` direktori `service-photos` dengan nama `uuid.ext`, validasi mime JPG/PNG/WebP, ukuran >0 s/d 5 MB, cleanup otomatis bila gagal, streaming respons dengan `Cache-Control: private, max-age=3600`), `app/Services/ServiceIntakeService.php` (satu transaksi DB + cleanup file bila rollback: cari/pakai ulang pelanggan berdasarkan `normalized_phone` + update alamat bila diisi, selalu buat perangkat baru, `estimated_cost = 0`, `wa_notify = true`, validasi teknisi aktif, aturan Claim Garansi termasuk status `CLAIM_GARANSI` + teknisi null + tolak DP + 2 riwayat status, dukungan DP backend -> `payments` tipe `DP`, riwayat `MASUK`, aktivitas `INTAKE` + foto).
  - **Model, FormRequest, Controller, Rute:** scope `activeTechnicians()` pada `app/Models/User.php`, `app/Http/Requests/Services/StoreServiceIntakeRequest.php` (validasi nested `customer.*`, `device.*`, `service.*`, `photos` dengan pesan Bahasa Indonesia persis asli), `app/Http/Controllers/ServiceController.php` (`create`, `store`, `show` sementara bertanda `TODO(T07)`), `app/Http/Controllers/PhotoController.php` (`GET /foto/{token}` publik, 404 bila token/file tak ada), update `routes/web.php` (mengganti placeholder `/services/new`, menambah `POST /services`, `GET /services/{service}`, dan rute publik `GET /foto/{token}`).
  - **Tampilan, Alpine, & CSS:** `resources/views/services/create.blade.php` (Breadcrumbs `Dashboard › Tiket Servis › Buat Baru`), partial reusable `resources/views/services/_intake-form.blade.php` (3 seksi: Informasi Pelanggan, Informasi Perangkat, Detail Servis; uploader foto dengan pratinjau/hapus/hitungan `n/5`, dukungan `<label>` agar jalan tanpa JS + `DataTransfer` sinkronisasi dengan JS; mode Claim Garansi menonaktifkan pilih teknisi + hint `Dikerjakan service center resmi`; pesan validasi per-kolom `.field-error` + `old()`), halaman detail sementara `resources/views/services/show.blade.php` (`TODO(T07)`), komponen Alpine `intakeForm` di `resources/js/app.js`, serta tambahan append-only (+11 baris, 0 hapus) di `resources/css/app.css`.
  - **Test:** `tests/Unit/ServiceCodeGeneratorTest.php`, `tests/Unit/PublicTokenTest.php`, `tests/Unit/PhotoStorageTest.php`, dan `tests/Feature/ServiceIntakeTest.php` (10 skenario lengkap termasuk pelanggan lama/baru, perangkat selalu baru, teknisi valid/invalid/nonaktif, Claim Garansi, DP, `estimated_cost = 0`, validasi & `old()`, rollback DB + hapus file, akses peran, endpoint publik `/foto/{token}`, proteksi disk privat, dan token publik unik 18 karakter).
- **Verifikasi:**
  - `php artisan test` → **LULUS** (108 tests, 108 passed, 985 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `git diff --stat resources/css/app.css` → **LULUS** (+11 insertions, 0 deletions, murni append-only).
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/services` → **0 temuan**.
  - `php artisan route:list` → rute `/services/new`, `POST /services`, `/services/{service}`, dan `/foto/{token}` terdaftar sesuai aturan akses.
- **Catatan / hal yang perlu dicermati reviewer:**
  - `resources/css/app.css` memakai `#d45a5a` dan `rgba(180, 35, 24, 0.08)` pada blok append-only `select[aria-invalid="true"]` agar seragam dengan `input[aria-invalid="true"]` di baris 2828 tema asli.
  - Pada validasi foto kosong: validasi sisi klien (Alpine) menampilkan pesan TSX `Minimal satu foto kondisi awal wajib diunggah.`, sedangkan validasi server (`StoreServiceIntakeRequest` & `ServiceIntakeService`) memakai pesan backend `Minimal satu foto wajib diunggah.` sesuai kedua butir di brief T06.
  - `npm run build` dan uji interaksi browser diserahkan ke orkestrator sesuai batasan task.

## Laporan T09 (pelaksana)
- **Yang dibuat:**
  - **Domain Services (`app/Services/`):**
    - `ServiceFeeGuard.php` — satu pintu guard kunci biaya jasa sesuai SPEC 04 (`assertMutable` & `isMutable`): menolak 6 status terminal (`SELESAI`, `MENUNGGU_DIAMBIL`, `DIAMBIL`, `DITOLAK_PELANGGAN`, `DIBATALKAN`, `CLAIM_GARANSI`) serta transaksi dengan `costSource === APPROVED` dan `paymentStatus === LUNAS`; DP/bayar sebagian, biaya 0, maupun estimasi awal (`ESTIMATE`) tidak mengunci.
    - `EstimateService.php` — transaksi DB + `ServicePolicy::operate` + `ServiceStatusService`:
      - `addItem`: blokir Teknisi (403 `Teknisi hanya menangani diagnosis dan progress pengerjaan.`), komponen wajib dikaitkan diagnosis `SUBMITTED`/`REVIEWED` pada tiket non-terminal dengan `unit_price`/`subtotal` selalu `NULL`, biaya jasa wajib `unit_price` + lolos `ServiceFeeGuard` + `subtotal = qty * unit_price`, `created_by_role = ADMIN_SERVICE` untuk seluruh peran kantor (termasuk Kepala Toko).
      - `updateServiceFee`: khusus item `SERVICE`, lolos `ServiceFeeGuard`, tolak item terkunci non-`REVISION_REQUESTED`, reset ke `PENDING` + `is_locked = false`, pindahkan tiket ke `MENUNGGU_PERSETUJUAN` + riwayat `Admin Service merevisi estimasi biaya jasa.`.
      - `deleteItem`: tolak item terkunci / bukan `PENDING` / pernah masuk `customer_approval_items` (`Item yang sudah masuk histori approval tidak dapat dihapus.`), biaya jasa lewat `ServiceFeeGuard`, komponen ditolak pada tiket terminal, perbarui `services.updated_at` + riwayat status sama `Kebutuhan komponen|Biaya jasa dihapus: <nama>.`.
      - `prepare`: diagnosis wajib `SUBMITTED` + minimal 1 item `SERVICE` berstatus `PENDING` → `REVIEWED` + `reviewed_at`, tiket `MENUNGGU_PERSETUJUAN`, riwayat `Admin Service menyiapkan estimasi biaya jasa.`.
    - `ApprovalService.php` — transaksi atomik append-only (`record` + `recordWithSource` siap dipakai ulang T12 untuk sumber `ADMIN|CUSTOMER_TRACKING`): guard status `MENUNGGU_PERSETUJUAN`, target item `PENDING` (semua atau subset `item_ids`), `approval_code = APP-<n+1>`, `proposal_snapshot_json` 7 kunci persis `buildApprovalSnapshot` (komponen tanpa harga), `customer_approval_items` per item, update status & lock item (`is_locked = false` khusus `REVISION_REQUESTED`), transisi tiket (`APPROVED→PROSES`, `REJECTED→DITOLAK_PELANGGAN`, `REVISION_REQUESTED→MENUNGGU_REVIEW_ADMIN`) + riwayat `Approval pelanggan dicatat: <STATUS>.`.
  - **FormRequest, Controller, & Rute:**
    - `StoreServiceItemRequest.php`, `UpdateServiceItemRequest.php` (termasuk normalisasi angka berpemisah ribuan), `RecordApprovalRequest.php`.
    - `EstimateController.php`, `ApprovalController.php` (tipis, menjaga `?back=` tersanitasi), pembaruan `ServiceController::show` (eager load `items` + `withExists('approvalItems as has_approval_history')` dan `approvals` beserta `confirmer` & `items` untuk peran kantor tanpa N+1).
    - `routes/web.php`: menambahkan `POST /services/{service}/items`, `PUT /service-items/{item}`, `DELETE /service-items/{item}`, `POST /diagnoses/{diagnosis}/review`, `POST /services/{service}/approvals` pada grup `auth` + `valid.session` + `office`.
  - **Views, Komponen, Alpine JS, & CSS:**
    - `resources/views/services/partials/_estimate-panel.blade.php` — panel `Estimasi & Biaya Servis` khusus peran kantor (read-only bagi admin lain), diagnosis strip, seksi `1. Kebutuhan Komponen` (form `?add_component=1` + tabel + konfirmasi hapus), seksi `2. Biaya Jasa` (form dengan prefiks `Rp`, helper Alpine `nominal` kirim integer, fallback tanpa JS via `?edit_item={id}`, tabel + Edit/Hapus, hint kunci biaya), dan `.estimate-submit-bar` (`Simpan & Siapkan Approval` dengan dialog konfirmasi / badge status approval).
    - `resources/views/services/partials/_approval-modal.blade.php` + tombol `Approval` di hero `resources/views/services/show.blade.php` (ikon `ClipboardCheck`, khusus operator non-garansi), prop `:open` di `resources/views/components/modal.blade.php`, ringkasan pengajuan + 3 kolom detail + form keputusan dengan konfirmasi berisi keputusan & total + tabel `Riwayat Approval` (label `Dicatat Oleh` menampilkan `Pelanggan (Tracking)` untuk `CUSTOMER_TRACKING` atau `ActorLabel`).
    - `resources/js/app.js` — helper `nominal`, `estimatePanel`, `approvalForm`, dan dukungan `initialOpen` di `modalLayer`.
    - `resources/css/app.css` — append-only `/* === T09 tambahan === */` (+12 baris, 0 hapus, tanpa warna hex).
  - **Test:**
    - `tests/Unit/ServiceFeeGuardTest.php` (6 test — seluruh aturan kunci SPEC 04 termasuk terminal, APPROVED+LUNAS, DP/sebagian, biaya 0, ESTIMATE lunas, dan refund membuka kunci).
    - `tests/Unit/EstimateServiceTest.php` (6 test — seluruh pesan galat SPEC 04, DB CHECK constraint komponen tanpa harga, subtotal, `created_by_role`, otorisasi Teknisi/Admin lain/Kepala Toko, revisi, hapus + histori approval, dan `prepare`).
    - `tests/Unit/ApprovalServiceTest.php` (6 test — APPROVED/REJECTED/REVISION_REQUESTED, snapshot 7 kunci + komponen tanpa harga, siklus revisi append-only `APP-1`/`APP-2`, subset `item_ids`, pesan galat, rollback transaksi atomik saat gagal di tengah, dan `recordWithSource` untuk `CUSTOMER_TRACKING`).
    - `tests/Feature/EstimateAndApprovalTest.php` (3 test — otorisasi 5 rute & 404 pesan persis, alur HTTP lengkap + update panel Detail `FinancialSummary`, dan visibilitas Blade per peran, mode tanpa JS `?add_component=1`/`?edit_item=`, label `Dicatat Oleh`, dan hint kunci).
- **Verifikasi:**
  - `php artisan test` → **LULUS** (182 tests, 182 passed, 1851 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan route:list --path=service` & `--path=diagnoses` → seluruh 5 rute T09 terdaftar di grup `office`.
  - `git diff --stat resources/css/app.css` → **LULUS** (+12 insertions, 0 deletions, append-only).
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/services resources/views/components/modal.blade.php` → **0 temuan**.
- **Catatan / hal yang perlu dicermati reviewer:**
  - Kondisi tombol Tambah/Hapus komponen di tampilan (`$canAdminAddComponent`) menyelaraskan dengan guard backend SPEC 04 (`! ServiceStatusService::isTerminal($service->status)`, mencakup `SELESAI` & `MENUNGGU_DIAMBIL`) agar tombol tidak muncul pada tiket selesai yang pasti ditolak backend.
  - `npm run build` dan uji interaksi browser diserahkan ke orkestrator sesuai batasan task.

## Laporan T07 (pelaksana)
- **Yang dibuat:**
  - **Fondasi Domain, Policy, & Support:**
    - `app/Services/FinancialSummary.php` — perhitungan keuangan satu pintu persis SPEC 04 (`estimatedCost`, `approvedServiceCost`, `costSource`, `serviceCost`, `paid` dengan `REFUND` negatif, `remaining`, `overpaid`, `noCharge`, `paymentStatus` ∈ `BELUM_BAYAR|SEBAGIAN|LUNAS|TANPA_BIAYA`), mendukung kalkulasi murni (`calculate`, `fromCollections`), satu tiket (`forService`), maupun batch bebas N+1 (`forServices`).
    - `app/Services/ServiceStatusService.php` — satu pintu pencatatan `service_status_history` (`recordHistory`) dan transisi status (`transition`), plus helper status (`isTerminal`, `tone`, `validValues`).
    - `app/Services/ServiceListQuery.php` — kueri daftar tiket dengan filter `q` (4 kolom: kode, pelanggan, merk, model), `status` (tunggal/koma maks 12, abaikan tak dikenal, termasuk preset `Perlu Tindakan Admin` & label `MENUNGGU_SPAREPART` = `Menunggu Komponen`), `technicianId`, `dateFrom`/`dateTo`, `owner=me` (khusus `ADMIN_SERVICE`), dan `paymentStatus` (khusus peran kantor via agregat subquery SQL agar paginasi & total 10/halaman akurat tanpa N+1).
    - `app/Services/TicketAssignmentService.php` — pengalihan ke teknisi aktif (3 kalimat riwayat asli tanpa mengubah status tiket) dan `WARRANTY_CLAIM` (`technician_id=NULL`, `status=CLAIM_GARANSI`, `service_type="Claim Garansi"`, `estimated_cost=0`, riwayat asli), menolak status terminal & `CLAIM_GARANSI`, semua dalam transaksi.
    - `app/Policies/ServicePolicy.php` (didaftarkan di `app/Providers/AppServiceProvider.php`) — `view` (semua user login), `operate` (kantor + pemilik/Kepala Toko, pesan 403 pemilik persis asli), `transfer` (`operate` + non-terminal + bukan `CLAIM_GARANSI`).
    - `app/Support/ActorLabel.php` (`<Admin pemilik> (dilanjutkan Kepala Toko: <nama>)` + role pemilik), `app/Support/BackUrl.php` (sanitasi `?back=` hanya path internal `/services`), tambahan `Format::shortDateText` & `Format::durationText` di `app/Support/Format.php`.
  - **Controller, FormRequest, & Rute:**
    - `app/Http/Requests/Services/AssignTechnicianRequest.php` (`errorBag = 'transfer'`, otorisasi `operate` sebelum validasi) dan update `app/Http/Requests/Services/StoreServiceIntakeRequest.php` (`$redirectRoute = 'services.create'` agar gagal validasi dari modal `/services` mengarah ke `/services/new` dengan `old()` terisi).
    - `app/Http/Controllers/ServiceController.php` (`index`, `create`, `store`, `show`, `assignTechnician` — tipis, eager loading lengkap tanpa N+1).
    - `routes/web.php` — mengganti placeholder `/services` ke `ServiceController@index`, memindahkan `GET /services/{service}` ke grup `auth` + `valid.session` (Teknisi read-only), dan menambahkan `POST /services/{service}/assign-technician` di grup `office`.
  - **Views, Alpine JS, & CSS:**
    - `resources/views/services/index.blade.php` — heading + breadcrumb, tombol `Tiket Baru` membuka `<x-modal>` varian `intake-modal--brand-head` berisi `_intake-form` (fallback link `/services/new` tanpa JS), `.service-filter-bar` dengan preset periode + filter otomatis Alpine (select/tanggal langsung, cari 350 ms, Enter langsung, tombol `Terapkan` di `<noscript>`), tabel 7 kolom kantor / 6 kolom teknisi dengan baris klik-tautan `?back=`, dan paginasi 10/halaman.
    - `resources/views/services/show.blade.php` + partials `resources/views/services/partials/{_status-timeline,_sidebar,_activity-panel}.blade.php` — kerangka detail lengkap (`.ticket-hero`, `.ticket-owner-notice`, `.ticket-workspace` / `.ticket-layout`, Informasi Pelanggan & Perangkat, `Riwayat Status` panah chevron + penempelan foto ke kejadian terakhir status `MASUK`/`PROSES`/`DIAMBIL` + tombol ‹ › + pratinjau foto lightbox ESC, panel samping `Detail` + `Alihkan Tiket`, panel `Aktivitas Pengerjaan`/`Aktivitas Claim Garansi`).
    - `resources/js/app.js` — komponen Alpine `serviceFilterBar`, `clickableTable`, `statusTimeline` (menghormati `prefers-reduced-motion`), `transferTicketForm`, `photoLightbox`.
    - `resources/css/app.css` — append-only `/* === T07 tambahan === */` (+20 baris, 0 hapus, tanpa warna hex).
  - **Test:** `tests/Unit/FinancialSummaryTest.php`, `tests/Unit/ActorLabelTest.php`, `tests/Unit/BackUrlTest.php`, `tests/Feature/ServiceListTest.php`, `tests/Feature/ServiceDetailTest.php`, `tests/Feature/TicketAssignmentTest.php`, serta penyesuaian 2 asersi halaman detail sementara T06 pada `tests/Feature/ServiceIntakeTest.php`.
- **Verifikasi:**
  - `php artisan test` → **LULUS** (145 tests, 145 passed, 1360 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan route:list --path=services` → 5 rute servis terdaftar sesuai akses peran.
  - `git diff --stat resources/css/app.css` → **LULUS** (+20 insertions, 0 deletions, murni append-only).
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/services` → **0 temuan**.
  - Grep alternasi kelas CSS utama di `resources/css/app.css`: **81 dari 82** kelas ditemukan; 1 kelas tanpa rule tersendiri adalah `.status-tone-neutral` (disalin persis dari `ServiceDetailPage.tsx` karena styling default `.status-flow-item` sudah netral).
- **Catatan / hal yang perlu dicermati reviewer:**
  - `POST /services/{service}/assign-technician` mengecek `ServicePolicy::operate` pada `AssignTechnicianRequest::authorize()` (mengembalikan 403 dengan pesan kepemilikan persis asli untuk admin lain), sementara guard status `CLAIM_GARANSI`/terminal divalidasi di `TicketAssignmentService::assign()` ke error bag `transfer` (sehingga pesan galat tampil rapi sebagai `.error-text` bila terjadi kondisi balapan); `ServicePolicy::transfer` dipakai untuk visibilitas blok Alihkan Tiket dan diuji langsung di `TicketAssignmentTest`.
  - `npm run build` dan verifikasi visual/interaksi browser diserahkan ke orkestrator sesuai batasan task.

## Laporan T08 (pelaksana)
- **Yang dibuat:**
  - **Domain Service, FormRequest, Controller, & Rute:**
    - `app/Services/DiagnosisService.php` — satu pintu aksi teknisi (`ensureTechnicianAssigned`, `startCheck`, `create`, `update`, `submit`) seluruhnya dalam transaksi DB dan seluruh transisi status lewat `ServiceStatusService::transition`:
      - Non-Teknisi (`ADMIN_SERVICE`/`KEPALA_TOKO`) → 403 `Akses tidak diizinkan.`; Teknisi bukan penugasan → 404 `Service tidak ditemukan atau bukan tugas Anda.`; diagnosis bukan milik teknisi → 403 `Diagnosis bukan milik teknisi ini.`.
      - `startCheck`: khusus status `MASUK` (selain itu `Pemeriksaan hanya dapat dimulai dari status MASUK.`) → `DICEK` + riwayat `Teknisi mulai pemeriksaan.`.
      - `create`: tolak tiket terminal (`Tiket sudah tidak dapat ditambahkan diagnosis baru.`), simpan `DRAFT`; bila status tiket `MASUK` otomatis pindah ke `DICEK` + riwayat `Teknisi menambahkan diagnosis dan mulai pemeriksaan.`; mengizinkan diagnosis tambahan setelah ada diagnosis `REVIEWED`.
      - `update`: tolak tiket terminal (`Tiket selesai tidak dapat mengubah diagnosis.`), cek pemilik, tolak non-`DRAFT` (`Diagnosis yang sudah diajukan tidak dapat diedit langsung.`).
      - `submit`: cek pemilik, tolak non-`DRAFT` (`Hanya diagnosis DRAFT yang dapat diajukan.`) → `SUBMITTED` + `submitted_at`, tiket → `MENUNGGU_REVIEW_ADMIN` + riwayat `Diagnosis dikirim ke Admin Service.`.
    - `app/Http/Requests/Services/DiagnosisRequest.php` — otorisasi peran/penugasan/kepemilikan, trim input, `diagnosis` wajib ≥3 huruf, 3 kolom opsional nullable, error bag `diagnosis`.
    - `app/Http/Controllers/DiagnosisController.php` — controller tipis untuk `startCheck`, `store`, `update`, `submit` (mempertahankan `?back=` yang tervalidasi).
    - `routes/web.php` — menambahkan `POST /services/{service}/start-check`, `POST /services/{service}/diagnoses`, `PUT /diagnoses/{diagnosis}`, `POST /diagnoses/{diagnosis}/submit` di grup `auth` + `valid.session`.
    - `app/Http/Controllers/ServiceController.php` — eager-load `diagnoses` terurut `created_at ASC, id ASC` (tanpa N+1) serta menyiapkan state `isAssignedTechnician`, `isTerminalService`, `isDoneForTechnician`, `canTechnicianAddDiagnosis`, `latestDiagnosis`, `hasReviewedDiagnosis`, `editingDiagnosis` (`?edit_diagnosis=` & `old`), dan `openDiagnosisForm` (`?add_diagnosis=1` / `?edit_diagnosis=` / gagal validasi).
  - **Komponen, Tampilan, & Alpine JS:**
    - `resources/views/components/collapsible-section.blade.php` — komponen Blade `x-collapsible-section` berbasis `<details class="collapse-panel">` + `<summary>` + `.collapse-content`.
    - `resources/views/services/partials/_sidebar.blade.php` — blok samping `Progress Pengerjaan` khusus peran `TEKNISI` (`Status Pengerjaan`, `Status Diagnosis` dengan fallback `Belum ada diagnosis`, hint mode lihat saja untuk teknisi lain, tombol `Mulai Pemeriksaan` saat ditugaskan & `MASUK`; tanpa tombol progres lanjutan T11).
    - `resources/views/services/partials/_diagnosis-panel.blade.php` & `resources/views/services/show.blade.php` — panel `Diagnosis` (collapsible, default buka, meta `n data`) khusus peran `TEKNISI`, tombol `Tambah Diagnosis` / `Diagnosis Tambahan`, form tambah/edit berfungsi penuh tanpa JS (`?add_diagnosis=1`, `?edit_diagnosis={id}`, `_method` PUT dinamis), tabel `Diagnosis | Rekomendasi | Status | Aksi` dengan tombol `Edit` dan `Ajukan ke Admin` (plus dialog konfirmasi via `confirmSubmit`) hanya untuk `DRAFT` milik sendiri pada tiket non-terminal.
    - `resources/js/app.js` — komponen Alpine `diagnosisPanel` untuk peningkatan interaksi buka/edit/batal form tanpa reload. `resources/css/app.css` tidak diubah karena seluruh kelas gaya asli sudah tersedia.
  - **Test:**
    - `tests/Unit/DiagnosisServiceTest.php` (7 test mencakup seluruh cabang aturan bisnis, transisi, riwayat, diagnosis tambahan pasca-review, dan otorisasi `DiagnosisService`).
    - `tests/Feature/DiagnosisTest.php` (6 test mencakup otorisasi tamu/office/teknisi lain/alih tugas, alur lengkap HTTP + riwayat status, auto-`DICEK` saat tambah diagnosis dari `MASUK`, validasi `diagnosis` kosong/<3, seluruh guard bisnis HTTP, tampilan per peran termasuk `?edit_diagnosis=` dan penyembunyian tombol pada tiket selesai).
- **Verifikasi:**
  - `php artisan test` → **LULUS** (159 tests, 159 passed, 1578 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan route:list --path=diagnoses` & `--path=services` → keempat rute T08 terdaftar benar.
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/services resources/views/components/collapsible-section.blade.php` → **0 temuan**.
- **Catatan / hal yang perlu dicermati reviewer:**
  - Di `_ref/frontend/src/features/services/ServiceDetailPage.tsx` baris 1410 kondisi tombol Edit/Ajukan memakai `!isDoneForTechnician` (`status !== SELESAI`); di sini diselaraskan dengan guard backend `DiagnosisService::update` & brief T08 (`$canTechnicianAddDiagnosis && $row->technician_id === $currentUser->id && $row->submission_status === DRAFT`) sehingga juga menyembunyikan tombol pada seluruh status terminal maupun draft milik teknisi sebelumnya setelah pengalihan tiket.
  - `npm run build` dan uji interaksi browser diserahkan ke orkestrator sesuai batasan task.

## Laporan T09 (pelaksana)
- **Yang dibuat:**
  - **Domain Services (`app/Services/`):**
    - `ServiceFeeGuard.php` — satu pintu guard kunci biaya jasa sesuai SPEC 04 (`assertMutable` & `isMutable`): menolak 6 status terminal (`SELESAI`, `MENUNGGU_DIAMBIL`, `DIAMBIL`, `DITOLAK_PELANGGAN`, `DIBATALKAN`, `CLAIM_GARANSI`) serta transaksi dengan `costSource === APPROVED` dan `paymentStatus === LUNAS`; DP/bayar sebagian, biaya 0, maupun estimasi awal (`ESTIMATE`) tidak mengunci.
    - `EstimateService.php` — transaksi DB + `ServicePolicy::operate` + `ServiceStatusService`:
      - `addItem`: blokir Teknisi (403 `Teknisi hanya menangani diagnosis dan progress pengerjaan.`), komponen wajib dikaitkan diagnosis `SUBMITTED`/`REVIEWED` pada tiket non-terminal dengan `unit_price`/`subtotal` selalu `NULL`, biaya jasa wajib `unit_price` + lolos `ServiceFeeGuard` + `subtotal = qty * unit_price`, `created_by_role = ADMIN_SERVICE` untuk seluruh peran kantor (termasuk Kepala Toko).
      - `updateServiceFee`: khusus item `SERVICE`, lolos `ServiceFeeGuard`, tolak item terkunci non-`REVISION_REQUESTED`, reset ke `PENDING` + `is_locked = false`, pindahkan tiket ke `MENUNGGU_PERSETUJUAN` + riwayat `Admin Service merevisi estimasi biaya jasa.`.
      - `deleteItem`: tolak item terkunci / bukan `PENDING` / pernah masuk `customer_approval_items` (`Item yang sudah masuk histori approval tidak dapat dihapus.`), biaya jasa lewat `ServiceFeeGuard`, komponen ditolak pada tiket terminal, perbarui `services.updated_at` + riwayat status sama `Kebutuhan komponen|Biaya jasa dihapus: <nama>.`.
      - `prepare`: diagnosis wajib `SUBMITTED` + minimal 1 item `SERVICE` berstatus `PENDING` → `REVIEWED` + `reviewed_at`, tiket `MENUNGGU_PERSETUJUAN`, riwayat `Admin Service menyiapkan estimasi biaya jasa.`.
    - `ApprovalService.php` — transaksi atomik append-only (`record` + `recordWithSource` siap dipakai ulang T12 untuk sumber `ADMIN|CUSTOMER_TRACKING`): guard status `MENUNGGU_PERSETUJUAN`, target item `PENDING` (semua atau subset `item_ids`), `approval_code = APP-<n+1>`, `proposal_snapshot_json` 7 kunci persis `buildApprovalSnapshot` (komponen tanpa harga), `customer_approval_items` per item, update status & lock item (`is_locked = false` khusus `REVISION_REQUESTED`), transisi tiket (`APPROVED→PROSES`, `REJECTED→DITOLAK_PELANGGAN`, `REVISION_REQUESTED→MENUNGGU_REVIEW_ADMIN`) + riwayat `Approval pelanggan dicatat: <STATUS>.`.
  - **FormRequest, Controller, & Rute:**
    - `StoreServiceItemRequest.php`, `UpdateServiceItemRequest.php` (termasuk normalisasi angka berpemisah ribuan), `RecordApprovalRequest.php`.
    - `EstimateController.php`, `ApprovalController.php` (tipis, menjaga `?back=` tersanitasi), pembaruan `ServiceController::show` (eager load `items` + `withExists('approvalItems as has_approval_history')` dan `approvals` beserta `confirmer` & `items` untuk peran kantor tanpa N+1).
    - `routes/web.php`: menambahkan `POST /services/{service}/items`, `PUT /service-items/{item}`, `DELETE /service-items/{item}`, `POST /diagnoses/{diagnosis}/review`, `POST /services/{service}/approvals` pada grup `auth` + `valid.session` + `office`.
  - **Views, Komponen, Alpine JS, & CSS:**
    - `resources/views/services/partials/_estimate-panel.blade.php` — panel `Estimasi & Biaya Servis` khusus peran kantor (read-only bagi admin lain), diagnosis strip, seksi `1. Kebutuhan Komponen` (form `?add_component=1` + tabel + konfirmasi hapus), seksi `2. Biaya Jasa` (form dengan prefiks `Rp`, helper Alpine `nominal` kirim integer, fallback tanpa JS via `?edit_item={id}`, tabel + Edit/Hapus, hint kunci biaya), dan `.estimate-submit-bar` (`Simpan & Siapkan Approval` dengan dialog konfirmasi / badge status approval).
    - `resources/views/services/partials/_approval-modal.blade.php` + tombol `Approval` di hero `resources/views/services/show.blade.php` (ikon `ClipboardCheck`, khusus operator non-garansi), prop `:open` di `resources/views/components/modal.blade.php`, ringkasan pengajuan + 3 kolom detail + form keputusan dengan konfirmasi berisi keputusan & total + tabel `Riwayat Approval` (label `Dicatat Oleh` menampilkan `Pelanggan (Tracking)` untuk `CUSTOMER_TRACKING` atau `ActorLabel`).
    - `resources/js/app.js` — helper `nominal`, `estimatePanel`, `approvalForm`, dan dukungan `initialOpen` di `modalLayer`.
    - `resources/css/app.css` — append-only `/* === T09 tambahan === */` (+12 baris, 0 hapus, tanpa warna hex).
  - **Test:**
    - `tests/Unit/ServiceFeeGuardTest.php` (6 test — seluruh aturan kunci SPEC 04 termasuk terminal, APPROVED+LUNAS, DP/sebagian, biaya 0, ESTIMATE lunas, dan refund membuka kunci).
    - `tests/Unit/EstimateServiceTest.php` (6 test — seluruh pesan galat SPEC 04, DB CHECK constraint komponen tanpa harga, subtotal, `created_by_role`, otorisasi Teknisi/Admin lain/Kepala Toko, revisi, hapus + histori approval, dan `prepare`).
    - `tests/Unit/ApprovalServiceTest.php` (6 test — APPROVED/REJECTED/REVISION_REQUESTED, snapshot 7 kunci + komponen tanpa harga, siklus revisi append-only `APP-1`/`APP-2`, subset `item_ids`, pesan galat, rollback transaksi atomik saat gagal di tengah, dan `recordWithSource` untuk `CUSTOMER_TRACKING`).
    - `tests/Feature/EstimateAndApprovalTest.php` (3 test — otorisasi 5 rute & 404 pesan persis, alur HTTP lengkap + update panel Detail `FinancialSummary`, dan visibilitas Blade per peran, mode tanpa JS `?add_component=1`/`?edit_item=`, label `Dicatat Oleh`, dan hint kunci).
- **Verifikasi:**
  - `php artisan test` → **LULUS** (182 tests, 182 passed, 1851 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan route:list --path=service` & `--path=diagnoses` → seluruh 5 rute T09 terdaftar di grup `office`.
  - `git diff --stat resources/css/app.css` → **LULUS** (+12 insertions, 0 deletions, append-only).
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/services resources/views/components/modal.blade.php` → **0 temuan**.
- **Catatan / hal yang perlu dicermati reviewer:**
  - Kondisi tombol Tambah/Hapus komponen di tampilan (`$canAdminAddComponent`) menyelaraskan dengan guard backend SPEC 04 (`! ServiceStatusService::isTerminal($service->status)`, mencakup `SELESAI` & `MENUNGGU_DIAMBIL`) agar tombol tidak muncul pada tiket selesai yang pasti ditolak backend.
  - `npm run build` dan uji interaksi browser diserahkan ke orkestrator sesuai batasan task.


## Laporan T10 (pelaksana)
- **Yang dibuat:**
  - **Domain Service (`app/Services/`):**
    - `PaymentService.php` — satu pintu pencatatan pembayaran (`record`) di dalam satu `DB::transaction` dengan `lockForUpdate` pada baris tiket dan locking read ulang atas `service_items` serta `payments` sebelum menghitung `FinancialSummary::calculate` (mencegah celah konkurensi/model basi agar dua pembayaran atau refund bersamaan tidak pernah melebihi sisa tagihan / total pembayaran bersih). Menegakkan otorisasi `ServicePolicy::operate`, menolak tiket `DIAMBIL`, biaya jasa 0 / klaim garansi (`TANPA_BIAYA`), nominal non-integer/≤0, nominal melebihi sisa tagihan, dan refund melebihi total pembayaran bersih dengan pesan galat identik aplikasi asli (`SPEC 04`), bersifat append-only (tanpa edit/hapus), mengembalikan pembayaran baru + `FinancialSummary` terbaru.
  - **FormRequest, Controller, & Rute:**
    - `StorePaymentRequest.php` (validasi + normalisasi input nominal berpemisah ribuan seperti `150.000` sambil tetap menolak desimal non-integer seperti `150.5`, errorBag `payment`, otorisasi `ServicePolicy::operate`).
    - `PaymentController.php` (controller tipis `store`, menjaga `?back=` tersanitasi, redirect dengan flash `Pembayaran berhasil dicatat.`).
    - `routes/web.php` — menambahkan `POST /services/{service}/payments` (`services.payments.store`) di grup `auth` + `valid.session` + `office`.
    - `ServiceController.php` — memuat relasi `payments` terurut `paid_at ASC, id ASC` dengan `LEFT JOIN users` dan hidrasi relasi `receiver` (0 query tambahan sehingga tes jumlah query konstan tanpa N+1 tetap terjaga), serta menyiapkan state `$canRecordPayment`, `$openPaymentModal`, dan `$fillFinalPaymentRequested`.
  - **Tampilan, Komponen, Alpine JS, & CSS:**
    - `resources/views/services/partials/_payment-panel.blade.php` — panel `Pembayaran` khusus peran kantor dengan badge status bayar, strip 4 angka (`Total Jasa`, `Terbayar`, `Sisa Tagihan`, `Status`), tombol `Catat Pembayaran` (hilang pada `DIAMBIL` & admin read-only, tanpa tombol `Cetak Ringkasan` T15), serta `<details class="inner-collapse">` `Riwayat pembayaran (n)` berisi tabel 6 kolom berlabel Indonesia (`DP`/`Pembayaran`/`Pelunasan`/`Refund/Koreksi`; `Tunai`/`Transfer`/`QRIS`), nominal refund bertanda minus (`-Rp ...`), dan penerima melalui `ActorLabel`.
    - `resources/views/services/partials/_payment-modal.blade.php` — modal `Catat Pembayaran` (eyebrow kode tiket, ikon `Banknote`), ringkasan 3 angka, form jenis/metode/nominal (`Rp` dengan helper Alpine `nominal` kirim integer)/catatan, tombol `Isi Sisa Tagihan` (mengisi nominal = sisa, `Pelunasan`, `Tunai`, catatan default, juga berfungsi tanpa JS lewat `?payment=1&fill_final=1`), dan tombol `Simpan Pembayaran` (nonaktif bila nominal ≤ 0 di JS, tetap berfungsi tanpa JS lewat `?payment=1`).
    - `resources/views/components/modal.blade.php` — menambahkan atribut `open` saat `$open` bernilai true dan prop opsional `closeHref` agar modal terbuka & dapat ditutup tanpa JS.
    - `resources/views/services/show.blade.php` — menyisipkan `_payment-panel` dan `_payment-modal`.
    - `resources/js/app.js` — memperbarui `modalLayer._openDialog()` agar mulus meng-upgrade `<dialog open>` ke top-layer `showModal()`, serta menambahkan komponen Alpine `paymentForm` (pakai ulang `nominal`, `fillFinalPayment`, `reset`, dan dialog konfirmasi persis TSX).
    - `resources/css/app.css` — append-only `/* === T10 tambahan === */` (+22 baris, 0 hapus, memakai `rgb(var(--c-danger))` tanpa hex hardcoded).
  - **Test:**
    - `tests/Unit/PaymentServiceTest.php` (7 test — seluruh pesan galat persis SPEC 04, pembayaran sebagian/lunas/refund/blokir overpaid, biaya 0 & Claim Garansi, validasi nominal/jenis/metode, tes paralel/atomik dengan instance tiket basi untuk pembayaran & refund, otorisasi peran/kepemilikan, dan tes lintas-fitur kunci biaya jasa `ServiceFeeGuard` + `EstimateService` saat LUNAS, DP/sebagian tidak mengunci, serta refund membuka kunci lagi).
    - `tests/Feature/PaymentTest.php` (4 test — otorisasi tamu/Teknisi/Admin lain 403/Kepala Toko, alur HTTP lengkap + nominal ribuan + `ActorLabel` + kunci lintas-fitur, pesan galat HTTP & pembukaan ulang modal `old()`, serta visibilitas Blade per peran, tiket `DIAMBIL`, urutan riwayat, dan fallback tanpa JS `?payment=1` & `?fill_final=1`).
- **Verifikasi:**
  - `php artisan test` → **LULUS** (195 tests, 195 passed, 2070 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan route:list --path=services` → rute `POST services/{service}/payments` (`services.payments.store`) terdaftar di grup `office`.
  - `git diff --stat resources/css/app.css` → **LULUS** (+22 insertions, 0 deletions, append-only).
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/services resources/views/components/modal.blade.php` → **0 temuan**.
- **Catatan / hal yang perlu dicermati reviewer:**
  - `app/Enums/PaymentType.php` berada di luar daftar file izin T10 (`label()` saat ini mengembalikan `'Refund'`), sehingga label `'Refund/Koreksi'` pada tabel riwayat dan dropdown modal diformat langsung di Blade tanpa mengubah enum.
  - `npm run build` dan uji interaksi browser (termasuk uji POST pembayaran paralel sungguhan di browser) diserahkan ke orkestrator sesuai batasan task.


## Review T17 (orkestrator)
- `php artisan test` hijau (291 test, 3690 assertion), `pint` bersih, build sukses; audit Gemini 20 perintah, tanpa pelanggaran. `/dev/ui` & placeholder dihapus, tidak ada `TODO(Txx)` tersisa.
- **DemoSeeder** dijalankan 2× di DB test: tetap 30 tiket (idempoten). Semua 12 status terwakili; 20 approval (APP-1/APP-2, 3 dari tracking), 27 pembayaran (3 refund), 6 ulasan, 58 foto GD, 8 tiket bulan lalu.
- `web-check` dengan data demo: kepala/admin1/teknisi1 × 16 halaman (dashboard, tiket, laporan, pelanggan, detail tiket tiap status) desktop+mobile → `HASIL: LULUS (0 peringatan)` ×3.
- 10 screenshot README diambil orkestrator dari DB test (data palsu) ke `docs/screenshots/`.
- Koreksi orkestrator (ditemukan saat screenshot): **panel anchor-bubble (Approval/WhatsApp/QR) meluber keluar layar** — panel `position:fixed` berada di dalam leluhur yang membentuk containing block sehingga koordinat tergeser selebar sidebar (242px). `anchor-bubble.js` kini mengukur titik asal nyata (probe) dan mengompensasi; diukur di 1280/1366/1440/1920px → seluruh panel di dalam viewport.

## Review T16b (orkestrator)
- `php artisan test` hijau (287 test, 3437 assertion), `pint` bersih, build sukses; hanya berkas tampilan/JS yang berubah (tanpa backend); audit Gemini 21 perintah, tanpa pelanggaran.
- **Uji regresi penuh** semua suite E2E T03–T15 dijalankan ulang (DB test di-reset per suite). Dua masalah nyata ditemukan & dikoreksi orkestrator:
  1. **Galat konsol "Transition was aborted…" di hampir setiap navigasi** (View Transitions lintas dokumen dibatalkan browser). Penjaga promise inline di `<head>` mengurangi tapi tidak menghilangkan → transisi lintas dokumen dimatikan, animasi geser memakai WAAPI (D-17). Diuji: ±25 navigasi ×2 → **0 galat**.
  2. **Galat Alpine `url/note is not defined`**: salinan "ghost" untuk animasi morph (`morph.js`) membawa atribut Alpine dan dievaluasi tanpa scope → ditandai `x-ignore` + `x-data` dihapus.
- Hasil akhir regresi: T03 28/28, T04 17/17, T08 28/28, T10 29/29, T11 37/37, T15 12/12, T07 48/49, T09 38/39, T14 21/22, T05 24/26, T06 34/39 — **semua ✖ tersisa sudah dibuktikan sebagai kekeliruan skrip tes** (baris skeleton tersembunyi ikut terhitung, panel Approval kini anchor-bubble, regex peka huruf/uppercase CSS, data seed acak `estimated_cost`, POST Teknisi dialihkan gerbang `office`, artefak uploader/berkas T06). Skrip T13 rusak karena dipotong orkestrator (dashboard diverifikasi lewat web-check).
- `web-check` kepala/admin1/teknisi1 × 8 halaman (dashboard, tiket, intake, detail, pelanggan, laporan, pengaturan, profil) desktop+mobile: `HASIL: LULUS (0 peringatan)` ×3.

## Review T16 (orkestrator)
- `php artisan test` hijau (279 test, 3310 assertion), `pint` bersih, build sukses; audit Gemini 18 perintah, tanpa pelanggaran.
- **Sidecar** dipasang orkestrator (`npm install` di `sidecar/wa`, `baileys@7.0.1`) dan dijalankan: tanpa token → 401; `/connect` → server WhatsApp sungguhan mengirim QR penautan.
- **QR versi 11–14 (perluasan `QrCodeSvg`) diverifikasi dengan jsQR**: QR penautan WhatsApp asli (277 karakter) dan string uji 200/260/300/330 karakter ter-decode **identik karakter per karakter**; QR di halaman Pengaturan juga terpindai.
- E2E dengan sidecar hidup: menu Manajemen → Pengaturan, status "Menunggu scan", nomor uji dinormalisasi 62…, panel "Pesan WhatsApp" di detail tiket, tautan `wa.me/62…?text=…` dari panel konfirmasi. Tiga ekspektasi tes saya keliru dan perilaku aplikasi **sama dengan asli**: pesan tiket tidak diantrikan saat "Kirim otomatis" mati (`store.ts`: `if (!settings.auto_send) return null`), dan pesan uji ditolak saat belum terhubung (`WhatsApp belum terhubung.`).
- **Belum diuji**: pengiriman sungguhan (butuh user memindai QR dengan HP). Sesi uji sidecar dibuang (tidak ada nomor yang tertaut).

## Review T15 (orkestrator)
- `php artisan test` hijau (260 test, 3153 assertion), `pint` bersih, build sukses; audit Gemini 18 perintah, tanpa pelanggaran.
- E2E **12/12**: tombol Tanda Terima (hero) & Cetak Ringkasan (panel), Tanda Terima (judul, kode, Ketentuan Servis, `@page A5`), **QR tanda terima dipindai jsQR → URL tracking + token benar**, Nota (jasa disetujui, **Biaya Terpisah di Kasir tanpa harga & tidak masuk total**, terbayar bersih refund, Lunas), admin lain boleh lihat, Teknisi ditolak, 404. 0 error JS.
- Koreksi orkestrator: logo pada stempel LUNAS berwarna **biru** — filter `hue-rotate(190deg)` dari CSS asli (mengubah logo hijau → merah) salah untuk logo coral; dinetralkan (`filter: none`). Catatan ditambahkan di `scripts/recolor-theme.py`.

## Review T14 (orkestrator)
- `php artisan test` hijau (252 test, 3033 assertion), `pint` bersih, build sukses; audit Gemini 14 perintah, tanpa pelanggaran.
- E2E **22/22**: 4 seksi laporan, tanpa Performa/Target, pendapatan bersih = DB (Rp700.000 dengan REFUND), semua teknisi tampil, rekap ulasan, filter status, tanggal terbalik → `Tanggal akhir tidak boleh sebelum tanggal mulai.`, **CSV** 4 jenis (200, `text/csv`, BOM UTF-8, `laporan-<type>-YYYYMMDD.csv`, escape koma+kutip benar, menghormati filter, tipe tak dikenal 404), halaman cetak (kop usaha, periode, aturan `@media print`/A4), Admin & Teknisi ditolak (halaman & CSV). 0 error JS.
- `web-check` kepala (`/reports`, filter, `/reports/print`): awalnya GAGAL (halaman cetak A4 meluber 562px di layar HP) → koreksi orkestrator: lembar cetak digeser di dalam wadah pada layar ≤860px (cetak tidak terpengaruh) → `HASIL: LULUS (0 peringatan)`.

## Review T13 (orkestrator)
- `php artisan test` hijau (241 test, 2887 assertion), `pint` bersih, build sukses; audit Gemini 18 perintah, tanpa pelanggaran.
- Angka dashboard dicocokkan langsung dengan database (DB test, data beragam): Kepala Toko pendapatan bersih bulan ini Rp850.000 (REFUND dikurangkan) + bulan lalu, strip status = semua tiket (Service Masuk 3, Menunggu Persetujuan 3, …), Tiket Masuk Bulan Ini 23, antrean 4 tab + lama menunggu + penanda terlambat, Service Terbaru 5; Admin Service hanya tiket miliknya (Service Masuk 2 dari 3), pembayaran hari ini tiket miliknya Rp850.000/6 transaksi, tanpa pendapatan toko; Teknisi Tiket Aktif 7, Nilai Jasa Bulan Ini Rp810.000, tabel tugas 4 = DB, tanpa pendapatan toko. Tanpa target di mana pun. 0 error JS.
- `web-check` kepala/admin1/teknisi1 (`/dashboard`, `/dashboard?queue=handover`): `HASIL: LULUS (0 peringatan)` ×3.

## Review T12 (orkestrator)
- `php artisan test` hijau (227 test, 2690 assertion), `pint` bersih, build sukses; audit Gemini 20 perintah, tanpa pelanggaran.
- **QR buatan sendiri (`App\Support\QrCodeSvg`, tanpa paket) diverifikasi dengan pemindai sungguhan (jsQR)**: 3 URL contoh + QR di modal detail tiket ter-decode persis sama dengan tautan tracking.
- E2E browser **28/28** (setelah 2 selektor tes diperbaiki: judul uppercase via CSS, ikon tutup terambil sebagai SVG QR): `/tracking` publik + form kode/HP, tanpa bukti 403, kode tak ada 404, token salah 403, akses via HP format lain (tanpa tombol aksi), proposal (komponen tanpa harga, tanpa nama staf), WA usaha, ACC dengan konfirmasi → PROSES (`CUSTOMER_TRACKING`, `confirmed_by` = pemilik, item terkunci, riwayat persis), replay 409, label internal "Pelanggan (Tracking)", **Tolak dari tracking → detail Admin yang sedang terbuka ter-refresh otomatis menjadi "Ditolak Pelanggan"**, ulasan (validasi rating, simpan + technician_id, kedua kali 409, belum diambil 409), blok Ulasan Pelanggan internal. 0 error konsol.
- Throttle publik terbukti aktif (tes awal kena 429 karena >10 POST/menit dari satu IP).

## Review T11 (orkestrator)
- Commit `162efed` dibuat oleh sesi orkestrator (bukan Gemini: log T11 tanpa git commit/push) dan sudah memuat perbaikan orkestrator #1 di bawah.
- Dua bug nyata ditemukan saat uji browser dan diperbaiki orkestrator:
  1. **Uploader foto tidak terkirim** pada modal aktivitas/serah terima: form induk menyimpan daftar foto di properti `photos` yang sama dengan komponen uploader di dalamnya (bayangan scope Alpine), sehingga validasi klien selalu melihat 0 foto. Properti induk diganti `selectedPhotos` (intake/aktivitas/serah terima).
  2. **"Tandai Selesai" tidak melakukan apa-apa**: handler memakai `this.$el` (= tombol, bukan form) → `form.submit()` tak pernah dipanggil. Diganti `event.target.closest('form')`.
- `php artisan test` hijau (213 test, 2369 assertion), `pint` bersih, build sukses.
- E2E browser **37/37**: aktivitas tanpa foto ditolak, aktivitas 2 foto + durasi 2 jam + riwayat status sama, Menunggu Komponen (3 hari → 4320 menit, timeline "Estimasi menunggu 3 hari"), Lanjutkan, Tandai Selesai (+completed_at, dialog konfirmasi), teknisi lain/peran salah ditolak dengan pesan persis, Siap Diambil, belum lunas → hint + tombol nonaktif + server 422, serah terima tanpa foto ditolak, serah terima sukses (DIAMBIL, picked_up_at, HANDOVER+foto), **3 serah terima paralel → tepat 1**, **D-15** (status liar MASUK/PROSES/SELESAI/DIAMBIL oleh Admin ditolak), Perbarui Status → DIBATALKAN, alur Claim Garansi lengkap, Admin lain 403. 0 error konsol.
- `web-check` terautentikasi admin1/teknisi1/kepala: tanpa error konsol/overflow; satu-satunya temuan "gambar rusak" di `/services/{id}` berasal dari skrip E2E orkestrator yang menghapus berkas foto uji setelah selesai (baris DB tetap) — artefak sama seperti T06, bukan bug aplikasi. **Belum diverifikasi ulang dengan berkas utuh** (dicek di QA T17).

## Laporan T11 (pelaksana)
- **Yang dibuat:**
  - **Domain Services (`app/Services/`):**
    - `ActivityService.php` — `add()` di dalam `DB::transaction` dengan `lockForUpdate` pada baris tiket dan pembersihan berkas foto otomatis jika transaksi gagal: validasi otorisasi (Teknisi ditugaskan pada tiket biasa; peran kantor pemilik/Kepala Toko pada `CLAIM_GARANSI`), status `PROSES`/`MENUNGGU_SPAREPART` (non-claim), catatan ≥3 karakter, durasi integer 1–10000 + satuan `MINUTE`/`HOUR`/`DAY`, foto wajib 1–5 JPG/PNG/WebP ≤5 MB via `PhotoStorage`, simpan aktivitas `WORK_PROGRESS` + foto, tulis riwayat status dengan status sama (`Aktivitas pengerjaan: <catatan> · Durasi: <durasi>.` / `Aktivitas claim garansi: …`), perbarui `services.updated_at`, serta `formatDurationMinutes` persis 4 bentuk (`n hari` / `n jam` / `n jam m menit` / `n menit`).
    - `ProgressService.php` — seluruh mutasi di dalam `DB::transaction` dengan `lockForUpdate` (termasuk locking read untuk hitung aktivitas `WORK_PROGRESS` & `FinancialSummary` saat serah terima) dan semua transisi lewat `ServiceStatusService::transition`:
      - `updateStatus`: aturan penuh tiket `CLAIM_GARANSI` (khusus peran kantor, hanya `SELESAI`/`DIBATALKAN`, `SELESAI` butuh ≥1 `WORK_PROGRESS`, catatan bawaan persis), status terminal, `MENUNGGU_SPAREPART` (hanya dari `PROSES`, durasi wajib, catatan ≥3, simpan `duration_minutes` di riwayat), Teknisi ditugaskan (`PROSES`/`MENUNGGU_SPAREPART`/`SELESAI`, `completed_at` sekali, seluruh pesan galat persis), peran kantor (`MENUNGGU_DIAMBIL` hanya dari `SELESAI`, `DIAMBIL` ditolak dengan pesan serahkan perangkat, `MENUNGGU_SPAREPART` diizinkan dari `PROSES` sesuai TSX `side-actions`), serta **keputusan D-15** menolak status manual liar (`MASUK`, `DICEK`, `MENUNGGU_REVIEW_ADMIN`, `MENUNGGU_PERSETUJUAN`, `PROSES`, `SELESAI`, `CLAIM_GARANSI`) dengan `Status tujuan tidak valid untuk perubahan manual.`.
      - `markReadyForPickup`: peran kantor pemilik/Kepala Toko, wajib dari `SELESAI` → `MENUNGGU_DIAMBIL`, riwayat `Perangkat siap diambil pelanggan.`.
      - `pickup`: peran kantor pemilik/Kepala Toko, wajib dari `MENUNGGU_DIAMBIL`, hitung ulang `FinancialSummary` dalam kunci (tolak bila `serviceCost > 0` dan bukan `LUNAS`, izinkan biaya nol/claim & `LUNAS`), wajib foto bukti 1–5 via `PhotoStorage` + pembersihan jika gagal, catatan bawaan `Foto bukti penyerahan perangkat kepada pelanggan.`, hasil `DIAMBIL` + `picked_up_at` + riwayat `Perangkat telah diserahkan kepada pelanggan.` + aktivitas `HANDOVER` + foto.
  - **FormRequest, Controller, & Rute:**
    - `StoreActivityRequest.php`, `UpdateServiceStatusRequest.php`, `PickupServiceRequest.php`.
    - `ActivityController.php` (`store`) dan `ProgressController.php` (`updateStatus`, `readyForPickup`, `pickup`) tipis dengan preservasi `?back=` tersanitasi.
    - `routes/web.php`: menambahkan `POST /services/{service}/activities` & `POST /services/{service}/status` di grup `auth` + `valid.session`, serta `POST /services/{service}/ready-for-pickup` & `POST /services/{service}/pickup` di grup `office`.
    - `ServiceController.php`: menyiapkan seluruh state tampilan T11 dan `?modal=component-wait|activity|pickup` tanpa tambahan query DB (tes anti-N+1 tetap lulus).
  - **Komponen Bersama, Tampilan, & Alpine JS:**
    - `resources/views/components/photo-uploader.blade.php` — ekstraksi komponen `<x-photo-uploader>` bersama dari `_intake-form.blade.php` dan dipakai ulang di intake, modal aktivitas, dan modal serah terima.
    - `resources/views/services/_intake-form.blade.php` — direfaktor memakai `<x-photo-uploader>` tanpa mengubah perilaku/validasi intake.
    - `resources/views/services/partials/_sidebar.blade.php` — blok samping `Perbarui Status` / `Tindak Lanjut` + `side-actions` (`Menunggu Komponen`, `Tambah Aktivitas Claim`, `Tandai Selesai (kembali dari service center)`, `Tandai Siap Diambil`, `Serahkan Perangkat` + hint sisa tagihan / tanpa biaya) untuk peran kantor, serta tombol `Progress Pengerjaan` (`Menunggu Komponen`, `Lanjutkan Pengerjaan`, `Tandai Selesai` + hint aktivitas, input catatan progress opsional) untuk Teknisi ditugaskan.
    - `resources/views/services/partials/_activity-panel.blade.php` — tombol `Tambah Aktivitas` saat `canAddWorkActivity`.
    - `resources/views/services/partials/_component-wait-modal.blade.php`, `_activity-modal.blade.php`, `_pickup-modal.blade.php`, dan `resources/views/services/show.blade.php` — seluruh modal memakai `<x-modal>` dan berfungsi penuh tanpa JS (`?modal=…` + form biasa/multipart).
    - `resources/js/app.js` — ekstraksi `photoUploader` + refactor `intakeForm` serta penambahan `manualStatusForm`, `technicianProgressForm`, `componentWaitForm`, `workActivityForm`, `pickupDeviceForm` (termasuk dialog konfirmasi persis TSX). `resources/css/app.css` tidak perlu diubah karena seluruh kelas gaya T11 sudah tersedia.
  - **Test:**
    - `tests/Unit/ActivityServiceTest.php` (7 test — seluruh pesan & aturan, 4 bentuk durasi, status sama, claim garansi, instance basi dalam kunci, dan pembersihan berkas saat gagal).
    - `tests/Unit/ProgressServiceTest.php` (6 test — progres teknisi + `completed_at` sekali, semua guard teknisi, status manual kantor + **D-15**, claim garansi, `markReadyForPickup`, dan `pickup` termasuk belum lunas/nol biaya/lunas/foto/HANDOVER/pasca-DIAMBIL/instance basi/pembersihan berkas).
    - `tests/Feature/ProgressAndHandoverTest.php` (4 test — otorisasi 4 rute, alur HTTP lengkap + `?back=`, alur HTTP claim garansi, serta matriks tampilan per peran & status, fallback modal tanpa JS, dan pemakaian ulang `<x-photo-uploader>`).
- **Verifikasi:**
  - `php artisan test` → **LULUS** (213 tests, 213 passed, 2369 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan route:list --path=services` → keempat rute T11 terdaftar benar.
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/services resources/views/components/photo-uploader.blade.php` → **0 temuan**.
- **Catatan / hal yang perlu dicermati reviewer:**
  - Sesuai TSX (`ServiceDetailPage.tsx` baris 1230) dan bagian C brief T11, peran kantor diizinkan memilih `MENUNGGU_SPAREPART` dari status `PROSES` (dengan durasi & catatan ≥3 karakter) melalui modal `Menunggu Komponen`, sedangkan status manual liar lain (`MASUK`, `DICEK`, `MENUNGGU_REVIEW_ADMIN`, `MENUNGGU_PERSETUJUAN`, `PROSES`, `SELESAI`, `CLAIM_GARANSI`) tetap ditolak sesuai keputusan D-15.
  - `npm run build` dan uji interaksi browser diserahkan ke orkestrator sesuai batasan task.


## Laporan T12 (pelaksana)
- **Yang dibuat:**
  - **Support & QR Code (`app/Support/`):**
    - `QrCodeSvg.php` — generator QR Code SVG mandiri (ISO/IEC 18004, byte mode, ECC Level M, versi 1–10 hingga 213 byte, Reed-Solomon GF(256), 8 mask dengan penalti, quiet zone 4 modul) tanpa paket eksternal.
    - `ReviewMeta.php` — metadata label rating 1–5, pertanyaan & pilihan resolusi perangkat (`RESOLVED`/`PARTIAL`/`UNRESOLVED`) dan pelayanan admin (`GOOD`/`FAIR`/`POOR`) beserta tone badge persis `StarRating.tsx`.
  - **Domain Services (`app/Services/`):**
    - `PublicTrackingService.php` — pencarian tiket menurut kode, validasi token (`hash_equals`) dan nomor HP ternormalisasi (`Phone::normalize`), penyusunan `payload()` setara `publicServicePayload` (tanpa id/nama/username staf, tanpa token publik tiket, tanpa harga komponen; aktivitas hanya peran & URL foto `/foto/{token}`, URL WhatsApp `https://wa.me/<62…>?text=…` dari `config/business.php`), serta pemetaan label publik & `resolveStepIndex` 6 langkah.
    - `ApprovalService.php` — menambahkan `recordCustomerDecision()` dan dukungan `conflictErrors` pada `recordWithSource()` untuk sumber `CUSTOMER_TRACKING` dalam transaksi `lockForUpdate`: hanya menerima `APPROVED|REJECTED`, menolak non-`MENUNGGU_PERSETUJUAN` / tanpa item pending dengan 409 pesan persis SPEC 05, `confirmed_by = services.created_by`, seluruh item `is_locked = true`, catatan default `Keputusan pelanggan melalui halaman tracking.`, riwayat `Pelanggan menyetujui|menolak pengajuan melalui tracking.`, tanpa memecah tes Admin yang sudah ada.
    - `ReviewService.php` — simpan ulasan pelanggan atomik dalam transaksi `lockForUpdate`: wajib status `DIAMBIL` (409), sekali per tiket + tangkap pelanggaran unique DB (409 `Ulasan untuk tiket ini sudah dikirim.`), menyimpan `technician_id` tiket saat itu.
  - **FormRequest, Controller, & Rute:**
    - `StorePublicApprovalRequest.php` & `StorePublicReviewRequest.php` — otorisasi token wajib (403 `Token tracking tidak valid.`), seluruh pesan validasi persis SPEC 05, mendukung `admin_service` maupun alias `adminService`, serta redirect error kembali ke `/tracking/{kode}?token=…`.
    - `PublicTrackingController.php` — `GET /tracking` (form cari → redirect `/tracking/{kode}?phone=…`), `GET /tracking/{serviceCode}` (404/403 tanpa bocoran data, akses HP tanpa tombol aksi/token), `POST /tracking/{serviceCode}/approval`, `POST /tracking/{serviceCode}/review` (mendukung form HTML maupun JSON).
    - `ServiceController.php` — eager-load `review` khusus saat `DIAMBIL` (menjaga kuota query anti-N+1), menyiapkan `$trackingUrl` + `$trackingQrSvg` untuk peran kantor, serta menambahkan `statusPoll()` (`GET /services/{service}/status-poll`).
    - `routes/web.php` — 4 rute publik tanpa `auth` dengan `throttle:30,1` (GET) & `throttle:10,1` (POST), serta rute internal `services.status-poll`.
  - **Views, Alpine JS, & CSS:**
    - `resources/views/tracking/show.blade.php`, `resources/views/tracking/partials/_review-card.blade.php`, `resources/views/tracking/partials/_payment-summary-modal.blade.php` — halaman mobile-first memakai layout `guest` judul `Lacak Servis`, kartu tiket, progres 6 langkah, kartu keputusan pelanggan + konfirmasi eksplisit, nota pembayaran (`Lihat Nota Pembayaran`), aktivitas + foto lightbox, panel ulasan + overlay "Bagaimana layanan kami?", log aktivitas, kontak usaha, dan tombol WhatsApp.
    - `resources/views/services/show.blade.php`, `resources/views/services/partials/_sidebar.blade.php`, `resources/views/services/partials/_tracking-qr-modal.blade.php` — blok samping `Ulasan Pelanggan` pada tiket `DIAMBIL`, tautan `Lihat Tracking` + modal `QR Tracking` (SVG server + salin tautan) di hero khusus peran kantor, dan auto-refresh polling (`approvalStatusPoller`, 15 dtk hanya saat tab terlihat + saat fokus/visibilitas kembali, berhenti saat status berubah) pada `MENUNGGU_PERSETUJUAN`.
    - `resources/js/app.js` — menambahkan `trackingDecisionForm` (memakai `event.target.closest('form')`), `trackingReviewCard` (properti terpisah dari `starRatingInput` tanpa tabrakan scope), `trackingFloatingActions`, `approvalStatusPoller`, dan `qrLinkCopy`.
    - `resources/css/app.css` — append-only `/* === T12 tambahan === */` (+88 baris, 0 hapus, hanya memakai token CSS tanpa warna hex baru).
  - **Test:**
    - `tests/Unit/QrCodeSvgTest.php` (3 test — SVG valid & deterministik, 3 finder pattern 7×7, batas kapasitas).
    - `tests/Unit/ReviewServiceTest.php` (3 test — simpan + `technician_id`, tolak non-`DIAMBIL` 409, tolak duplikat 409).
    - `tests/Feature/PublicTrackingTest.php` (8 test — throttle & tanpa auth, akses token/HP beda format/tanpa bukti 403/kode tak ada 404/akses HP tanpa aksi & tanpa bocor token, privasi payload & foto token & URL WA, keputusan APPROVED + replay 409 + label `Pelanggan (Tracking)` internal, keputusan REJECTED + guard 403/409/422, seluruh pesan validasi ulasan + duplikat 409 + blok `Ulasan Pelanggan` internal, `Lihat Tracking` + QR + `approvalStatusPoller` + `status-poll`, serta `resolveStepIndex`).
- **Verifikasi:**
  - `php artisan test --compact` → **LULUS** (227 tests, 227 passed, 2690 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan route:list --path=tracking` → 4 rute publik T12 terdaftar benar.
  - `git diff --stat resources/css/app.css` → **LULUS** (+88 insertions, 0 deletions, append-only).
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/tracking resources/views/services` → **0 temuan**.
- **Catatan / hal yang perlu dicermati reviewer:**
  - QR tracking dihasilkan di server dalam bentuk SVG murni melalui kelas baru `App\Support\QrCodeSvg` tanpa menambah paket eksternal apa pun (mendukung hingga 213 byte ECC Level M).
  - `npm run build` dan uji interaksi browser (termasuk uji overlay ulasan, modal konfirmasi keputusan, pemindaian QR, serta polling tab detail Admin) diserahkan ke orkestrator sesuai batasan task.


## Laporan T13 (pelaksana)
- **Yang dibuat:**
  - **Support & Domain Service (`app/Support/`, `app/Services/`):**
    - `app/Support/Format.php` — menambahkan `monthLabel(?string $period)` (format bulan penuh Bahasa Indonesia, mis. `Desember 2026`, fallback `Bulan ini`) dan `waitingText(?int $minutes)` (menit → jam → hari persis `DashboardPage.tsx`, fallback `-`).
    - `app/Services/DashboardService.php` — dua metode terotorisasi (`forOffice(User)` dan `forTechnician(User)`) dengan kueri agregat berjumlah konstan tanpa N+1 di zona waktu `Asia/Makassar` dan tanpa field target/performa apa pun:
      - `forOffice`: lingkup Admin Service hanya tiket `created_by` miliknya (`queueScope = MINE`), Kepala Toko semua tiket (`queueScope = ALL`); hitungan `masuk`, `menungguReview`, `menungguPersetujuan`, `proses` (`DICEK,PROSES,MENUNGGU_SPAREPART`), `selesai`, `menungguDiambil`, `diambil`, `adminActionCount`, `monthReceived`, `monthCompleted`, `previousMonthReceived`; antrean tindak lanjut 4 tab (`all`, `review`, `contact`, `handover`) urut paling lama menunggu (`COALESCE(MAX(service_status_history.created_at), updated_at) ASC, id ASC`, maks 8) dengan perhitungan `waiting_minutes` terhadap `Carbon::now()` (menghormati `Carbon::setTestNow`); 5 tiket terbaru (`received_at DESC, id DESC`); Kepala Toko mendapat `monthlyServiceIncome` & `previousMonthlyIncome` bersih (REFUND dikurangkan); Admin Service mendapat `myMonthIntake` & `myPaymentsToday` (`total` bersih + `count` transaksi hari ini untuk tiket miliknya).
      - `forTechnician`: lingkup tiket `technician_id` dirinya; `activeTickets`, `needsCheck`, `waitingApproval`, `inProgress`, `monthCompleted`, `monthServiceValue` (rumus `serviceFeeSql`: total item `SERVICE` `APPROVED`, fallback `estimated_cost` bila tidak ada item disetujui), `monthReviewCount` & `monthAvgRating` bulan ini, serta daftar `assignedTickets` (`MASUK,DICEK,PROSES,MENUNGGU_SPAREPART`, maks 8, terbaru diperbarui di atas).
  - **Controller & Rute (`app/Http/Controllers/`, `routes/web.php`):**
    - `app/Http/Controllers/DashboardController.php` — memilih tampilan `dashboard.technician` atau `dashboard.office` sesuai peran, mendukung parameter `?queue=all|review|contact|handover` untuk fallback tanpa JS, serta memuat teknisi aktif untuk modal `Tiket Baru`.
    - `routes/web.php` & `app/Http/Controllers/PlaceholderController.php` — mengganti rute `/dashboard` ke `DashboardController@index` dan menghapus metode placeholder `dashboard()`.
  - **Tampilan, Alpine JS, & CSS (`resources/views/dashboard/`, `resources/js/app.js`, `resources/css/app.css`):**
    - `resources/views/dashboard/office.blade.php` — meniru `DashboardPage.tsx` (heading + modal `Tiket Baru`, 4 kartu sorotan tanpa progress target — Kepala Toko melihat pendapatan bersih, Admin Service melihat capaian pribadi — strip 4 status menaut ke `/services?status=…`, panel antrean tindak lanjut dengan `<x-segmented-tabs>` + `<noscript>` `?queue=`, penanda `queue-waiting is-late` ≥2 hari, footer & tautan terfilter, panel `Service Terbaru` + `Buka semua tiket`, dan pesan kosong ramah).
    - `resources/views/dashboard/technician.blade.php` — heading teknisi, 2 kartu sorotan (`Selesai Bulan Ini` & `Nilai Jasa Bulan Ini` tanpa target), strip 5 status termasuk `Rating Bulan Ini`, serta tabel `Tiket Ditugaskan ke Saya` (kode, pelanggan, perangkat, status, terakhir diperbarui, tombol `Lihat`).
    - `resources/js/app.js` — menambahkan komponen Alpine `dashboardQueue` (properti `queueTab`, terpisah dari `active` milik `segmentedTabs`).
    - `resources/css/app.css` — append-only `/* === T13 tambahan === */` (+17 baris, 0 hapus, tanpa warna hex baru).
  - **Test:**
    - `tests/Unit/FormatTest.php` (+2 test `monthLabel` dan `waitingText`).
    - `tests/Unit/DashboardServiceTest.php` (7 test — lingkup Admin vs Kepala, semua hitungan status & bulan ini vs bulan lalu via `Carbon::setTestNow`, pendapatan bersih dengan REFUND, pembayaran hari ini milik admin, urutan antrean terlama + `MAX(created_at)` riwayat + fallback `updated_at` + batas 8 & terbaru 5, seluruh metrik & batas 8 Teknisi + `SERVICE APPROVED` + fallback estimasi + ulasan bulan ini, guard peran, serta absennya field target).
    - `tests/Feature/DashboardTest.php` (5 test — tampilan Kepala Toko/Admin Service/Teknisi, `?queue=`, penanda `is-late`, pesan kosong semua peran, absennya kata/field target di HTML, serta bukti jumlah kueri DB konstan pada volume 2 vs 22 tiket untuk ketiga peran).
- **Verifikasi:**
  - `php artisan test` → **LULUS** (241 tests, 241 passed, 2887 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan route:list --path=dashboard` → `GET /dashboard` menunjuk ke `DashboardController@index`.
  - `git diff --stat resources/css/app.css` → **LULUS** (+17 insertions, 0 deletions, append-only).
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/dashboard` → **0 temuan**.
- **Catatan / hal yang perlu dicermati reviewer:**
  - Sesuai SPEC 06 ("Lingkup: Admin Service = tiket miliknya (`created_by`); Kepala Toko = semua"), seluruh hitungan pada `DashboardService::forOffice` untuk Admin Service (termasuk `monthReceived`, `monthCompleted`, `previousMonthReceived`) disaring berdasarkan `created_by`, sedangkan pembayaran hari ini Admin (`myPaymentsToday`) mengikuti `_ref/backend/src/server.ts` (`payments` bergabung `services` dengan `s.created_by = $user->id` dan `paid_at` hari ini di `Asia/Makassar`).
  - `monthServiceValue` Teknisi memakai rumus `serviceFeeSql` persis `_ref` (menjumlahkan item `SERVICE` berstatus `APPROVED`, atau fallback `estimated_cost` bila tiket selesai belum memiliki item `SERVICE` yang disetujui).
  - `npm run build` dan uji visual/interaksi browser diserahkan ke orkestrator sesuai batasan task.


## Laporan T14 (pelaksana)
- **Yang dibuat:**
  - **Support & Domain Service (`app/Support/`, `app/Services/`):**
    - `app/Support/Format.php` — menambahkan `longDateText(?string $value)` untuk format tanggal penuh Bahasa Indonesia (`23 Desember 2026`) pada label periode laporan & halaman cetak.
    - `app/Services/ReportService.php` — logika ringkasan laporan khusus Kepala Toko (`summary(array $filters)`), daftar teknisi (`technicians()`), serta generator CSV (`buildCsv(string $type, array $filters)` + `csvValue()`):
      - Filter `dateFrom`/`dateTo` terpisah antara tiket (`services.received_at`) dan pembayaran (`payments.paid_at`), ditambah filter `status` dan `technicianId` untuk tiket/ulasan/teknisi/status; validasi format tanggal & `dateFrom` ≤ `dateTo`.
      - Agregat tanpa N+1: daftar tiket terfilter + `FinancialSummary` (via subquery `fin_items` & `fin_payments`), statistik tiket (`total`, `finished`, `pickedUp`, `inProgress`, `finishedPercent`), rekap ulasan (`total`, `average` 1 desimal, `eligible` = tiket `DIAMBIL` terfilter, distribusi 5..1, hitungan `resolution` & `adminService`, daftar ulasan), ringkasan per teknisi (`LEFT JOIN` semua user `TEKNISI` termasuk yang 0 tiket), hitung per status (`statusCounts`), pendapatan bersih (`REFUND` dikurangkan), serta daftar pembayaran terfilter & 10 terbaru dengan penerima melalui `ActorLabel::name`.
      - Ekspor CSV UTF-8 + BOM (`\xEF\xBB\xBF`), pemisah koma, escape kutip ganda (`csvValue`), nama berkas `laporan-<type>-<YYYYMMDD>.csv` untuk 4 jenis (`services`, `technicians`, `payments`, `reviews`), kolom berbahasa Indonesia, dan nominal pembayaran dalam integer bertanda (negatif untuk `REFUND`).
  - **FormRequest, Controller, & Rute (`app/Http/`, `routes/web.php`):**
    - `app/Http/Requests/Reports/ReportFilterRequest.php` — otorisasi Kepala Toko, sanitasi query kosong, validasi `dateFrom`/`dateTo` (`after_or_equal:dateFrom`), `status`, dan `technicianId` (redirect ke `reports.index` saat gagal).
    - `app/Http/Controllers/ReportController.php` — controller tipis untuk `index` (paginasi 20/halaman untuk tabel tiket, pembayaran, dan ulasan dengan `withQueryString()`), `export` (response `text/csv; charset=UTF-8`), dan `print` (halaman cetak A4 portrait dengan seluruh data terfilter tanpa paginasi).
    - `routes/web.php` & `app/Http/Controllers/PlaceholderController.php` — menghapus placeholder `reports()` dan mendaftarkan `GET /reports`, `GET /reports/print`, serta `GET /reports/export/{type}` (`whereIn` 4 jenis) di dalam grup middleware `auth` + `valid.session` + `kepala`.
  - **Tampilan, Alpine JS, & CSS (`resources/views/`, `resources/js/app.js`, `resources/css/app.css`):**
    - `resources/views/layouts/print.blade.php` — layout cetak A4 portrait tersendiri (`@page { size: A4 portrait; margin: 12mm; }` terisolasi agar tidak menimpa cetak A5 landscape T15).
    - `resources/views/reports/index.blade.php` — heading `Manajemen / Laporan` + breadcrumbs, tombol **Cetak** dan dropdown **Ekspor CSV** (`<details class="report-export">` dengan 4 tautan langsung yang tetap berfungsi penuh tanpa JS), panel filter (preset periode + rentang tanggal, status, teknisi, Reset, ringkasan filter aktif, fallback `<noscript>` Terapkan), 4 kartu statistik, serta 4 seksi (`Laporan Service`, `Service per Teknisi`, `Pembayaran / Pendapatan Jasa`, `Rekap Ulasan Pelanggan` beserta `report-bar-row` dan badge resolusi/admin) tanpa segmented tab performa/target.
    - `resources/views/reports/print.blade.php` — dokumen cetak A4 portrait dengan kop usaha (`config/business.php` + `public/images/brand-mark.svg`), periode & filter aktif, ringkasan KPI, seluruh 4 seksi lengkap, tanda tangan, toolbar non-cetak + tombol cetak manual, dan pemicu otomatis `window.print()` saat `load`.
    - `resources/js/app.js` — menambahkan komponen Alpine `reportFilterBar` dan `reportExportMenu`.
    - `resources/css/app.css` — append-only `/* === T14 tambahan === */` (+174 baris, 0 hapus, tanpa warna hex baru di Blade).
  - **Test:**
    - `tests/Unit/ReportServiceTest.php` (6 test — DB kosong bernilai nol tanpa galat, filter tanggal tiket vs bayar terpisah, pendapatan bersih dengan REFUND + `ActorLabel`, rekap ulasan + semua teknisi termasuk 0 + status counts + filter kombinasi, validasi `dateFrom > dateTo`, dan escape `csvValue`).
    - `tests/Feature/ReportTest.php` (5 test — gerbang akses tamu/Admin/Teknisi/Kepala pada 3 rute, tampilan `/reports` lengkap tanpa kata Target/Performa, validasi rentang tanggal & paginasi 20/halaman, 4 jenis ekspor CSV dengan BOM/header/escape koma-kutip-baris-baru/uang integer/hormati filter + 404 tipe asing, serta halaman cetak kop usaha + periode + tanpa Target/Performa).
- **Verifikasi:**
  - `php artisan test` → **LULUS** (252 tests, 252 passed, 3033 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan route:list --path=reports` → 3 rute T14 (`reports.index`, `reports.export`, `reports.print`) terdaftar benar.
  - `git diff --stat resources/css/app.css` → **LULUS** (+174 insertions, 0 deletions, append-only).
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/reports resources/views/layouts/print.blade.php` → **0 temuan**.
- **Catatan / hal yang perlu dicermati reviewer:**
  - Aturan `@page { size: A4 portrait; margin: 12mm; }` ditempatkan khusus di `resources/views/layouts/print.blade.php` agar tidak menimpa aturan `@page { size: A5 landscape; margin: 0; }` yang sudah ada di `resources/css/app.css` untuk cetak nota/invoice (T15).
  - `npm run build` dan uji cetak/unduh CSV interaktif di browser diserahkan ke orkestrator sesuai batasan task.



## Laporan T15 (pelaksana)
- **Yang dibuat:**
  - **Domain Service, Controller, & Rute (`app/Services/`, `app/Http/Controllers/`, `routes/web.php`):**
    - `app/Services/InvoiceService.php` — menyusun data `invoiceData(Service $service)` (setara `getInvoiceData`: kop usaha `config/business.php`, tiket + pelanggan + perangkat, diagnosis kronologis, biaya jasa `SERVICE APPROVED` lengkap qty/harga/subtotal, kebutuhan komponen `COMPONENT APPROVED` **tanpa kunci harga** `unit_price`/`subtotal` dan tidak masuk total, riwayat pembayaran kronologis dengan penerima `ActorLabel::name` serta `REFUND` bertanda negatif `signed_amount`, dan `FinancialSummary`) serta `receiptData(Service $service)` (termasuk `dpTotal` khusus `PaymentType::DP`, URL tracking publik bertoken, dan `QrCodeSvg::render($trackingUrl, 180)`).
    - `app/Http/Controllers/ServiceDocumentController.php` — controller tipis untuk `receipt` dan `invoice` dengan `Gate::authorize('view', $service)` serta flag `$autoPrint = $request->boolean('autoprint')`.
    - `routes/web.php` — menambahkan `GET /services/{service}/receipt` (`services.receipt`) dan `GET /services/{service}/invoice` (`services.invoice`) di grup `auth` + `valid.session` + `office`.
    - `app/Http/Controllers/ServiceController.php` — menambahkan flash `intake_receipt_url` pada redirect sukses `store()` (tetap mempertahankan flash `status`).
  - **Layout, Tampilan Cetak A5 Portrait, Tombol, & CSS (`resources/views/`, `resources/css/app.css`):**
    - `resources/views/layouts/print.blade.php` — diperluas dengan section opsional `page_size` (default `A4 portrait`), `page_margin` (default `12mm`), `body_class`, dan `sheet_class` (default `report-print-sheet`) sehingga T14 tidak berubah dan dokumen T15 memakai `@page { size: A5 portrait; margin: 8mm; }`.
    - `resources/views/services/print/_brand-header.blade.php`, `receipt.blade.php`, `invoice.blade.php` — toolbar layar (`Kembali` + `Cetak`), pemicu `window.print()` otomatis hanya saat `?autoprint=1`, kop usaha + logo `public/images/brand-mark.svg` + watermark samar:
      - **Tanda Terima Barang Servis:** kode tiket, tanggal masuk, status, pelanggan, perangkat (+serial, kelengkapan, estimasi selesai, jenis layanan), `Keluhan & Kondisi Awal`, 4 butir `Ketentuan Servis` sesuai teks asli (termasuk nominal DP), tanda tangan pelanggan & petugas penerima, QR SVG tracking (`QrCodeSvg`) + URL tracking.
      - **Ringkasan Pembayaran Servis:** identitas pelanggan/perangkat/status, tabel `Rincian Jasa Disetujui`, seksi **`Biaya Terpisah di Kasir`** (daftar komponen disetujui tanpa harga + kalimat kasir menangani di luar E-Service dan tidak termasuk Total Jasa), tabel `Riwayat Transaksi` (refund tampil negatif `-Rp ...` + penerima `ActorLabel`), ringkasan `Total Jasa`/`Terbayar`/`Sisa Tagihan`, stempel `LUNAS` saat lunas, dan tanda tangan `Admin Service` & `Pelanggan`.
    - `resources/views/services/show.blade.php` & `resources/views/services/partials/_payment-panel.blade.php` — menambahkan tombol **Tanda Terima** (`secondary-button icon-button`, ikon `Printer`, tab baru) di hero untuk peran kantor, tautan **"Cetak tanda terima"** pada banner flash sukses pasca-intake, serta tombol **Cetak Ringkasan** (`primary-button icon-button`, ikon `Printer`, tab baru) di panel Pembayaran untuk seluruh peran kantor (termasuk saat tiket `DIAMBIL` maupun admin read-only).
    - `resources/css/app.css` — append-only `/* === T15 tambahan === */` (+133 baris, 0 hapus, tanpa warna hex baru) untuk tampilan pratinjau & cetak A5 portrait responsif dan override aturan legacy A5 landscape saat `body.print-a5-portrait`.
  - **Test:**
    - `tests/Unit/InvoiceServiceTest.php` (4 test — pemisahan jasa vs komponen APPROVED tanpa kunci harga, kesesuaian total dengan `FinancialSummary`, refund mengurangi terbayar + `ActorLabel`, tiket tanpa item/pembayaran, serta `dpTotal`/URL tracking/QR SVG pada `receiptData`).
    - `tests/Feature/ServicePrintDocumentTest.php` (4 test — gerbang akses tamu/Teknisi/Admin pemilik/Admin lain/Kepala Toko + 404, konten lengkap halaman `receipt` + `size: A5 portrait` + SVG QR + perilaku `?autoprint=1`, konten halaman `invoice` + `Biaya Terpisah di Kasir` tanpa harga komponen + refund + stempel `LUNAS`, serta visibilitas tombol hero/panel khusus kantor dan tautan flash `"Cetak tanda terima"` setelah intake).
    - `tests/Feature/PaymentTest.php` — memperbarui 2 asersi pra-T15 (`assertDontSee('Cetak Ringkasan')` → `assertSee('Cetak Ringkasan')`) seiring hadirnya tombol cetak di panel Pembayaran.
- **Verifikasi:**
  - `php artisan test` → **LULUS** (260 tests, 260 passed, 3153 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan route:list --path=services` → rute `services.receipt` dan `services.invoice` terdaftar benar.
  - `git diff --stat resources/css/app.css` → **LULUS** (+133 insertions, 0 deletions, append-only).
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/services/print resources/views/layouts/print.blade.php` → **0 temuan**.
- **Catatan / hal yang perlu dicermati reviewer:**
  - Pada aplikasi asli (`_ref/frontend/src/lib/printDocument.ts`), nota dicetak `A5 landscape`, sedangkan spesifikasi T15 (`docs/tasks/T15-nota-cetak.md`) menetapkan **A5 portrait** (`@page { size: A5 portrait; margin: … }`); implementasi mengikuti brief T15 dengan override CSS khusus `body.print-a5-portrait` agar tidak mengubah layout cetak A4 portrait T14.
  - `npm run build` dan uji visual/cetak browser diserahkan ke orkestrator sesuai batasan task.


## Laporan T16 (pelaksana)
- **Yang dibuat:**
  - **Skema, Enum, Model, & Konfigurasi:**
    - `database/migrations/2026_01_01_000014_create_wa_settings_table.php` (singleton `id=1` dengan `CHECK (id = 1)`, default `auto_send=false`, `test_mode=true`, `test_number`/`linked_phone` nullable, `updated_by` FK `SET NULL`, `updated_at`) dan `database/migrations/2026_01_01_000015_create_wa_outbox_table.php` (seluruh kolom & indeks `idx_wa_outbox_status`, `idx_wa_outbox_service`, `dedupe_key` unik, `CHECK` enum `event_type` & `status`).
    - `app/Enums/WaEventType.php` (`INTAKE|READY_FOR_PICKUP|PICKUP|TEST|CONTACT` + label identik asli), `app/Enums/WaOutboxStatus.php` (`PENDING|SENDING|SENT|FAILED`), `app/Models/WaSetting.php`, `app/Models/WaOutboxMessage.php`, serta relasi `Service::waOutboxMessages()`.
    - `config/whatsapp.php` (`enabled` dari `WHATSAPP_ENABLED` default `false`, `sidecar_url` default `http://127.0.0.1:3399`, `sidecar_token`, `timeout_seconds`, dan fallback profil opsional `hours`/`maps_url`/`warranty`) + penambahan kunci kosong di `.env.example` (tanpa menyentuh `.env`).
    - `app/Support/QrCodeSvg.php` — diperluas ke QR versi 11–14 ECC Level M (hingga 362 byte) + parameter opsional `$ariaLabel` agar mampu merender string QR Baileys (>213 byte) secara mandiri tanpa paket eksternal.
  - **Domain Services, Pemicu Transaksi, Artisan & Jadwal:**
    - `app/Services/WhatsApp/WaTemplates.php` — paritas teks `INTAKE`, `READY_FOR_PICKUP`, `PICKUP`, `TEST`, `CONTACT` sesuai `_ref/backend/src/modules/whatsapp/templates.ts`, `buildSnapshot`, serta `buildCustomerContactMessage` sesuai `buildCustomerWhatsappMessage` di `_ref/backend/src/server.ts`.
    - `app/Services/WhatsApp/WaOutbox.php` — `enqueueTicketMessage`, `enqueueManualTicketMessage`, `enqueueContactMessage` (dedupe SHA-1 teks), `enqueueTestMessage`, `nextPendingMessage`, `markSending`/`markSent`/`markFailed` (`MAX_ATTEMPTS=3`, backoff 60/300/900 detik), `retry`, `listRecent`, `listForService`, `counts`, `missingTicketEvents`.
    - `app/Services/WhatsApp/WaSidecarClient.php` — klien HTTP ke sidecar dengan header `X-Sidecar-Token`, timeout pendek, pesan galat ramah, dan 0 panggilan HTTP saat `WHATSAPP_ENABLED=false`.
    - `app/Services/WhatsApp/WaDispatcher.php` — mengambil 1 pesan `PENDING` jatuh tempo, merender template, mengalihkan ke `test_number` dengan prefiks `[UJI → ...]` pada mode uji, tidak memproses apa pun saat `WHATSAPP_ENABLED=false` atau pesan tiket saat `auto_send=false`.
    - Pemicu `DB::afterCommit` di `app/Services/ServiceIntakeService.php` (`INTAKE`) dan `app/Services/ProgressService.php` (`READY_FOR_PICKUP` & `PICKUP`), hanya bila `services.wa_notify` aktif.
    - `app/Console/Commands/WaDispatchCommand.php` (`php artisan wa:dispatch {--once} {--sleep=5} {--max=0}`) + jadwal `everyMinute()->withoutOverlapping()` di `routes/console.php`.
  - **Controller, FormRequest, Rute, UI, Alpine JS, & CSS:**
    - `app/Http/Requests/WhatsApp/{UpdateWaSettingsRequest,SendWaTestRequest,SendWaContactRequest,SendWaTicketEventRequest}.php`, `app/Http/Controllers/SettingsController.php`, `app/Http/Controllers/ServiceWhatsappController.php`, pembaruan `app/Http/Controllers/ServiceController.php`, dan rute baru di `routes/web.php` (`/settings` & `/settings/whatsapp/*` khusus `kepala`; `/services/{service}/whatsapp/{send,contact}` & `/whatsapp/outbox/{message}/retry` pada `office` + `ServicePolicy::operate`).
    - `resources/views/layouts/app.blade.php` — menambahkan tautan **Pengaturan** (`/settings`, ikon `Settings`) di dropdown **Manajemen** khusus Kepala Toko.
    - `resources/views/settings/index.blade.php` — halaman Pengaturan (status koneksi, QR SVG penautan + polling Alpine `waSettingsPanel`, tombol Hubungkan/Putuskan, panel panduan saat `WHATSAPP_ENABLED=false`, toggle Kirim otomatis & Mode uji + nomor uji dengan konfirmasi mode live `waDeliveryForm`, kirim pesan uji, tabel antrean terbaru + pratinjau pesan + Coba lagi).
    - `resources/views/services/show.blade.php`, `resources/views/services/partials/_whatsapp-panel.blade.php`, `resources/views/services/partials/_whatsapp-contact-modal.blade.php` — tombol hijau **WhatsApp** di hero menuju modal `Pesan Konfirmasi Pelanggan` (`waContactPanel` dengan teks bisa diedit, tautan `wa.me` dinamis selalu aktif, dan tombol **Kirim via E-Service** khusus saat aktif & terhubung) serta seksi collapsible **Pesan WhatsApp** (antrean tiket + kirim manual pesan terlewat + coba lagi).
    - `resources/js/app.js` (komponen `waSettingsPanel`, `waDeliveryForm`, `waContactPanel`) & `resources/css/app.css` (append-only `/* === T16 tambahan === */`, +61 baris, 0 hapus, tanpa warna hex baru di Blade).
  - **Sidecar Node (`sidecar/wa/` — ditulis berkasnya saja tanpa menjalankan npm/node):**
    - `sidecar/wa/package.json` (`"type": "module"`, dependensi `baileys@7.0.1`), `sidecar/wa/server.mjs` (`node:http` di `127.0.0.1:${PORT||3399}`, validasi timing-safe header `X-Sidecar-Token` → 401, endpoint `GET /status`, `POST /connect`, `POST /disconnect`, `POST /send`, sesi di `sidecar/wa/auth/`, reconnect backoff mengikuti `connection.ts`), dan `sidecar/wa/README.md`.
  - **Test:**
    - Baru: `tests/Unit/WhatsApp/WaTemplatesTest.php`, `tests/Unit/WhatsApp/WaOutboxAndDispatcherTest.php`, `tests/Feature/WhatsApp/WaLifecycleTriggerTest.php`, `tests/Feature/WhatsApp/WaSettingsAndServiceUiTest.php`.
    - Diperbarui sesuai perubahan T16: `tests/Feature/Database/SchemaMigrationTest.php` (memasukkan `wa_settings`/`wa_outbox`), `tests/Feature/RoleAccessTest.php` & `tests/Feature/UiShellTest.php` (tautan Pengaturan kini tampil untuk Kepala Toko), `tests/Unit/QrCodeSvgTest.php` (kapasitas maksimum baru 362 byte → uji 363 byte), dan `tests/Feature/ServiceDetailTest.php` (batas query konstan `16 → 18` untuk 2 query O(1) `wa_settings` & `wa_outbox` pada detail kantor, tetap tanpa N+1).
- **Verifikasi:**
  - `php artisan test` → **LULUS** (279 tests, 279 passed, 3310 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `php artisan route:list --path=settings` & `php artisan schedule:list` → seluruh rute dan jadwal `wa:dispatch --once` per menit terdaftar benar.
  - `git diff --stat resources/css/app.css` → **LULUS** (+61 insertions, 0 deletions, append-only).
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/settings resources/views/services/partials/_whatsapp-panel.blade.php resources/views/services/partials/_whatsapp-contact-modal.blade.php` → **0 temuan**.
- **Catatan / hal yang belum/perlu diverifikasi orkestrator:**
  - `npm install` dan pengujian runtime sidecar `sidecar/wa/server.mjs` (serta `npm run build` dan uji browser interaktif) diserahkan ke orkestrator sesuai batasan task (tidak menjalankan `npm`/`node`).
  - `enqueueTicketMessage` mengikuti perilaku `_ref/store.ts` (hanya mengantrekan otomatis saat `wa_notify=true` dan `wa_settings.auto_send=true`, sehingga saat `auto_send=false` pesan tahap tiket tampil sebagai "Tidak terkirim" di Detail Tiket dan dapat disusulkan manual via "Kirim sekarang"); saat `WHATSAPP_ENABLED=false`, seluruh pesan yang masuk antrean tetap tercatat tanpa pernah dikirim ke sidecar.


## Laporan T16b (pelaksana)
- **Yang dibuat:**
  - **Modul JS UI (`resources/js/ui/`):**
    - `spring.js` — simulasi pegas SwiftUI (`springTrack`), helper easing/tween/sampling, serta deteksi `prefers-reduced-motion`.
    - `morph.js` — FLIP `clip-path` + pegas lebar/tinggi terpisah (`morphPanel`), denyut jeli tombol jangkar (`anchorJelly`), ghost close untuk popover native (`playPopoverCloseGhost`), serta animasi gelembung modal (`setupBubbleSource`, `pickBubbleSource`, `bubbleOpen`, `bubbleClose`).
    - `anchor-bubble.js` — komponen Alpine `anchorBubble` (semua properti berprefiks `ab*` agar bebas bentrok scope): di layar lebar (`> 640px`) mengembang dari tombol hero memakai `morphPanel` dengan kepala pil identik tombol pembuka, menutup dengan efek terisap + `anchorJelly`, menghormati `dialog[open]`/`.custom-select-menu`/`.custom-date-popover` pada klik luar/Escape; di layar sempit (`<= 640px`) dan fallback tanpa JS tetap menjadi modal biasa dengan satu salinan DOM form/konten.
    - `custom-select.js` — komponen Alpine `customSelect` (prefiks `cs*`) membungkus `<select>` asli sebagai sumber nilai tunggal, sinkron dua arah (`change`/`input`, `MutationObserver` untuk `disabled`/`aria-invalid`/teks `<option>`, serta `x-effect` saat `x-model` dipakai), navigasi keyboard lengkap (`↑↓`, `Home`, `End`, `Enter`, `Spasi`, `Esc`, `Tab`, ketik-cari), portal ke `closest('dialog') || document.body`, dan animasi island/morph.
    - `date-picker.js` — komponen Alpine `customDatePicker` (prefiks `dp*`) dan `dateRangeFilter` membungkus `<input type="date">` asli (`YYYY-MM-DD`), kalender berbahasa Indonesia dengan **Senin sebagai awal minggu**, navigasi keyboard grid (`←→↑↓`, `Home`, `End`, `PageUp`, `PageDown`, `Esc`), tombol `Hari ini` & `Hapus`, animasi geser bulan + morph, serta preset periode (`Periode`, `Hari ini`, `Kemarin`, `7 hari terakhir`, `30 hari terakhir`, `Bulan ini`, `Pilih tanggal sendiri…`).
    - `page-slide.js` — dukungan `data-page-slide="push|pop"` untuk navigasi ke/dari Detail Tiket menggunakan Cross-Document View Transitions API (`pageswap`/`pagereveal` + `sessionStorage`) serta fallback halus WAAPI, menghormati `prefers-reduced-motion`.
    - `press-bounce.js` — efek tekan & pantul kenyal tombol lewat properti CSS `scale` (mouse, sentuh, dan keyboard), menghormati `prefers-reduced-motion` dan `[data-no-bounce]`.
    - `scrollbar.js` — autohide scrollbar (`data-scrolling`) dan pil overlay `.page-scroll-thumb` di layar sempit (`<= 900px`).
    - `resources/js/app.js` — mengimpor seluruh modul `ui/*`, memasang bubble open/close ke `modalLayer`, `confirmDialogLayer`, dan `photoLightbox`, memasang morph open/close ke `profileMenu`, meningkatkan `sidebarBubble` + menambahkan `mobileBottomNav` (luncuran & jeli lintas halaman via `sessionStorage`), menambahkan `filterableTable` (skeleton tabel saat filter memuat ulang), dan memakai `navigateWithPageSlide` di `clickableTable`.
  - **Komponen Blade & CSS:**
    - Baru: `resources/views/components/select.blade.php` (`<x-select>`), `resources/views/components/date-picker.blade.php` (`<x-date-picker>`), `resources/views/components/date-range-filter.blade.php` (`<x-date-range-filter>`), `resources/views/components/anchor-bubble.blade.php` (`<x-anchor-bubble>`).
    - Diperbarui: `resources/views/components/data-table.blade.php` (prop opt-in `:filter-skeleton="true"`), `resources/views/layouts/app.blade.php` (`sidebarBubble` & `mobileBottomNav`), `resources/views/dev/ui.blade.php` (pratinjau `<x-select>`, `<x-date-picker>`, `<x-date-range-filter>`).
    - `resources/css/app.css` — append-only blok `/* === T16b tambahan === */` (+86 baris, 0 hapus, tanpa warna hex baru): `@view-transition { navigation: auto; }`, penyembunyian visual `.custom-select-native`/`.custom-date-native` khusus saat `.is-enhanced`, `.anchor-bubble-host` & `.anchor-bubble-head.is-wa`, serta keselarasan tinggi filter laporan.
  - **Daftar halaman/partial yang `<select>` & `<input type="date">`-nya sudah diganti (100% — 0 elemen mentah tersisa di luar komponen):**
    1. `resources/views/services/index.blade.php` — filter periode (`<x-date-range-filter>`), status, teknisi, pembayaran (`<x-select>`), plus `:filter-skeleton="true"` & `data-page-slide="push"`.
    2. `resources/views/services/_intake-form.blade.php` (dipakai di `/services/new`, modal intake `/services`, dan modal intake `/dashboard`) — jenis perangkat, jenis servis, teknisi (termasuk mode Claim Garansi dinamis), serta estimasi selesai (`<x-date-picker>`).
    3. `resources/views/services/partials/_approval-modal.blade.php` — keputusan approval (`<x-select>`) + panel di-upgrade ke `<x-anchor-bubble tone="brand">`.
    4. `resources/views/services/partials/_whatsapp-contact-modal.blade.php` — panel di-upgrade ke `<x-anchor-bubble tone="wa">`.
    5. `resources/views/services/partials/_tracking-qr-modal.blade.php` — panel di-upgrade ke `<x-anchor-bubble tone="light">`.
    6. `resources/views/services/partials/_payment-modal.blade.php` — jenis pembayaran & metode pembayaran (`<x-select>`).
    7. `resources/views/services/partials/_component-wait-modal.blade.php` — satuan durasi menunggu (`<x-select>`).
    8. `resources/views/services/partials/_activity-modal.blade.php` — satuan durasi pengerjaan (`<x-select>`).
    9. `resources/views/services/partials/_sidebar.blade.php` — status manual admin & teknisi tujuan alih tiket (`<x-select>`).
    10. `resources/views/reports/index.blade.php` — filter periode (`<x-date-range-filter>`), status, teknisi (`<x-select>`), plus `:filter-skeleton="true"` & `data-page-slide="push"`.
    11. `resources/views/users/index.blade.php` — role & status aktif pengguna (`<x-select>`).
    12. `resources/views/devices/index.blade.php` — pilihan pelanggan perangkat (`<x-select>`) & `data-page-slide="push"`.
    13. `resources/views/settings/index.blade.php` — tidak memiliki `<select>`/`<input type="date">`; ditambahkan `data-page-slide="push"` pada tautan tiket.
    14. `resources/views/services/show.blade.php`, `resources/views/dashboard/{office,technician}.blade.php`, `resources/views/customers/index.blade.php` — `data-bubble-trigger` pada 3 tombol hero (WhatsApp, QR Tracking, Approval) serta `data-page-slide="push|pop"`.
  - **Tanpa perubahan** pada controller, service, model, migration, route, `.env`, maupun paket composer/npm.
  - **Test:** `tests/Unit/UiInteractiveComponentsTest.php` (5 unit test komponen Blade) dan `tests/Feature/UiPolishParityTest.php` (3 feature test: status 200 semua halaman utama per peran, verifikasi markup native + ARIA + hook interaktif, serta paritas POST intake, GET filter, POST alih tiket, dan POST pembayaran).
- **Verifikasi:**
  - `php artisan test` → **LULUS** (287 tests, 287 passed, 3437 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `git diff --stat resources/css/app.css` → **LULUS** (+86 insertions, 0 deletions, append-only).
  - `grep -rnE '<select|type="date"' resources/views` → hanya 2 temuan, tepat di `resources/views/components/select.blade.php` dan `resources/views/components/date-picker.blade.php`.
  - `grep -rnE '#[0-9a-fA-F]{3,8}' resources/views/components/{select,date-picker,date-range-filter,anchor-bubble}.blade.php` → **0 temuan**.
- **Catatan / hal yang belum/perlu diverifikasi orkestrator:**
  - `npm run build` dan verifikasi visual/interaksi browser sungguhan (animasi morph CustomSelect/DatePicker/AnchorBubble/profil, keyboard nav, slide View Transitions, mobile bottom-nav jelly, dan fallback tanpa JS) diserahkan ke orkestrator sesuai batasan task (tidak menjalankan `npm` / `php artisan serve`).

## Laporan T17 (pelaksana)
- **Yang dibuat:**
  - **Seeder Data Demo (`database/seeders/DemoSeeder.php`):**
    - Dipanggil manual lewat `php artisan db:seed --class=DemoSeeder` (`DatabaseSeeder` tetap hanya memanggil `UserSeeder`).
    - **Aditif & idempoten**: tidak menghapus data apa pun; mengecek keberadaan pelanggan demo bernomor `62811000%` (`Customer::where('normalized_phone', 'like', '62811000%')`) dan langsung keluar dengan pesan `Data demo sudah ada.` bila sudah ada.
    - **Guard production**: menolak berjalan di `APP_ENV=production` kecuali `SEED_DEMO=true` (`RuntimeException`).
    - **Memakai service domain penuh** (`ServiceIntakeService`, `TicketAssignmentService`, `DiagnosisService`, `EstimateService`, `ApprovalService::recordWithSource`, `PaymentService`, `ActivityService`, `ProgressService`, `ReviewService`) tanpa insert mentah, dengan pergeseran `Carbon::setTestNow()` untuk menyebar 30 tiket realistis (8 tiket bulan lalu + 22 tiket bulan ini, ±45 hari ke belakang) lalu mengembalikan jam di blok `finally`.
    - **Foto PNG GD**: menghasilkan gambar PNG (`FOTO DEMO` + kode tiket + label tahap) memakai ekstensi PHP GD, dibungkus sebagai `UploadedFile` dan disimpan lewat `PhotoStorage` untuk tahap intake, aktivitas pengerjaan/claim, dan serah terima.
    - **Komposisi 30 tiket (24 pelanggan palsu `08110000001`–`08110000024`):** mencakup seluruh 12 `ServiceStatus` (masing-masing ≥ 2 tiket), dibagi ke `kepala`, `admin1`, `admin2`, `teknisi1`, `teknisi2`; memuat komponen (harga `NULL`) & biaya jasa, 2 siklus revisi `APP-1` (`REVISION_REQUESTED`) → `APP-2` (`APPROVED`), persetujuan/penolakan pelanggan via `CUSTOMER_TRACKING`, seluruh jenis pembayaran (`DP`, `PAYMENT`, `FINAL_PAYMENT`, `REFUND`), pengalihan teknisi & alih ke `CLAIM_GARANSI`, serah terima berfoto, serta ulasan 1–5 bintang (dan 1 tiket `DIAMBIL` tanpa ulasan untuk uji kirim ulasan publik).
  - **Tes Seeder (`tests/Feature/DemoSeederTest.php`):**
    - 4 skenario uji pada DB test dengan `Storage::fake(PhotoStorage::DISK)`: verifikasi seluruh 12 status ≥ 1, pembagian peran, komponen tanpa harga & subtotal jasa, siklus revisi `APP-1`/`APP-2`, sumber `CUSTOMER_TRACKING`, 4 jenis pembayaran, rating 1–5 bintang, keberadaan file PNG di disk fake, sebaran bulan lalu & bulan ini, pemulihan `Carbon::setTestNow`, perilaku aditif & idempoten 2× run, serta guard `production` (tanpa dan dengan `SEED_DEMO=true`).
  - **Dokumentasi (`README.md`):**
    - Diganti total berbahasa Indonesia: deskripsi, fitur lengkap per peran (`KEPALA_TOKO`, `ADMIN_SERVICE`, `TEKNISI`, tracking publik), tabel 10 tangkapan layar (`docs/screenshots/{login,dashboard-kepala,daftar-tiket,detail-tiket,approval,pembayaran,tracking-hp,laporan,nota,pengaturan-wa}.png`), teknologi, langkah instalasi lokal (XAMPP/MariaDB, `.env`, composer, npm/vite, migrasi + seed, `DemoSeeder`, `serve`, `schedule:work`), akun demo beserta peringatan lokal, panduan sidecar WhatsApp Baileys (`sidecar/wa`), struktur folder & arsitektur, pengujian, dan rujukan `docs/PLAN.md`, `docs/SPEC/`, `docs/DECISIONS.md`, `docs/STATUS.md`. Tanpa data rahasia.
  - **Perapian (`routes/web.php`, `resources/views/customers/index.blade.php`, `resources/views/devices/index.blade.php`, `tests/Feature/UiShellTest.php`):**
    - Menghapus rute `/dev/ui` beserta import yang tidak terpakai dari `routes/web.php`.
    - Memperbarui `tests/Feature/UiShellTest.php` agar menguji shell navigasi per peran langsung pada `/dashboard` dan memverifikasi `/dev/ui` mengembalikan 404.
    - Menghapus 2 komentar `TODO(T07)` di `resources/views/customers/index.blade.php` & `resources/views/devices/index.blade.php` serta mengganti `url('/services/' . $service->id)` menjadi `route('services.show', $service)`. Seluruh 15 komponen di `resources/views/components/` terverifikasi aktif dipakai.
- **Verifikasi:**
  - `php artisan test` → **LULUS** (291 tests, 291 passed, 3690 assertions).
  - `vendor/bin/pint --test` → **LULUS** (bersih).
  - `grep -rn 'TODO' app resources routes tests database` → **0 temuan**.
  - Seeder **tidak** dijalankan pada database utama (hanya pada DB test lewat PHPUnit).
- **Catatan / hal yang belum/perlu ditindaklanjuti orkestrator:**
  - Karena perintah `rm` dilarang pada aturan shell `AGENTS.md` dan tidak tersedia alat hapus berkas bawaan pada runtime ini, 4 berkas yatim/tidak terpakai berikut belum dihapus secara fisik dan siap dihapus orkestrator sebelum commit:
    1. `app/Http/Controllers/PlaceholderController.php`
    2. `resources/views/dev/ui.blade.php`
    3. `resources/views/placeholder.blade.php`
    4. `resources/views/welcome.blade.php`
  - Pengambilan tangkapan layar ke `docs/screenshots/*.png` dan pengujian `DemoSeeder` di DB lokal diserahkan ke orkestrator sesuai brief T17.
