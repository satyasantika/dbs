<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Untuk produksi: PermissionSeeder tidak aman dijalankan ulang, jadi izin
 * penyusun jadwal ujian ditambahkan lewat seeder idempoten ini. Dipanggil juga
 * oleh migrasi 2026_12_19_000001 karena deploy hanya menjalankan `migrate --force`.
 *
 * Hanya menambah: peran lain yang sudah memegang izin tidak dicabut, dan peran
 * yang belum ada dilewati (basis data baru diisi PermissionSeeder).
 *
 * Pakai: php artisan db:seed --class=ExamSchedulePermissionDeltaSeeder
 */
class ExamSchedulePermissionDeltaSeeder extends Seeder
{
    public const GRANTS = [
        'access exam/schedule-planner' => ['admin', 'dbs'],
        'manage exam unavailability' => ['dosen'],
    ];

    public function run(): void
    {
        foreach (self::GRANTS as $permissionName => $roleNames) {
            $roles = Role::query()->whereIn('name', $roleNames)->get();

            if ($roles->isEmpty()) {
                continue;
            }

            $permission = Permission::firstOrCreate(['name' => $permissionName]);

            foreach ($roles as $role) {
                $role->givePermissionTo($permission);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
