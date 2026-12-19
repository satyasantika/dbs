<?php

namespace Tests\Feature;

use App\Models\ExamApplication;
use App\Models\ExamRegistration;
use App\Models\ExamType;
use App\Models\User;
use App\Services\Examination\ExamPlanExport;
use App\Services\Examination\SintesysSyncRecorder;
use Database\Seeders\ExamSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamPlanExportTest extends TestCase
{
    use RefreshDatabase;

    private const DATE = '2026-12-21';

    private ExamType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->seed(ExamSeeder::class);
        $this->type = ExamType::firstOrFail();
    }

    public function test_rencana_tanggal_itu_urut_slot_lalu_ruang_dipisah_tab(): void
    {
        $sat = User::factory()->create(['initial' => 'SAT']);
        $noInitial = User::factory()->create(['initial' => null]);
        $second = $this->plan(['plan_slot' => 3, 'plan_room' => '2']);
        $first = $this->plan(['plan_slot' => 1, 'plan_room' => '10', 'plan_examiner1_id' => $sat->id, 'plan_examiner2_id' => $noInitial->id]);
        $firstRoom = $this->plan(['plan_slot' => 1, 'plan_room' => '2']);
        $this->plan(['plan_date' => '2026-12-22', 'plan_slot' => 1]);

        $lines = $this->rows();

        $this->assertCount(3, $lines);
        $this->assertSame($firstRoom->student->name, explode("\t", $lines[0])[0]);
        $this->assertSame($first->student->name, explode("\t", $lines[1])[0]);
        $this->assertSame($second->student->name, explode("\t", $lines[2])[0]);

        $cols = explode("\t", $lines[1]);
        $this->assertSame([
            $first->student->name, $first->student->username, $this->type->name,
            \App\Support\ExamSlots::label(1), '10', 'SAT', $noInitial->name, '', '', '',
        ], $cols);
    }

    public function test_dosen_tanpa_kode_memakai_nama_yang_dibersihkan(): void
    {
        $dosen = User::factory()->create(['initial' => '  ', 'name' => "Dr. Ani\tSuryani\nM.Pd."]);
        $this->plan(['plan_slot' => 2, 'plan_room' => '1', 'plan_guide1_id' => $dosen->id]);

        $cols = explode("\t", $this->rows()[0]);

        $this->assertCount(10, $cols);
        $this->assertSame('Dr. Ani Suryani M.Pd.', $cols[8]);
    }

    public function test_ruang_kosong_ditulis_daring_dan_tampil_terakhir(): void
    {
        $online = $this->plan(['plan_slot' => 1, 'plan_room' => null]);
        $room = $this->plan(['plan_slot' => 1, 'plan_room' => '5']);

        $lines = $this->rows();

        $this->assertSame($room->student->name, explode("\t", $lines[0])[0]);
        $this->assertSame('Daring', explode("\t", $lines[1])[4]);
        $this->assertSame($online->student->name, explode("\t", $lines[1])[0]);
    }

    public function test_rencana_yang_sudah_terhubung_tidak_diekspor(): void
    {
        $reg = ExamRegistration::factory()->withoutSync()
            ->forStudent(User::factory()->create())->forExamType($this->type)
            ->create(['exam_date' => self::DATE]);
        $this->plan(['plan_slot' => 1, 'exam_registration_id' => $reg->id]);

        $text = app(ExamPlanExport::class)->text(self::DATE);

        $this->assertStringContainsString('Belum ada rencana pada tanggal ini.', $text);
        $this->assertCount(0, $this->rows());
    }

    public function test_blok_status_mendahului_daftar_dengan_baris_kosong(): void
    {
        $this->plan(['plan_slot' => 1, 'plan_room' => '1']);

        $text = app(ExamPlanExport::class)->text(self::DATE);
        $parts = explode("\n\n", $text);

        $this->assertCount(2, $parts);
        $this->assertStringContainsString('belum pernah ditarik', $parts[0]);
        $this->assertStringContainsString('Tidak ada bentrok.', $parts[0]);
        $this->assertStringContainsString("\t", $parts[1]);
    }

    public function test_bentrok_tampil_sebelum_daftar(): void
    {
        $dosen = User::factory()->create(['initial' => 'SAT']);
        $this->plan(['plan_slot' => 1, 'plan_room' => '1', 'plan_examiner1_id' => $dosen->id]);
        $this->plan(['plan_slot' => 1, 'plan_room' => '2', 'plan_examiner1_id' => $dosen->id]);

        $text = app(ExamPlanExport::class)->text(self::DATE);
        $status = explode("\n\n", $text)[0];

        $this->assertStringNotContainsString('Tidak ada bentrok.', $status);
        $this->assertStringContainsString('MERAH', $status);
        $this->assertLessThan(strpos($text, "\t"), strpos($text, 'MERAH'));
    }

    public function test_status_kesegaran_bila_sudah_ditarik(): void
    {
        app(SintesysSyncRecorder::class)->record(self::DATE, self::DATE);

        $text = app(ExamPlanExport::class)->text(self::DATE);

        $this->assertStringContainsString('Data Sintesys ditarik', $text);
        $this->assertStringNotContainsString('belum pernah ditarik', $text);
    }

    public function test_tanpa_rencana_tetap_ada_blok_status(): void
    {
        $text = app(ExamPlanExport::class)->text(self::DATE);

        $this->assertStringContainsString('belum pernah ditarik', $text);
        $this->assertStringContainsString('Tidak ada bentrok.', $text);
        $this->assertStringEndsWith('Belum ada rencana pada tanggal ini.', $text);
    }

    /**
     * @return array<int, string>
     */
    private function rows(): array
    {
        $parts = explode("\n\n", app(ExamPlanExport::class)->text(self::DATE), 2);

        return array_values(array_filter(explode("\n", $parts[1] ?? ''), fn ($l) => str_contains($l, "\t")));
    }

    private function plan(array $attrs = []): ExamApplication
    {
        return ExamApplication::create(array_merge([
            'user_id' => User::factory()->create()->id,
            'exam_type_id' => $this->type->id,
            'application_order' => 1,
            'plan_date' => self::DATE,
            'plan_slot' => 1,
            'plan_room' => '1',
        ], $attrs));
    }
}
