<?php

namespace Tests\Feature;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Models\ExamRegistration;
use App\Models\ExamType;
use App\Models\GuideExaminer;
use App\Models\ThesisCheck;
use App\Models\User;
use App\Services\Thesis\ThesisCheckAssigner;
use Database\Seeders\ExamSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ThesisCheckAssignerTest extends TestCase
{
    use RefreshDatabase;

    protected ThesisCheckAssigner $assigner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->seed(ExamSeeder::class);
        $this->assigner = new ThesisCheckAssigner;
    }

    protected function userWithRole(string $role, ?string $name = null): User
    {
        $user = User::factory()->create($name ? ['name' => $name] : []);
        $user->assignRole($role);

        return $user;
    }

    protected function check(?User $student = null, ThesisCheckStatus $status = ThesisCheckStatus::Submitted): ThesisCheck
    {
        $student ??= User::factory()->create();

        return ThesisCheck::create([
            'user_id' => $student->id,
            'kind' => ThesisCheckKind::Similarity,
            'status' => $status,
            'base_path' => ['2026-12', '202151001'],
        ]);
    }

    protected function register(User $student, array $attrs): ExamRegistration
    {
        return ExamRegistration::factory()
            ->forStudent($student)
            ->forExamType(ExamType::firstOrFail())
            ->withoutSync()
            ->create($attrs);
    }

    public function test_assign_sets_assignee_status_and_event(): void
    {
        $ketua = $this->userWithRole('ketua dbs');
        $member = $this->userWithRole('anggota dbs');
        $check = $this->check();

        $this->assigner->assign($check, $member, $ketua);

        $check->refresh();
        $this->assertSame($member->id, $check->assignee_id);
        $this->assertSame($ketua->id, $check->assigned_by);
        $this->assertNotNull($check->assigned_at);
        $this->assertSame(ThesisCheckStatus::InReview, $check->status);
        $event = $check->events()->latest('id')->first();
        $this->assertSame('assigned', $event->type);
        $this->assertSame('diajukan', $event->from_status);
        $this->assertSame('diperiksa', $event->to_status);
        $this->assertSame($ketua->id, $event->actor_id);
    }

    public function test_reassign_keeps_status_and_logs(): void
    {
        $ketua = $this->userWithRole('ketua dbs');
        $a = $this->userWithRole('anggota dbs', 'Ani Lama');
        $b = $this->userWithRole('anggota dbs', 'Budi Baru');
        $check = $this->check();
        $this->assigner->assign($check, $a, $ketua);

        $this->assigner->assign($check, $b, $ketua);

        $check->refresh();
        $this->assertSame($b->id, $check->assignee_id);
        $this->assertSame(ThesisCheckStatus::InReview, $check->status);
        $event = $check->events()->latest('id')->first();
        $this->assertSame('reassigned', $event->type);
        $this->assertStringContainsString('Ani Lama', $event->note);
        $this->assertStringContainsString('Budi Baru', $event->note);
    }

    public function test_same_person_is_noop(): void
    {
        $ketua = $this->userWithRole('ketua dbs');
        $a = $this->userWithRole('anggota dbs');
        $check = $this->check();
        $this->assigner->assign($check, $a, $ketua);

        $this->assigner->assign($check, $a, $ketua);

        $this->assertSame(1, $check->events()->count());
    }

    public function test_admin_can_assign(): void
    {
        $admin = $this->userWithRole('admin');
        $a = $this->userWithRole('anggota dbs');
        $check = $this->check();

        $this->assigner->assign($check, $a, $admin);

        $this->assertSame($a->id, $check->fresh()->assignee_id);
    }

    public function test_guide_cannot_be_assigned(): void
    {
        $ketua = $this->userWithRole('ketua dbs');
        $guide = $this->userWithRole('anggota dbs');
        $student = User::factory()->create();
        $this->register($student, ['guide1_id' => $guide->id]);
        $check = $this->check($student);

        $this->assertTrue($this->assigner->hasConflict($check, $guide));
        $this->expectException(ValidationException::class);
        $this->assigner->assign($check, $guide, $ketua);
    }

    public function test_examiner_cannot_be_assigned(): void
    {
        $ketua = $this->userWithRole('ketua dbs');
        $examiner = $this->userWithRole('anggota dbs');
        $student = User::factory()->create();
        $this->register($student, ['examiner3_id' => $examiner->id]);
        $check = $this->check($student);

        $this->assertTrue($this->assigner->hasConflict($check, $examiner));

        $other = $this->userWithRole('anggota dbs');
        $student2 = User::factory()->create();
        GuideExaminer::create(['user_id' => $student2->id, 'year_generation' => 2021, 'examiner1_id' => $other->id]);
        $check2 = $this->check($student2);
        $this->assertTrue($this->assigner->hasConflict($check2, $other));

        $this->expectException(ValidationException::class);
        $this->assigner->assign($check, $examiner, $ketua);
    }

    public function test_non_anggota_rejected(): void
    {
        $ketua = $this->userWithRole('ketua dbs');
        $dosen = $this->userWithRole('dosen');
        $check = $this->check();

        try {
            $this->assigner->assign($check, $dosen, $ketua);
            $this->fail('Seharusnya ditolak.');
        } catch (ValidationException) {
            $this->assertNull($check->fresh()->assignee_id);
        }
    }

    public function test_non_ketua_actor_rejected(): void
    {
        $member = $this->userWithRole('anggota dbs');
        $dosen = $this->userWithRole('dosen');
        $target = $this->userWithRole('anggota dbs');
        $check = $this->check();

        foreach ([$member, $dosen] as $actor) {
            try {
                $this->assigner->assign($check, $target, $actor);
                $this->fail('Seharusnya ditolak.');
            } catch (ValidationException) {
            }
        }
        $this->assertNull($check->fresh()->assignee_id);
    }

    public function test_assign_many_is_atomic(): void
    {
        $ketua = $this->userWithRole('ketua dbs');
        $member = $this->userWithRole('anggota dbs');
        $ok = $this->check();
        $student = User::factory()->create();
        $this->register($student, ['guide1_id' => $member->id]);
        $bad = $this->check($student);

        try {
            $this->assigner->assignMany([$ok, $bad], $member, $ketua);
            $this->fail('Seharusnya ditolak.');
        } catch (ValidationException) {
            $this->assertNull($ok->fresh()->assignee_id);
            $this->assertSame(ThesisCheckStatus::Submitted, $ok->fresh()->status);
            $this->assertNull($bad->fresh()->assignee_id);
        }

        $ok2 = $this->check();
        $this->assigner->assignMany([$ok, $ok2], $member, $ketua);
        $this->assertSame($member->id, $ok->fresh()->assignee_id);
        $this->assertSame($member->id, $ok2->fresh()->assignee_id);
    }

    public function test_candidates_exclude_conflicts_and_report_workload(): void
    {
        $ketua = $this->userWithRole('ketua dbs');
        $busy = $this->userWithRole('anggota dbs', 'Aaa Sibuk');
        $free = $this->userWithRole('anggota dbs', 'Zzz Longgar');
        $conflict = $this->userWithRole('anggota dbs', 'Bbb Bentrok');
        $this->userWithRole('dosen');

        $student = User::factory()->create();
        $this->register($student, ['guide2_id' => $conflict->id]);
        $check = $this->check($student);

        $this->assigner->assign($this->check(), $busy, $ketua);
        $this->assigner->assign($this->check(), $busy, $ketua);

        $list = $this->assigner->candidates($check);

        $this->assertEquals([$free->id, $busy->id], $list->pluck('id')->all());
        $this->assertSame(0, $list[0]->active_count);
        $this->assertSame(2, $list[1]->active_count);
    }

    public function test_cannot_assign_after_letter_issued(): void
    {
        $ketua = $this->userWithRole('ketua dbs');
        $member = $this->userWithRole('anggota dbs');

        foreach ([ThesisCheckStatus::Met, ThesisCheckStatus::LetterIssued] as $status) {
            $check = $this->check(null, $status);
            try {
                $this->assigner->assign($check, $member, $ketua);
                $this->fail('Seharusnya ditolak.');
            } catch (ValidationException) {
                $this->assertNull($check->fresh()->assignee_id);
            }
        }
    }
}
