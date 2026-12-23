# T16 — WhatsApp: antrean pesan (Laravel) + sidecar Baileys (Node)

## Tujuan
Fitur WhatsApp aplikasi asli dengan arsitektur **sidecar**: Laravel memegang data (pengaturan, antrean `wa_outbox`, template, kapan pesan dibuat), sidecar Node kecil di `sidecar/wa/` hanya memegang koneksi WhatsApp (Baileys) lewat HTTP lokal. **Default MATI** (`WHATSAPP_ENABLED=false`): pesan tetap tercatat di antrean, tidak pernah dikirim; tombol `wa.me` manual selalu tersedia.

## Baca dulu (hanya baca)
- `_ref/backend/src/modules/whatsapp/{store,templates,sender,connection,routes}.ts` (**utama**: skema `wa_settings`/`wa_outbox`, dedupe, MAX_ATTEMPTS=3 + backoff, mode uji, template INTAKE/READY_FOR_PICKUP/PICKUP/TEST/CONTACT, label event, perilaku koneksi + QR + `linked_phone`).
- `_ref/backend/src/db/database.ts` fungsi `ensureWhatsappTables`.
- `_ref/backend/src/server.ts`: `buildCustomerWhatsappMessage` + `GET /api/services/:id/contact-message` (±751–845, ±2123), titik `enqueueTicketMessage` di intake (±1430), ready-for-pickup (±2053), pickup (±2082), `buildWhatsappSnapshot`.
- `_ref/frontend/src/features/settings/{SettingsPage.tsx,whatsapp.ts}`, `components/{WhatsappAutoMessages,WhatsappContactSender}.tsx`, bubble WhatsApp di `ServiceDetailPage.tsx` (±1620–1650).
- Sudah ada: `ServiceIntakeService`, `ProgressService` (ready/pickup), `Phone::normalize`, `Format`, `config/business.php`, `services.wa_notify`, `QrCodeSvg`, middleware `kepala`/`office`.

## Kerjakan
### A. Laravel
1. **Migration** `wa_settings` (satu baris id=1: `auto_send` bool def false, `test_mode` bool def true, `test_number` nullable, `linked_phone` nullable, `updated_by`, `updated_at`) dan `wa_outbox` (kolom seperti asli: `service_id` nullable FK cascade, `event_type` INTAKE|READY_FOR_PICKUP|PICKUP|TEST|CONTACT, `dedupe_key` unik, `recipient_phone`, `recipient_name`, `payload_json`, `status` PENDING|SENDING|SENT|FAILED, `attempts`, `next_attempt_at`, `last_error`, `sent_to`, `rendered_text`, `wa_message_id`, `created_by`, `created_at`, `sent_at`; indeks seperti asli). Model + enum.
2. **`App\Services\WhatsApp\WaOutbox`** (enqueue ticket/manual/contact/test dengan dedupe persis asli, retry, markSending/Sent/Failed dengan backoff & MAX_ATTEMPTS=3, daftar & hitungan), **`WaTemplates`** (teks persis `templates.ts`, memakai profil usaha + tautan tracking), **`WaSidecarClient`** (HTTP ke `config('whatsapp.sidecar_url')` dengan header `X-Sidecar-Token`; timeout pendek; galat → pesan ramah), **`WaDispatcher`** (ambil 1 pesan PENDING yang jatuh tempo, render, mode uji → kirim ke `test_number`, tandai hasil; tidak melakukan apa pun bila `WHATSAPP_ENABLED=false` atau `auto_send=false` untuk pesan tiket).
3. **Pemicu** (di dalam transaksi yang sudah ada, setelah commit — `DB::afterCommit`): intake → `INTAKE`; ready-for-pickup → `READY_FOR_PICKUP`; pickup → `PICKUP` — hanya bila `services.wa_notify`.
4. **Artisan** `wa:dispatch {--once}` (loop ringan atau sekali jalan) + jadwal `everyMinute` di `routes/console.php`.
5. **Config** `config/whatsapp.php` (`enabled` dari `WHATSAPP_ENABLED`, `sidecar_url` def `http://127.0.0.1:3399`, `sidecar_token` dari `WHATSAPP_SIDECAR_TOKEN`). `.env.example` diberi kunci kosong (jangan sentuh `.env`).
6. **UI**
   - **Pengaturan** `/settings` (Kepala Toko; tautan "Pengaturan" di dropdown Manajemen kini DIBUAT): status koneksi (Terhubung/Menunggu scan/Terputus/Nonaktif), QR penautan (dari sidecar, dirender `QrCodeSvg`) + polling status, tombol Hubungkan/Putuskan, toggle Kirim otomatis & Mode uji + nomor uji, tombol Kirim pesan uji, tabel antrean terbaru (event, penerima, status, percobaan, galat, waktu) + Coba lagi. Bila `WHATSAPP_ENABLED=false`: panel menjelaskan cara mengaktifkan (tanpa galat).
   - **Detail tiket** (kantor): bagian collapsible **Pesan WhatsApp** (antrean tiket ini + kirim manual pesan yang terlewat bila boleh) dan tombol hijau **WhatsApp** di hero → panel "Pesan Konfirmasi Pelanggan" berisi teks `buildCustomerWhatsappMessage` (bisa diedit) + **Buka di WhatsApp** (`https://wa.me/<62…>?text=…`) dan **Kirim via E-Service** (enqueue CONTACT; hanya bila aktif & terhubung).
### B. Sidecar `sidecar/wa/` (Node ESM, **tulis berkas saja; orkestrator yang `npm install`**)
- `package.json` (`"type":"module"`, dependensi persis: `baileys@7.0.1`, `qrcode-terminal` tidak perlu), `server.mjs`: HTTP (modul `node:http`, tanpa Express) di `127.0.0.1:${PORT||3399}`, wajib header `X-Sidecar-Token` == env `SIDECAR_TOKEN` (tolak 401); endpoint `GET /status` → `{state:'disabled'|'connecting'|'qr'|'open'|'closed', qr?:string, linkedPhone?:string}`, `POST /connect`, `POST /disconnect` (logout + hapus sesi), `POST /send {to,text}` → `{messageId}` (to = digit 62…, `@s.whatsapp.net`). Sesi di `sidecar/wa/auth/` (gitignored). Tangani reconnect seperti `connection.ts`. `README.md` singkat cara menjalankan.

## Tes (Laravel; sidecar dipalsukan dengan `Http::fake`)
- Enqueue & dedupe (tiket sama + event sama → 1 baris), `wa_notify=false` → tidak enqueue, pemicu intake/ready/pickup, `afterCommit` (rollback → tidak ada baris).
- Dispatcher: nonaktif → tidak memanggil HTTP; aktif + auto_send → kirim, status SENT + `wa_message_id`; mode uji → ke nomor uji; galat → attempts naik, backoff, FAILED setelah 3; retry mengembalikan PENDING.
- Template: teks INTAKE/READY/PICKUP/TEST/CONTACT sama dengan `templates.ts` untuk data contoh (salin 1–2 contoh string dari asli ke tes).
- Akses: `/settings` hanya Kepala Toko; kirim kontak hanya kantor pemilik/Kepala; token sidecar dikirim di header.

## Batasan file
Boleh: `database/migrations/**`, `app/**`, `config/whatsapp.php`, `routes/web.php`, `routes/console.php`, `resources/views/**`, `resources/js/**`, **append-only** `resources/css/app.css`, `tests/**`, `.env.example`, `sidecar/wa/**` (tanpa `node_modules`/`auth`), `.gitignore` (hanya bila perlu). Jangan menyentuh `.env`, jangan npm/composer, jangan `php artisan serve`, jangan menjalankan node.

## Kriteria lulus
- [ ] `php artisan test` hijau, `vendor/bin/pint --test` bersih.
- [ ] Default mati tidak menimbulkan galat di halaman mana pun.
- [ ] Laporan T16 di `docs/STATUS.md` + `scripts/handoff.sh done T16 "…"`.
