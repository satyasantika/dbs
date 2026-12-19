<?php

namespace Tests\Feature;

use App\Models\ExamApplication;
use App\Models\ExaminerUnavailability;
use App\Models\ExamRegistration;
use App\Models\ExamType;
use App\Models\User;
use App\Services\Examination\ExamScheduleBoardBuilder;
use App\Services\Examination\SintesysSyncRecorder;
use App\Support\Schedule\ScheduleEntry;
use Database\Seeders\ExamSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExamScheduleBoardBuilderTest extends TestCase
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

    public function test_ujian_sintesys_jam_slot_dan_ruang_apa_adanya(): void
    {
        $dosen = User::factory()->create(['name' => 'Dosen A']);
        $reg = $this->registration(['exam_time' => '08:05:00', 'room' => '7', 'examiner1_id' => $dosen->id]);
        $this->registration(['exam_date' => '2026-12-22', 'exam_time' => '08:05:00']);

        $board = (new ExamScheduleBoardBuilder(new SintesysSyncRecorder))->build(self::DATE);

        $this->assertCount(1, $board['entries']);
        $entry = $board['entries'][0];
        $this->assertInstanceOf(ScheduleEntry::class, $entry);
        $this->assertSame('sintesys:'.$reg->id, $entry->key);
        $this->assertSame('sintesys', $entry->source);
        $this->assertSame($reg->id, $entry->id);
        $this->assertSame(2, $entry->slot);
        $this->assertSame('08:05', $entry->time);
        $this->assertSame('7', $entry->room);
        $this->assertFalse($entry->offGridTime);
        $this->assertFalse($entry->movedInSintesys);
        $this->assertSame($dosen->id, $entry->dosen['examiner1_id']);
        $this->assertSame(ScheduleEntry::DOSEN_KEYS, array_keys($entry->dosen));
        $this->assertSame($reg->student->name, $entry->student);
        $this->assertSame($this->type->name, $entry->typeLabel);
    }

    public function test_jam_di_luar_semua_slot_slot_null_dan_off_grid(): void
    {
        $this->registration(['exam_time' => '12:20:00']);
        $this->registration(['exam_time' => '08:30:00']);

        $entries = (new ExamScheduleBoardBuilder(new SintesysSyncRecorder))->build(self::DATE)['entries'];
        $byTime = collect($entries)->keyBy('time');

        $this->assertNull($byTime['12:20']->slot);
        $this->assertTrue($byTime['12:20']->offGridTime);
        $this->assertSame(2, $byTime['08:30']->slot);
        $this->assertTrue($byTime['08:30']->offGridTime);
    }

    public function test_rencana_aktif_muncul_sebagai_plan_dan_yang_terhubung_tidak_dobel(): void
    {
        $dosen = User::factory()->create(['name' => 'Dosen B']);
        $planned = $this->application(1, [
            'plan_date' => self::DATE, 'plan_slot' => 3, 'plan_room' => '2',
            'plan_examiner1_id' => $dosen->id, 'plan_guide2_id' => $dosen->id,
        ]);
        $this->application(2, ['plan_date' => '2026-12-22', 'plan_slot' => 3]);

        $linked = $this->application(3, ['plan_date' => self::DATE, 'plan_slot' => 1]);
        $reg = $this->registration(['user_id' => $linked->user_id, 'exam_time' => '07:00:00']);
        $linked->update(['exam_registration_id' => $reg->id]);

        $board = (new ExamScheduleBoardBuilder(new SintesysSyncRecorder))->build(self::DATE);
        $keys = array_map(fn (ScheduleEntry $e) => $e->key, $board['entries']);

        $this->assertEqualsCanonicalizing(['sintesys:'.$reg->id, 'plan:'.$planned->id], $keys);

        $plan = collect($board['entries'])->firstWhere('key', 'plan:'.$planned->id);
        $this->assertSame('plan', $plan->source);
        $this->assertSame(3, $plan->slot);
        $this->assertSame('09:10', $plan->time);
        $this->assertSame('2', $plan->room);
        $this->assertFalse($plan->offGridTime);
        $this->assertSame($dosen->id, $plan->dosen['examiner1_id']);
        $this->assertSame($dosen->id, $plan->dosen['guide2_id']);

        $this->assertSame(['dual_role'], array_map(fn ($c) => $c->kind, $board['conflicts']));
        $this->assertStringContainsString('Dosen B', $board['conflicts'][0]->message);
    }

    public function test_rencana_daring_ruang_null(): void
    {
        $this->application(1, ['plan_date' => self::DATE, 'plan_slot' => 2, 'plan_room' => null]);

        $entry = (new ExamScheduleBoardBuilder(new SintesysSyncRecorder))->build(self::DATE)['entries'][0];

        $this->assertNull($entry->room);
    }

    public function test_pengajuan_berhalangan_tanggal_itu_saja_dan_ikut_bentrok(): void
    {
        $dosen = User::factory()->create();
        $this->registration(['exam_time' => '09:10:00', 'examiner2_id' => $dosen->id]);
        $match = ExaminerUnavailability::create(['user_id' => $dosen->id, 'date' => self::DATE, 'slot_from' => 3, 'slot_to' => 3]);
        ExaminerUnavailability::create(['user_id' => $dosen->id, 'date' => '2026-12-22']);

        $board = (new ExamScheduleBoardBuilder(new SintesysSyncRecorder))->build(self::DATE);

        $this->assertSame([$match->id], array_map(fn ($u) => $u->id, $board['unavailabilities']));
        $this->assertSame(['unavailable'], array_map(fn ($c) => $c->kind, $board['conflicts']));
    }

    public function test_fresh_mengikuti_recorder(): void
    {
        $builder = new ExamScheduleBoardBuilder(new SintesysSyncRecorder);

        $before = $builder->build(self::DATE);
        $this->assertFalse($before['fresh']);
        $this->assertNull($before['syncedAt']);

        (new SintesysSyncRecorder)->record(self::DATE, self::DATE);
        $after = $builder->build(self::DATE);
        $this->assertTrue($after['fresh']);
        $this->assertNotNull($after['syncedAt']);

        $this->travel(25)->hours();
        $this->assertFalse($builder->build(self::DATE)['fresh']);
    }

    public function test_bentrok_dengan_sintesys_usang_kuning(): void
    {
        $dosen = User::factory()->create();
        $this->registration(['exam_time' => '08:05:00', 'room' => '1', 'examiner1_id' => $dosen->id]);
        $this->application(1, ['plan_date' => self::DATE, 'plan_slot' => 2, 'plan_room' => '3', 'plan_examiner1_id' => $dosen->id]);

        $conflicts = (new ExamScheduleBoardBuilder(new SintesysSyncRecorder))->build(self::DATE)['conflicts'];

        $this->assertSame(['dosen'], array_map(fn ($c) => $c->kind, $conflicts));
        $this->assertSame('yellow', $conflicts[0]->severity);
    }

    public function test_ujian_sintesys_daring_tanpa_ruang(): void
    {
        $withLink = $this->registration(['exam_time' => '08:05:00', 'room' => 'Ruang Sidang', 'online_link' => 'https://zoom.us/j/1']);
        $word = $this->registration(['exam_time' => '09:10:00', 'room' => ' Zoom ']);
        $room = $this->registration(['exam_time' => '10:15:00', 'room' => '2', 'online_link' => null]);

        $board = (new ExamScheduleBoardBuilder(new SintesysSyncRecorder))->build(self::DATE);
        $rooms = collect($board['entries'])->mapWithKeys(fn (ScheduleEntry $e) => [$e->id => $e->room]);

        $this->assertNull($rooms[$withLink->id]);
        $this->assertNull($rooms[$word->id]);
        $this->assertSame('2', $rooms[$room->id]);
    }

    public function test_rencana_dan_kandidat_memakai_jendela_slot_yang_sama(): void
    {
        $dosen = User::factory()->create();
        $planned = $this->application(1, ['plan_date' => self::DATE, 'plan_slot' => 3, 'plan_room' => '1', 'plan_examiner1_id' => $dosen->id]);
        $candidate = $this->application(1, []);

        $entry = collect((new ExamScheduleBoardBuilder(new SintesysSyncRecorder))->build(self::DATE)['entries'])
            ->first(fn (ScheduleEntry $e) => $e->key === 'plan:'.$planned->id);
        $this->assertSame(3, $entry->slot);

        $conflicts = app(\App\Services\Examination\ExamPlanService::class)
            ->conflictsFor($candidate, self::DATE, 3, '2', ['examiner1_id' => $dosen->id]);

        $this->assertSame(['dosen'], array_map(fn ($c) => $c->kind, $conflicts));
    }

    private function registration(array $attrs): ExamRegistration
    {
        $student = isset($attrs['user_id']) ? User::findOrFail($attrs['user_id']) : User::factory()->create();
        unset($attrs['user_id']);

        return ExamRegistration::factory()->withoutSync()->forStudent($student)->forExamType($this->type)->create(array_merge([
            'exam_date' => self::DATE,
            'room' => '1',
            'examiner1_id' => null,
            'examiner2_id' => null,
            'examiner3_id' => null,
            'guide1_id' => null,
            'guide2_id' => null,
            'chief_id' => null,
        ], $attrs));
    }

    private function application(int $order, array $attrs): ExamApplication
    {
        return ExamApplication::create(array_merge([
            'user_id' => User::factory()->create()->id,
            'exam_type_id' => $this->type->id,
            'application_order' => $order,
        ], $attrs));
    }
}
