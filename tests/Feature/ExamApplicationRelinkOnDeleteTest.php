<?php

namespace Tests\Feature;

use App\Filament\Dbs\Pages\SchedulePlanner;
use App\Models\ExamApplication;
use App\Models\ExamRegistration;
use App\Models\User;
use App\Services\Examination\SintesysExamRegistrationImporter;
use App\Support\SintesysExamTypeMap;
use Database\Seeders\ExamSeeder;
use Database\Seeders\PermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Pendaftaran yang terhubung ke ujian yang dihapus (mis. prune Sintesys)
 * tidak boleh kembali menjadi rencana aktif dengan tanggal lama.
 */
class ExamApplicationRelinkOnDeleteTest extends TestCase
{
    use RefreshDatabase;

    private const NIM = '222151146';

    private User $student;

    private int $typeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->seed(ExamSeeder::class);
        $this->typeId = SintesysExamTypeMap::localExamTypeId(null, 'Ujian Proposal');
        $this->student = User::factory()->create(['username' => self::NIM, 'name' => 'ALLIYA PUTRI SEPTIANI']);
        $this->student->assignRole('mahasiswa');
    }

    public function test_ujian_dipindah_sintesys_pendaftaran_terhubung_ke_ujian_baru(): void
    {
        $application = $this->plannedApplication();
        $importer = app(SintesysExamRegistrationImporter::class);
        Http::fake(['*' => Http::sequence()
            ->push(['data' => [$this->row('2025-10-15 08:05:00')]])
            ->push(['data' => [$this->row('2025-10-20 09:10:00')]])]);

        $importer->persist('2025-10-01', '2025-10-31');
        $old = ExamRegistration::query()->sole();
        $this->assertSame($old->id, (int) $application->fresh()->exam_registration_id);

        $result = $importer->persist('2025-10-01', '2025-10-31');

        $this->assertSame(1, $result['removed']);
        $new = ExamRegistration::query()->sole();
        $this->assertSame('2025-10-20', $new->exam_date->format('Y-m-d'));
        $fresh = $application->fresh();
        $this->assertSame($new->id, (int) $fresh->exam_registration_id);
        $this->assertSame('scheduled', $fresh->status);
        $this->assertSame([], ExamApplication::withActivePlan()->pluck('id')->all());
    }

    public function test_ujian_dihapus_tanpa_pengganti_tidak_menyisakan_rencana_hantu(): void
    {
        $application = $this->plannedApplication();
        $importer = app(SintesysExamRegistrationImporter::class);
        Http::fake(['*' => Http::sequence()
            ->push(['data' => [$this->row('2025-10-15 08:05:00')]])
            ->push(['data' => []])]);

        $importer->persist('2025-10-01', '2025-10-31');
        $this->assertSame('scheduled', $application->fresh()->status);

        $importer->persist('2025-10-01', '2025-10-31');

        $fresh = $application->fresh();
        $this->assertSame(0, ExamRegistration::query()->count());
        $this->assertNull($fresh->exam_registration_id);
        $this->assertSame('submitted', $fresh->status);
        $this->assertNull($fresh->plan_date);
        $this->assertNull($fresh->plan_slot);
        $this->assertNull($fresh->plan_room);
        $this->assertNull($fresh->plan_examiner1_id);
        $this->assertSame([], ExamApplication::withActivePlan()->pluck('id')->all());

        Filament::setCurrentPanel(Filament::getPanel('dbs'));
        $dbs = User::factory()->create()->assignRole('dbs');
        $page = Livewire::actingAs($dbs)->test(SchedulePlanner::class)->set('date', '2025-10-15');
        $this->assertSame([$application->id], $page->instance()->waitingApplications()->pluck('id')->all());
        $page->assertDontSeeText('Rencana 15 Okt 2025');
    }

    public function test_hapus_ujian_tanpa_pendaftaran_terhubung_tidak_mengubah_rencana_lain(): void
    {
        $registration = ExamRegistration::factory()->withoutSync()->forStudent(User::factory()->create())
            ->create(['exam_type_id' => $this->typeId, 'exam_date' => '2025-10-15']);
        $application = $this->plannedApplication();
        $this->assertNull($application->fresh()->exam_registration_id);

        $registration->delete();

        $fresh = $application->fresh();
        $this->assertSame('2025-10-15', $fresh->plan_date);
        $this->assertSame(2, (int) $fresh->plan_slot);
        $this->assertSame('submitted', $fresh->status);
        $this->assertSame([$application->id], ExamApplication::withActivePlan()->pluck('id')->all());
    }

    private function plannedApplication(): ExamApplication
    {
        $dosen = User::factory()->create()->assignRole('dosen');

        return ExamApplication::create([
            'user_id' => $this->student->id,
            'exam_type_id' => $this->typeId,
            'application_order' => 1,
            'plan_date' => '2025-10-15',
            'plan_slot' => 2,
            'plan_room' => '1',
            'plan_examiner1_id' => $dosen->id,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $when): array
    {
        return [
            'kode_prodi' => '2151',
            'nama' => 'ALLIYA PUTRI SEPTIANI',
            'nim' => self::NIM,
            'jenis_ujian' => 'Ujian Proposal',
            'tanggal_ujian' => $when,
            'tempat_ujian' => '1',
            'link_ujian' => null,
            'penguji' => [],
        ];
    }
}
