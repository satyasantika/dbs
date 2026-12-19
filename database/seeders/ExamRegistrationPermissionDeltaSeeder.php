<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

/**
 * Untuk produksi: PermissionSeeder tidak aman dijalankan ulang, jadi izin
 * pendaftaran ujian ditambahkan lewat seeder idempoten ini.
 *
 * Pakai: php artisan db:seed --class=ExamRegistrationPermissionDeltaSeeder
 */
class ExamRegistrationPermissionDeltaSeeder extends Seeder
{
    public function run(): void
    {
        Permission::firstOrCreate(['name' => 'create exam registration'])->syncRoles(['mahasiswa']);
    }
}
