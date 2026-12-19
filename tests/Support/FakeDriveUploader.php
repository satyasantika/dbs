<?php

namespace Tests\Support;

use App\Services\Drive\DriveUploader;
use App\Services\Drive\UploadedDriveFile;
use RuntimeException;

class FakeDriveUploader implements DriveUploader
{
    /** @var list<array{path: string, name: string, folders: list<string>, mime: string}> */
    public array $uploads = [];

    public ?string $failOnName = null;

    public function upload(string $localPath, string $fileName, array $folderPath, string $mimeType = 'application/pdf'): UploadedDriveFile
    {
        if ($this->failOnName === $fileName) {
            throw new RuntimeException('Drive menolak unggahan.');
        }

        $this->uploads[] = ['path' => $localPath, 'name' => $fileName, 'folders' => $folderPath, 'mime' => $mimeType];
        $id = 'fake-'.count($this->uploads);

        return new UploadedDriveFile($id, 'https://drive.google.com/file/d/'.$id.'/view');
    }
}
