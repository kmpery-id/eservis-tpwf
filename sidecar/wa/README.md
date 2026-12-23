# Sidecar WhatsApp (Baileys)

Layanan HTTP lokal ringan untuk menangani koneksi WhatsApp (Baileys `7.0.1`) secara terpisah dari Laravel. Laravel memegang seluruh data (`wa_settings`, `wa_outbox`, template, dan antrean), sedangkan sidecar ini hanya membuka koneksi WhatsApp dan mengirim pesan atas permintaan Laravel.

## Instalasi

```bash
cd sidecar/wa
npm install
```

## Menjalankan

Atur token bersama yang sama dengan `WHATSAPP_SIDECAR_TOKEN` di `.env` Laravel:

```bash
SIDECAR_TOKEN="ganti-dengan-token-acak-panjang" PORT=3399 npm start
```

Variabel lingkungan opsional:

- `PORT` (default `3399`) — selalu bind ke `127.0.0.1`.
- `SIDECAR_TOKEN` (wajib) — dicocokkan terhadap header `X-Sidecar-Token`; permintaan tanpa token cocok ditolak `401`.
- `WA_ENABLED` (default `true`) — isi `false` untuk mematikan koneksi di sisi sidecar.
- `WA_AUTH_DIR` (default `sidecar/wa/auth`) — direktori sesi login Baileys (sudah masuk `.gitignore`).

## Endpoint HTTP

Semua endpoint mewajibkan header `X-Sidecar-Token`:

- `GET /status` → `{ state: "disabled"|"connecting"|"qr"|"open"|"closed", qr?, linkedPhone?, connectedSince?, message? }`
- `POST /connect` → mulai penautan QR baru
- `POST /disconnect` → logout dan hapus folder sesi `auth/`
- `POST /send` dengan body `{ "to": "62812...", "text": "..." }` → `{ messageId }`

## Mengaktifkan di Laravel

1. Isi `.env` Laravel:
   ```env
   WHATSAPP_ENABLED=true
   WHATSAPP_SIDECAR_URL=http://127.0.0.1:3399
   WHATSAPP_SIDECAR_TOKEN=ganti-dengan-token-acak-panjang
   ```
2. Buka halaman `/settings` sebagai **Kepala Toko**, klik **Hubungkan**, lalu pindai QR.
3. Jalankan scheduler Laravel (`php artisan schedule:work`) atau worker `php artisan wa:dispatch`.
