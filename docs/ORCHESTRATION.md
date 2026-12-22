# ORCHESTRATION — alur kerja Claude (orkestrator) ⇄ Gemini (pelaksana)

## Alur satu task
```
Claude: tulis brief (docs/tasks/Txx-*.md) ──► agy-dispatch Txx   (agy -p, di background, log stream-json)
Gemini: kerjakan ──► test+pint ──► docs/STATUS.md ──► scripts/handoff.sh done Txx "…"
                                                          │  (openclaw system event --mode now)
Claude dibangunkan ◄─────────────────────────────────────┘   (cadangan: proses agy berakhir = juga membangunkan)
Claude: REVIEW ─► lulus  ─► commit+push ─► tulis brief berikutnya ─► agy-dispatch (ulang)
              └► gagal  ─► brief revisi ─► agy-dispatch Txx rN --resume (maks. 2 putaran)
```
Duplikat bangun (handoff + proses berakhir) = abaikan yang kedua bila task sudah ditangani.

## Review oleh Claude (wajib, tidak percaya laporan begitu saja)
1. Baca catatan handoff + hasil akhir di log (`/tmp/openclaw_eservis_agy/<label>.jsonl`).
2. Jalankan ulang sendiri: `php artisan migrate:fresh` (bila relevan), `php artisan test`, `vendor/bin/pint --test`, `npm run build` (UI).
3. Audit jejak Gemini dari stream-json: perintah yang dijalankan, file yang disentuh (tidak ada `.env`, git commit/push, composer/npm, file di luar project).
4. UI: `web-check "$(pwd)" --start --account kepala|admin1|teknisi1` (terautentikasi, DB test terpisah) + uji alur di browser sungguhan (Playwright, Chrome) + screenshot; bandingkan dengan aplikasi asli bila perlu. Jangan jalankan bersamaan dengan `php artisan test` (sama-sama memakai DB `_test`).
5. Cocokkan dengan SPEC + kriteria lulus di brief. Scan rahasia di staged diff sebelum commit.
6. Commit `feat(Txx): …`, push, perbarui `docs/STATUS.md` dan memori.

## Kapan Claude BERHENTI dan bertanya ke user (tidak lanjut otomatis)
- Kuota Antigravity: sisa 5-jam < 15% atau mingguan < 10% (`agy usage`).
- Dua putaran revisi tetap gagal pada task yang sama.
- Gemini `blocked`/`question` yang tidak bisa dijawab dari SPEC (aturan bisnis ambigu, keputusan produk).
- Audit menemukan pelanggaran aturan (menyentuh `.env`, commit/push, paket baru, file di luar project, penolakan izin berulang).
- Setelah task UI besar (T02, T07, T12, T14): minta persetujuan visual user sebelum lanjut.
- Perubahan yang menyentuh data nyata, deploy, atau di luar repo ini.

## Perintah
- Kirim task: `agy-dispatch <label> <file-prompt> [--resume auto]` (membuat log `<label>.jsonl`, menyisipkan protokol handoff otomatis).
- Tonton: `viewer` (menunggu run baru) / `viewer --last`.
- Kuota: `~/.gemini/bin/agy usage`.
