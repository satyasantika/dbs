# Penyusun Jadwal Ujian Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Pengelola DBS menyusun rencana jadwal ujian di grid tanggal × slot × ruang dengan deteksi bentrok (dosen, ruang, dosen berhalangan), dan dosen mengajukan "tidak menguji" secara terstruktur.

**Architecture:** Logika bentrok berupa fungsi murni (`ExamScheduleConflictDetector`) di atas entri jadwal (ujian tarikan Sintesys + rencana) dan pengajuan berhalangan, sehingga bisa dites tanpa UI. Rencana disimpan di kolom `plan_*` pada `exam_applications`. Kesegaran tarikan Sintesys dicatat per tanggal dan menentukan apakah bentrok dengan ujian Sintesys merah atau kuning. UI: satu halaman Filament di panel DBS/admin dan satu resource pengajuan di panel dosen/DBS/admin.

**Tech Stack:** Laravel, Filament 3, Livewire, PHPUnit (SQLite/`RefreshDatabase`), Spatie Permission.

**Spec:** `docs/superpowers/specs/2026-12-18-penyusun-jadwal-ujian-design.md`

## Global Constraints

- Sintesys tetap sumber resmi; DBS hanya merencanakan, tidak mengirim ke Sintesys.
- Satu ujian = satu slot. Slot (8) dari `C_5`: `07.00-08.00`, `08.05-09.05`, `09.10-10.10`, `10.15-11.15`, `11.20-12.20`, `12.50-13.50`, `13.55-14.55`, `15.00-16.00`. Ruang awal 4. Keduanya di `config/exam_schedule.php`.
- Ambang segar tarikan Sintesys 24 jam, di `config/exam_schedule.php` (`fresh_hours`).
- Ujian daring: `plan_room` null, tidak bentrok ruang (hanya bila kedua entri punya ruang), dosen tetap diperiksa; mode pesan WhatsApp daring bila `plan_online_link` terisi, selain itu LURING.
- Dosen = penguji 1–3 dan pembimbing 1–2 (`examiner1_id`–`examiner3_id`, `guide1_id`, `guide2_id`, semuanya `users.id`). Pembimbing dihitung dalam bentrok.
- Merah: rencana×rencana, rencana×"tidak menguji", dan (bila tanggal segar) apa pun×ujian Sintesys. Kuning: bentrok dengan ujian Sintesys bila tanggal usang atau belum pernah ditarik. Dosen berperan ganda pada satu ujian: peringatan saja, bukan bentrok.
- Merah memicu konfirmasi sebelum menyimpan; kuning dan peringatan tidak, tetapi tetap disebut di dialog simpan.
- Rencana aktif = `plan_date` terisi dan `exam_registration_id` null. Pendaftaran yang sudah terhubung tidak bisa ditempatkan ulang. Kolom rencana tidak dihapus setelah terhubung.
- Izin baru: `access exam/schedule-planner` (DBS dan admin), `manage exam unavailability` (dosen). Lewat seeder delta idempoten, bukan `PermissionSeeder` yang tak aman diulang.
- Tanggal "hari ini" zona waktu aplikasi (Asia/Jakarta); hari ini boleh diajukan, sebelumnya tidak.
- Ketua penguji pada rencana = `plan_examiner1_id`. Pesan mahasiswa dari rencana: LURING, jam = label slot. Teks pesan ujian resmi (`ExamRegistrationWhatsappLinks`) tidak boleh berubah.
- Tidak ada notifikasi ke dosen. Pola mingguan di luar lingkup.
- Tes butuh ekstensi PHP `mbstring` (pasang `php8.3-mbstring`); tanpa itu `php artisan test` tidak jalan.

## Review Focus

- Ujian Sintesys dengan jam mulai di luar semua slot (mis. 12.20): tetap tampil di baris "di luar slot" dan tetap ikut bentrok dosen. (Task 4)
- Ujian Sintesys dengan `room` di luar konfigurasi atau teks bebas: tampil di kolom "ruang lain" dan tetap ikut bentrok dosen. (Task 4)
- Dosen yang sama sebagai pembimbing dan penguji pada satu ujian: peringatan, bukan bentrok dengan dirinya sendiri. (Task 4)
- Ujian lokal yang sudah tidak ada di Sintesys setelah "Segarkan": ditandai "sudah dipindah", dikeluarkan dari bentrok, tidak dihapus. (Task 6)
- Pendaftaran yang sudah terhubung ke ujian resmi: rencananya tidak dihitung dua kali dan tak bisa ditempatkan ulang. (Task 5)
- Teks undangan/ralat ujian resmi tidak berubah sedikit pun setelah refactor. (Task 10)
- Ujian daring tanpa tautan terisi: pesan jatuh ke LURING dan form memperingatkan; ujian daring tanpa ruang tidak error di grid, bentrok, ekspor, maupun rekap. (Task 4, 8, 10)
- Mahasiswa tanpa nomor telepon: tombol WhatsApp tidak error, hanya tidak tersedia. (Task 10)
- Dosen tanpa `initial` atau bernama satu kata: rekap grup tetap tersusun. (Task 10)

---

## File Structure

| File | Tanggung jawab |
|------|----------------|
| `config/exam_schedule.php` | slot, jumlah ruang, `fresh_hours` |
| `app/Support/ExamSlots.php` | baca slot dari config; cocokkan jam ke slot |
| `database/migrations/2026_12_18_00000{1,2,3}_*.php` | kolom `plan_*`, `examiner_unavailabilities`, `sintesys_sync_dates` |
| `app/Models/ExaminerUnavailability.php`, `SintesysSyncDate.php` | model baru |
| `app/Services/Examination/SintesysSyncRecorder.php` | catat dan baca kesegaran per tanggal |
| `app/Services/Examination/ExamScheduleConflictDetector.php` + `app/Support/Schedule/{ScheduleEntry,ScheduleConflict}.php` | logika bentrok murni |
| `app/Services/Examination/ExamScheduleBoardBuilder.php` | rakit entri dan pengajuan untuk satu tanggal |
| `app/Services/Examination/ExamPlanService.php` | tempatkan, pindahkan, hapus rencana |
| `app/Services/Examination/SintesysScheduleRefresher.php` | tombol segarkan |
| `app/Services/Examination/ExamPlanExport.php` | teks ekspor satu tanggal |
| `app/Filament/Resources/ExaminerUnavailabilityResource.php` (+ Pages) | pengajuan "tidak menguji" (dosen/DBS/admin) |
| `app/Filament/Dbs/Pages/SchedulePlanner.php` + view | halaman penyusun |
| `app/Support/ExamWhatsappMessageData.php`, `app/Support/ExamRegistrationWhatsappLinks.php` | data pesan netral; teks undangan/ralat dipakai ujian resmi dan rencana |
| `app/Services/Examination/LecturerExamAnnouncement.php` | rekap grup dosen (tab `dsn`) |
| `database/seeders/ExamSchedulePermissionDeltaSeeder.php` | izin baru |

---

### Task 1: Konfigurasi dan slot

**Files:**
- Create: `config/exam_schedule.php`, `app/Support/ExamSlots.php`
- Test: `tests/Unit/ExamSlotsTest.php` (jika `tests/Unit` belum memakai `TestCase` Laravel, taruh di `tests/Feature`)

**Interfaces:**
- Produces: `ExamSlots::all(): array<int, array{start: string, end: string, label: string}>` (kunci 1-based); `ExamSlots::label(int $slot): string`; `ExamSlots::slotForTime(?string $time): ?int` (slot yang memuat jam, `start <= time < end`, `null` bila di luar semua slot atau `$time` kosong); `ExamSlots::rooms(): array<int, string>` (`['1','2','3','4']`); `ExamSlots::freshHours(): int`.

- [ ] **Step 1: Tes gagal** `ExamSlotsTest`: `all()` berisi 8 slot dengan slot 1 `label` `07.00 - 08.00` dan slot 8 `15.00 - 16.00`; `slotForTime('08:05:00')` = 2; `slotForTime('08:00:00')` = `null` (jeda); `slotForTime('12:20:00')` = `null`; `slotForTime(null)` = `null`; `rooms()` = `['1','2','3','4']`; `freshHours()` = 24.
- [ ] **Step 2: Jalankan, pastikan gagal.** `php artisan test --filter=ExamSlotsTest` → FAIL (class tidak ada).
- [ ] **Step 3: Implementasi** `config/exam_schedule.php` (kunci `slots` berisi pasangan `[start, end]` format `H:i`, `rooms` = 4, `fresh_hours` = 24) dan `ExamSlots` yang membacanya.
- [ ] **Step 4: Jalankan tes** → PASS.
- [ ] **Step 5: Commit** `feat(jadwal): konfigurasi slot dan ruang ujian`.

---

### Task 2: Skema, model, dan izin

**Files:**
- Create: tiga migrasi bertanggal `2026_12_18_00000{1,2,3}`, `app/Models/ExaminerUnavailability.php`, `app/Models/SintesysSyncDate.php`, `database/seeders/ExamSchedulePermissionDeltaSeeder.php`
- Modify: `app/Models/ExamApplication.php`, `database/seeders/PermissionSeeder.php`
- Test: `tests/Feature/ExamScheduleSchemaTest.php`

**Interfaces:**
- Produces:
  - `exam_applications` kolom nullable `plan_date` (date), `plan_slot` (unsignedTinyInteger), `plan_room` (string), `plan_online_link` (text), `plan_online_user` (string), `plan_online_password` (string), `plan_examiner1_id`–`plan_examiner3_id`, `plan_guide1_id`, `plan_guide2_id` (FK `users`, `nullOnDelete`).
  - `examiner_unavailabilities`: `id`, `user_id` (FK `users`, `cascadeOnDelete`), `date`, `slot_from` (nullable tinyint), `slot_to` (nullable tinyint), `note` (nullable string), timestamps; indeks `(date)`.
  - `sintesys_sync_dates`: `date` (primary), `synced_at` (timestamp).
  - `ExamApplication::scopeWithActivePlan(Builder $q)`: `whereNotNull('plan_date')->whereNull('exam_registration_id')`.
  - `ExaminerUnavailability::covers(int $slot): bool` (`slot_from` null → true; selain itu `slot_from <= $slot <= slot_to`); cast `date` ke date.
  - Izin `access exam/schedule-planner` → role `admin`, `dbs`; `manage exam unavailability` → role `dosen`.

- [ ] **Step 1: Tes gagal** `ExamScheduleSchemaTest`: kolom `plan_*` ada di `exam_applications`; `ExaminerUnavailability::covers` benar untuk sehari penuh, di dalam rentang, dan di luar rentang; `scopeWithActivePlan` mengembalikan pendaftaran ber-`plan_date` tanpa `exam_registration_id` dan tidak yang sudah terhubung; setelah `PermissionSeeder` dan `ExamSchedulePermissionDeltaSeeder`, role `dbs` punya izin pertama, role `dosen` punya izin kedua, dan menjalankan seeder delta dua kali tidak error.
- [ ] **Step 2: Jalankan** `php artisan test --filter=ExamScheduleSchemaTest` → FAIL.
- [ ] **Step 3: Tulis migrasi dan model** sesuai Interfaces; tambahkan kedua izin ke `PermissionSeeder` (untuk instalasi baru) dan ke seeder delta yang memakai `firstOrCreate` + `syncRoles` seperti `ExamRegistrationPermissionDeltaSeeder`.
- [ ] **Step 4: Jalankan tes** → PASS.
- [ ] **Step 5: Commit** `feat(jadwal): skema rencana, pengajuan berhalangan, dan catatan kesegaran`.

---

### Task 3: Catatan kesegaran tarikan Sintesys

**Files:**
- Create: `app/Services/Examination/SintesysSyncRecorder.php`
- Modify: `app/Services/Examination/SintesysExamRegistrationImporter.php` (`persist()`, sekitar baris 80–130)
- Test: `tests/Feature/SintesysSyncRecorderTest.php`; tambah satu tes di `tests/Feature/SintesysExamRegistrationSyncTest.php`

**Interfaces:**
- Consumes: `SintesysSyncDate`, `ExamSlots::freshHours()`.
- Produces: `SintesysSyncRecorder::record(string $from, string $to): void` (upsert `synced_at = now()` untuk setiap tanggal `from..to` inklusif); `syncedAt(string $date): ?Carbon`; `isFresh(string $date): bool` (`syncedAt` ada dan `>= now()->subHours(freshHours())`).

- [ ] **Step 1: Tes gagal** `SintesysSyncRecorderTest`: `record('2026-12-01','2026-12-03')` membuat tiga baris; `isFresh` benar segera setelahnya, salah setelah `travel(25)->hours`, dan salah untuk tanggal yang tak pernah dicatat; `record` kedua memperbarui `synced_at` tanpa menambah baris. Di `SintesysExamRegistrationSyncTest`: setelah `persist()` sukses (dengan `Http::fake`, ikuti pola tes yang ada), tanggal-tanggal dalam rentang tercatat; bila `fetch` melempar `SintesysException`, tidak ada yang tercatat.
- [ ] **Step 2: Jalankan** → FAIL.
- [ ] **Step 3: Implementasi** `SintesysSyncRecorder` dan panggil `record($tanggalMulai, $tanggalSelesai)` di `persist()` setelah `preview()` berhasil (pengecualian dari `fetch` harus lewat tanpa mencatat). Untuk rentang dengan `jenisUjianId` tertentu tetap dicatat (tarikan tetap untuk prodi yang sama).
- [ ] **Step 4: Jalankan** `--filter=Sintesys` → semua PASS, termasuk tes lama.
- [ ] **Step 5: Commit** `feat(sintesys): catat kesegaran tarikan per tanggal`.

---

### Task 4: Deteksi bentrok

**Files:**
- Create: `app/Support/Schedule/ScheduleEntry.php`, `app/Support/Schedule/ScheduleConflict.php`, `app/Services/Examination/ExamScheduleConflictDetector.php`, `app/Services/Examination/ExamScheduleBoardBuilder.php`
- Test: `tests/Feature/ExamScheduleConflictDetectorTest.php`, `tests/Feature/ExamScheduleBoardBuilderTest.php`

**Interfaces:**
- Produces:
  - `ScheduleEntry` (readonly): `string $key` (`'sintesys:{id}'` atau `'plan:{id}'`), `string $source` (`'sintesys'|'plan'`), `int $id`, `string $student`, `string $typeLabel`, `?int $slot`, `?string $time`, `?string $room`, `array<string,?int> $dosen` (kunci `examiner1_id`…`guide2_id`), `bool $offGridTime`, `bool $movedInSintesys`.
  - `ScheduleConflict` (readonly): `string $kind` (`'dosen'|'room'|'unavailable'|'dual_role'`), `string $severity` (`'red'|'yellow'|'warning'`), `array<int,string> $entryKeys`, `?int $userId`, `string $message`.
  - `ExamScheduleConflictDetector::detect(array $entries, array $unavailabilities, bool $sintesysFresh, array $dosenNames = []): array<int, ScheduleConflict>` — `$unavailabilities` adalah `ExaminerUnavailability[]`; `$dosenNames` peta `userId => nama/kode` untuk pesan. Entri `movedInSintesys` diabaikan. Pembanding "slot sama": `slot` sama dan bukan null; entri dengan `slot` null dibandingkan lewat `time` yang sama persis. Tingkat: pasangan yang melibatkan entri `sintesys` → `'red'` bila `$sintesysFresh` else `'yellow'`; pasangan plan×plan dan semua `unavailable` → `'red'`; `dual_role` → `'warning'`. Dosen yang sama pada dua peran dalam satu entri menghasilkan satu `dual_role`, bukan `dosen`.
  - `ExamScheduleBoardBuilder::build(string $date): array{entries: ScheduleEntry[], unavailabilities: ExaminerUnavailability[], conflicts: ScheduleConflict[], syncedAt: ?Carbon, fresh: bool}`. Sumber: `ExamRegistration` pada `exam_date` (slot dari `ExamSlots::slotForTime(exam_time)`, `offGridTime` bila slot null atau jam bukan jam mulai persis sebuah slot), `ExamApplication::withActivePlan()` pada `plan_date`, pengajuan pada `date`. Ruang diambil apa adanya (string).

- [ ] **Step 1: Tes gagal untuk detector** (entri dibuat langsung, tanpa DB): (a) dosen sama di dua entri slot sama ruang berbeda → satu `dosen` merah (plan×plan); (b) ruang sama slot sama → `room`; dua entri tanpa ruang (daring) pada slot sama tanpa dosen yang sama → tanpa bentrok; satu daring dan satu ber-ruang → tanpa `room`; (c) slot berbeda → tanpa bentrok; (d) plan×sintesys → merah bila `$sintesysFresh=true`, kuning bila false; (e) dosen berhalangan pada slot yang tercakup → `unavailable` merah, dan pada slot di luar rentang → tanpa bentrok; sehari penuh (`slot_from` null) mencakup semua slot; (f) satu dosen sebagai `guide1_id` dan `examiner1_id` pada satu entri → hanya `dual_role` `warning`, tanpa `dosen`; (g) entri `movedInSintesys` tidak menghasilkan bentrok; (h) dua entri `slot` null dengan `time` sama dan dosen sama → bentrok `dosen`; (i) ruang `'ruang daring'` yang tak ada di konfigurasi tetap ikut bentrok dosen.
- [ ] **Step 2: Tes gagal untuk builder** (DB): ujian dengan `exam_time` `08:05:00` jatuh di slot 2, ruang `'7'` tetap muncul; `exam_time` `12:20:00` → `slot` null dan `offGridTime` true; pendaftaran dengan rencana aktif muncul sebagai `plan:`, yang sudah terhubung tidak muncul dua kali; `fresh` mengikuti `SintesysSyncRecorder`.
- [ ] **Step 3: Jalankan** `--filter=ExamScheduleConflictDetectorTest|ExamScheduleBoardBuilderTest` → FAIL.
- [ ] **Step 4: Implementasi** sesuai Interfaces. Detector bersifat murni (tanpa query).
- [ ] **Step 5: Jalankan tes** → PASS.
- [ ] **Step 6: Commit** `feat(jadwal): deteksi bentrok dosen, ruang, dan berhalangan`.

---

### Task 5: Layanan rencana

**Files:**
- Create: `app/Services/Examination/ExamPlanService.php`
- Test: `tests/Feature/ExamPlanServiceTest.php`

**Interfaces:**
- Consumes: `ExamSlots`, `ExamScheduleBoardBuilder::build`, `ExamScheduleConflictDetector::detect`.
- Produces:
  - `ExamPlanService::place(ExamApplication $application, string $date, int $slot, ?string $room, array $dosen, array $online = []): ExamApplication` — `$dosen` berkunci `examiner1_id`…`guide2_id` (boleh sebagian null); `$online` berkunci `link`, `user`, `password` (boleh kosong) dan menandai ujian daring bila `link` terisi atau `$room` null. Melempar `ValidationException` (kunci `plan`) bila pendaftaran sudah terhubung (`isScheduled()`), `$slot` di luar `ExamSlots::all()`, atau `$room` terisi tetapi di luar `ExamSlots::rooms()`; `$room` null hanya sah bila `$online` diberikan (ujian daring). Tidak melempar karena bentrok.
  - `ExamPlanService::conflictsFor(ExamApplication $application, string $date, int $slot, ?string $room, array $dosen): array<int, ScheduleConflict>` — hanya bentrok yang melibatkan kandidat itu (entri `plan:{id}` ditimpa kandidat bila pendaftaran sudah punya rencana).
  - `ExamPlanService::clear(ExamApplication $application): void` — mengosongkan semua kolom `plan_*`; tidak melakukan apa pun bila sudah terhubung.

- [ ] **Step 1: Tes gagal**: `place` mengisi semua kolom `plan_*`; `place` kedua untuk pendaftaran yang sama memindahkan (tidak menambah); `place` pada pendaftaran terhubung melempar `ValidationException` dan tidak mengubah kolom; slot 9 dan ruang `'9'` ditolak; ruang null tanpa data daring ditolak, ruang null dengan `['link'=>'https://zoom.test/x']` diterima dan kolom `plan_online_*` terisi; `clear` mengosongkan; `conflictsFor` melaporkan dosen yang sama pada rencana lain di slot yang sama sebagai merah, dan tidak melaporkan bentrok rencana itu dengan dirinya sendiri saat dipindah; setelah `ExamRegistration` dibuat untuk mahasiswa dan jenis yang sama (penghubung memicu), rencana lama tidak lagi muncul di `build()` dan `place` ditolak.
- [ ] **Step 2: Jalankan** → FAIL.
- [ ] **Step 3: Implementasi** sesuai Interfaces.
- [ ] **Step 4: Jalankan** → PASS.
- [ ] **Step 5: Commit** `feat(jadwal): layanan menempatkan dan menghapus rencana jadwal`.

---

### Task 6: Segarkan dari Sintesys

**Files:**
- Create: `app/Services/Examination/SintesysScheduleRefresher.php`
- Test: `tests/Feature/SintesysScheduleRefresherTest.php`

**Interfaces:**
- Consumes: `SintesysExamRegistrationImporter::preview(string,string,?int)` (hanya baca), `SintesysSyncRecorder::record`.
- Produces: `SintesysScheduleRefresher::refresh(string $date): array{moved: array<int,int>, rows: int}` — `moved` berisi `ExamRegistration.id` pada `$date` yang tidak ada pasangannya (`nim|exam_type_id|exam_date`, logika sama dengan `pruneMovedRegistrations`) di baris preview berstatus `baru`/`duplikat`; `rows` jumlah baris preview. Mencatat kesegaran hanya bila `preview` sukses; `SintesysException` dibiarkan naik. Tidak menulis atau menghapus `exam_registrations`. `ExamScheduleBoardBuilder` menandai `movedInSintesys` untuk id di `moved`: simpan hasil `moved` di cache (`Cache::put("sintesys-moved:{$date}", $ids, now()->addHours(freshHours))`) dan baca kembali di builder.

- [ ] **Step 1: Tes gagal** (`Http::fake` seperti `SintesysExamRegistrationSyncTest`): dua ujian lokal pada tanggal itu, Sintesys hanya mengembalikan satu → `moved` berisi id yang satunya, kedua baris `exam_registrations` tetap ada, `isFresh` benar; bila Sintesys gagal (`Http::response([], 500)`), tanggal tidak tercatat segar dan pengecualian naik; builder menandai entri `moved` sebagai `movedInSintesys` dan detector tidak lagi memberi bentrok untuknya.
- [ ] **Step 2: Jalankan** → FAIL.
- [ ] **Step 3: Implementasi**; ubah `ExamScheduleBoardBuilder` untuk membaca cache `moved`.
- [ ] **Step 4: Jalankan** `--filter=SintesysScheduleRefresherTest|ExamScheduleBoardBuilderTest` → PASS.
- [ ] **Step 5: Commit** `feat(jadwal): segarkan data Sintesys per tanggal dan tandai yang dipindah`.

---

### Task 7: Pengajuan "tidak menguji"

**Files:**
- Create: `app/Filament/Resources/ExaminerUnavailabilityResource.php`, `.../ExaminerUnavailabilityResource/Pages/{ListExaminerUnavailabilities,CreateExaminerUnavailability}.php`
- Modify: `app/Providers/Filament/DosenPanelProvider.php`, `DbsPanelProvider.php`, `AdminPanelProvider.php` (daftarkan resource di `->resources([...])`)
- Test: `tests/Feature/ExaminerUnavailabilityResourceTest.php`

**Interfaces:**
- Consumes: `ExaminerUnavailability`, `ExamSlots::all()`.
- Produces: resource dengan perilaku:
  - Panel `dosen`: akses dengan izin `manage exam unavailability`; query dibatasi `user_id = auth()->id()`; `user_id` terisi otomatis saat membuat.
  - Panel `dbs`/`admin`: akses dengan izin `access exam/schedule-planner` (admin juga lewat role `admin`); melihat semua; form punya pilihan dosen (user ber-role `dosen`).
  - Form: `date` (tidak boleh sebelum hari ini, `Asia/Jakarta`), `Select` slot awal dan akhir dari `ExamSlots::all()` (kosong = sehari penuh; akhir tidak boleh sebelum awal), `note` opsional.
  - Hapus hanya untuk baris dengan `date >= today`; edit tidak disediakan.

- [ ] **Step 1: Tes gagal**: dosen membuat pengajuan sehari penuh dan rentang slot 2–3 → tersimpan atas namanya; tanggal kemarin ditolak validasi; slot akhir < awal ditolak; dosen A tidak melihat atau menghapus milik dosen B; dosen tidak bisa menghapus baris yang tanggalnya sudah lewat; DBS melihat semua dan membuat atas nama dosen lain; mahasiswa tidak bisa mengakses.
- [ ] **Step 2: Jalankan** → FAIL.
- [ ] **Step 3: Implementasi** mengikuti pola `ExamApplicationResource` (akses per panel) dan mendaftarkannya di tiga panel.
- [ ] **Step 4: Jalankan** → PASS.
- [ ] **Step 5: Commit** `feat(jadwal): pengajuan dosen tidak menguji`.

---

### Task 8: Halaman penyusun jadwal

**Files:**
- Create: `app/Filament/Dbs/Pages/SchedulePlanner.php`, `resources/views/filament/dbs/pages/schedule-planner.blade.php`
- Modify: `app/Providers/Filament/AdminPanelProvider.php` (`->pages([...])`; panel DBS menemukannya lewat `discoverPages`)
- Test: `tests/Feature/SchedulePlannerPageTest.php`

**Interfaces:**
- Consumes: `ExamScheduleBoardBuilder`, `ExamPlanService`, `SintesysScheduleRefresher`, `ExamSlots`.
- Produces: Livewire page `SchedulePlanner` dengan properti publik `string $date` (default hari ini) dan metode:
  - `static canAccess(): bool` — izin `access exam/schedule-planner` atau role `admin`.
  - `waitingApplications(): Collection` — `ExamApplication` yang belum terhubung, urut `created_at`, memuat `student` dan `examType`.
  - `previewPlacement(int $applicationId, int $slot, ?string $room, array $dosen): array{red: array<int,string>, yellow: array<int,string>, warnings: array<int,string>}` — pesan satu baris per bentrok (mis. `"SAT juga menguji 07.00 - 08.00 di Ruang 2, dari Sintesys"`), dari `ExamPlanService::conflictsFor`.
  - `savePlacement(int $applicationId, int $slot, ?string $room, array $dosen, array $online = [], bool $confirmed = false): void` — bila ada merah dan `$confirmed` false, tidak menyimpan dan mengirim notifikasi minta konfirmasi; selain itu memanggil `ExamPlanService::place`.
  - `clearPlan(int $applicationId): void`.
  - `refreshFromSintesys(): void` — memanggil `SintesysScheduleRefresher::refresh($this->date)`; kegagalan ditampilkan sebagai notifikasi, bukan error.
  - Tampilan: pemilih tanggal; baris status kesegaran ("ditarik <waktu>" / "data Sintesys terakhir ditarik <waktu>" / "belum pernah ditarik"); grid slot × ruang dikonfigurasi + kolom "Daring" + kolom "ruang lain" + baris "di luar slot" bila ada; sel merah/kuning/biasa dan rencana bertanda khusus; entri `movedInSintesys` dicoret dengan keterangan; dosen berhalangan ditandai pada pemilih dosen.

- [ ] **Step 1: Tes gagal** (Livewire, panel `dbs`, user ber-role `dbs`): `savePlacement` dengan `room` null dan `online` berisi menyimpan rencana daring dan muncul di kolom Daring; memilih Daring tanpa tautan memberi peringatan (bukan penolakan); halaman terbuka untuk `dbs` dan `admin`, ditolak untuk `dosen` dan `mahasiswa`; `waitingApplications` tidak memuat yang sudah terhubung; `savePlacement` tanpa bentrok menyimpan rencana; dengan bentrok merah dan `confirmed=false` tidak menyimpan, dengan `confirmed=true` menyimpan; bentrok kuning (tanggal usang) menyimpan tanpa konfirmasi; `previewPlacement` menyebut dosen, slot, ruang, dan "dari Sintesys" untuk bentrok Sintesys; `clearPlan` mengosongkan; `refreshFromSintesys` dengan `Http::fake` memperbarui kesegaran, dan dengan respons 500 tidak melempar.
- [ ] **Step 2: Jalankan** → FAIL.
- [ ] **Step 3: Implementasi** halaman dan view mengikuti pola halaman Filament yang ada (mis. `RegistrasiUjian` dan view-nya); tidak ada logika bentrok di view.
- [ ] **Step 4: Jalankan** → PASS.
- [ ] **Step 5: Commit** `feat(jadwal): halaman penyusun jadwal dengan grid dan tanda bentrok`.

---

### Task 9: Ekspor untuk Sintesys

**Files:**
- Create: `app/Services/Examination/ExamPlanExport.php`
- Modify: `app/Filament/Dbs/Pages/SchedulePlanner.php` + view (aksi "Salin untuk Sintesys")
- Test: `tests/Feature/ExamPlanExportTest.php`

**Interfaces:**
- Consumes: `ExamScheduleBoardBuilder::build`.
- Produces: `ExamPlanExport::text(string $date): string` — pertama blok status (satu baris kesegaran Sintesys, lalu satu baris per bentrok/peringatan pada tanggal itu, atau `Tidak ada bentrok.`), baris kosong, lalu satu baris per rencana aktif urut slot lalu ruang, kolom dipisah tab: nama, NPM, jenis ujian, slot (label), ruang, kode dosen `examiner1`…`guide2` (`users.initial`; kosong bila dosen tak punya `initial`). Halaman menampilkan teks itu di modal dengan tombol salin.

- [ ] **Step 1: Tes gagal**: dua rencana pada tanggal itu muncul urut slot; rencana tanggal lain dan yang sudah terhubung tidak muncul; bila ada bentrok, barisnya tampil sebelum daftar; tanpa bentrok tertulis `Tidak ada bentrok.`; status kesegaran muncul (`belum pernah ditarik` bila tak tercatat).
- [ ] **Step 2: Jalankan** → FAIL.
- [ ] **Step 3: Implementasi**.
- [ ] **Step 4: Jalankan** → PASS.
- [ ] **Step 5: Commit** `feat(jadwal): ekspor rencana jadwal beserta ringkasan bentrok`.

---

### Task 10: Pesan WhatsApp (mahasiswa dan grup dosen)

**Files:**
- Create: `app/Support/ExamWhatsappMessageData.php`, `app/Services/Examination/LecturerExamAnnouncement.php`
- Modify: `app/Support/ExamRegistrationWhatsappLinks.php`, `app/Filament/Dbs/Pages/SchedulePlanner.php` + view
- Test: `tests/Feature/ExamWhatsappMessageTest.php`, `tests/Feature/LecturerExamAnnouncementTest.php`; tambah ke `SchedulePlannerPageTest.php`

**Interfaces:**
- Produces:
  - `ExamWhatsappMessageData` (readonly): `string $studentName`, `string $examTypeName`, `?Carbon $date`, `string $timeLabel`, `bool $online` (true bila `onlineLink` terisi), `?string $phone`, `?string $scheduleLink`, `?string $onlineLink`, `?string $onlineUser`, `?string $onlinePassword`; `static fromRegistration(ExamRegistration): self` (jam `H:i` seperti sekarang) dan `static fromPlan(ExamApplication): self` (jam = `ExamSlots::label(plan_slot)`; data daring dari `plan_online_*`).
  - `ExamRegistrationWhatsappLinks`: tambah `inviteMessageFor(ExamWhatsappMessageData): string`, `ralatMessageFor(ExamWhatsappMessageData): string`, `inviteUrlFor(ExamWhatsappMessageData): ?string`, `ralatUrlFor(ExamWhatsappMessageData): ?string`; `inviteMessage/ralatMessage/inviteUrl/ralatUrl(ExamRegistration)` yang lama tetap ada dan mendelegasikan lewat `fromRegistration` dengan keluaran identik byte demi byte.
  - `LecturerExamAnnouncement::text(string $date): string`, format dan sumber seperti bagian "Rekap untuk grup dosen" di spesifikasi.

- [ ] **Step 1: Tes gagal** `ExamWhatsappMessageTest`: pesan undangan dan ralat untuk `ExamRegistration` (LURING, dan DARING dengan `online_link`) sama persis dengan keluaran sebelum refactor (simpan string emas dari keluaran saat ini); `fromPlan` tanpa tautan daring memuat `pukul *07.00 - 08.00 WIB*` dan `LURING`; dengan `plan_online_link`/`plan_online_user`/`plan_online_password` memuat `DARING (link ujian di bawah pesan ini)` dan baris penutup `meeting id: …`, `passcode: …`, `link_zoom: …` (undangan dan ralat); `inviteUrlFor` memberi `https://api.whatsapp.com/send/?phone=62…` dan `null` bila nomor kosong.
- [ ] **Step 2: Tes gagal** `LecturerExamAnnouncementTest`: dengan dua ujian pada `2026-12-14` (satu rencana, satu Sintesys) keluarannya memuat judul `*Jadwal Menguji pada Hari Senin (14 Desember 2026)*`, blok dosen urut `initial`, baris `(R1-07.00) ALIFA NUR RENITA (ketua)` untuk penguji 1, `(Daring-07.00) …` untuk ujian tanpa ruang, `(P1)`/`(P2)` untuk pembimbing, tanpa tanda untuk penguji biasa, baris urut jam; entri `movedInSintesys` dan rencana yang sudah terhubung tidak muncul; dosen tanpa ujian tidak muncul; daftar `@` memakai dua kata tanpa gelar (`Dr. Hetty Patmawati, S.Pd., M.Pd` → `@Hetty Patmawati`, `Dr. Sri Tirto Madawistama, S.Pd., M.Pd.` → `@Sri Tirto`); tanggal tanpa ujian menghasilkan pesan "Tidak ada jadwal menguji" tanpa daftar.
- [ ] **Step 3: Tes halaman**: tiap rencana di `SchedulePlanner` punya URL undangan dan ralat (null bila mahasiswa tanpa nomor); aksi "Salin pesan grup dosen" mengembalikan teks `LecturerExamAnnouncement::text($this->date)`.
- [ ] **Step 4: Jalankan** `--filter=ExamWhatsappMessageTest|LecturerExamAnnouncementTest|SchedulePlannerPageTest` → FAIL.
- [ ] **Step 5: Implementasi**: pindahkan isi teks ke metode `...For(data)` tanpa mengubah satu karakter pun; metode lama membungkusnya. Pengumuman dosen memakai `ExamScheduleBoardBuilder::build` sebagai sumber. Halaman: tombol "Undangan" dan "Ralat" per baris rencana, dan modal "Pesan grup dosen" dengan tombol salin.
- [ ] **Step 6: Jalankan** `--filter=Whatsapp|Announcement|SchedulePlanner|ExamRegistration` → PASS.
- [ ] **Step 7: Commit** `feat(jadwal): pesan WhatsApp mahasiswa dan rekap grup dosen dari jadwal`.

---

### Task 11: Verifikasi akhir

- [ ] **Step 1:** Jalankan seluruh suite: `php artisan test`. Harus PASS tanpa regresi (khususnya `Sintesys*` dan `ExamRegistration*`).
- [ ] **Step 2:** Jalankan `php artisan migrate --pretend` dan pastikan tiga migrasi baru valid; catat untuk rilis: `migrate` lalu `db:seed --class=ExamSchedulePermissionDeltaSeeder`.
- [ ] **Step 3:** Perbarui status spesifikasi menjadi "diimplementasikan, belum dirilis" dan commit `docs(jadwal): tandai penyusun jadwal diimplementasikan`.

---

## Self-Review

- **Cakupan spesifikasi:** slot/ruang di konfigurasi (T1); kolom rencana, pengajuan, kesegaran, izin (T2); catatan kesegaran dan hook importer (T3); aturan bentrok dua tingkat, jam di luar slot, ruang lain, peran ganda (T4); siklus rencana dan pendaftaran terhubung (T5); tombol segarkan dan "sudah dipindah" (T6); pengajuan dosen dan pengelolaan DBS (T7); halaman, dialog simpan, konfirmasi merah, status kesegaran (T8); ekspor dengan ringkasan (T9); pesan WhatsApp mahasiswa dan rekap grup dosen (T10). Tidak ada celah.
- **Konsistensi tipe:** `ScheduleEntry`, `ScheduleConflict`, `detect(...)`, `build(...)`, `conflictsFor(...)`, `place(...)`, dan `refresh(...)` dipakai dengan tanda tangan yang sama di Task 4–9.
- **Proporsi:** rencana berisi tanda tangan, nilai spesifikasi, dan nama tes; badan fungsi diserahkan ke implementer.
