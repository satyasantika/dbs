<?php

namespace App\Services\Drive;

interface DriveUploader
{
    /**
     * Unggah satu berkas ke folder tujuan; folder dibuat bila belum ada.
     * Berkas bernama sama di folder yang sama diganti, bukan digandakan,
     * supaya percobaan ulang setelah gagal tidak menumpuk salinan.
     *
     * @param  list<string>  $folderPath  nama folder di bawah folder induk konfigurasi
     * @param  string  $mimeType  tipe MIME berkas; bawaan PDF
     */
    public function upload(string $localPath, string $fileName, array $folderPath, string $mimeType = 'application/pdf'): UploadedDriveFile;
}
