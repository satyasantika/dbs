<?php

namespace Tests\Feature;

use App\Filament\Resources\ExaminerUnavailabilityResource;
use App\Filament\Resources\ExaminerUnavailabilityResource\Pages\CreateExaminerUnavailability;
use App\Filament\Resources\ExaminerUnavailabilityResource\Pages\ListExaminerUnavailabilities;
use App\Models\ExaminerUnavailability;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ExaminerUnavailabilityResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    private function panel(string $id): void
    {
        Filament::setCurrentPanel(Filament::getPanel($id));
    }

    private function dosen(): User
    {
        return User::factory()->create()->assignRole('dosen');
    }

    public function test_dosen_membuat_pengajuan_sehari_penuh(): void
    {
        $this->panel('dosen');
        $dosen = $this->dosen();
        $tanggal = now()->addDays(3)->toDateString();

        Livewire::actingAs($dosen)->test(CreateExaminerUnavailability::class)
            ->fillForm(['date' => $tanggal, 'note' => 'Rapat'])
            ->call('create')
            ->assertHasNoFormErrors();

        $row = ExaminerUnavailability::first();
        $this->assertSame($dosen->id, $row->user_id);
        $this->assertSame($tanggal, $row->date->toDateString());
        $this->assertNull($row->slot_from);
        $this->assertNull($row->slot_to);
    }

    public function test_dosen_membuat_pengajuan_rentang_slot(): void
    {
        $this->panel('dosen');
        $dosen = $this->dosen();

        Livewire::actingAs($dosen)->test(CreateExaminerUnavailability::class)
            ->fillForm(['date' => now()->addDay()->toDateString(), 'slot_from' => 2, 'slot_to' => 3])
            ->call('create')
            ->assertHasNoFormErrors();

        $row = ExaminerUnavailability::first();
        $this->assertSame(2, (int) $row->slot_from);
        $this->assertSame(3, (int) $row->slot_to);
        $this->assertSame($dosen->id, $row->user_id);
    }

    public function test_tanggal_kemarin_ditolak(): void
    {
        $this->panel('dosen');

        Livewire::actingAs($this->dosen())->test(CreateExaminerUnavailability::class)
            ->fillForm(['date' => now()->subDay()->toDateString()])
            ->call('create')
            ->assertHasFormErrors(['date']);

        $this->assertSame(0, ExaminerUnavailability::count());
    }

    public function test_slot_akhir_sebelum_awal_ditolak(): void
    {
        $this->panel('dosen');

        Livewire::actingAs($this->dosen())->test(CreateExaminerUnavailability::class)
            ->fillForm(['date' => now()->addDay()->toDateString(), 'slot_from' => 3, 'slot_to' => 2])
            ->call('create')
            ->assertHasFormErrors(['slot_to']);
    }

    public function test_hanya_salah_satu_slot_ditolak(): void
    {
        $this->panel('dosen');

        Livewire::actingAs($this->dosen())->test(CreateExaminerUnavailability::class)
            ->fillForm(['date' => now()->addDay()->toDateString(), 'slot_from' => 3])
            ->call('create')
            ->assertHasFormErrors(['slot_to']);
    }

    public function test_dosen_tidak_melihat_dan_tidak_menghapus_milik_dosen_lain(): void
    {
        $this->panel('dosen');
        $a = $this->dosen();
        $b = $this->dosen();
        $milikA = ExaminerUnavailability::create(['user_id' => $a->id, 'date' => now()->addDay()]);
        $milikB = ExaminerUnavailability::create(['user_id' => $b->id, 'date' => now()->addDay()]);

        Livewire::actingAs($a)->test(ListExaminerUnavailabilities::class)
            ->assertCanSeeTableRecords([$milikA])
            ->assertCanNotSeeTableRecords([$milikB])
            ->callTableAction('delete', $milikA);

        $this->assertModelMissing($milikA);
        $this->assertModelExists($milikB);
    }

    public function test_dosen_tidak_bisa_menghapus_baris_yang_sudah_lewat(): void
    {
        $this->panel('dosen');
        $a = $this->dosen();
        $lewat = ExaminerUnavailability::create(['user_id' => $a->id, 'date' => now()->subDay()]);
        $hariIni = ExaminerUnavailability::create(['user_id' => $a->id, 'date' => now()->toDateString()]);

        Livewire::actingAs($a)->test(ListExaminerUnavailabilities::class)
            ->assertTableActionHidden('delete', $lewat)
            ->assertTableActionVisible('delete', $hariIni);

        $this->assertModelExists($lewat);
    }

    public function test_dbs_melihat_semua_dan_membuat_atas_nama_dosen_lain(): void
    {
        $this->panel('dbs');
        $dbs = User::factory()->create()->assignRole('dbs');
        $a = $this->dosen();
        $b = $this->dosen();
        $milikA = ExaminerUnavailability::create(['user_id' => $a->id, 'date' => now()->addDay()]);
        $milikB = ExaminerUnavailability::create(['user_id' => $b->id, 'date' => now()->addDay()]);

        Livewire::actingAs($dbs)->test(ListExaminerUnavailabilities::class)
            ->assertCanSeeTableRecords([$milikA, $milikB]);

        Livewire::actingAs($dbs)->test(CreateExaminerUnavailability::class)
            ->fillForm(['user_id' => $b->id, 'date' => now()->addDays(2)->toDateString()])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1, ExaminerUnavailability::where('user_id', $b->id)->whereDate('date', now()->addDays(2))->count());
        $this->assertSame(0, ExaminerUnavailability::where('user_id', $dbs->id)->count());
    }

    public function test_dbs_wajib_memilih_dosen(): void
    {
        $this->panel('dbs');
        $dbs = User::factory()->create()->assignRole('dbs');

        Livewire::actingAs($dbs)->test(CreateExaminerUnavailability::class)
            ->fillForm(['date' => now()->addDay()->toDateString()])
            ->call('create')
            ->assertHasFormErrors(['user_id']);
    }

    public function test_mahasiswa_tidak_bisa_mengakses(): void
    {
        $mhs = User::factory()->create()->assignRole('mahasiswa');

        foreach (['mahasiswa', 'dosen', 'dbs', 'admin'] as $panel) {
            $this->panel($panel);
            $this->actingAs($mhs);
            $this->assertFalse(ExaminerUnavailabilityResource::canViewAny(), $panel);
        }
    }

    public function test_dosen_tidak_mengakses_lewat_panel_dbs(): void
    {
        $this->panel('dbs');
        $this->actingAs($this->dosen());
        $this->assertFalse(ExaminerUnavailabilityResource::canViewAny());
    }

    public function test_admin_dan_dbs_dapat_mengakses(): void
    {
        $this->panel('admin');
        $this->actingAs(User::factory()->create()->assignRole('admin'));
        $this->assertTrue(ExaminerUnavailabilityResource::canViewAny());

        $this->panel('dbs');
        $this->actingAs(User::factory()->create()->assignRole('dbs'));
        $this->assertTrue(ExaminerUnavailabilityResource::canViewAny());
    }
}
