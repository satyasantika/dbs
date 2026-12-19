<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Deploy hanya menjalankan `migrate --force`, jadi izin penyusun jadwal dipasang lewat migrasi.
 */
class ExamSchedulePermissionMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2026_12_19_000001_grant_exam_schedule_permissions.php';

    public function test_basis_data_baru_tanpa_peran_tidak_gagal_dan_tidak_membuat_izin(): void
    {
        // RefreshDatabase sudah menjalankan migrasi ini; jalankan sekali lagi tanpa peran.
        $this->migration()->up();

        $this->assertFalse(Permission::where('name', 'access exam/schedule-planner')->exists());
        $this->assertFalse(Permission::where('name', 'manage exam unavailability')->exists());
    }

    public function test_memberi_izin_ke_peran_yang_ada_tanpa_mencabut_yang_lain_dan_idempoten(): void
    {
        foreach (['admin', 'dbs', 'dosen', 'kajur'] as $role) {
            Role::create(['name' => $role]);
        }
        Permission::create(['name' => 'access exam/schedule-planner'])->assignRole('kajur');

        $dbs = User::factory()->create()->assignRole('dbs');
        $this->assertFalse($dbs->hasPermissionTo('access exam/schedule-planner'));

        $this->migration()->up();
        $this->migration()->up();

        $dbs = $dbs->fresh();
        $admin = User::factory()->create()->assignRole('admin');
        $dosen = User::factory()->create()->assignRole('dosen');
        $kajur = User::factory()->create()->assignRole('kajur');

        $this->assertTrue($dbs->hasPermissionTo('access exam/schedule-planner'));
        $this->assertTrue($admin->hasPermissionTo('access exam/schedule-planner'));
        $this->assertTrue($kajur->hasPermissionTo('access exam/schedule-planner'));
        $this->assertFalse($dosen->hasPermissionTo('access exam/schedule-planner'));
        $this->assertTrue($dosen->hasPermissionTo('manage exam unavailability'));
        $this->assertFalse($dbs->hasPermissionTo('manage exam unavailability'));
        $this->assertSame(1, Permission::where('name', 'access exam/schedule-planner')->count());
        $this->assertSame(1, Permission::where('name', 'manage exam unavailability')->count());
        $this->assertSame(3, Permission::findByName('access exam/schedule-planner')->roles()->count());
    }

    public function test_peran_yang_belum_ada_dilewati(): void
    {
        Role::create(['name' => 'dbs']);

        $this->migration()->up();

        $this->assertSame(['dbs'], Permission::findByName('access exam/schedule-planner')->roles()->pluck('name')->all());
        $this->assertFalse(Permission::where('name', 'manage exam unavailability')->exists());
    }

    private function migration(): object
    {
        return require database_path(self::MIGRATION);
    }
}
