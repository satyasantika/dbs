<?php

namespace App\Services\Drive;

use Google\Client;
use Google\Service\Drive;
use Google\Service\Drive\DriveFile;
use Google\Service\Drive\Permission;
use RuntimeException;

/**
 * Unggah ke Shared Drive memakai service account. Semua pemanggilan
 * memakai supportsAllDrives karena folder tujuan ada di Shared Drive.
 */
class GoogleDriveUploader implements DriveUploader
{
    private ?Drive $drive = null;

    public function __construct(
        private readonly ?string $keyPath,
        private readonly ?string $rootFolderId,
        private readonly bool $linkForAnyone = true,
    ) {
    }

    public function upload(string $localPath, string $fileName, array $folderPath, string $mimeType = 'application/pdf'): UploadedDriveFile
    {
        if (! is_file($localPath)) {
            throw new RuntimeException('Berkas sementara tidak ditemukan.');
        }

        $drive = $this->drive();
        $parentId = $this->rootFolderId;

        foreach ($folderPath as $folderName) {
            $parentId = $this->findOrCreateFolder($drive, $parentId, $folderName);
        }

        $params = [
            'data' => file_get_contents($localPath),
            'mimeType' => $mimeType,
            'uploadType' => 'multipart',
            'supportsAllDrives' => true,
            'fields' => 'id, webViewLink',
        ];

        $existingId = $this->findChildId($drive, $parentId, $fileName, false);

        if ($existingId) {
            $file = $drive->files->update($existingId, new DriveFile(['name' => $fileName]), $params);
        } else {
            $file = $drive->files->create(
                new DriveFile(['name' => $fileName, 'parents' => [$parentId]]),
                $params,
            );
        }

        if ($this->linkForAnyone) {
            $drive->permissions->create(
                $file->getId(),
                new Permission(['type' => 'anyone', 'role' => 'reader']),
                ['supportsAllDrives' => true],
            );
        }

        return new UploadedDriveFile($file->getId(), $file->getWebViewLink());
    }

    private function findOrCreateFolder(Drive $drive, string $parentId, string $name): string
    {
        $existing = $this->findChildId($drive, $parentId, $name, true);

        if ($existing) {
            return $existing;
        }

        $folder = $drive->files->create(
            new DriveFile([
                'name' => $name,
                'mimeType' => 'application/vnd.google-apps.folder',
                'parents' => [$parentId],
            ]),
            ['supportsAllDrives' => true, 'fields' => 'id'],
        );

        return $folder->getId();
    }

    private function findChildId(Drive $drive, string $parentId, string $name, bool $folder): ?string
    {
        $escaped = str_replace(['\\', "'"], ['\\\\', "\\'"], $name);
        $mime = $folder ? "mimeType = 'application/vnd.google-apps.folder'" : "mimeType != 'application/vnd.google-apps.folder'";

        $result = $drive->files->listFiles([
            'q' => "'{$parentId}' in parents and name = '{$escaped}' and {$mime} and trashed = false",
            'fields' => 'files(id)',
            'pageSize' => 1,
            'supportsAllDrives' => true,
            'includeItemsFromAllDrives' => true,
        ]);

        return $result->getFiles()[0]->id ?? null;
    }

    private function drive(): Drive
    {
        if ($this->drive) {
            return $this->drive;
        }

        if (! $this->keyPath || ! is_file($this->keyPath)) {
            throw new RuntimeException('Kunci service account Google Drive belum diatur (GOOGLE_DRIVE_KEY_PATH).');
        }

        if (! $this->rootFolderId) {
            throw new RuntimeException('Folder tujuan Google Drive belum diatur (GOOGLE_DRIVE_REGISTRASI_FOLDER_ID).');
        }

        $client = new Client;
        $client->setAuthConfig($this->keyPath);
        $client->setScopes([Drive::DRIVE]);

        return $this->drive = new Drive($client);
    }
}
