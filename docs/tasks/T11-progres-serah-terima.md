# T11 — Aktivitas pengerjaan, progres teknisi, status manual Admin, siap diambil, serah terima

## Tujuan
Menutup alur servis: Teknisi mencatat **aktivitas pengerjaan (foto + durasi)**, memperbarui progres (**Menunggu Komponen**, **Lanjutkan Pengerjaan**, **Tandai Selesai**); Admin menandai **Siap Diambil**, **Serahkan Perangkat** (foto bukti + wajib lunas), dan memakai **Perbarui Status** manual terbatas; tiket **Claim Garansi** punya alur sendiri (aktivitas + Tandai Selesai/Dibatalkan oleh Admin). Aturan: `docs/SPEC/03-alur-servis.md` (tabel transisi + Claim Garansi + Foto), `docs/SPEC/01`, `docs/SPEC/04` (syarat lunas).

## Baca dulu (hanya baca)
- `_ref/backend/src/server.ts`: `POST /api/services/:id/activities` (±1916–1970), `statusUpdateSchema` + `POST /api/services/:id/status` (±1966–2052), `ready-for-pickup` (±2053), `pickup` (±2082), `formatDurationMinutes` (±391), `insertServiceActivity` (±361), `readPhotoForm`/`persistPhotoFiles` (±308–360), `setServiceStatus` (±535), `terminalServiceStatuses`.
- `_ref/frontend/src/features/services/ServiceDetailPage.tsx`: konstanta & state (±23 `durationUnitOptions`, ±159 `adminManualStatuses`, ±663 `technicianProgressStatuses`, ±846–1030 `updateStatus`/`updateProgress`/`markClaimDone`/`submitComponentWait`/`addActivity`/`markReadyForPickup`/pickup), kondisi (±1050–1090: `canAddWorkActivity`, `canMarkReady`, `canPickup`, `isClaimInProgress`, `pickupBlockedByPayment`, `noCharge`), UI: blok samping "Perbarui Status"/"Tindak Lanjut" + `side-actions` (±1213–1245), "Progress Pengerjaan" (±1346–1376), panel Aktivitas + tombol Tambah Aktivitas (±1418–1455), modal **Menunggu Komponen** (±1660–1693), modal **Aktivitas** (±1695–1730), modal **Serahkan Perangkat** (±1732–1778).
- Sudah ada: `ServiceStatusService`, `ServicePolicy`, `PhotoStorage`, `ServiceIntakeService` (pola foto + transaksi), `FinancialSummary`, panel Aktivitas (T07), blok Progress (T08), helper Alpine `nominal`, `x-modal`, `PhotoUploader` Alpine (dari form intake — **ekstrak jadi komponen/partial bersama** `x-photo-uploader`/`_photo-uploader` dan pakai ulang).

## Kerjakan
### A. Domain (semua di DALAM `DB::transaction` dengan `lockForUpdate` pada baris tiket; validasi status dibaca ulang setelah dikunci — pelajaran T09/T10; controller tipis + FormRequest; tulis berkas foto lewat `PhotoStorage` dengan pembersihan bila gagal)
1. **`ActivityService::add(Service, User, array $data, array $photos)`**
   - Tiket biasa: pelaku = Teknisi ditugaskan (`Service tidak ditemukan atau bukan tugas Anda.` bila bukan), status harus `PROSES` atau `MENUNGGU_SPAREPART` (`Aktivitas pengerjaan hanya dapat ditambahkan saat service sedang diproses.`). Tiket `CLAIM_GARANSI`: pelaku = peran kantor pemilik/Kepala Toko.
   - `note` ≥3 huruf; durasi: `duration_amount` integer 1–10000 + `duration_unit` ∈ MINUTE/HOUR/DAY → `duration_minutes` (×1/×60/×1440); **foto wajib ≥1, maks 5**, JPG/PNG/WebP ≤5 MB (pesan sama seperti intake).
   - Simpan aktivitas `WORK_PROGRESS` + foto; riwayat status **dengan status yang sama**: `Aktivitas pengerjaan: <catatan> · Durasi: <durasi>.` (tiket claim: `Aktivitas claim garansi: …`); `formatDurationMinutes` persis (`n hari` / `n jam` / `n jam m menit` / `n menit`); `services.updated_at` diperbarui.
2. **`ProgressService`**
   - `updateStatus(Service, User, array)` — persis aturan asli (pesan persis): 
     - Tiket claim: hanya peran kantor (`Tiket claim garansi dilanjutkan oleh Admin Service atau Kepala Toko.`), status tujuan hanya `SELESAI`/`DIBATALKAN` (`Tiket claim garansi hanya dapat ditandai selesai atau dibatalkan.`), `SELESAI` butuh ≥1 aktivitas WORK_PROGRESS (`Catat minimal satu aktivitas claim garansi (mis. dikirim/kembali dari service center) sebelum menandai selesai.`); catatan bawaan `Perangkat kembali dari service center; claim garansi selesai.` / `Tiket claim garansi dibatalkan.`
     - Tiket terminal: `Status tiket yang sudah selesai atau ditutup tidak dapat diubah.`
     - `MENUNGGU_SPAREPART`: hanya dari `PROSES` (`Status Menunggu Komponen hanya dapat dipilih saat service sedang diproses.`), durasi wajib (`Durasi menunggu komponen wajib diisi.`), catatan ≥3 huruf; simpan `duration_minutes` di riwayat.
     - Teknisi (ditugaskan): tujuan ∈ {PROSES, MENUNGGU_SPAREPART, SELESAI} (`Teknisi hanya boleh memperbarui progress pekerjaan.`, 403); tiket sudah `SELESAI` → `Tiket selesai tidak memiliki action teknis lanjutan.`; status asal harus PROSES/MENUNGGU_SPAREPART (`Progress hanya dapat diperbarui setelah pelanggan menyetujui pengerjaan.`); `SELESAI` butuh ≥1 aktivitas WORK_PROGRESS (`Tambahkan minimal satu Aktivitas Pengerjaan dengan foto sebelum menandai service selesai.`); `completed_at` diisi saat `SELESAI` (hanya sekali).
     - Peran kantor: `MENUNGGU_DIAMBIL` hanya dari `SELESAI` (`Service hanya bisa ditandai siap diambil setelah pekerjaan teknis selesai.`); `DIAMBIL` **tidak** lewat sini (`Gunakan action Serahkan Perangkat agar validasi pembayaran dan timestamp konsisten.`).
     - **Keputusan D-15 (celah aplikasi asli, wajib diterapkan):** endpoint status aslinya menerima status APA PUN dari peran kantor (hanya UI yang membatasi). Di sini server juga membatasi: peran kantor hanya boleh `DIBATALKAN`, `DITOLAK_PELANGGAN`, `MENUNGGU_DIAMBIL` (dari SELESAI), dan pada tiket claim `SELESAI`/`DIBATALKAN`; selain itu tolak dengan `Status tujuan tidak valid untuk perubahan manual.` Catatan bawaan `Status service diperbarui.`
   - `markReadyForPickup(Service, User)`: peran kantor pemilik/Kepala; status harus `SELESAI` (`Service hanya dapat ditandai siap diambil setelah status SELESAI.`) → `MENUNGGU_DIAMBIL`, riwayat `Perangkat siap diambil pelanggan.`
   - `pickup(Service, User, ?string $note, array $photos)`: peran kantor pemilik/Kepala; status harus `MENUNGGU_DIAMBIL` (`Perangkat hanya dapat diserahkan dari status MENUNGGU_DIAMBIL.`); bila biaya jasa > 0 dan status bayar ≠ LUNAS → `Perangkat belum dapat diserahkan karena pembayaran jasa belum lunas.` (hitung dari `FinancialSummary` **setelah** kunci); foto ≥1 (aturan foto sama); catatan bawaan `Foto bukti penyerahan perangkat kepada pelanggan.`; hasil `DIAMBIL`, `picked_up_at`, riwayat `Perangkat telah diserahkan kepada pelanggan.`, aktivitas `HANDOVER` + foto.
3. Semua perubahan status lewat `ServiceStatusService`.

### B. Rute (`auth` + `EnsureValidSession`)
`POST /services/{service}/activities` (multipart), `POST /services/{service}/status`, `POST /services/{service}/ready-for-pickup`, `POST /services/{service}/pickup` (multipart). Otorisasi sesuai domain di atas (Teknisi ditugaskan untuk aktivitas/progres; peran kantor untuk sisanya).

### C. Tampilan (meniru TSX + kelas asli)
- **Teknisi ditugaskan** (blok "Progress Pengerjaan", menggantikan placeholder T08): tombol sesuai `technicianProgressStatuses` — dari PROSES: **Menunggu Komponen** (modal: durasi `jumlah` + satuan Menit/Jam/Hari, catatan wajib ≥3) dan **Tandai Selesai** (nonaktif + hint `Tambahkan minimal satu aktivitas dengan foto sebelum menandai selesai.` bila belum ada aktivitas); dari MENUNGGU_SPAREPART: **Lanjutkan Pengerjaan**; input "Catatan progress optional". Tombol **Tambah Aktivitas** di panel Aktivitas (modal: catatan, durasi, uploader foto ≥1) bila `canAddWorkActivity`.
- **Peran kantor** (blok samping): form **Perbarui Status** (select "Action administratif" + `DIBATALKAN`/`DITOLAK_PELANGGAN` — pada claim hanya `DIBATALKAN`; catatan; tombol `danger-button` aktif bila status dipilih; dialog konfirmasi), **side-actions**: **Menunggu Komponen** (bila PROSES, peran kantor juga boleh sesuai TSX), **Tandai Siap Diambil**, **Serahkan Perangkat** (modal: foto ≥1 + catatan opsional; nonaktif + hint `Sisa tagihan <Rp>. Lunasi dulu sebelum menyerahkan perangkat.` bila belum lunas; `Tanpa biaya, perangkat dapat langsung diserahkan.` bila nol), **Tindak Lanjut** sebagai judul blok pada tiket terminal; untuk claim: **Tambah Aktivitas Claim** dan **Tandai Selesai (kembali dari service center)**.
- Semua modal memakai `x-modal`; form harus berfungsi tanpa JS (modal via `?modal=…`; durasi/foto tetap form biasa); pratinjau foto & timeline otomatis memuat aktivitas baru.
- **Ekstrak uploader foto** dari `_intake-form` menjadi komponen bersama tanpa mengubah perilaku intake (tes intake harus tetap hijau).

## Tes (wajib lengkap)
- `ActivityService`: semua pesan & aturan (status salah, bukan teknisi ditugaskan, foto 0/6/mime/ukuran, durasi di luar 1–10000/unit tak valid, catatan <3, format durasi 4 bentuk, riwayat status sama, claim oleh Admin pemilik/Kepala, Admin lain ditolak); berkas dibersihkan bila gagal.
- `ProgressService`: setiap cabang di atas (termasuk claim, terminal, Teknisi vs kantor, `MENUNGGU_SPAREPART` dari status lain, tanpa aktivitas tak boleh SELESAI, `completed_at` sekali, **D-15**: status liar `MASUK`/`PROSES`/`DIAMBIL` oleh kantor ditolak).
- Siap Diambil & Serah Terima: status benar; **belum lunas ditolak**, nol biaya boleh, lunas boleh; foto wajib; `picked_up_at` + aktivitas HANDOVER; setelah `DIAMBIL` tidak bisa bayar/ubah; Admin lain/Teknisi ditolak; ulangi serah terima → ditolak (status berubah, baca ulang dalam kunci — gunakan instance basi).
- Tampilan: tombol/hint tepat per peran dan status (matriks), form tanpa JS bekerja, uploader bersama.

## Batasan file
Boleh: `routes/web.php`, `app/Http/Controllers/**`, `app/Http/Requests/**`, `app/Policies/**`, `app/Services/**`, `app/Models/**`, `app/Support/**`, `resources/views/services/**`, `resources/views/components/**`, `resources/js/**`, **append-only** `resources/css/app.css`, `tests/**`. Selain itu → QUESTIONS.md. Jangan menyentuh `.env`, jangan `php artisan serve`.

## Kriteria lulus
- [ ] `php artisan test` hijau, `vendor/bin/pint --test` bersih.
- [ ] Setiap pesan galat di atas ada di kode dan di tes; validasi status/lunas dibaca di dalam transaksi terkunci.
- [ ] Laporan T11 di `docs/STATUS.md` + `scripts/handoff.sh done T11 "…"`.
