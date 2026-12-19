# Pemeriksaan similaritas dan publikasi di DBS — desain

Tanggal: 2026-12-19 · Status: diimplementasikan, belum dirilis

## Maksud dan alasan

Pemeriksaan similaritas (Turnitin) dan publikasi (LoA dan bukti korespondensi)
sekarang berjalan lewat Google Form, email, dan beberapa spreadsheet. Pekerjaan
yang paling memakan waktu adalah bolak-balik membaca email dan sheet untuk
mengambil berkas yang akan diperiksa, lalu membuat folder untuk hasil Turnitin.
Mahasiswa pun harus mencari form sendiri.

Fitur ini memindahkan seluruh alur ke DBS:

- Mahasiswa login ke DBS dan hanya melihat tagihannya (unggah bahan, revisi,
  dan seterusnya).
- Petugas membuka **satu halaman per mahasiswa** berisi semua berkas dengan
  tombol pratinjau dan unduh, dan folder hasil Turnitin tepat di samping
  berkas yang diunduhnya.
- Surat keterangan dan permintaan revisi menjadi **halaman HTML publik** yang
  mudah dibagikan lewat WA, tanpa penomoran manual dan tanpa Microsoft Word.

Panduan kerja yang diganti: spreadsheet "Job List DBS" (bagian SIMILARITAS,
PUBLIKASI, dan PENGELUARAN SURAT KETERANGAN).

## Sasaran

- Tagihan similaritas dan publikasi muncul bersamaan di akun mahasiswa setelah
  seminar hasil (ujian Seminar Hasil sudah dilaksanakan).
- Mahasiswa mengunggah berkas ke Shared Drive yang sama dengan pendaftaran
  ujian, dengan struktur folder yang sama. Berkas yang diminta revisi bisa
  diganti sebagian tanpa mengunggah ulang semuanya.
- Ketua DBS menugaskan anggota DBS sebagai petugas. Anggota hanya melihat
  tugasnya sendiri.
- Petugas similaritas memeriksa di Turnitin (manual, di luar DBS), lalu
  mengunggah laporan hasil tiap bab lewat DBS ke folder khusus yang dibuat
  otomatis dan mengisi persentase per bab.
- Petugas publikasi memeriksa LoA dan bukti korespondensi dan memutuskan sah
  atau revisi.
- Hasil berupa halaman HTML publik: surat keterangan bernomor (pengesahan)
  atau halaman permintaan revisi, untuk similaritas maupun publikasi.
- Seluruh perubahan status tercatat (siapa, kapan).

## Bukan sasaran

- Menjalankan atau mengotomatiskan Turnitin, dan menyimpan akun atau kata sandi
  Turnitin. Pemeriksaan tetap manual di laman Turnitin.
- Memindahkan data lama dari spreadsheet rekap ("Plagiat", "Publikasi", dan
  sheet nomor surat). Sheet lama menjadi arsip.
- Unduh PDF surat (dompdf sudah terpasang, bisa menyusul) dan QR keaslian
  (butuh pustaka baru, menyusul).
- Pantauan hanya-baca untuk `kajur` dan `dbs`.
- Pengiriman WhatsApp otomatis lewat API. WA tetap lewat tautan sekali klik
  yang dikirim manusia (seperti undangan ujian).
- Notifikasi di dalam aplikasi dan email. Mahasiswa tetap melihat status
  terbaru di halaman Tagihan; keduanya bisa menyusul.
- Akses Drive per petugas. Petugas tidak perlu membuka atau mengelola folder
  Drive: semua unggahan lewat DBS.
- Mengunggah langsung dari browser ke Drive, dan menyimpan berkas di server DBS.

## Gagal bila

- Mahasiswa mengira berkas terkirim padahal belum masuk Drive.
- Petugas menyatakan "memenuhi" padahal hasil Turnitin belum disimpan di folder.
- Nomor surat ganda atau melompat, atau dua surat berbagi nomor.
- Tautan surat publik bisa ditebak, atau memuat data pribadi di luar yang
  memang tercetak di surat kertas (nama, NIM, prodi, judul skripsi, hasil).
- Anggota DBS bisa melihat tugas orang lain, atau role `dbs` yang sudah ada
  ikut terbuka ke halaman baru.
- Petugas diberi tugas memeriksa mahasiswa yang dibimbing atau diujinya sendiri.

## Kendala

- Berjalan di atas fitur unggah berkas pendaftaran (`DriveUploader`,
  `GoogleDriveUploader`, `ExamApplication`). Kode itu ada di cabang
  `feat/config-berkas-drive` dan harus masuk lebih dulu atau bersamaan.
- Akun robot (service account) memuat dan membuat folder di Shared Drive. Tidak
  ada akun pribadi di jalur unggah.
- Deploy otomatis hanya menjalankan `migrate --force`. Role dan izin baru harus
  dipasang oleh migrasi (idempoten), bukan seeder manual. (Pelajaran dari
  penyusun jadwal.)
- Tes memakai `FakeDriveUploader`, tidak memanggil Google sungguhan.
- Tes dijalankan di Docker: `docker exec dbs-php php artisan test`.
- Zona waktu aplikasi Asia/Jakarta untuk semua tanggal dan nomor tahun surat.

## Pendekatan yang dipertimbangkan

- **A. Fitur baru dengan tabel sendiri dan panel baru — dipilih.** Tabel
  `thesis_checks`, `thesis_check_rounds`, `clearance_letters`. Memakai ulang
  `DriveUploader`. Cocok karena pemeriksaan punya putaran revisi, hasil per bab,
  dan penugasan yang tidak dimiliki pendaftaran.
- **B. Memperluas `exam_applications` — ditolak.** Tabel itu untuk pendaftaran
  sekali jalan. Rancangan pendaftaran sendiri memisahkannya dari data ujian.
- **C. Hanya membaca sheet yang sama — ditolak.** Tidak menghilangkan
  bolak-balik membaca email dan mengunggah.

## Rancangan

### Role, izin, dan panel

| Role | Boleh |
|---|---|
| `ketua dbs` (baru) | Melihat semua pemeriksaan, menugaskan dan memindahkan petugas, menerbitkan surat, penanda tangan surat |
| `anggota dbs` (baru) | Hanya tugas yang ditugaskan kepadanya: membuka berkas, mengisi hasil, meminta revisi (menerbitkan halaman revisi dan memberi tahu mahasiswa sendiri), menyatakan memenuhi/sah (diteruskan ke ketua untuk surat) |
| `mahasiswa` (ada) | Halaman "Tagihan" miliknya |
| `admin` (ada) | Semua, termasuk memberi role |

- Role `dbs` yang ada hanya untuk urusan ujian (pendaftaran dan penyusun
  jadwal) dan tidak diubah. `ketua dbs` dan `anggota dbs` khusus pemeriksaan
  dan tidak mendapat izin penjadwalan; sebaliknya `dbs` tidak mendapat izin
  pemeriksaan. Satu orang yang memerlukan keduanya diberi dua role.
- Satu panel baru `pemeriksaan` untuk `ketua dbs`, `anggota dbs`, dan `admin`;
  halaman dibatasi lewat izin. Role `dbs`, `kajur`, `dosen` tidak mendapat
  akses. Halaman Tagihan ada di panel mahasiswa.
- Izin terpisah untuk: melihat semua, menugaskan, mengerjakan tugas sendiri,
  menerbitkan surat, melihat tagihan sendiri. Penerbitan surat berupa izin,
  jadi bisa diberikan ke orang lain tanpa role baru.
- Role dan izin dipasang oleh migrasi idempoten (tanpa melucuti izin yang
  diberikan manual), mengikuti `ExamSchedulePermissionDeltaSeeder`.
- Anggota tidak bisa ditugaskan memeriksa mahasiswa yang ia bimbing atau uji
  (data dari `guide_examiners` dan penguji ujian); sistem menolak dengan pesan
  jelas. Ini panggilan saya.

### Syarat tagihan muncul

Mahasiswa berangkatan **2020 atau lebih baru** (batas angkatan di konfigurasi,
awalnya 2020) dan punya `ExamRegistration` jenis Seminar Hasil (`exam_type_id`
2) dengan tanggal ujian sudah lewat (zona Asia/Jakarta). Tidak memakai
`pass_exam` karena nilai bisa terlambat diisi. Tidak ada pembukaan tagihan
manual; pengecualian di luar aturan ini bukan bagian fitur. Similaritas dan publikasi muncul bersamaan,
dan keduanya tidak saling mensyaratkan. Baris `thesis_checks` dibuat saat
mahasiswa pertama kali mengajukan.

### Data

- `thesis_checks`: mahasiswa (`user_id`), jenis (`similarity` | `publication`),
  status, petugas (`assignee_id`), `assigned_by`, `assigned_at`. Unik
  `(user_id, jenis)`.
- `thesis_check_rounds`: `thesis_check_id`, `round` (ajuan ke-n), `files`
  (JSON seperti `exam_applications.files`: `{kode: {url, drive_file_id,
  uploaded_at}}`), `meta` (JSON: data jurnal untuk publikasi), `results` (JSON:
  persentase per bab untuk similaritas), `decision`, `note`, `folder_ids`
  (folder Drive ronde ini), `decided_by`, `decided_at`.
- `clearance_letters`: `thesis_check_id`, `round_id`, jenis, tahun, `number`
  (urut per jenis per tahun), nomor lengkap, `token` acak, `snapshot` (JSON:
  nama, NIM, prodi, jenjang, judul skripsi, tabel hasil, nama petugas, nama
  penanda tangan, tautan lampiran, tanggal), `issued_by`, `issued_at`,
  `revoked_at`. Unik `(jenis, tahun, number)`.
- Penanda tangan: nama bergelar pemegang role `ketua dbs` dan tulisan "Ketua
  DBS" (sesuai templat, tanpa NIP). Penerbitan hanya jalan bila tepat satu
  pengguna memegang role `ketua dbs`; bila nol atau lebih dari satu, penerbitan
  ditolak dengan pesan agar admin membereskannya. Snapshot membekukan nama itu.
- Halaman permintaan revisi: `thesis_check_rounds` memegang `revision_token`
  dan catatan revisi (per berkas atau per bab) untuk halaman publiknya.
- Riwayat status: tabel kecil `thesis_check_events` (siapa, kapan, dari-ke,
  catatan).
- Status: `diajukan` → `diperiksa` (sudah ada petugas) → `perlu revisi` →
  `diajukan` (ronde berikut) … → `memenuhi` → `surat terbit`.

### Berkas dan folder Drive

Memakai ulang folder induk pendaftaran. Struktur pendaftaran yang sebenarnya
(`ExamRegistrationSubmitter`) adalah `<root>/<YYYY-MM>/<NPM>/<kode>-<n>/`.
Pemeriksaan mengikutinya, tetapi bulan memakai **bulan ajuan pertama** dan
disimpan sekali di `thesis_checks` (`base_path`, `base_folder_id`) sehingga
seluruh ronde revisi berada di bawah satu folder meski berganti bulan:

- Similaritas: `<root>/<YYYY-MM>/<NPM>/similaritas-<n>/bahan/` (7 berkas:
  Bab I–V Word, skripsi lengkap PDF, lembar pengesahan PDF) dan
  `<root>/<YYYY-MM>/<NPM>/similaritas-<n>/hasil-turnitin/bab-1` … `bab-5`.
- Publikasi: `<root>/<YYYY-MM>/<NPM>/publikasi-<n>/` (LoA PDF, bukti
  korespondensi PDF).
- Word hanya untuk Bab I–V (`.doc`/`.docx`), PDF untuk lainnya; ukuran maksimum
  dari konfigurasi (mengikuti pendaftaran). Layanan unggah saat ini menulis
  `application/pdf` secara tetap; tipe harus mengikuti berkas.
- Ronde revisi memakai `<n>` baru. Petugas menandai berkas atau bab mana yang
  harus diganti saat meminta revisi; mahasiswa wajib mengganti persis yang
  ditandai, dan yang tidak ditandai dirujuk dari ronde sebelumnya (tidak
  disalin). Persentase dan folder hasil Turnitin bab yang tidak diganti ikut
  terbawa dari ronde sebelumnya; petugas hanya memeriksa ulang bab yang
  diganti. Syarat "memenuhi" berlaku pada keadaan gabungan: kelima bab punya
  persentase terakhir yang lolos dan folder hasil (di ronde mana pun) berisi
  minimal satu berkas.
- **Hasil Turnitin diunggah lewat DBS**, seperti persyaratan registrasi:
  petugas memilih satu berkas PDF laporan Turnitin untuk tiap bab di halaman
  mahasiswa, tepat di samping berkas bab yang diunduhnya. Akun robot menulisnya
  ke `hasil-turnitin/bab-<k>` (folder dibuat otomatis oleh jalur unggah yang
  sudah ada), dan tautannya disimpan di `files` ronde itu (kode `hasil_bab_<k>`).
  Satu berkas per bab; mengunggah lagi menggantikan berkas bab itu. Tidak ada
  pemberian akses Drive per orang.
- Akses tautan berkas mengikuti `GOOGLE_DRIVE_LINK_FOR_ANYONE` seperti
  pendaftaran. Pratinjau memakai tampilan pratinjau Drive dalam modal; unduh
  memakai tautan unduh Drive.

### Halaman mahasiswa "Tagihan"

Dua kartu, Similaritas dan Publikasi, masing-masing dengan status (belum
diajukan, menunggu petugas, perlu revisi, memenuhi), tombol unggah atau ganti
berkas, catatan revisi terakhir dengan tautan halaman revisi, dan tautan surat
bila terbit. Formulir publikasi: nama jurnal, tautan jurnal, level Sinta,
tahun terbit, volume, nomor, judul artikel, status akreditasi, LoA (PDF), bukti
korespondensi (PDF). Kegagalan unggah membatalkan pengajuan dengan pesan jelas
(pola sama dengan pendaftaran).

### Halaman petugas dan ketua

- Ketua: daftar semua pemeriksaan dengan filter jenis, status, petugas, dan
  angkatan; aksi tugaskan atau pindahkan petugas; aksi terbitkan surat untuk
  yang berstatus memenuhi.
- Anggota: daftar tugasnya sendiri.
- Halaman satu mahasiswa: identitas, angkatan, pembimbing (dari data DBS),
  ronde, daftar berkas dengan **Pratinjau** dan **Unduh**.
  - Similaritas: di samping tiap berkas bab ada slot **Unggah hasil Turnitin**
    (dengan tautan ke berkas yang sudah diunggah), kolom persentase yang diisi
    petugas, dan ambang per bab.
  - Publikasi: berkas LoA dan korespondensi, serta pengingat aturan angkatan 2022
    (korespondensi wajib dosen pembimbing; nama tertera atau bintang pada LoA).
- Aksi petugas: **Minta revisi** (dengan catatan) atau **Nyatakan memenuhi/sah**.

### Halaman ketua DBS

Ketua punya halaman sendiri di panel `pemeriksaan` (bukan sekadar daftar yang
sama dengan anggota), terdiri dari empat bagian:

1. **Penugasan.** Antrean pemeriksaan yang belum ada petugasnya (urut tanggal
   ajuan, dengan jenis, angkatan, dan berapa hari menunggu). Tugaskan satu atau
   banyak sekaligus ke satu anggota. Pilihan anggota menampilkan beban kerjanya
   (jumlah tugas aktif) dan menyembunyikan anggota yang bentrok kepentingan
   (pembimbing atau penguji mahasiswa itu). Pindah petugas tersedia untuk tugas
   yang masih berjalan.
2. **Pemantauan kinerja anggota.** Satu baris per anggota: tugas aktif, selesai
   dalam periode yang dipilih, rata-rata waktu dari ditugaskan sampai
   diputuskan, jumlah yang melewati batas hari tertentu (setelan, awalnya
   3 hari kerja), dan persentase yang diminta revisi. Klik satu anggota untuk
   melihat daftar tugasnya. Angka dihitung dari `thesis_check_events`, bukan
   dari penilaian subjektif.
3. **Hasil masuk (memenuhi/sah).** Hanya keputusan "memenuhi" atau "sah" dari
   anggota yang masuk ke daftar ketua, dengan ringkasan (persentase per bab atau
   keterangan publikasi, folder hasil terisi atau belum). Ketua dapat
   mengembalikannya ke anggota dengan catatan bila ada yang kurang.
4. **Surat dan pemberitahuan hasil.** Dari "Hasil masuk" ketua menekan satu
   tombol yang menerbitkan surat HTML (nomor otomatis) lalu memberi tahu
   mahasiswa. Pemberitahuan tercatat (siapa, kapan, lewat saluran apa) dan
   terlihat di riwayat. Saluran: WhatsApp saja. Tombol membuka WhatsApp dengan
pesan siap kirim berisi tautan surat atau revisi, ke nomor mahasiswa bila
diketahui (pola `ExamRegistrationWhatsappLinks`). Karena pengiriman terjadi di
WhatsApp, yang tercatat adalah penekanan tombol oleh ketua atau anggota, bukan
bukti pesan sampai.

Permintaan revisi **tidak melewati ketua**. Anggota yang meminta revisi
sekaligus menerbitkan halaman revisi dan memberi tahu mahasiswa sendiri, dan
pemberitahuan itu tercatat atas nama anggota. Ketua tetap bisa melihatnya di
pemantauan (jumlah revisi dan riwayat per tugas), hanya tidak menjadi
penghalang.

### Aturan keputusan

- **Similaritas.** Ambang per bab dari templat surat, disimpan di konfigurasi:
  Bab 1 35%, Bab 2 45%, Bab 3 35%, Bab 4 35%, Bab 5 30%. Status per bab
  dihitung otomatis dari persentase. "Nyatakan memenuhi" aktif hanya bila:
  semua persentase terisi dan di bawah atau sama dengan ambang, dan setiap bab
  punya berkas hasil Turnitin yang sudah diunggah (diperiksa dari data, tanpa
  memanggil Drive). Bila ada bab melewati ambang, satu-satunya aksi adalah
  Minta revisi.
- **Publikasi.** Keputusan sah atau revisi oleh petugas. Jenis bukti dicatat
  (`LoA` atau `Published`) dan keterangan tersusun dari data jurnal (mis.
  "LoA di <jurnal> <vol>(<no>) <bulan tahun>").

### Surat dan halaman publik

- **Penerbitan.** Ketua menerbitkan surat dari pemeriksaan berstatus memenuhi.
  Sistem mengambil nomor berikutnya dalam transaksi (kunci baris), menyusun
  `snapshot`, dan membuat token acak. Penerbitan ulang untuk ronde yang sama
  mencabut surat lama (`revoked_at`) dan membuat nomor baru; surat tidak
  dihapus.
- **Penomoran.** `NNNN/<kode>/<tahun>` dengan kode `Sim.Index/DBS/P.Mat/FKIP/UN.58`
  atau `Pub/DBS/P.Mat/FKIP/UN.58`. Urutan per jenis per tahun. Nomor awal
  ditetapkan saat peluncuran (setelan) agar melanjutkan nomor terakhir yang
  dipakai di sheet "Nomor Surat".
- **Halaman publik** `/surat/{token}`: tanpa login, tidak diindeks mesin
  pencari, berisi persis isi surat kertas (kop, nomor, data mahasiswa, tabel
  hasil bab atau keterangan publikasi, tanggal, penanda tangan, tembusan) dalam
  tampilan yang rapi saat dibuka di ponsel dan dicetak. Surat yang dicabut
  menampilkan "tidak berlaku". Tanda tangan berupa nama ketua tercetak (nama
  pemegang role `ketua dbs` saat penerbitan, tersimpan di snapshot), tanpa
  gambar tanda tangan.
- **Halaman revisi** `/revisi/{token}`: nama mahasiswa, jenis, ajuan ke-n, daftar
  catatan petugas per berkas atau bab, dan petunjuk memperbarui berkas di DBS.
  Tidak memuat NIM lengkap atau kontak.
- **Pembagian.** Tombol "Bagikan lewat WA" membuka WhatsApp dengan teks siap
  kirim berisi tautan. Bila nomor HP mahasiswa diketahui, pesan dialamatkan ke
  nomor itu (pola `ExamRegistrationWhatsappLinks`).

### Irisan pengerjaan

1. **Dasar dan sisi mahasiswa:** role, izin, migrasi pemasangan, panel,
   tabel, halaman Tagihan, unggah, folder otomatis.
2. **Sisi petugas dan ketua:** daftar, penugasan, halaman satu mahasiswa,
   pratinjau dan unduh, pemeriksaan folder, aturan keputusan, minta revisi.
3. **Surat dan halaman publik:** penomoran, penerbitan, halaman surat dan
   revisi, pembagian WA.

Tiap irisan bisa dirilis sendiri.

## Keputusan saya (belum Anda setujui secara eksplisit)

- Panel baru `pemeriksaan`, bukan memperluas panel `dbs`.
- "Memenuhi" hanya bila semua bab di bawah ambang dan semua folder terisi;
  ambang dari templat 2025 (dikonfirmasi masih berlaku oleh Anda).
- Penanda tangan surat mengikuti pemegang role `ketua dbs`; tanpa gambar
  tanda tangan.
- Benturan kepentingan ditolak sistem (pembimbing atau penguji mahasiswa itu
  tidak bisa jadi petugasnya).
- Berkas similaritas mengikuti panduan (7 berkas, termasuk lembar pengesahan).
  Form lama juga meminta "bukti lembar revisi seminar hasil"; itu tidak disertakan.
- Hasil Turnitin diunggah petugas lewat DBS (sesuai usulan Anda), satu PDF per
  bab; tidak ada akses Drive per petugas.
- Tagihan berlaku untuk angkatan 2020 ke atas, tanpa pembukaan manual.
- Pemberitahuan ke mahasiswa lewat WhatsApp sekali klik saja.
- Folder semua ronde satu mahasiswa berada di bawah satu folder bulan ajuan
  pertama; bab yang tidak diganti pada revisi membawa persentase dan folder
  hasilnya dari ronde sebelumnya.
- Penanda tangan = tepat satu pemegang `ketua dbs`; nama dan "Ketua DBS" saja.
- Tautan Drive "siapa saja yang punya link" mengikuti pendaftaran.

## Diserahkan ke pembangun

- Nama persis izin dan ikon navigasi, mengikuti pola izin yang ada.
- Perluasan `DriveUploader` agar tipe berkas mengikuti berkas (Word), dan
  kegagalan sebagian saat banyak berkas diunggah sekaligus.
- Sumber nomor HP mahasiswa untuk tautan WhatsApp.
- Struktur teks halaman surat (kop, tembusan) mengikuti templat "Format Surat
  Ket Lolos Plagiat"; templat surat publikasi diturunkan dengan gaya yang sama.
- Cara menghitung angkatan mahasiswa (untuk batas 2020 dan aturan korespondensi angkatan 2022).
- Desain tampilan (tata letak, tipografi, ukuran sentuh) mengikuti gaya panel
  yang ada.
- Tes: layanan Drive di-fake; tes penomoran harus mencakup balapan dua
  penerbitan bersamaan.

## Catatan rilis

Suite penuh hijau di Docker (796 tes). Sebelum rilis:

1. Cabang unggah-Drive/pendaftaran (komit `b066098`, tabel `exam_applications`) harus dirilis lebih dulu atau bersamaan; fitur ini memakai pengunggah Drive yang sama.
2. Jalankan `php artisan migrate --force` (membuat tabel `thesis_checks` dkk. dan memasang role/izin `ketua dbs`, `anggota dbs` lewat seeder delta), lalu `php artisan config:cache` (config baru `thesis_checks`).
3. Lewat admin: beri role `ketua dbs` kepada tepat satu orang (Dr. Sinta; penerbitan surat menolak bila pemegangnya bukan satu) dan `anggota dbs` kepada lima pemeriksa.
4. Atur `THESIS_LETTER_START_SIMILARITY` dan `THESIS_LETTER_START_PUBLICATION` di `.env` agar nomor melanjutkan sheet "Surat Keluar DBS" (berlaku hanya untuk nomor pertama tiap jenis), lalu `config:cache` ulang.
5. Cocokkan teks kop surat (`thesis_checks.letterhead`, termasuk nama kementerian) dan kalimat pembuka/penutup surat dengan templat Word.
6. Uji manual di browser: unggah Word/PDF di `/mahasiswa/tagihan`; panel `pemeriksaan` (pratinjau Drive, unggah hasil per bab, repeater revisi, lebar HP); halaman ketua (penugasan massal, rentang kinerja, kembalikan ke anggota); tombol WhatsApp (tab baru dan pencatatan); halaman `/surat/{token}` dan `/revisi/{token}` (HP, cetak/PDF).
7. Uji di MySQL: penerbitan surat bersamaan (penghitung nomor memakai kunci baris; SQLite tidak dapat menguji deadlock).
8. Tinjauan akhir cabang memutuskan catatan minor yang ditunda (lihat ledger SDD).
