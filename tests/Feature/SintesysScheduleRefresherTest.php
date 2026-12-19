<?php

namespace Tests\Feature;

use App\Models\ExamRegistration;
use App\Models\User;
use App\Services\Examination\ExamScheduleBoardBuilder;
use App\Services\Examination\SintesysScheduleRefresher;
use App\Services\Examination\SintesysSyncRecorder;
use App\Services\Sintesys\SintesysException;
use App\Support\SintesysExamTypeMap;
use Database\Seeders\ExamSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SintesysScheduleRefresherTest extends TestCase
{
    use RefreshDatabase;

    private const DATE = '2025-10-15';

    private int $typeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->seed(ExamSeeder::class);
        $this->typeId = SintesysExamTypeMap::localExamTypeId(null, 'Ujian Proposal');
    }

    public function test_menandai_yang_dipindah_tanpa_menulis_registrasi_dan_mencatat_kesegaran(): void
    {
        $stay = $this->registration('222151146');
        $moved = $this->registration('222151147');
        Http::fake(['*' => Http::response(['data' => [$this->row('222151146')]], 200)]);

        $result = app(SintesysScheduleRefresher::class)->refresh(self::DATE);

        $this->assertSame([$moved->id], $result['moved']);
        $this->assertSame(1, $result['rows']);
        $this->assertSame(0, $result['new']);
        $this->assertDatabaseHas('exam_registrations', ['id' => $stay->id]);
        $this->assertDatabaseHas('exam_registrations', ['id' => $moved->id]);
        $this->assertTrue(app(SintesysSyncRecorder::class)->isFresh(self::DATE));
        $this->assertSame([$moved->id], Cache::get('sintesys-moved:'.self::DATE));
    }

    public function test_ujian_baru_di_sintesys_menahan_kesegaran_tetapi_tetap_menandai_dipindah(): void
    {
        $this->registration('222151146');
        $moved = $this->registration('222151147');
        Http::fake(['*' => Http::response(['data' => [$this->row('222151146'), $this->row('222151199')]], 200)]);

        $result = app(SintesysScheduleRefresher::class)->refresh(self::DATE);

        $this->assertSame(1, $result['new']);
        $this->assertSame(2, $result['rows']);
        $this->assertSame([$moved->id], $result['moved']);
        $this->assertFalse(app(SintesysSyncRecorder::class)->isFresh(self::DATE));
        $this->assertNull(app(SintesysSyncRecorder::class)->syncedAt(self::DATE));
        $this->assertSame([$moved->id], Cache::get('sintesys-moved:'.self::DATE));
        $this->assertSame(2, ExamRegistration::query()->count());
    }

    public function test_gagal_tidak_mencatat_kesegaran_dan_pengecualian_naik(): void
    {
        $this->registration('222151146');
        Http::fake(['*' => Http::response([], 500)]);

        try {
            app(SintesysScheduleRefresher::class)->refresh(self::DATE);
            $this->fail('SintesysException diharapkan');
        } catch (SintesysException) {
            // diharapkan
        }

        $this->assertFalse(app(SintesysSyncRecorder::class)->isFresh(self::DATE));
        $this->assertNull(Cache::get('sintesys-moved:'.self::DATE));
    }

    public function test_refresh_berikutnya_menimpa_tanda_lama(): void
    {
        $this->registration('222151146');
        $moved = $this->registration('222151147');
        Http::fake(['*' => Http::sequence()
            ->push(['data' => [$this->row('222151146')]], 200)
            ->push(['data' => [$this->row('222151146'), $this->row('222151147')]], 200)]);
        app(SintesysScheduleRefresher::class)->refresh(self::DATE);
        $this->assertSame([$moved->id], Cache::get('sintesys-moved:'.self::DATE));

        $result = app(SintesysScheduleRefresher::class)->refresh(self::DATE);

        $this->assertSame([], $result['moved']);
        $this->assertSame([], Cache::get('sintesys-moved:'.self::DATE));
        $this->assertNotNull($moved->fresh());
    }

    public function test_builder_menandai_moved_dan_tidak_ada_bentrok_untuknya(): void
    {
        $dosen = User::factory()->create();
        $this->registration('222151146', ['examiner1_id' => $dosen->id, 'room' => '1']);
        $moved = $this->registration('222151147', ['examiner1_id' => $dosen->id, 'room' => '1']);

        $before = app(ExamScheduleBoardBuilder::class)->build(self::DATE);
        $this->assertNotEmpty($before['conflicts']);

        Http::fake(['*' => Http::response(['data' => [$this->row('222151146')]], 200)]);
        app(SintesysScheduleRefresher::class)->refresh(self::DATE);

        $board = app(ExamScheduleBoardBuilder::class)->build(self::DATE);
        $flags = collect($board['entries'])->mapWithKeys(fn ($e) => [$e->id => $e->movedInSintesys]);
        $this->assertTrue($flags[$moved->id]);
        $this->assertSame([], $board['conflicts']);
    }

    private function registration(string $nim, array $attrs = []): ExamRegistration
    {
        $student = User::factory()->create(['username' => $nim]);

        return ExamRegistration::factory()->withoutSync()->forStudent($student)->create(array_merge([
            'exam_type_id' => $this->typeId,
            'exam_date' => self::DATE,
            'exam_time' => '08:05:00',
            'room' => '1',
            'examiner1_id' => null,
            'examiner2_id' => null,
            'examiner3_id' => null,
            'guide1_id' => null,
            'guide2_id' => null,
            'chief_id' => null,
        ], $attrs));
    }

    private function row(string $nim): array
    {
        return [
            'kode_prodi' => '2151',
            'nama' => 'MAHASISWA '.$nim,
            'nim' => $nim,
            'jenis_ujian' => 'Ujian Proposal',
            'tanggal_ujian' => self::DATE.' 08:05:00',
            'tempat_ujian' => '1',
            'penguji' => [],
        ];
    }
}
