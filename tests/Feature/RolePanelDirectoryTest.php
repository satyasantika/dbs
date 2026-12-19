<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RolePanelDirectory;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RolePanelDirectoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_anggota_only_user_goes_home_to_pemeriksaan(): void
    {
        $user = User::factory()->create()->assignRole('anggota dbs');

        $this->actingAs($user)->get('/go-home')->assertRedirect(url('/pemeriksaan'));
    }

    public function test_ketua_only_user_goes_home_to_pemeriksaan(): void
    {
        $user = User::factory()->create()->assignRole('ketua dbs');

        $this->actingAs($user)->get('/go-home')->assertRedirect(url('/pemeriksaan'));
    }

    public function test_dosen_and_anggota_see_both_panels_in_role_gate(): void
    {
        $user = User::factory()->create()->assignRole(['dosen', 'anggota dbs']);
        $user->givePermissionTo('active');

        $this->actingAs($user)->get('/go-home')->assertRedirect(route('role.gate'));
        $this->actingAs($user)->get(route('role.gate'))
            ->assertOk()
            ->assertSee('Portal Dosen')
            ->assertSee('Portal Pemeriksaan DBS');
    }

    public function test_ketua_and_anggota_yield_a_single_pemeriksaan_option(): void
    {
        $user = User::factory()->create()->assignRole(['ketua dbs', 'anggota dbs']);

        $options = RolePanelDirectory::optionsForUser($user);

        $this->assertCount(1, $options);
        $this->assertSame('pemeriksaan', $options[0]['panel']);
    }

    public function test_plain_dbs_role_is_not_offered_pemeriksaan(): void
    {
        $user = User::factory()->create()->assignRole('dbs');

        $panels = array_column(RolePanelDirectory::optionsForUser($user), 'panel');

        $this->assertSame(['dbs'], $panels);
    }
}
