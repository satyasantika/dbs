<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Role dan izin pemeriksaan similaritas dan publikasi tugas akhir. PermissionSeeder
 * tidak aman dijalankan ulang di produksi, jadi seeder idempoten ini dipanggil oleh
 * migrasi 2026_12_19_100000 (deploy hanya menjalankan `migrate --force`) dan di
 * akhir PermissionSeeder::run() untuk basis data baru.
 *
 * Role `ketua dbs` dan `anggota dbs` dibuat bila belum ada; role lain hanya diberi
 * izin bila sudah ada. Hanya menambah: izin yang diberikan manual tidak dicabut.
 * Role `dbs` (penjadwalan ujian) sengaja tidak menerima izin ini.
 *
 * Pakai: php artisan db:seed --class=ThesisCheckPermissionDeltaSeeder
 */
class ThesisCheckPermissionDeltaSeeder extends Seeder
{
    public const NEW_ROLES = ['ketua dbs', 'anggota dbs'];

    public const GRANTS = [
        'view own thesis checks' => ['mahasiswa'],
        'work thesis checks' => ['anggota dbs', 'admin'],
        'view all thesis checks' => ['ketua dbs', 'admin'],
        'assign thesis checks' => ['ketua dbs', 'admin'],
        'issue thesis letters' => ['ketua dbs', 'admin'],
    ];

    public function run(): void
    {
        foreach (self::NEW_ROLES as $roleName) {
            Role::firstOrCreate(['name' => $roleName]);
        }

        foreach (self::GRANTS as $permissionName => $roleNames) {
            $permission = Permission::firstOrCreate(['name' => $permissionName]);

            foreach (Role::query()->whereIn('name', $roleNames)->get() as $role) {
                $role->givePermissionTo($permission);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
