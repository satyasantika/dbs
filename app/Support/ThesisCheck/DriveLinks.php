<?php

namespace App\Support\ThesisCheck;

/** Tautan pratinjau dan unduh berkas Google Drive dari ID berkasnya. */
final class DriveLinks
{
    public static function preview(string $driveFileId): string
    {
        return 'https://drive.google.com/file/d/'.rawurlencode($driveFileId).'/preview';
    }

    public static function download(string $driveFileId): string
    {
        return 'https://drive.google.com/uc?export=download&id='.rawurlencode($driveFileId);
    }
}
