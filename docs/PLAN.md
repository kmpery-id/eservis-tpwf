# PLAN — eservis-tpwf

Clone E-Service (Laravel). **Fitur 1:1** dengan aplikasi asli, kecuali: tema **coral**, **tanpa** performa/target, **tanpa** PWA. Laporan **ada**.

## Peran
- **Claude (orkestrator):** menulis spek dan brief task, memberi task satu per satu, me-review diff + test, commit, menjaga STATUS.md.
- **Gemini (pelaksana, via Antigravity `agy -p`):** menulis kode sesuai satu brief; tidak memutuskan aturan bisnis.
- Alur satu task: brief → Gemini kerjakan di working tree → Claude baca diff, jalankan test → perbaiki lewat brief revisi (maks. 2 putaran) → commit → task berikut.

## Fase dan task
| # | Task | Isi | Bergantung |
|---|---|---|---|
| T00 | Fondasi | scaffold, repo, dokumen panduan | — |
| T01 | Migration + model | 14 tabel, enum, relasi, factory | T00, DB |
| T02 | Shell UI + tema coral | layout Blade, nav per peran, CSS dari asli (variabel coral), komponen dasar (tabel, modal, badge, pagination) | T01 |
| T03 | Auth + peran | login username, sesi tunggal, middleware peran, ganti password, seeder user palsu | T01, T02 |
| T04 | Manajemen User | CRUD (Kepala Toko), aturan minimal 1 Kepala Toko | T03 |
| T05 | Pelanggan + Perangkat | daftar/cari/tambah/ubah/detail, normalisasi telepon | T03 |
| T06 | Intake servis | form + foto kondisi awal, kode tiket, DP, token publik | T05 |
| T07 | Daftar + detail tiket | filter, paginasi, kepemilikan tiket, assign/alih teknisi, Claim Garansi (alih) | T06 |
| T08 | Diagnosis | mulai periksa, diagnosis draft→ajukan | T07 |
| T09 | Item + estimasi + approval admin | komponen (needs-only), biaya jasa, review, approval append-only | T08 |
| T10 | Pembayaran + FinancialSummary | kunci biaya, refund, status bayar | T09 |
| T11 | Progres + serah terima | aktivitas+foto, status teknisi, siap diambil, pickup | T10 |
| T12 | Tracking publik + review | halaman publik, keputusan pelanggan, ulasan, foto token | T11 |
| T13 | Dashboard | Admin/Kepala Toko dan Teknisi | T12 |
| T14 | Laporan | ringkasan + cetak (Kepala Toko) | T13 |
| T15 | Nota/Invoice cetak | receipt + invoice | T10 |
| T16 | WhatsApp (sidecar Node) | wa_settings, wa_outbox, antrean+job, sidecar Baileys, pengaturan | T11 |
| T16b | Poles UI interaktif (paritas visual) | CustomSelect (dropdown morph/island), CustomDatePicker + DateRangeFilter, panel morph/anchor-bubble (profil, Approval, Tanda Terima, WhatsApp), jelly bottom-nav & sidebar bubble, page-slide, press-bounce, scrollbar autohide, skeleton — semuanya progresif (fallback `<select>`/`<input type=date>` tetap berfungsi tanpa JS), hormati `prefers-reduced-motion` | T15 |
| T17 | QA paritas + poles | uji alur end-to-end, README, screenshot, rapikan | semua |

Brief task ditulis **tepat sebelum** dikerjakan (agar belajar dari hasil task sebelumnya). Hanya T01 yang sudah ada.

## Definisi "paritas"
Alur, status, pesan galat, aturan peran/kepemilikan, dan perhitungan uang **identik** dengan asli. Tampilan mengikuti asli (struktur halaman, komponen, perilaku), dengan palet coral.

## Di luar scope
Performa dan target, PWA/service worker, multi-cabang, inventori/POS/payment gateway, halaman edit profil usaha.

## Risiko yang dijaga
- Aturan bisnis tersebar di satu berkas asli (`server.ts` 2874 baris) → SPEC adalah sumber kebenaran; bila ada celah, QUESTIONS.md.
- `ServiceDetailPage` asli 2042 baris → dipecah per task (T07–T12), bukan satu task besar.
- Repo publik → seeder palsu, `.env`/`_ref`/upload/sesi WA tidak pernah dilacak git.
- Kuota Antigravity bersama IDE → 1 task per panggilan, cek `agy usage` sebelum batch.
