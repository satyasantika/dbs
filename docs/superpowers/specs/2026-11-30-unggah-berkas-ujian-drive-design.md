# Unggah berkas registrasi ujian ke Google Drive — desain

Tanggal: 2026-11-30 · Diperbarui: 2026-12-18 · Status: diimplementasikan, belum dirilis

## Maksud dan alasan

Pendaftaran ujian sekarang berjalan lewat Google Form. Berkas yang diunggah
mahasiswa masuk ke Drive pemilik form, lalu admin DBS menempel link-nya satu per
satu (atau massal lewat `ExamFileLinkPaste`) ke `exam_registrations.exam_file`.
Fitur ini memindahkan seluruh pendaftaran ke DBS: mahasiswa mengisi data dan
mengunggah berkas di panel mahasiswa, berkas langsung masuk Google Drive, dan
link-nya langsung tersimpan di database tanpa langkah manual.

Contoh data hasil Form ada di sheet `regUjian`
(`156QX4PoGGwuMpszUWtg3Miy_WQBj7xDgDxMjyzBhDAc`).

## Sasaran

- Mahasiswa mendaftar ujian sendiri di panel mahasiswa: jenis ujian, IPK, judul,
  No. HP, dan lima berkas.
- Berkas persyaratan (sesuai jenis ujian) diunggah ke Shared Drive. Link tiap berkas tersimpan di kolomnya.
- Pembaca `exam_file` yang sudah ada (penilaian dosen, `ScoringDataTable`,
  `Beranda`) tetap bekerja tanpa diubah.

## Bukan sasaran

- Layar pengelolaan similarity dan publikasi oleh anggota DBS (kolom P dan Q di
  sheet). Itu fitur terpisah; kolomnya ditambahkan bersamanya.
- Membuat pendaftaran oleh admin DBS (`canCreate()` tetap `false`).
- Memindahkan berkas lama dari Form ke Shared Drive, dan impor ulang sheet.
- Unggah langsung dari browser ke Drive.

## Gagal bila

- Mahasiswa mengira berkas terunggah padahal gagal sehingga `exam_file` kosong.
- Berkas masuk ke Drive pribadi seseorang (tergantung satu akun).
- Kunci service account atau berkas unggahan masuk ke git atau folder publik.

## Penyimpanan (revisi 2026-12-18)

Rancangan awal menambah kolom berkas ke `exam_registrations`. Implementasi
memakai tabel terpisah `exam_applications`, karena `exam_registrations` hanya
berisi ujian nyata (terjadwal, dinilai, disinkronkan dari Sintesys), sedangkan
pendaftaran terjadi sebelum ujian dijadwalkan.

- `exam_applications`: mahasiswa, jenis ujian, `application_order`, judul, IPK,
  `files` (JSON `{kode: {url, drive_file_id, uploaded_at}}`), `status`
  (`submitted` / `scheduled`), dan `exam_registration_id` (nullable).
- Berkas wajib per jenis ujian ada di `App\Support\ExamRequirementCatalog`
  (kode berkas seperti `exam_file`, `sk_pembimbing`, `catatan_bimbingan`).
- **Penghubung:** `ExamApplicationLinker` berjalan setiap kali `ExamRegistration`
  dibuat (dari Sintesys, Filament, atau impor). Ia mengambil pendaftaran
  tertua milik mahasiswa dan jenis ujian yang sama yang belum terhubung,
  mengisi `exam_registration_id`, mengubah status menjadi `scheduled`, dan
  menyalin link `exam_file` ke `exam_registrations.exam_file` bila kolom itu
  masih kosong (isi yang sudah ada tidak ditimpa). Dengan begitu penilaian dosen,
  `ScoringDataTable`, dan `Beranda` tetap membaca `exam_file` tanpa perubahan.
- `ExamApplication::isScheduled()` hanya memeriksa `exam_registration_id`.
- Kolom `similarity_result` dan `publication_result` tidak dibuat sekarang;
  ditambahkan bersama fitur DBS yang memakainya.

## Pendekatan yang dipertimbangkan

- **A. Service account + Shared Drive — dipilih.** Server mengunggah atas nama
  akun robot yang menjadi anggota Shared Drive. Tidak ada token yang kedaluwarsa,
  berkas dimiliki organisasi, kuota bukan milik pribadi. Syarat: Shared Drive dan
  service account di Workspace unsil.ac.id (dibuat pemilik proyek).
- **B. OAuth atas nama satu akun.** Lebih mudah disiapkan, tapi token bisa mati
  (akun diganti, kata sandi berubah, aplikasi berstatus testing), dan semua
  unggahan gagal bersamaan. Ditolak.
- **C. Unggah langsung dari browser.** Rumit, tanpa manfaat untuk PDF kecil.
  Ditolak.

## Rancangan

1. **Layanan Drive** (`App\Services\GoogleDriveUploader`): memuat kunci service
   account dari path di `.env`, mengunggah satu berkas ke folder tujuan di
   Shared Drive (`supportsAllDrives`), mengembalikan link. Memakai paket
   `google/apiclient`.
2. **Konfigurasi** di `config/services.php` dan `.env.example`:
   `GOOGLE_DRIVE_KEY_PATH`, `GOOGLE_DRIVE_ROOT_FOLDER_ID`,
   `GOOGLE_DRIVE_LINK_ACCESS`. Kunci JSON berada di luar repo dan masuk
   `.gitignore`.
3. **Struktur folder:** `<root>/<NPM>/<jenis-ujian>-<registration_order>/`. Folder
   dibuat bila belum ada. Nama berkas dibakukan, misalnya
   `telp-<NPM>.pdf`.
4. **Alur unggah (sinkron):** Filament `FileUpload` menerima berkas ke disk
   sementara. Saat form disimpan, server mendorong tiap berkas ke Drive, menulis
   link ke kolom, lalu menghapus berkas sementara. Antrean tetap `sync`
   (`QUEUE_CONNECTION=sync` sekarang), jadi tanpa worker baru.
5. **Kegagalan:** bila satu unggahan gagal, pendaftaran tidak dibuat dan
   mahasiswa melihat pesan yang jelas, supaya tidak ada pendaftaran setengah
   jadi. Berkas yang sudah terlanjur terunggah pada percobaan itu dibersihkan
   atau dipakai ulang pada percobaan berikutnya.
6. **Halaman mahasiswa** baru (`Filament\Mahasiswa\Pages\...`, mengikuti pola
   `AuthorizesMahasiswaPanelAccess` dan permission baru): memilih jenis ujian
   aktif, mengisi IPK, judul, No. HP, dan berkas. Berkas yang wajib mengikuti
   jenis ujian (contoh dari sheet: Sidang Skripsi mengisi sertifikat TELP;
   Seminar Proposal tidak). `registration_order` dihitung otomatis sesuai
   batas unik `(exam_type_id, registration_order, user_id)`.
7. **Pembatasan berkas:** hanya PDF, ukuran maksimum dari konfigurasi.
8. **Tampilan di panel DBS:** `ExamApplicationResource` (hanya-baca, di panel
   admin dan DBS, izin `access exam/registration/lists`) menampilkan daftar
   pendaftaran, status, dan link tiap berkas.

## Keputusan saya (belum Anda setujui secara eksplisit)

- **Akses link:** "siapa saja yang punya link", agar dosen dengan akun apa pun
  bisa membuka, sama seperti link Form lama. Diatur lewat
  `GOOGLE_DRIVE_LINK_ACCESS` supaya bisa diganti ke "hanya domain unsil"
  tanpa mengubah kode.
- Hanya PDF, maksimum 10 MB per berkas (bisa diubah di konfigurasi).
- Unggah sinkron, tanpa antrean.
- Nama kolom baru sesuai tabel di atas.

## Diserahkan ke pembangun

- Menentukan berkas wajib per jenis ujian dari `ExamType`/`ExamFormItem`, atau
  menambah konfigurasi sederhana bila data itu belum ada.
- Letak No. HP (kemungkinan di `users`), dan bagaimana mahasiswa memperbarui
  nilai yang sudah ada.
- Penamaan permission, rute, dan ikon navigasi mengikuti panel mahasiswa yang
  ada.
- Tes: layanan Drive di-fake, tanpa memanggil Google sungguhan.
