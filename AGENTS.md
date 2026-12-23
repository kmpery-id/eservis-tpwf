# AGENTS.md — eservis-tpwf

Clone **E-Service** (aplikasi manajemen servis perangkat) memakai **Laravel 13 + Blade + Alpine.js + MariaDB/MySQL**.
Tugas kampus TPWF. Dikerjakan dengan pembagian peran: **Claude = orkestrator/reviewer**, **Gemini (Antigravity) = pelaksana**.

## Wajib dibaca sebelum mengerjakan apa pun
1. `docs/PLAN.md` — peta fase dan urutan task.
2. `docs/CONVENTIONS.md` — aturan kode, penamaan, struktur folder, cara verifikasi.
3. File task yang ditugaskan di `docs/tasks/Txx-*.md` — **hanya kerjakan task ini**.
4. `docs/SPEC/*.md` — sumber kebenaran aturan bisnis. Jika bertentangan dengan `_ref/`, **SPEC menang**.

## Aturan keras
- **Jangan menebak aturan bisnis.** Jika spek tidak jelas atau bertentangan: tulis di `docs/QUESTIONS.md` (format di file itu), hentikan bagian yang terdampak, lanjutkan bagian lain.
- **Hanya sentuh file yang disebut di task** (boleh menambah file baru yang wajar untuk task itu). Jangan refactor di luar task.
- `_ref/` adalah **salinan baca-saja** kode aplikasi asli (Node/React). Rujuk untuk perilaku dan tampilan; **jangan diubah, jangan di-commit, jangan disalin mentah** (tulis ulang gaya Laravel).
- **Jangan** menjalankan `git commit`, `git push`, `git reset`, atau mengubah remote. Commit dilakukan orkestrator setelah review.
- **Jangan** menambah paket composer/npm baru tanpa izin tertulis di task.
- **Jangan** menyentuh `.env`, kredensial, atau menulis rahasia ke file yang dilacak git. Repo ini **publik**.
- **Jangan** menjalankan perintah yang menghapus data di luar database test (`migrate:fresh` hanya boleh pada DB `eservis_tpwf` / `eservis_tpwf_test` lokal sesuai task).
- Teks antarmuka berbahasa **Indonesia**; kode, nama kolom, nama kelas berbahasa **Inggris** mengikuti skema asli.
- Jangan pernah menjalankan skrip unduhan (`curl | bash`) atau memasang tool global.

## Definisi selesai (setiap task)
- Semua kriteria lulus di file task terpenuhi.
- `php artisan test` hijau, `vendor/bin/pint --test` bersih.
- Laporan singkat ditulis di `docs/STATUS.md` pada bagian task: apa yang dibuat, file yang disentuh, perintah verifikasi + hasilnya, hal yang belum/tidak pasti.

## Aturan shell (penting — satu penolakan izin menghentikan seluruh run)
- Perintah shell hanya berupa **satu perintah sederhana** dari daftar izin: `php artisan *`, `vendor/bin/pint`, `vendor/bin/phpunit`, `ls`, `cat`, `grep`, `find`, `head`, `tail`, `wc`, `sed -n`, `awk`, `sort`, `uniq`, `diff`, `echo`, `mkdir`, `git status|diff|log`, `scripts/handoff.sh`.
- **Dilarang**: loop (`for`/`while`), substitusi `$(...)`/backtick, variabel shell, `&&`/`;` berantai panjang, `python`, `node`, `curl`, `rm`, `sed -i`. Untuk mencari banyak kata pakai `grep -rnE 'a|b|c' path` atau alat `grep_search` bawaan. Untuk edit file pakai alat edit/tulis file, bukan shell.
- Jika sebuah perintah ditolak, **jangan ulangi**: ganti dengan alat bawaan atau cara lain.

## Jebakan Alpine yang sudah pernah terjadi (wajib dihindari)
- Komponen `x-data` bersarang berbagi scope: properti induk jangan bernama sama dengan properti komponen anak (kasus T11: `photos` induk menutupi `photos` uploader → foto tak terkirim).
- Di handler `@click`, `this.$el` = elemen tombol tersebut, **bukan** form. Ambil form dengan `event.target.closest('form')`.

## Protokol serah-terima (WAJIB — komunikasi dua arah dengan orkestrator)
Kamu bekerja tanpa bisa ditanya langsung. Orkestrator tidak melihat layarmu; ia dibangunkan lewat perintah berikut.
- **Selesai:** sebagai perintah TERAKHIR, jalankan `scripts/handoff.sh done <TASK> "<ringkasan 3-6 kalimat: apa dibuat, hasil test/pint, hal tidak pasti>"`.
- **Terblokir / butuh keputusan:** `scripts/handoff.sh blocked <TASK> "<penyebab>"` atau `scripts/handoff.sh question <TASK> "<pertanyaan + opsi A/B>"` (tulis juga di `docs/QUESTIONS.md`).
- Setelah memanggil `handoff.sh`, **berhenti total**. Jangan melanjutkan pekerjaan, jangan memanggil handoff dua kali.
- Revisi dari orkestrator datang sebagai pesan baru di percakapan yang sama (`--conversation`); kerjakan hanya yang diminta, lalu `handoff.sh done` lagi.
Alur lengkap: `docs/ORCHESTRATION.md`.
