<?php

use Database\Seeders\ExamSchedulePermissionDeltaSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Izin penyusun jadwal ujian untuk basis data yang sudah berjalan (deploy hanya
 * menjalankan `migrate --force`). Idempoten dan hanya menambah; lihat seedernya.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new ExamSchedulePermissionDeltaSeeder)->run();
    }

    public function down(): void
    {
        // Izin sengaja dibiarkan: mencabutnya bisa memutus akses yang sudah diberikan manual.
    }
};
