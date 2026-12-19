# Penyusun jadwal ujian dengan deteksi bentrok — desain

Tanggal: 2026-12-18 · Status: diimplementasikan, belum dirilis

## Maksud dan alasan

Pengelola DBS menyusun jadwal ujian di spreadsheet (`P_` untuk draf jadwal,
`C_5` untuk melihat dosen dan ruang yang bentrok, `D_` untuk riwayat mahasiswa)
sebelum menginputnya ke Sintesys. Bagian yang paling memakan waktu adalah
memastikan tidak ada dosen atau ruang yang bentrok. Dosen yang berhalangan
dikumpulkan lewat Google Form berisi teks bebas yang harus diterjemahkan manual.

Fitur ini memindahkan penyusunan jadwal dan pemeriksaan bentrok ke DBS:
pendaftaran mahasiswa (`exam_applications`) yang menunggu jadwal ditempatkan ke
grid tanggal × slot × ruang, bentrok langsung ditandai merah, dan dosen
mengajukan sendiri waktu "tidak menguji" secara terstruktur.

**Sintesys tetap sumber resmi jadwal.** Jadwal di DBS hanya rencana. Ujian resmi
tetap diinput ke Sintesys oleh pengelola, lalu masuk ke `exam_registrations`
lewat sinkronisasi yang sudah ada.

## Sasaran

- Halaman penyusun jadwal di panel DBS: pilih tanggal, lihat grid slot × ruang
  seperti `C_5`, tempatkan pendaftaran ke sebuah sel, pilih lima dosen.
- Grid memuat tiga sumber: ujian resmi (`exam_registrations`), rencana jadwal
  (`exam_applications`), dan waktu "tidak menguji" dosen.
- Bentrok ditandai merah dengan keterangan siapa atau apa yang bentrok.
- Dosen mengajukan "tidak menguji" per tanggal dan slot (atau sehari penuh) di
  panel dosen.
- Rencana yang sudah ditempatkan bisa disalin atau diekspor untuk membantu
  menginput ke Sintesys.
- Pesan WhatsApp dari jadwal: pesan undangan dan ralat per mahasiswa (seperti
  kolom `INVITE` dan `RALAT` di tab `jadwal`), dan pesan rekap untuk grup WA dosen
  (seperti tab `dsn`), tersedia langsung dari halaman penyusun.

## Bukan sasaran

- Pola berulang mingguan (kuliah SIMAK, PPG). Pengelola prodi menginputnya manual
  dari Sintesys, jadi ditunda.
- Mengirim jadwal ke Sintesys, atau menggantikan Sintesys.
- Mengimpor isi Google Form lama (`Form Responses 1`) atau tab `tidak_menguji`.
- Riwayat ujian mahasiswa seperti `D_`. Itu fitur terpisah.
- Beberapa skenario rencana per pendaftaran. Satu pendaftaran punya satu rencana
  aktif.
- Penjadwalan otomatis (sistem memilihkan slot atau dosen).

## Gagal bila

- Rencana di DBS berbeda dari Sintesys tanpa terlihat, sehingga pengelola
  mengira jadwal sudah resmi.
- Bentrok lolos tak terdeteksi (dosen dobel, ruang dobel, atau dosen yang sudah
  menandai berhalangan).
- Dosen harus mengetik jam bebas sehingga datanya tak bisa dicocokkan dengan slot.

## Aturan bentrok

Bentrok bila, pada tanggal dan slot yang sama:

1. **Dosen dobel:** seorang dosen (penguji 1–3 atau pembimbing 1–2) ada di dua
   ujian berbeda, di ruang mana pun. Pembimbing dihitung karena hadir di ujian.
2. **Ruang dobel:** dua ujian memakai ruang yang sama. Hanya dihitung bila
   keduanya punya ruang; ujian daring tanpa ruang tidak bentrok ruang, tetapi
   dosennya tetap diperiksa.
3. **Dosen berhalangan:** dosen ditempatkan pada slot (atau hari) yang ia tandai
   "tidak menguji".

**Tingkat bentrok dengan ujian tarikan Sintesys mengikuti kesegaran data.**
Jadwal di `exam_registrations` berasal dari tarikan Sintesys dan bisa berubah
(dipindah, dibatalkan, atau dihapus sinkronisasi). Ia tetap dipakai, tetapi
bobotnya ditentukan oleh kapan tanggal itu terakhir ditarik:

- **Segar (ditarik dalam 24 jam terakhir, bisa dikonfigurasi):** bentrok dengan
  ujian Sintesys dihitung merah, sama seperti bentrok rencana.
- **Usang atau belum pernah ditarik:** bentrok dengan ujian Sintesys kuning
  (peringatan), dengan keterangan "data Sintesys terakhir ditarik <waktu>" atau
  "belum pernah ditarik". Tidak memicu konfirmasi wajib saat menyimpan.
- **Selalu merah:** rencana lawan rencana, dan rencana lawan "tidak menguji".
  Itu data yang dipegang DBS sendiri.

Kesegaran dicatat per tanggal: setiap penarikan Sintesys yang berhasil (sinkron
biasa maupun tombol segarkan) mencatat waktu untuk setiap tanggal dalam rentang
yang ditarik.

Satu ujian memakai satu slot (sesuai `P_` dan `C_5`). Bentrok dihitung dari
irisan waktu sebenarnya antara slot dan jam ujian.

## Rancangan

### Slot dan ruang

Konfigurasi di `config/` (bukan kode keras): daftar slot (awal dan akhir,
mengikuti `C_5`: `07.00–08.00`, `08.05–09.05`, `09.10–10.10`, `10.15–11.15`,
`11.20–12.20`, dan seterusnya, durasi 60 menit dengan jeda 5 menit) dan jumlah
ruang. Form ruang di panel DBS saat ini menawarkan `Ruang Ujian 1–10`
(`exam_registrations.room` bertipe string); grid memakai ruang yang
dikonfigurasi, awalnya 4.

`exam_registrations.exam_time` hanya menyimpan jam mulai. Sebuah ujian dicocokkan
ke slot lewat jam mulai yang sama persis. Ujian dengan jam di luar slot
dikonfigurasi tetap ditampilkan di slot yang memuat jam mulainya dan diberi tanda
"jam di luar slot". Bila jam mulainya jatuh di luar semua slot, ia tampil di
baris tambahan "di luar slot" supaya tidak hilang dari pemeriksaan.
Ujian resmi dengan ruang di luar yang dikonfigurasi (mis. ruang 5–10 atau teks
lain) tampil di kolom tambahan "ruang lain", dan tetap ikut bentrok dosen.

### Data baru

- **Rencana jadwal** disimpan sebagai kolom di `exam_applications`:
  `plan_date`, `plan_slot` (indeks slot), `plan_room` (nullable; kosong untuk
  ujian daring), `plan_online_link`, `plan_online_user` (meeting id),
  `plan_online_password` (passcode), dan lima kolom dosen
  (`plan_examiner1_id`–`plan_examiner3_id`, `plan_guide1_id`, `plan_guide2_id`,
  semuanya nullable, foreign key ke `users`). Tiap pendaftaran punya satu
  rencana aktif.
- **Catatan kesegaran tarikan Sintesys:** per tanggal, waktu penarikan berhasil
  terakhir (tabel kecil, mis. `sintesys_sync_dates`: `date`, `synced_at`).
  Diisi oleh importer yang sudah ada dan oleh tombol segarkan.
- **`examiner_unavailabilities`:** `user_id` (dosen), `date`, `slot_from`,
  `slot_to` (kosong berarti sehari penuh), `note` (opsional), timestamps.
  Dosen hanya mengelola miliknya sendiri.

### Halaman penyusun jadwal (panel DBS)

- Pemilih tanggal di atas, grid slot (baris) × ruang (kolom) di bawahnya, dan
  daftar pendaftaran yang menunggu jadwal di samping.
- Sel berisi nama mahasiswa, jenis ujian, dan kode dosen. Ujian resmi tampil
  biasa, rencana diberi tanda khusus, sel bentrok berlatar merah dengan keterangan.
- Menempatkan: pilih pendaftaran, pilih sel, pilih lima dosen (daftar dosen
  menandai yang berhalangan atau sudah terpakai di slot itu), simpan. Memindah
  atau menghapus rencana dari sel yang sama.
- Bentrok dihitung ulang setiap perubahan. Rencana yang bentrok tetap bisa
  disimpan (pengelola bisa sengaja menerimanya), tetapi tetap ditandai.
- Tombol salin atau ekspor daftar rencana pada satu tanggal (nama, NPM, jenis
  ujian, slot, ruang, kode dosen) untuk diinput ke Sintesys. Sebelum itu, semua
  bentrok dan peringatan pada tanggal tersebut dicetak di atas daftar, beserta
  status kesegaran data Sintesys.
- **Tombol "Segarkan dari Sintesys"** untuk tanggal yang sedang dilihat. Memakai
  langkah pratinjau importer yang hanya membaca dan tidak menyimpan, lalu
  memperbarui grid dan mencatat tanggal itu sebagai segar. Ujian lokal pada
  tanggal itu yang tidak lagi ada di Sintesys ditandai "sudah dipindah di
  Sintesys"; penghapusannya tetap oleh sinkronisasi biasa.
- **Ringkasan saat menyimpan:** dialog simpan menyebut tiap bentrok dalam satu
  baris (mis. "SAT juga menguji 07.00 di Ruang 2, dari Sintesys"), termasuk yang
  kuning, supaya tidak terlewat meski tidak ada konfirmasi wajib.
- Bagian atas halaman menampilkan kesegaran data Sintesys untuk tanggal yang
  dipilih.
- Izin akses mengikuti panel DBS yang ada (`access exam/registration/lists`).

### Pesan WhatsApp

- **Per mahasiswa (undangan dan ralat).** Tiap baris rencana di halaman punya
  tombol "Undangan" dan "Ralat" yang membuka WhatsApp ke nomor mahasiswa
  (`users.phone`) dengan teks yang sama dengan pesan yang sudah ada di
  `ExamRegistrationWhatsappLinks` untuk ujian resmi. Teks yang dipakai ujian resmi
  tidak diubah. Untuk rencana, jam ditulis sebagai rentang slot (mis.
  `07.00 - 08.00`, seperti di tab `jadwal`). Mode mengikuti rencana: LURING bila
  tautan daring kosong; DARING (dengan tulisan "link ujian di bawah pesan ini")
  bila terisi, dan pesan ditutup baris `meeting id:`, `passcode:`, `link_zoom:`
  seperti rumus kolom `INVITE`/`RALAT` di sheet. Tombol yang sama tetap tersedia
  di ujian resmi setelah masuk dari Sintesys. Tautan jadwal di pesan ralat
  memakai aturan yang sudah ada (`schedule_link` bila ada, jika tidak tautan
  bawaan), yang setara dengan `tgl_ujian` di sheet karena isinya sama.
- **Ujian daring.** Saat menempatkan, pengelola memilih ruang atau "Daring". Bila
  daring, isi tautan ujian, meeting id, dan passcode (semuanya bisa menyusul;
  tanpa tautan pesan tetap dianggap LURING, jadi form memperingatkan bila
  "Daring" dipilih tanpa tautan). Ujian daring tampil di kolom "Daring" pada grid.
- **Rekap untuk grup dosen.** Aksi "Salin pesan grup dosen" menghasilkan teks
  seperti tab `dsn`, untuk tanggal yang dipilih: judul
  `*Jadwal Menguji pada Hari <Senin (14 Desember 2026)>*`, tautan jadwal, lalu
  per dosen (urut kode dosen) nama bergelar dan satu baris per ujian:
  `(R<ruang>-<jam mulai>) <NAMA MAHASISWA> (<peran>)` urut jam
  (ujian tanpa ruang, yaitu daring: `(Daring-<jam mulai>)`). Peran: `ketua`
  bila dosen itu ketua penguji, `P1`/`P2` untuk pembimbing, kosong untuk penguji
  biasa. Di akhir, daftar `@<dua kata nama tanpa gelar>` untuk tiap dosen yang
  tampil. Sumbernya rencana aktif dan ujian tarikan Sintesys pada tanggal itu
  (tanpa yang ditandai "sudah dipindah di Sintesys"), tanpa duplikat.

### Siklus rencana

- Saat ujian resmi dibuat dan `ExamApplicationLinker` menghubungkannya, rencana
  pada pendaftaran itu tidak lagi dihitung sebagai rencana (ujian resminya yang
  dihitung). Kolom rencana dibiarkan sebagai catatan, tidak dihapus.
- Pendaftaran yang sudah terhubung tidak bisa ditempatkan ulang di halaman ini.

### Pengajuan "tidak menguji" (panel dosen)

Halaman baru di panel dosen: dosen memilih tanggal dan slot awal dan akhir
(atau sehari penuh) dan catatan opsional, melihat daftar miliknya, dan
menghapus yang belum lewat. Tanggal lampau tidak bisa diajukan. DBS bisa
melihat semua pengajuan dan mengelolanya atas nama dosen, termasuk menginput
pola berulang secara manual selama pola mingguan belum ada.

## Pendekatan yang dipertimbangkan

- **A. Halaman penyusun jadwal di DBS, rencana di kolom `exam_applications` —
  dipilih.** Seluruh pekerjaan `P_` dan `C_5` pindah ke satu tempat, dan bentrok
  antar-rencana ikut terdeteksi.
- **B. Hanya pemeriksa bentrok, penyusunan tetap di spreadsheet.** Lebih kecil,
  tetapi rencana yang baru disusun tidak ikut diperiksa. Ditolak.
- **C. Rencana di tabel terpisah dengan riwayat versi.** Berguna untuk beberapa
  skenario sekaligus, berlebihan sekarang. Ditolak.

## Keputusan saya (belum Anda setujui secara eksplisit)

- Pembimbing dihitung dalam bentrok dosen (seperti pemeriksaan di `D_`).
- Rencana bentrok, termasuk menempatkan dosen yang berhalangan, tetap boleh
  disimpan; bentrok merah memicu konfirmasi sebelum menyimpan, bentrok kuning
  tidak. Ambang segar 24 jam, dikonfigurasi di `config/`.
- Satu ujian = satu slot. Slot dan jumlah ruang di konfigurasi, awalnya mengikuti
  `C_5`.
- Dosen yang berperan ganda pada satu ujian diberi peringatan, tidak diblokir.
- Ruang di luar konfigurasi tampil di kolom "ruang lain".
- Rencana lampau yang tak pernah terhubung ke ujian resmi tidak dihapus otomatis;
  ia hanya tampil pada tanggalnya sendiri, dan ada aksi "hapus rencana".
- Tidak ada notifikasi ke dosen. Grid memuat satu tanggal sekali tampil.
- Izin baru: `access exam/schedule-planner` (panel DBS dan admin) dan
  `manage exam unavailability` (dosen, untuk miliknya). DBS mengelola semua
  pengajuan lewat izin pertama. Seeder delta idempoten seperti
  `ExamRegistrationPermissionDeltaSeeder`.
- Ketua penguji pada rencana adalah penguji 1 (sama dengan default importer
  Sintesys dan kolom `ketua` di `P_`/`jadwal`), jadi tidak ada kolom ketua baru.
- Nama untuk `@` mention diambil dua kata pertama setelah gelar dibuang
  (gelar di depan seperti `Dr.`/`Dra.` dan semua setelah koma pertama); hasilnya
  cocok dengan daftar di tab `dsn`. Dosen dengan nama satu kata memakai satu kata.
- Mode pesan mahasiswa dari rencana mengikuti tautan daring pada rencana (kosong
  = LURING); kode dosen memakai `users.initial`.
- Ujian daring tidak wajib ruang dan tidak menimbulkan bentrok ruang.
- Tab `jadwal` kolom AB (pengingat "Pembukaan Sidang" untuk Sidang Skripsi, pukul
  07.00 di Gedung C) tidak termasuk: pendaftaran Sidang Skripsi belum ada di DBS.
- Tanggal "hari ini" memakai zona waktu aplikasi (Asia/Jakarta); hari ini masih
  boleh diajukan, tanggal sebelumnya tidak.

## Diserahkan ke pembangun

- Bentuk halaman (komponen Filament atau Livewire), gaya grid, dan cara
  menampilkan keterangan bentrok.
- Nama kolom, tabel, izin, dan rute, mengikuti pola panel yang ada.
- Format ekspor (teks salin atau berkas).
- Tes: bentrok dosen, ruang, berhalangan, jam di luar slot, dan siklus rencana
  setelah ujian resmi dibuat.
