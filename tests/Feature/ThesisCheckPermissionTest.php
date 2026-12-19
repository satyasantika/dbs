<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\ThesisCheckPermissionDeltaSeeder;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThesisCheckPermissionTest extends TestCase
{
    use RefreshDatabase;

    private const ALL = [
        'view own thesis checks',
        'work thesis checks',
        'view all thesis checks',
        'assign thesis checks',
        'issue thesis letters',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PermissionSeeder::class);
    }

    private function userWithRole(string $role): User
    {
        return User::factory()->create()->assignRole($role);
    }

    public function test_ketua_has_view_all_assign_issue_but_not_work(): void
    {
        $ketua = $this->userWithRole('ketua dbs');

        $this->assertTrue($ketua->can('view all thesis checks'));
        $this->assertTrue($ketua->can('assign thesis checks'));
        $this->assertTrue($ketua->can('issue thesis letters'));
        $this->assertFalse($ketua->can('work thesis checks'));
        $this->assertFalse($ketua->can('view own thesis checks'));
    }

    public function test_anggota_has_work_only(): void
    {
        $anggota = $this->userWithRole('anggota dbs');

        $this->assertTrue($anggota->can('work thesis checks'));
        foreach (['view all thesis checks', 'assign thesis checks', 'issue thesis letters', 'view own thesis checks'] as $permission) {
            $this->assertFalse($anggota->can($permission), $permission);
        }
    }

    public function test_dbs_role_has_none_of_the_new_permissions(): void
    {
        $dbs = $this->userWithRole('dbs');

        foreach (self::ALL as $permission) {
            $this->assertFalse($dbs->can($permission), $permission);
        }
    }

    public function test_ketua_and_anggota_have_no_schedule_planner_permission(): void
    {
        foreach (['ketua dbs', 'anggota dbs'] as $role) {
            $user = $this->userWithRole($role);

            $this->assertFalse($user->can('access exam/schedule-planner'), $role);
            $this->assertFalse($user->can('manage exam unavailability'), $role);
        }
    }

    public function test_mahasiswa_can_view_own(): void
    {
        $mahasiswa = $this->userWithRole('mahasiswa');

        $this->assertTrue($mahasiswa->can('view own thesis checks'));
        $this->assertFalse($mahasiswa->can('work thesis checks'));
    }

    public function test_admin_can_work_view_all_assign_and_issue(): void
    {
        $admin = $this->userWithRole('admin');

        foreach (['work thesis checks', 'view all thesis checks', 'assign thesis checks', 'issue thesis letters'] as $permission) {
            $this->assertTrue($admin->can($permission), $permission);
        }
    }

    public function test_panel_access_pemeriksaan(): void
    {
        $panel = \Filament\Facades\Filament::getPanel('pemeriksaan');

        foreach (['ketua dbs', 'anggota dbs', 'admin'] as $role) {
            $this->assertTrue($this->userWithRole($role)->canAccessPanel($panel), $role);
        }
        foreach (['dbs', 'dosen', 'mahasiswa'] as $role) {
            $this->assertFalse($this->userWithRole($role)->canAccessPanel($panel), $role);
        }
    }

    public function test_delta_seeder_is_idempotent_and_keeps_manual_grants(): void
    {
        Role::findByName('dosen')->givePermissionTo('work thesis checks');

        (new ThesisCheckPermissionDeltaSeeder)->run();
        (new ThesisCheckPermissionDeltaSeeder)->run();

        $this->assertTrue(Role::findByName('dosen')->hasPermissionTo('work thesis checks'));
        $this->assertSame(1, Role::where('name', 'ketua dbs')->count());
        $this->assertSame(1, Role::where('name', 'anggota dbs')->count());
        $this->assertEqualsCanonicalizing(
            ['view all thesis checks', 'assign thesis checks', 'issue thesis letters'],
            Role::findByName('ketua dbs')->permissions()->whereIn('name', self::ALL)->pluck('name')->all(),
        );
    }
}
