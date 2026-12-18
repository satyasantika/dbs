<?php

namespace App\Services\Drive;

final class UploadedDriveFile
{
    public function __construct(
        public readonly string $id,
        public readonly string $url,
    ) {
    }
}
