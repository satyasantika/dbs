# Pemeriksaan Similaritas dan Publikasi Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Mahasiswa mengajukan bahan similaritas dan publikasi di DBS, anggota DBS memeriksanya di satu halaman per mahasiswa, ketua DBS menugaskan, memantau, dan menerbitkan surat HTML publik, dan hasil dibagikan lewat WhatsApp.

**Architecture:** Tabel baru `thesis_checks` (satu per mahasiswa per jenis), `thesis_check_rounds` (ajuan ke-n), `thesis_check_events` (riwayat), `clearance_letters` (surat bernomor) dan `thesis_letter_counters` (penomoran). Logika ada di layanan `App\Services\Thesis\*` yang dites tanpa UI dan memakai `DriveUploader` yang sudah ada. UI: halaman "Tagihan" di panel mahasiswa, panel baru `pemeriksaan` (anggota dan ketua), dan dua rute publik `/surat/{token}` dan `/revisi/{token}`.

**Tech Stack:** Laravel, Filament 3, Livewire, PHPUnit (SQLite/`RefreshDatabase`), Spatie Permission, Google Drive service account (di-fake di tes dengan `Tests\Support\FakeDriveUploader`).

**Spec:** `docs/superpowers/specs/2026-12-19-pemeriksaan-similaritas-publikasi-design.md`

## Global Constraints

- Tes dijalankan di Docker: `docker exec dbs-php php artisan test --filter=<Nama>`; suite penuh: `docker exec dbs-php php -d memory_limit=-1 vendor/bin/phpunit`. Jangan jalankan pint pada seluruh direktori, hanya pada berkas baru.
- Teks antarmuka berbahasa Indonesia. Zona waktu Asia/Jakarta untuk tanggal dan tahun nomor surat.
- Role dan izin dipasang oleh migrasi idempoten (`firstOrCreate`/`givePermissionTo`), tanpa melucuti izin yang sudah ada; `PermissionSeeder` tidak boleh dijalankan ulang di produksi.
- Role `dbs` tidak diubah dan tidak mendapat izin pemeriksaan. `ketua dbs` dan `anggota dbs` tidak mendapat izin penjadwalan.
- Ambang similaritas: Bab 1 35, Bab 2 45, Bab 3 35, Bab 4 35, Bab 5 30 (persen, "lolos" bila nilai ≤ ambang), di `config/thesis_checks.php`.
- Batas tagihan: angkatan ≥ 2020 (konfigurasi) dan ada `ExamRegistration` Seminar Hasil (`exam_types.code = 'semhas'`, id 2) dengan `exam_date` < hari ini (Asia/Jakarta). Tidak memakai `pass_exam`. Tidak ada pembukaan manual.
- Folder Drive: `[YYYY-MM bulan ajuan pertama, NPM, 'similaritas-<n>' | 'publikasi-<n>']`; similaritas: bahan di `.../bahan`, hasil di `.../hasil-turnitin/bab-<k>`. Bulan disimpan sekali di `thesis_checks.base_path`.
- Berkas: Bab I–V `.doc`/`.docx`, selainnya PDF; ukuran maksimum dari konfigurasi.
- Hasil Turnitin diunggah petugas lewat DBS (satu PDF per bab); tidak ada akses Drive per orang, tidak ada pemeriksaan isi folder lewat Drive API.
- Pemberitahuan ke mahasiswa hanya WhatsApp sekali klik (pola `ExamRegistrationWhatsappLinks`); yang tercatat adalah penekanan tombol.
- Nomor surat: `NNNN/<kode>/<tahun>`, kode `Sim.Index/DBS/P.Mat/FKIP/UN.58` atau `Pub/DBS/P.Mat/FKIP/UN.58`, urut per jenis per tahun, tidak boleh ganda.
- Penanda tangan: nama pemegang tunggal role `ketua dbs` dan tulisan "Ketua DBS", tanpa NIP/gambar; penerbitan ditolak bila pemegang role bukan tepat satu orang.
- Tautan publik tanpa login, token acak (≥ 40 karakter), `noindex`, tidak memuat NIM lengkap pada halaman revisi.
- Keputusan pembangun: kolom `folder_ids` pada spec tidak dibuat; `DriveUploader` membuat folder lewat nama jalur sehingga ID folder tidak perlu disimpan.
- Setiap commit diakhiri baris `Co-Authored-By: Claude Sonnet 5.5 <noreply@anthropic.com>`.

## Review Focus

1. Unggah gagal di tengah (Drive menolak berkas ke-3): tidak ada ronde, status, atau berkas tersimpan setengah jalan; pesan menyebut berkas yang gagal. Tes di Task 6.
2. Dua penerbitan surat bersamaan atau diulang untuk ronde yang sama: nomor tidak ganda dan tidak melompat; surat lama dicabut, bukan dihapus. Tes di Task 13.
3. Anggota membuka tugas orang lain lewat URL langsung, atau memanggil aksi pada tugas yang bukan miliknya: 403/ditolak. Tes di Task 10.
4. Tautan publik: token salah → 404, surat dicabut → "tidak berlaku", halaman membawa `noindex`. Tes di Task 14.
5. Berkas salah jenis (PDF untuk Bab, Word untuk skripsi), terlalu besar, atau nama berkas berisi karakter aneh; mahasiswa tanpa nomor HP (tombol WhatsApp tidak ada, bukan error); angkatan 2019 atau seminar hasil esok hari tidak mendapat tagihan. Tes di Task 5, 6, 15.

---

## Slice 1 — dasar dan sisi mahasiswa

### Task 1: Role, izin, dan akses panel

**Files:**
- Create: `database/seeders/ThesisCheckPermissionDeltaSeeder.php`, `database/migrations/2026_12_19_100000_grant_thesis_check_permissions.php`
- Modify: `app/Models/User.php` (`canAccessPanel`), `database/seeders/PermissionSeeder.php` (panggil delta seeder di akhir `run()` agar basis data baru/tes punya role)
- Test: `tests/Feature/ThesisCheckPermissionTest.php`

**Interfaces:**
- Produces: role `ketua dbs`, `anggota dbs`; izin `view own thesis checks` (mahasiswa), `work thesis checks` (anggota, admin), `view all thesis checks`, `assign thesis checks`, `issue thesis letters` (ketua, admin); `canAccessPanel('pemeriksaan')` benar untuk role `ketua dbs`, `anggota dbs`, `admin`.

- [ ] **Step 1: Tulis tes `ThesisCheckPermissionTest`** (seed `PermissionSeeder`): `test_ketua_has_view_all_assign_issue_but_not_work`, `test_anggota_has_work_only`, `test_dbs_role_has_none_of_the_new_permissions`, `test_ketua_and_anggota_have_no_schedule_planner_permission` (`can('access exam/schedule-planner')` false), `test_mahasiswa_can_view_own`, `test_panel_access_pemeriksaan` (ketua, anggota, admin true; dbs, dosen, mahasiswa false), `test_delta_seeder_is_idempotent_and_keeps_manual_grants` (beri `dosen` izin `work thesis checks` manual, jalankan seeder dua kali, izin itu masih ada, jumlah role tidak berlipat).
- [ ] **Step 2: Jalankan, pastikan gagal** — `docker exec dbs-php php artisan test --filter=ThesisCheckPermissionTest` (FAIL, role belum ada).
- [ ] **Step 3: Implementasi** `ThesisCheckPermissionDeltaSeeder::GRANTS` (izin → daftar role; role dibuat dengan `Role::firstOrCreate`, izin dengan `Permission::firstOrCreate`, pola `ExamSchedulePermissionDeltaSeeder` dan `NuirRolePermissionDeltaSeeder`, lalu `forgetCachedPermissions`); migrasi memanggil seeder (pola `2026_12_19_000001`); tambahkan `'pemeriksaan' => hasAnyRole(['ketua dbs','anggota dbs','admin'])` di `User::canAccessPanel`; `PermissionSeeder::run()` memanggil `$this->call(ThesisCheckPermissionDeltaSeeder::class)` setelah semua role lain ada.
- [ ] **Step 4: Jalankan tes** — PASS; jalankan juga `--filter=ExamSchedulePermission` dan `--filter=Nuir` untuk memastikan seeder lain utuh.
- [ ] **Step 5: Commit** — `feat(pemeriksaan): role ketua dan anggota dbs beserta izinnya`

### Task 2: Konfigurasi, enum, dan katalog persyaratan

**Files:**
- Create: `config/thesis_checks.php`, `app/Enums/ThesisCheckKind.php`, `app/Enums/ThesisCheckStatus.php`, `app/Support/ThesisCheck/ThesisCheckCatalog.php`
- Test: `tests/Unit/ThesisCheckCatalogTest.php`

**Interfaces:**
- Produces: `ThesisCheckKind` (`Similarity='similarity'`, `Publication='publication'`, `label(): string`); `ThesisCheckStatus` (`Submitted='diajukan'`, `InReview='diperiksa'`, `NeedsRevision='perlu_revisi'`, `Met='memenuhi'`, `LetterIssued='surat_terbit'`, `label(): string`); `ThesisCheckCatalog::requirements(ThesisCheckKind): array<string,string>` (kode → label; similaritas: `bab_1`…`bab_5`, `skripsi`, `lembar_pengesahan`; publikasi: `loa`, `korespondensi`); `::isWord(string $code): bool` (hanya `bab_*`); `::chapterCodes(): list<string>`; `::resultCode(int $chapter): string` (`hasil_bab_k`); `::threshold(int $chapter): int`.
- Config keys: `start_year` (2020), `max_file_kb`, `overdue_days` (3), `letters.codes.similarity|publication`, `letters.start.<kind>` (angka awal nomor, default 1), `thresholds` (1..5).

- [ ] **Step 1: Tes**: `test_similarity_requires_seven_files`, `test_publication_requires_loa_and_korespondensi`, `test_only_chapters_are_word`, `test_thresholds_match_spec` (`[1=>35,2=>45,3=>35,4=>35,5=>30]`), `test_result_code`.
- [ ] **Step 2: Jalankan, pastikan gagal.**
- [ ] **Step 3: Implementasi** sesuai Interfaces; label berbahasa Indonesia ("Bab I (Word)", "Skripsi lengkap (PDF)", "Lembar pengesahan (PDF)", "LoA atau artikel terbit (PDF)", "Bukti korespondensi (PDF)").
- [ ] **Step 4: Jalankan, PASS.**
- [ ] **Step 5: Commit** — `feat(pemeriksaan): konfigurasi, enum, dan katalog persyaratan`

### Task 3: Tabel dan model

**Files:**
- Create: migrasi `2026_12_19_100001_create_thesis_checks_tables.php`; model `ThesisCheck`, `ThesisCheckRound`, `ThesisCheckEvent`, `ClearanceLetter`, `ThesisLetterCounter` di `app/Models/`
- Test: `tests/Feature/ThesisCheckModelTest.php`

**Interfaces:**
- Tabel (kolom utama): `thesis_checks` (`user_id`, `kind`, `status` default `diajukan`, `assignee_id` null, `assigned_by` null, `assigned_at` null, `base_path` json, unik `(user_id, kind)`); `thesis_check_rounds` (`thesis_check_id` cascade, `round`, `files` json, `meta` json, `results` json, `decision` null `met|revision`, `note` null, `revision_items` json null — kode → catatan, `revision_token` unik null, `decided_by` null, `decided_at` null, unik `(thesis_check_id, round)`); `thesis_check_events` (`thesis_check_id` cascade, `round_id` null, `actor_id` null, `type`, `from_status` null, `to_status` null, `note` null, `created_at`); `clearance_letters` (`thesis_check_id`, `round_id`, `kind`, `year`, `number`, `full_number`, `token` unik, `snapshot` json, `issued_by`, `issued_at`, `revoked_at` null, unik `(kind, year, number)`); `thesis_letter_counters` (`kind`, `year`, `last_number`, unik `(kind, year)`).
- Model: `ThesisCheck` (`student()`, `assignee()`, `rounds()`, `events()`, `latestRound()`, `letters()`, `activeLetter()`, cast `kind`/`status` ke enum, `base_path` array); `ThesisCheckRound` (`check()`, casts array/datetime); `ThesisCheck::effectiveFile(string $code): ?array` (berkas terbaru dengan kode itu dari ronde 1..terbaru: `{url, drive_file_id, uploaded_at}`) dan `::effectivePercentages(): array<int,float>` (persentase bab terbaru dari ronde mana pun, kunci 1..5).
- Folder `app/Models/` tanpa trait aneh; `protected $guarded = ['id']`.

- [ ] **Step 1: Tes**: `test_unique_check_per_student_and_kind`, `test_effective_file_falls_back_to_earlier_round`, `test_effective_percentages_carry_over_unreplaced_chapters` (ronde 1 bab_1..5 diisi; ronde 2 hanya bab_2 → kelima nilai tetap, bab_2 yang baru), `test_unique_letter_number_per_kind_year`, `test_deleting_check_cascades_rounds_and_events`.
- [ ] **Step 2: Jalankan, gagal.**
- [ ] **Step 3: Implementasi** migrasi dan model sesuai Interfaces.
- [ ] **Step 4: Jalankan, PASS.**
- [ ] **Step 5: Commit** — `feat(pemeriksaan): tabel dan model pemeriksaan`

### Task 4: Pengunggah Drive menerima tipe berkas

**Files:**
- Modify: `app/Services/Drive/DriveUploader.php`, `app/Services/Drive/GoogleDriveUploader.php:41`, `tests/Support/FakeDriveUploader.php`
- Test: `tests/Unit/FakeDriveUploaderMimeTest.php` dan tes pendaftaran yang sudah ada tetap hijau

**Interfaces:**
- Produces: `DriveUploader::upload(string $localPath, string $fileName, array $folderPath, string $mimeType = 'application/pdf'): UploadedDriveFile`. `GoogleDriveUploader` memakai `$mimeType` pada `'mimeType'`; `FakeDriveUploader::$uploads` mencatat `mime`.
- Konsumen lama (`ExamRegistrationSubmitter`) tidak diubah.

- [ ] **Step 1: Tes**: `test_fake_records_mime_type` dan `test_default_mime_is_pdf`.
- [ ] **Step 2: Jalankan, gagal.**
- [ ] **Step 3: Implementasi** perubahan tanda tangan di antarmuka, Google, dan Fake.
- [ ] **Step 4: Jalankan** `--filter=FakeDriveUploaderMime` dan `--filter=ExamRegistration` (semua PASS).
- [ ] **Step 5: Commit** — `feat(drive): pengunggah menerima tipe berkas`

### Task 5: Kelayakan tagihan

**Files:**
- Create: `app/Support/StudentGeneration.php`, `app/Services/Thesis/ThesisCheckEligibility.php`
- Test: `tests/Feature/ThesisCheckEligibilityTest.php`

**Interfaces:**
- Produces: `StudentGeneration::fromUsername(?string $username): int` (aturan sama dengan `ExamRegistrationExaminerSync::resolveYearGeneration`: awalan `20xx` → tahun itu; dua digit → `20`+itu); `ThesisCheckEligibility::isEligible(User $student): bool`.

- [ ] **Step 1: Tes**: `test_generation_parsing` (`'202151001'`→2021, `'227001'`→2022), `test_eligible_after_semhas_date_passed`, `test_not_eligible_when_semhas_is_today_or_future` (tanggal hari ini → tidak), `test_not_eligible_without_semhas`, `test_sempro_does_not_count`, `test_generation_2019_excluded_2020_included`, `test_pass_exam_null_still_eligible`.
- [ ] **Step 2: Jalankan, gagal.**
- [ ] **Step 3: Implementasi**: hari ini = `now('Asia/Jakarta')->startOfDay()`, bandingkan `exam_date` < hari ini; jenis ujian lewat `ExamType::where('code','semhas')`.
- [ ] **Step 4: Jalankan, PASS.**
- [ ] **Step 5: Commit** — `feat(pemeriksaan): aturan kelayakan tagihan`

### Task 6: Pengaju (unggah dan revisi)

**Files:**
- Create: `app/Services/Thesis/ThesisCheckSubmitter.php`
- Test: `tests/Feature/ThesisCheckSubmitterTest.php`

**Interfaces:**
- Consumes: `DriveUploader::upload(..., $mimeType)`, `ThesisCheckCatalog`, `ThesisCheckEligibility`.
- Produces: `ThesisCheckSubmitter::submit(User $student, ThesisCheckKind $kind, array $meta, array $files): ThesisCheckRound` dengan `$files` = `kode => ['path' => string, 'name' => string]`. Ronde 1 mewajibkan semua kode katalog; ronde n>1 hanya mewajibkan kode di `revision_items` ronde sebelumnya dan menolak kode lain. Status → `diajukan`, event `submitted`. Melempar `ValidationException` (kunci `files.<kode>`) untuk berkas kurang/salah jenis/terlalu besar, dan kunci `kind` bila tidak layak atau masih ada ronde yang belum diputuskan. Nama berkas di Drive: `<kode>-<NPM>.<ext>`. Mime dari ekstensi (`docx`, `doc`, `pdf`).
- Metadata publikasi (`meta`): `journal_name`, `journal_url`, `sinta_level`, `year`, `volume`, `number`, `article_title`, `accreditation_status`, `evidence_kind` (`LoA`|`Published`), wajib untuk publikasi ronde 1.

- [ ] **Step 1: Tes** (pakai `FakeDriveUploader` seperti `ExamRegistrationServiceTest`): `test_first_round_uploads_seven_files_to_expected_folders` (similaritas: bab ke `[ '2026-12', npm, 'similaritas-1', 'bahan' ]`), `test_publication_folder`, `test_base_path_month_reused_in_later_round`, `test_failed_upload_creates_nothing` (`failOnName` pada berkas ketiga → tidak ada ronde/check baru, pesan menyebut berkas), `test_word_required_for_chapters_pdf_for_others` (PDF untuk bab → error `files.bab_1`), `test_oversized_rejected`, `test_ineligible_student_rejected`, `test_cannot_submit_while_round_undecided`, `test_revision_round_requires_exactly_flagged_files`, `test_publication_requires_meta`.
- [ ] **Step 2: Jalankan, gagal.**
- [ ] **Step 3: Implementasi**: validasi seluruh berkas dahulu, unggah semuanya ke Drive di luar transaksi, baru simpan `check`, `round`, event dalam satu `DB::transaction` (sehingga kegagalan unggah tidak meninggalkan data; berkas yang sudah naik ke Drive dibiarkan, nama sama akan diganti pada percobaan ulang). Ronde > 1 memakai `base_path` yang tersimpan.
- [ ] **Step 4: Jalankan, PASS.**
- [ ] **Step 5: Commit** — `feat(pemeriksaan): pengajuan dan revisi bahan oleh mahasiswa`

### Task 7: Halaman Tagihan mahasiswa

**Files:**
- Create: `app/Filament/Mahasiswa/Pages/Tagihan.php`, `resources/views/filament/mahasiswa/pages/tagihan.blade.php`
- Test: `tests/Feature/TagihanPageTest.php`

**Interfaces:**
- Consumes: `ThesisCheckSubmitter::submit`, `ThesisCheckEligibility::isEligible`, `AuthorizesMahasiswaPanelAccess` (izin `view own thesis checks`), pola `RegistrasiUjian`.
- Produces: halaman slug `tagihan`, label navigasi "Tagihan"; Livewire `submitSimilarity()`, `submitPublication()`. Dua kartu (Similaritas, Publikasi) berisi status (`ThesisCheckStatus::label`), formulir unggah (ronde 1: semua berkas; revisi: hanya berkas yang ditandai, bersama catatan petugas), tautan halaman revisi bila ada, tautan surat bila terbit. Tidak layak → kartu menjelaskan "Tagihan muncul setelah seminar hasil".

- [ ] **Step 1: Tes** (Livewire): `test_page_hidden_from_non_mahasiswa`, `test_ineligible_student_sees_explanation_not_form`, `test_similarity_upload_creates_check_and_round`, `test_failed_upload_shows_error_and_keeps_form`, `test_revision_card_lists_flagged_files_only`, `test_letter_link_shown_when_issued`.
- [ ] **Step 2: Jalankan, gagal.**
- [ ] **Step 3: Implementasi** halaman memakai `FileUpload`/`TemporaryUploadedFile` seperti `RegistrasiUjian`; panggil submitter dalam `try/catch` yang menampilkan `Notification` (pola yang sama).
- [ ] **Step 4: Jalankan, PASS.**
- [ ] **Step 5: Commit** — `feat(pemeriksaan): halaman Tagihan mahasiswa`

---

## Slice 2 — sisi anggota dan ketua

### Task 8: Penugasan dan benturan kepentingan

**Files:**
- Create: `app/Services/Thesis/ThesisCheckAssigner.php`
- Test: `tests/Feature/ThesisCheckAssignerTest.php`

**Interfaces:**
- Consumes: `ThesisCheck`, relasi `ExamRegistration` (`guide1_id`, `guide2_id`, `examiner1_id`..`examiner3_id`) dan `GuideExaminer` mahasiswa.
- Produces: `ThesisCheckAssigner::assign(ThesisCheck $check, User $assignee, User $by): void` (juga untuk pindah; hanya ketua yang diizinkan lewat `assign thesis checks`, hanya assignee berrole `anggota dbs`; status `diajukan` → `diperiksa`, event `assigned`/`reassigned`); `::assignMany(iterable $checks, User $assignee, User $by): void` (semua-atau-tidak); `::hasConflict(ThesisCheck $check, User $candidate): bool`; `::candidates(ThesisCheck $check): Collection` (anggota tanpa benturan, dengan `active_count` = tugas berstatus `diperiksa`/`perlu_revisi`).

- [ ] **Step 1: Tes**: `test_assign_sets_assignee_status_and_event`, `test_reassign_keeps_status_and_logs`, `test_guide_cannot_be_assigned`, `test_examiner_cannot_be_assigned`, `test_non_anggota_rejected`, `test_non_ketua_actor_rejected`, `test_assign_many_is_atomic` (satu benturan → tidak ada yang berubah), `test_candidates_exclude_conflicts_and_report_workload`, `test_cannot_assign_after_letter_issued`.
- [ ] **Step 2: Jalankan, gagal.**
- [ ] **Step 3: Implementasi** (`DB::transaction`, `ValidationException` dengan pesan jelas).
- [ ] **Step 4: Jalankan, PASS.**
- [ ] **Step 5: Commit** — `feat(pemeriksaan): penugasan petugas dengan pemeriksaan benturan kepentingan`

### Task 9: Peninjau (hasil, persentase, revisi, memenuhi)

**Files:**
- Create: `app/Services/Thesis/ThesisCheckReviewer.php`, `app/Support/ThesisCheck/PublicationNote.php`
- Test: `tests/Feature/ThesisCheckReviewerTest.php`, `tests/Unit/PublicationNoteTest.php`

**Interfaces:**
- Consumes: `DriveUploader`, `ThesisCheck::effectiveFile`, `effectivePercentages`, `ThesisCheckCatalog`.
- Produces (semua menolak pelaku yang bukan `assignee` dengan `AuthorizationException`/`ValidationException`):
  - `uploadChapterResult(ThesisCheck $check, int $chapter, array $file, User $by): void` — PDF ke `[...base_path, 'similaritas-<n>', 'hasil-turnitin', 'bab-<k>']`, simpan di `files.hasil_bab_<k>` ronde terbaru, mengganti yang lama.
  - `setPercentage(ThesisCheck $check, int $chapter, float $percent, User $by): void` (0–100; simpan di `results.bab_<k>` ronde terbaru).
  - `canDeclareMet(ThesisCheck $check): array{ok: bool, reasons: list<string>}` — similaritas: kelima persentase efektif terisi dan ≤ ambang, kelima berkas hasil efektif ada; publikasi: berkas LoA dan korespondensi efektif ada dan `meta.evidence_kind` terisi.
  - `declareMet(ThesisCheck $check, User $by): void` — hanya bila `ok`; status `memenuhi`, `decision='met'`, event `met_declared`.
  - `requestRevision(ThesisCheck $check, User $by, array $items): ThesisCheckRound` — `$items` = kode berkas → catatan (tidak kosong, kode harus dari katalog); isi `revision_items`, `revision_token` (`Str::random(48)`), `decision='revision'`, status `perlu_revisi`, event `revision_requested`.
  - `returnToMember(ThesisCheck $check, User $ketua, string $note): void` — dari `memenuhi` kembali ke `diperiksa` dengan event `returned` dan catatan wajib.
  - `PublicationNote::from(array $meta): string` → mis. `LoA di Jurnal X 9(1) Juni 2026`, `Artikel sudah terbit di Jurnal X 9(1) 2026` bila `evidence_kind=Published`.

- [ ] **Step 1: Tes**: `test_upload_result_stores_under_hasil_folder_and_replaces`, `test_percentage_bounds`, `test_cannot_declare_met_with_missing_percentage`, `test_cannot_declare_met_with_percentage_over_threshold` (Bab 1 = 35.1), `test_boundary_equal_to_threshold_passes`, `test_cannot_declare_met_without_result_file`, `test_carryover_chapters_count_after_partial_revision`, `test_declare_met_sets_status_and_event`, `test_publication_declare_met`, `test_request_revision_creates_token_and_status`, `test_request_revision_rejects_empty_note_and_unknown_code`, `test_only_assignee_can_act`, `test_return_to_member_requires_note_and_ketua`; unit: `test_publication_note_loa`, `test_publication_note_published`.
- [ ] **Step 2: Jalankan, gagal.**
- [ ] **Step 3: Implementasi** dengan `DB::transaction` dan event pada setiap perubahan status.
- [ ] **Step 4: Jalankan, PASS.**
- [ ] **Step 5: Commit** — `feat(pemeriksaan): peninjauan hasil, persentase, revisi, dan pernyataan memenuhi`

### Task 10: Panel `pemeriksaan` dan halaman anggota

**Files:**
- Create: `app/Providers/Filament/PemeriksaanPanelProvider.php`, `app/Filament/Pemeriksaan/Pages/Dashboard.php`, `app/Filament/Pemeriksaan/Resources/ThesisCheckResource.php` (+ `Pages/ListThesisChecks.php`, `Pages/ViewThesisCheck.php`), `resources/views/filament/pemeriksaan/pages/view-thesis-check.blade.php`, `app/Support/ThesisCheck/DriveLinks.php`
- Modify: `config/app.php` (daftarkan provider di samping `NuirValidatorPanelProvider`)
- Test: `tests/Feature/PemeriksaanPanelTest.php`

**Interfaces:**
- Consumes: `ThesisCheckReviewer`, `ThesisCheckAssigner`, `ThesisCheckCatalog`.
- Produces: panel id/path `pemeriksaan` (salin pola `NuirValidatorPanelProvider`); `ThesisCheckResource::getEloquentQuery()` memfilter `assignee_id = auth id` bagi yang hanya punya `work thesis checks`, tanpa filter bagi pemegang `view all thesis checks`/admin; `DriveLinks::preview(string $driveFileId): string` (`https://drive.google.com/file/d/<id>/preview`) dan `::download(string $driveFileId): string` (`https://drive.google.com/uc?export=download&id=<id>`). Halaman lihat satu mahasiswa: identitas, angkatan, pembimbing, daftar ronde; tiap berkas dengan tombol **Pratinjau** (modal iframe) dan **Unduh**; similaritas: di baris bab ada unggahan **hasil Turnitin**, kolom persentase, dan ambang; publikasi: LoA/korespondensi, data jurnal, pengingat angkatan ≥ 2022 (korespondensi wajib nama dosen pembimbing, tertera atau bertanda bintang pada LoA); aksi **Minta revisi** (pilih berkas + catatan) dan **Nyatakan memenuhi/sah** (nonaktif dengan alasan dari `canDeclareMet`).

- [ ] **Step 1: Tes** (Livewire/HTTP): `test_anggota_sees_only_own_tasks_in_list`, `test_anggota_gets_403_on_other_members_check_url` (IDOR), `test_anggota_cannot_call_actions_on_other_members_check`, `test_ketua_sees_all`, `test_dbs_role_cannot_open_panel`, `test_view_page_shows_preview_and_download_links_for_each_file`, `test_declare_met_button_disabled_until_requirements_met`, `test_request_revision_action_creates_round_token`.
- [ ] **Step 2: Jalankan, gagal.**
- [ ] **Step 3: Implementasi** panel, resource, halaman lihat (Livewire actions memanggil `ThesisCheckReviewer`; setiap aksi memeriksa ulang kepemilikan di server, bukan hanya menyembunyikan tombol).
- [ ] **Step 4: Jalankan, PASS.**
- [ ] **Step 5: Commit** — `feat(pemeriksaan): panel pemeriksaan dan halaman anggota`

### Task 11: Kinerja anggota

**Files:**
- Create: `app/Services/Thesis/ThesisCheckPerformanceReport.php`
- Test: `tests/Feature/ThesisCheckPerformanceReportTest.php`

**Interfaces:**
- Produces: `ThesisCheckPerformanceReport::forPeriod(CarbonInterface $from, CarbonInterface $to): Collection` — satu elemen per pengguna berrole `anggota dbs`: `['member' => User, 'active' => int, 'finished' => int, 'avg_hours' => ?float, 'overdue' => int, 'revision_rate' => ?float]`. `finished` = pemeriksaan yang diputuskan (`met_declared` atau `revision_requested`) dalam periode; `avg_hours` = rerata selisih event `assigned` terakhir sebelum keputusan hingga keputusan; `overdue` = tugas aktif yang ditugaskan lebih dari `config('thesis_checks.overdue_days')` hari kerja lalu (Senin–Jumat); `revision_rate` = keputusan revisi / keputusan total, `null` bila nol. Dihitung dari `thesis_check_events`.

- [ ] **Step 1: Tes** dengan event dibuat langsung: `test_counts_active_and_finished`, `test_average_hours_between_assignment_and_decision`, `test_overdue_counts_only_business_days`, `test_revision_rate_null_when_no_decisions`, `test_period_filter`, `test_members_without_tasks_listed_with_zero`.
- [ ] **Step 2: Jalankan, gagal.**
- [ ] **Step 3: Implementasi.**
- [ ] **Step 4: Jalankan, PASS.**
- [ ] **Step 5: Commit** — `feat(pemeriksaan): laporan kinerja anggota`

### Task 12: Halaman ketua (Penugasan, Kinerja, Hasil masuk)

**Files:**
- Create: `app/Filament/Pemeriksaan/Pages/PenugasanKetua.php`, `KinerjaAnggota.php`, `HasilMasuk.php` dan view Blade masing-masing di `resources/views/filament/pemeriksaan/pages/`
- Test: `tests/Feature/KetuaPagesTest.php`

**Interfaces:**
- Consumes: `ThesisCheckAssigner`, `ThesisCheckPerformanceReport`, `ThesisCheckReviewer::returnToMember`; `canAccess()` = `can('view all thesis checks')` atau admin; aksi tulis butuh `assign thesis checks`.
- Produces: **Penugasan** — antrean `status=diajukan` tanpa petugas (urut tanggal ajuan; kolom jenis, angkatan, hari menunggu), pilih satu atau banyak, pilih anggota (opsi memperlihatkan `active_count` dan menyembunyikan yang bentrok), tugaskan; tabel tugas berjalan dengan aksi pindah. **Kinerja** — tabel laporan dengan filter periode, klik anggota membuka daftar tugasnya. **Hasil masuk** — daftar `status=memenuhi` dengan ringkasan (persentase per bab atau keterangan publikasi) dan dua aksi: **Terbitkan surat** (Task 13) dan **Kembalikan ke anggota** (catatan wajib).

- [ ] **Step 1: Tes**: `test_anggota_cannot_open_ketua_pages`, `test_queue_lists_unassigned_oldest_first`, `test_bulk_assign_action`, `test_conflicting_member_not_offered`, `test_performance_page_renders_report_rows`, `test_hasil_masuk_lists_only_memenuhi`, `test_return_to_member_action_requires_note`.
- [ ] **Step 2: Jalankan, gagal.**
- [ ] **Step 3: Implementasi** (tombol "Terbitkan surat" ditambahkan di Task 13).
- [ ] **Step 4: Jalankan, PASS.**
- [ ] **Step 5: Commit** — `feat(pemeriksaan): halaman ketua untuk penugasan, kinerja, dan hasil masuk`

---

## Slice 3 — surat dan halaman publik

### Task 13: Penerbit surat bernomor

**Files:**
- Create: `app/Services/Thesis/LetterIssuer.php`
- Modify: `app/Filament/Pemeriksaan/Pages/HasilMasuk.php` (aksi Terbitkan surat)
- Test: `tests/Feature/LetterIssuerTest.php`

**Interfaces:**
- Consumes: `ThesisLetterCounter`, `ClearanceLetter`, `ThesisCheck::effectivePercentages`, `PublicationNote`, config `letters.*`.
- Produces: `LetterIssuer::issue(ThesisCheck $check, User $by): ClearanceLetter` — hanya `status=memenuhi` dan pelaku punya `issue thesis letters`; menolak bila jumlah pemegang `ketua dbs` ≠ 1; dalam transaksi: kunci baris `thesis_letter_counters` (`lockForUpdate`, dibuat dengan `last_number = config start - 1` bila belum ada), naikkan, simpan surat dengan `full_number` (mis. `0007/Sim.Index/DBS/P.Mat/FKIP/UN.58/2026`), `token = Str::random(48)`, `snapshot` (nama, NIM, prodi "Pendidikan Matematika", jenjang "S1", judul skripsi dari `ExamApplication`/`ExamRegistration` terbaru, tabel bab: persentase, ambang, keterangan; atau data publikasi + `PublicationNote`; nama petugas; nama penanda tangan; tanggal Asia/Jakarta; tautan lampiran = tautan folder hasil bila ada), cabut surat aktif sebelumnya (`revoked_at`), status → `surat_terbit`, event `letter_issued`. `::revoke(ClearanceLetter $letter, User $by): void`.

- [ ] **Step 1: Tes**: `test_number_format_and_sequence_per_kind_per_year`, `test_numbers_restart_each_year`, `test_start_number_from_config`, `test_reissue_revokes_old_and_takes_new_number`, `test_two_issuances_never_share_a_number` (dua pemanggilan beruntun dalam satu proses dengan transaksi; pastikan unik dan berurutan), `test_rejected_unless_status_memenuhi`, `test_rejected_without_issue_permission`, `test_rejected_when_zero_or_two_ketua`, `test_snapshot_freezes_data` (ubah nama mahasiswa sesudahnya, snapshot tetap), `test_token_length_and_uniqueness`.
- [ ] **Step 2: Jalankan, gagal.**
- [ ] **Step 3: Implementasi** dan sambungkan aksi "Terbitkan surat" di Hasil masuk.
- [ ] **Step 4: Jalankan, PASS.**
- [ ] **Step 5: Commit** — `feat(pemeriksaan): penerbitan surat dengan nomor otomatis`

### Task 14: Halaman publik surat dan revisi

**Files:**
- Create: `app/Http/Controllers/PublicThesisController.php`, `resources/views/public/thesis-letter.blade.php`, `resources/views/public/thesis-revision.blade.php`, `resources/views/public/layout.blade.php`
- Modify: `routes/web.php` (di luar grup `auth`)
- Test: `tests/Feature/PublicThesisPagesTest.php`

**Interfaces:**
- Produces: `GET /surat/{token}` (`public.letter`) dan `GET /revisi/{token}` (`public.revision`); keduanya tanpa login, `<meta name="robots" content="noindex,nofollow">` dan header `X-Robots-Tag: noindex`. Surat memuat kop (Kementerian…, Universitas Siliwangi, FKIP, Program Studi Pendidikan Matematika, alamat Jl. Siliwangi 24 Tasikmalaya 46115), "DEWAN BIMBINGAN SKRIPSI / KETERANGAN SIMILARITY INDEX" (atau publikasi), nomor, data mahasiswa, tabel bab atau keterangan publikasi, tanggal, "Ketua DBS" + nama, tembusan (Ketua Prodi, Dosen Pembimbing), gaya cetak (`@media print`) dan tampilan ponsel; surat dicabut → "Surat ini tidak berlaku". Revisi memuat nama mahasiswa, jenis, ajuan ke-n, daftar catatan per berkas, petunjuk membuka menu Tagihan di DBS; tanpa NIM lengkap/kontak. Token tidak dikenal → 404.

- [ ] **Step 1: Tes**: `test_letter_renders_snapshot_values`, `test_letter_has_noindex_meta_and_header`, `test_unknown_token_404`, `test_revoked_letter_shows_invalid_notice`, `test_revision_page_lists_notes_without_full_npm`, `test_pages_need_no_login`, `test_letter_table_shows_each_chapter_threshold_and_percent`.
- [ ] **Step 2: Jalankan, gagal.**
- [ ] **Step 3: Implementasi** controller, rute, dan view (Blade murni, tanpa JS selain tombol cetak).
- [ ] **Step 4: Jalankan, PASS.**
- [ ] **Step 5: Commit** — `feat(pemeriksaan): halaman publik surat dan permintaan revisi`

### Task 15: Pembagian lewat WhatsApp dan pencatatan

**Files:**
- Create: `app/Support/ThesisCheck/ThesisCheckWhatsappLinks.php`, `app/Services/Thesis/ThesisCheckNotifier.php`
- Modify: `app/Filament/Pemeriksaan/Resources/ThesisCheckResource` halaman lihat (tombol untuk anggota setelah revisi) dan `HasilMasuk.php` (tombol untuk ketua setelah surat terbit)
- Test: `tests/Feature/ThesisCheckWhatsappTest.php`

**Interfaces:**
- Consumes: `ExamWhatsappMessageData::phoneDigits(?string): ?string`, pola `ExamRegistrationWhatsappLinks::inviteUrlFor` (`https://api.whatsapp.com/send/?phone=62<digits>&text=<rawurlencode>`).
- Produces: `ThesisCheckWhatsappLinks::letterUrl(ClearanceLetter): ?string` dan `::revisionUrl(ThesisCheckRound): ?string` (null bila mahasiswa tanpa nomor HP; pesan berbahasa Indonesia berisi nama dan `route('public.letter'|'public.revision', token)`); `ThesisCheckNotifier::record(ThesisCheck $check, User $by, string $what): void` (event `notified`, catatan `surat`/`revisi`, `actor_id`). Tombol "Bagikan lewat WA" membuka URL di tab baru dan mencatat penekanan lewat `record`.

- [ ] **Step 1: Tes**: `test_letter_url_contains_phone_and_token_link`, `test_revision_url`, `test_no_phone_returns_null_and_button_hidden`, `test_record_creates_notified_event_with_actor`, `test_only_assignee_can_record_revision_notice_and_only_ketua_letter_notice`.
- [ ] **Step 2: Jalankan, gagal.**
- [ ] **Step 3: Implementasi.**
- [ ] **Step 4: Jalankan, PASS.**
- [ ] **Step 5: Commit** — `feat(pemeriksaan): tombol WhatsApp dan pencatatan pemberitahuan`

### Task 16: Penutup — suite penuh dan catatan rilis

**Files:**
- Modify: `docs/superpowers/specs/2026-12-19-pemeriksaan-similaritas-publikasi-design.md` (status → "diimplementasikan, belum dirilis"), `.env.example` (tidak ada kunci baru; catat bila ada)
- Test: suite penuh

- [ ] **Step 1:** Jalankan `docker exec dbs-php php -d memory_limit=-1 vendor/bin/phpunit`; semua hijau (catat bila `NuirSubmissionTest:64` flaky muncul dan lulus sendirian).
- [ ] **Step 2:** Tambahkan ke akhir spec bagian "Catatan rilis": jalankan `php artisan migrate --force` (memasang role/izin), `php artisan config:cache` (config baru `thesis_checks`), beri role `ketua dbs` ke Dr. Sinta dan `anggota dbs` ke lima pemeriksa lewat admin, atur `letters.start` agar melanjutkan nomor sheet "Surat Keluar DBS", uji manual di browser (unggah Word/PDF, pratinjau Drive, tombol WhatsApp, cetak surat), dan bahwa cabang unggah-Drive/pendaftaran harus dirilis lebih dulu atau bersamaan.
- [ ] **Step 3: Commit** — `docs(pemeriksaan): tandai diimplementasikan dan catatan rilis`
