<?php

namespace Tests\Feature;

use App\Models\ExamApplication;
use App\Models\ExamRegistration;
use App\Models\ExaminerUnavailability;
use App\Models\ExamType;
use App\Models\User;
use Database\Seeders\ExamSchedulePermissionDeltaSeeder;
use Database\Seeders\ExamSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExamScheduleSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_kolom_rencana_ada_di_exam_applications(): void
    {
        foreach ([
            'plan_date', 'plan_slot', 'plan_room', 'plan_online_link', 'plan_online_user', 'plan_online_password',
            'plan_examiner1_id', 'plan_examiner2_id', 'plan_examiner3_id', 'plan_guide1_id', 'plan_guide2_id',
        ] as $column) {
            $this->assertTrue(Schema::hasColumn('exam_applications', $column), $column);
        }
        $this->assertTrue(Schema::hasColumns('examiner_unavailabilities', ['user_id', 'date', 'slot_from', 'slot_to', 'note']));
        $this->assertTrue(Schema::hasColumns('sintesys_sync_dates', ['date', 'synced_at']));
    }

    public function test_covers_untuk_sehari_penuh_dalam_dan_luar_rentang(): void
    {
        $full = new ExaminerUnavailability(['slot_from' => null, 'slot_to' => null]);
        $this->assertTrue($full->covers(1));
        $this->assertTrue($full->covers(5));

        $range = new ExaminerUnavailability(['slot_from' => 2, 'slot_to' => 3]);
        $this->assertFalse($range->covers(1));
        $this->assertTrue($range->covers(2));
        $this->assertTrue($range->covers(3));
        $this->assertFalse($range->covers(4));
    }

    public function test_date_di_cast_ke_tanggal(): void
    {
        $this->seed(PermissionSeeder::class);
        $u = $this->user();
        $row = ExaminerUnavailability::create(['user_id' => $u->id, 'date' => '2026-12-20']);
        $this->assertSame('2026-12-20', $row->fresh()->date->toDateString());
    }

    public function test_scope_with_active_plan(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(ExamSeeder::class);
        $type = ExamType::firstOrFail();

        $planned = $this->application($type, 1, ['plan_date' => '2026-12-20']);
        $this->application($type, 2, []); // tanpa rencana
        $linked = $this->application($type, 3, ['plan_date' => '2026-12-20']);
        $reg = ExamRegistration::factory()->withoutSync()->forStudent($linked->student)->create();
        $linked->update(['exam_registration_id' => $reg->id]);

        $ids = ExamApplication::withActivePlan()->pluck('id')->all();
        $this->assertSame([$planned->id], $ids);
    }

    public function test_izin_dan_seeder_delta_idempoten(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(ExamSchedulePermissionDeltaSeeder::class);
        $this->seed(ExamSchedulePermissionDeltaSeeder::class);

        $dbs = User::factory()->create()->assignRole('dbs');
        $admin = User::factory()->create()->assignRole('admin');
        $dosen = User::factory()->create()->assignRole('dosen');

        $this->assertTrue($dbs->hasPermissionTo('access exam/schedule-planner'));
        $this->assertTrue($admin->hasPermissionTo('access exam/schedule-planner'));
        $this->assertFalse($dosen->hasPermissionTo('access exam/schedule-planner'));
        $this->assertTrue($dosen->hasPermissionTo('manage exam unavailability'));
        $this->assertFalse($dbs->hasPermissionTo('manage exam unavailability'));
    }

    protected function user(): User
    {
        return User::factory()->create();
    }

    protected function application(ExamType $type, int $order, array $attrs): ExamApplication
    {
        return ExamApplication::create(array_merge([
            'user_id' => $this->user()->id,
            'exam_type_id' => $type->id,
            'application_order' => $order,
        ], $attrs));
    }
}
