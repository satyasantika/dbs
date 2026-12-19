<?php

namespace Tests\Feature;

use App\Models\ExamApplication;
use App\Models\ExamRegistration;
use App\Models\ExamType;
use App\Models\User;
use App\Services\Examination\ExamPlanService;
use App\Services\Examination\ExamScheduleBoardBuilder;
use App\Support\Schedule\ScheduleEntry;
use Database\Seeders\ExamSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ExamPlanServiceTest extends TestCase
{
    use RefreshDatabase;

    private const DATE = '2026-12-21';

    private ExamType $type;

    private ExamPlanService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->seed(ExamSeeder::class);
        $this->type = ExamType::firstOrFail();
        $this->service = app(ExamPlanService::class);
    }

    public function test_place_mengisi_semua_kolom_rencana(): void
    {
        $d = User::factory()->count(5)->create()->pluck('id')->all();
        $app = $this->application(1);

        $result = $this->service->place($app, self::DATE, 3, '2', [
            'examiner1_id' => $d[0], 'examiner2_id' => $d[1], 'examiner3_id' => $d[2],
            'guide1_id' => $d[3], 'guide2_id' => $d[4],
        ]);

        $fresh = $result->fresh();
        $this->assertSame(self::DATE, $fresh->getRawOriginal('plan_date'));
        $this->assertSame(3, (int) $fresh->plan_slot);
        $this->assertSame('2', $fresh->plan_room);
        $this->assertSame($d, [
            $fresh->plan_examiner1_id, $fresh->plan_examiner2_id, $fresh->plan_examiner3_id,
            $fresh->plan_guide1_id, $fresh->plan_guide2_id,
        ]);
        $this->assertNull($fresh->plan_online_link);
    }

    public function test_place_kedua_memindahkan_bukan_menambah(): void
    {
        $app = $this->application(1);
        $this->service->place($app, self::DATE, 1, '1', []);
        $this->service->place($app->fresh(), '2026-12-22', 4, '3', []);

        $this->assertSame(1, ExamApplication::query()->whereNotNull('plan_date')->count());
        $fresh = $app->fresh();
        $this->assertSame('2026-12-22', $fresh->getRawOriginal('plan_date'));
        $this->assertSame(4, (int) $fresh->plan_slot);
        $this->assertSame('3', $fresh->plan_room);
        $this->assertSame([], $this->board(self::DATE)['entries']);
    }

    public function test_place_pada_pendaftaran_terhubung_ditolak_tanpa_mengubah(): void
    {
        $app = $this->application(1);
        $reg = $this->registrationFor($app);
        $app->refresh();
        $this->assertTrue($app->isScheduled());

        try {
            $this->service->place($app, self::DATE, 1, '1', []);
            $this->fail('Seharusnya melempar ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('plan', $e->errors());
        }

        $this->assertNull($app->fresh()->plan_date);
        $this->assertNull($app->fresh()->plan_slot);
    }

    public function test_slot_dan_ruang_tidak_sah_ditolak(): void
    {
        $app = $this->application(1);

        foreach ([[9, '1'], [0, '1'], [1, '9']] as [$slot, $room]) {
            try {
                $this->service->place($app, self::DATE, $slot, $room, []);
                $this->fail("slot {$slot} ruang {$room} seharusnya ditolak");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('plan', $e->errors());
            }
        }

        $this->assertNull($app->fresh()->plan_date);
    }

    public function test_ruang_null_tanpa_data_daring_ditolak(): void
    {
        $app = $this->application(1);

        try {
            $this->service->place($app, self::DATE, 1, null, [], []);
            $this->fail('Seharusnya ditolak');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('plan', $e->errors());
        }
    }

    public function test_daring_tanpa_tautan_diterima_dan_tautan_kosong(): void
    {
        $app = $this->application(1);

        $this->service->place($app, self::DATE, 1, null, [], ['link' => '', 'user' => '', 'password' => '']);

        $fresh = $app->fresh();
        $this->assertSame(self::DATE, $fresh->getRawOriginal('plan_date'));
        $this->assertNull($fresh->plan_room);
        $this->assertNull($fresh->plan_online_link);
    }

    public function test_ruang_null_dengan_data_daring_diterima(): void
    {
        $app = $this->application(1);

        $this->service->place($app, self::DATE, 1, null, [], [
            'link' => 'https://zoom.test/x', 'user' => 'u1', 'password' => 'pw',
        ]);

        $fresh = $app->fresh();
        $this->assertNull($fresh->plan_room);
        $this->assertSame('https://zoom.test/x', $fresh->plan_online_link);
        $this->assertSame('u1', $fresh->plan_online_user);
        $this->assertSame('pw', $fresh->plan_online_password);
    }

    public function test_pindah_ke_luring_mengosongkan_data_daring_lama(): void
    {
        $app = $this->application(1);
        $this->service->place($app, self::DATE, 1, null, [], ['link' => 'https://zoom.test/x', 'user' => 'u', 'password' => 'p']);
        $this->service->place($app->fresh(), self::DATE, 1, '2', []);

        $fresh = $app->fresh();
        $this->assertNull($fresh->plan_online_link);
        $this->assertNull($fresh->plan_online_user);
        $this->assertNull($fresh->plan_online_password);
    }

    public function test_place_tidak_melempar_karena_bentrok(): void
    {
        $dosen = User::factory()->create();
        $a = $this->application(1);
        $b = $this->application(2);
        $this->service->place($a, self::DATE, 2, '1', ['examiner1_id' => $dosen->id]);
        $this->service->place($b, self::DATE, 2, '2', ['examiner1_id' => $dosen->id]);

        $this->assertSame(2, ExamApplication::query()->whereNotNull('plan_date')->count());
    }

    public function test_clear_mengosongkan_semua_kolom_rencana(): void
    {
        $dosen = User::factory()->create();
        $app = $this->application(1);
        $this->service->place($app, self::DATE, 2, null, ['guide2_id' => $dosen->id], ['link' => 'https://zoom.test/x', 'user' => 'u', 'password' => 'p']);

        $this->service->clear($app->fresh());

        $fresh = $app->fresh();
        foreach ($fresh->getAttributes() as $column => $value) {
            if (str_starts_with($column, 'plan_')) {
                $this->assertNull($value, $column);
            }
        }
    }

    public function test_clear_tidak_berbuat_apa_apa_bila_terhubung(): void
    {
        $app = $this->application(1, ['plan_date' => self::DATE, 'plan_slot' => 2, 'plan_room' => '1']);
        $this->registrationFor($app);

        $this->service->clear($app->fresh());

        $this->assertSame(2, (int) $app->fresh()->plan_slot);
        $this->assertSame('1', $app->fresh()->plan_room);
    }

    public function test_conflicts_for_melaporkan_dosen_sama_di_slot_sama_sebagai_merah(): void
    {
        $dosen = User::factory()->create();
        $other = $this->application(1);
        $this->service->place($other, self::DATE, 2, '1', ['examiner1_id' => $dosen->id]);
        $candidate = $this->application(2);

        $conflicts = $this->service->conflictsFor($candidate, self::DATE, 2, '2', ['examiner2_id' => $dosen->id]);

        $this->assertNotEmpty($conflicts);
        $red = array_values(array_filter($conflicts, fn ($c) => $c->kind === 'dosen'));
        $this->assertCount(1, $red);
        $this->assertSame('red', $red[0]->severity);
        $this->assertEqualsCanonicalizing(['plan:'.$other->id, 'plan:'.$candidate->id], $red[0]->entryKeys);
        $this->assertNull($candidate->fresh()->plan_date);
    }

    public function test_conflicts_for_hanya_yang_melibatkan_kandidat(): void
    {
        $dosen = User::factory()->create();
        $this->service->place($this->application(1), self::DATE, 2, '1', ['examiner1_id' => $dosen->id]);
        $this->service->place($this->application(2), self::DATE, 2, '2', ['examiner1_id' => $dosen->id]);
        $candidate = $this->application(3);

        $this->assertSame([], $this->service->conflictsFor($candidate, self::DATE, 5, '3', []));
    }

    public function test_conflicts_for_tidak_bentrok_dengan_diri_sendiri_saat_dipindah(): void
    {
        $dosen = User::factory()->create();
        $app = $this->application(1);
        $this->service->place($app, self::DATE, 2, '1', ['examiner1_id' => $dosen->id]);

        $this->assertSame([], $this->service->conflictsFor($app->fresh(), self::DATE, 2, '1', ['examiner1_id' => $dosen->id]));
        $this->assertSame([], $this->service->conflictsFor($app->fresh(), self::DATE, 3, '1', ['examiner1_id' => $dosen->id]));
    }

    public function test_setelah_registrasi_dibuat_penghubung_menyingkirkan_rencana_dan_place_ditolak(): void
    {
        $app = $this->application(1);
        $this->service->place($app, self::DATE, 2, '1', []);
        $this->assertCount(1, $this->board(self::DATE)['entries']);

        // pendaftaran nyata melalui jalur penghubung asli (observer)
        $reg = $this->registrationFor($app);

        $keys = array_map(fn (ScheduleEntry $e) => $e->key, $this->board(self::DATE)['entries']);
        $this->assertSame(['sintesys:'.$reg->id], $keys);
        $this->assertNotContains('plan:'.$app->id, $keys);

        $this->expectException(ValidationException::class);
        $this->service->place($app->fresh(), self::DATE, 3, '1', []);
    }

    private function board(string $date): array
    {
        return app(ExamScheduleBoardBuilder::class)->build($date);
    }

    private function registrationFor(ExamApplication $app): ExamRegistration
    {
        return ExamRegistration::factory()->withoutSync()
            ->forStudent($app->student)->forExamType($this->type)
            ->create([
                'exam_date' => self::DATE, 'exam_time' => '08:05:00', 'room' => '1',
                'examiner1_id' => null, 'examiner2_id' => null, 'examiner3_id' => null,
                'guide1_id' => null, 'guide2_id' => null, 'chief_id' => null,
            ]);
    }

    private function application(int $order, array $attrs = []): ExamApplication
    {
        return ExamApplication::create(array_merge([
            'user_id' => User::factory()->create()->id,
            'exam_type_id' => $this->type->id,
            'application_order' => $order,
        ], $attrs));
    }
}
