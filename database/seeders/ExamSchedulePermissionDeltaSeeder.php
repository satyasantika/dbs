<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

/**
 * Untuk produksi: PermissionSeeder tidak aman dijalankan ulang, jadi izin
 * penyusun jadwal ujian ditambahkan lewat seeder idempoten ini.
 *
 * Pakai: php artisan db:seed --class=ExamSchedulePermissionDeltaSeeder
 */
class ExamSchedulePermissionDeltaSeeder extends Seeder
{
    public function run(): void
    {
        Permission::firstOrCreate(['name' => 'access exam/schedule-planner'])->syncRoles(['admin', 'dbs']);
        Permission::firstOrCreate(['name' => 'manage exam unavailability'])->syncRoles(['dosen']);
    }
}
