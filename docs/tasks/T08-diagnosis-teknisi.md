# T08 — Pemeriksaan & Diagnosis oleh Teknisi

## Tujuan
Teknisi yang ditugaskan dapat **Mulai Pemeriksaan**, menulis **diagnosis** (draft → ubah → ajukan ke Admin). Ditampilkan di detail tiket (sisi Teknisi). Aturan: `docs/SPEC/03-alur-servis.md` (tabel transisi: Mulai periksa, Tambah/Ubah/Ajukan diagnosis), `docs/SPEC/01` (Teknisi hanya memutasi tiket miliknya; selain itu 404 `Service tidak ditemukan atau bukan tugas Anda.`).

## Baca dulu (hanya baca)
- `_ref/backend/src/server.ts`: `ensureTechnicianAssigned` (±607), `start-check` (±1531), `POST /diagnoses` (±1550), `PUT /api/diagnoses/:id` (±1574), `submit` (±1598), `getDiagnoses/getDiagnosis` (±234, ±567), `diagnosisSchema`.
- `_ref/frontend/src/features/services/ServiceDetailPage.tsx`: state & handler diagnosis (±476, ±700–740), variabel kondisi (`isAssignedTechnician`, `canTechnicianAddDiagnosis`, `isDoneForTechnician`, `latestDiagnosis` ±1050–1075), blok samping "Progress Pengerjaan" (±1346–1375) dan panel "Diagnosis" (`CollapsibleSection`, ±1378–1417), komponen `CollapsibleSection` (±258).
- Sudah ada: `ServiceStatusService` (satu pintu transisi + riwayat), `ServicePolicy`, `TicketAssignmentService`, view `services/show` + partial, model `Diagnosis` + enum `DiagnosisSubmission`, `x-status-badge`, `x-data-table`.

## Kerjakan
1. **Rute** (grup `auth` + `EnsureValidSession`): `POST /services/{service}/start-check`, `POST /services/{service}/diagnoses`, `PUT /diagnoses/{diagnosis}`, `POST /diagnoses/{diagnosis}/submit`.
2. **Kelas domain** `App\Services\DiagnosisService` (controller tipis + FormRequest `DiagnosisRequest`: `diagnosis` wajib ≥3 huruf, `damage_found`/`recommended_action`/`technician_note` opsional). Semua perubahan status lewat `ServiceStatusService`; semua dalam transaksi. Aturan persis asli, pesan persis:
   - **Mulai periksa**: pelaku = teknisi yang ditugaskan; status harus `MASUK` (`Pemeriksaan hanya dapat dimulai dari status MASUK.`) → `DICEK`, riwayat `Teknisi mulai pemeriksaan.`
   - **Tambah diagnosis**: teknisi ditugaskan; tiket tidak terminal (`Tiket sudah tidak dapat ditambahkan diagnosis baru.`); simpan `DRAFT`; bila status `MASUK` → otomatis `DICEK` dengan riwayat `Teknisi menambahkan diagnosis dan mulai pemeriksaan.`
   - **Ubah**: teknisi ditugaskan **dan** pemilik diagnosis (`Diagnosis bukan milik teknisi ini.`); hanya `DRAFT` (`Diagnosis yang sudah diajukan tidak dapat diedit langsung.`); tiket tidak terminal (`Tiket selesai tidak dapat mengubah diagnosis.`).
   - **Ajukan**: pemilik; hanya `DRAFT` (`Hanya diagnosis DRAFT yang dapat diajukan.`) → `SUBMITTED` + `submitted_at`; tiket → `MENUNGGU_REVIEW_ADMIN`, riwayat `Diagnosis dikirim ke Admin Service.`
   - Peran selain Teknisi ditugaskan → 404/403 sesuai `ensureTechnicianAssigned` (`Service tidak ditemukan atau bukan tugas Anda.`); Admin tidak boleh membuat diagnosis.
3. **Tampilan** (hanya untuk peran **Teknisi**, meniru TSX, kelas `side-block`, `form-grid compact-form`, `section-title`, `search-inline`, dst.):
   - Blok samping **Progress Pengerjaan**: Status Pengerjaan, Status Diagnosis (`Belum ada diagnosis` bila kosong), hint `Mode lihat saja. Aksi hanya tersedia untuk teknisi yang ditugaskan.` bila bukan penugasan; tombol **Mulai Pemeriksaan** (`primary-button full-button`) bila ditugaskan & status `MASUK`. Tombol progres lanjutan (Lanjutkan Pengerjaan/Menunggu Komponen/Tandai Selesai) **jangan** dibuat (T11).
   - Panel **Diagnosis** (collapsible, buka default, meta `n data`): judul + teks bantuan asli; tombol **Tambah Diagnosis** / **Diagnosis Tambahan** (bila sudah ada yang `REVIEWED`) hanya bila boleh; form (Hasil diagnosis, Kerusakan ditemukan, Rekomendasi tindakan, Catatan teknisi; **Simpan Diagnosis** / **Update Draft Diagnosis** + Batal); tabel `Diagnosis | Rekomendasi | Status | Aksi` dengan tombol **Edit** dan **Ajukan** (lihat teks tombol persis di TSX baris ±1410–1416) hanya untuk draft milik sendiri pada tiket belum selesai.
   - Komponen Blade baru `x-collapsible-section` bila belum ada. Form berfungsi tanpa JS (edit lewat `?edit_diagnosis={id}`); JS hanya peningkatan.
4. Riwayat status & Timeline detail otomatis menampilkan perubahan baru (sudah dibaca dari `service_status_history`).

## Tes
- Unit/Feature `DiagnosisService`: semua cabang di atas dengan pesan persis (mulai periksa dari status selain MASUK; tambah saat terminal; ubah milik teknisi lain; ubah setelah SUBMITTED; ajukan non-DRAFT; ajukan memindahkan tiket ke `MENUNGGU_REVIEW_ADMIN`; tambah dari `MASUK` otomatis `DICEK` + riwayat; diagnosis kedua setelah review diperbolehkan).
- Otorisasi: teknisi lain (bukan ditugaskan) → ditolak, Admin/Kepala → ditolak, tamu → login; teknisi ditugaskan lolos.
- Tampilan: Teknisi ditugaskan melihat tombol/form yang benar per status; teknisi lain melihat hint "Mode lihat saja"; Admin **tidak** melihat panel Diagnosis/Progress; `?edit_diagnosis=` mengisi form; tombol Edit/Ajukan hanya pada DRAFT milik sendiri; validasi `diagnosis` kosong/<3.
- Riwayat status berisi kalimat yang benar untuk tiap aksi.

## Batasan file
Boleh: `routes/web.php`, `app/Http/Controllers/**`, `app/Http/Requests/**`, `app/Policies/**`, `app/Services/**`, `app/Models/{Service,Diagnosis}.php`, `resources/views/services/**`, `resources/views/components/**`, `resources/js/**`, **append-only** `resources/css/app.css`, `tests/**`. Selain itu → QUESTIONS.md. Jangan menyentuh `.env`, jangan `php artisan serve`.

## Kriteria lulus
- [ ] `php artisan test` hijau, `vendor/bin/pint --test` bersih.
- [ ] Semua transisi status lewat `ServiceStatusService`; controller tipis.
- [ ] Laporan T08 di `docs/STATUS.md` + `scripts/handoff.sh done T08 "…"`.
