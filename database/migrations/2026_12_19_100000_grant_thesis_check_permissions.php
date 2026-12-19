<?php

use Database\Seeders\ThesisCheckPermissionDeltaSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Role dan izin pemeriksaan similaritas untuk basis data yang sudah berjalan
 * (deploy hanya menjalankan `migrate --force`). Idempoten dan hanya menambah.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new ThesisCheckPermissionDeltaSeeder)->run();
    }

    public function down(): void
    {
        // Role dan izin sengaja dibiarkan: mencabutnya bisa memutus akses yang sudah diberikan manual.
    }
};
