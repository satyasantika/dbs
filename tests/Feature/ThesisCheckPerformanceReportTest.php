<?php

namespace Tests\Feature;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Models\ThesisCheck;
use App\Models\ThesisCheckEvent;
use App\Models\ThesisCheckRound;
use App\Models\User;
use App\Services\Thesis\ThesisCheckPerformanceReport;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThesisCheckPerformanceReportTest extends TestCase
{
    use RefreshDatabase;

    protected ThesisCheckPerformanceReport $report;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->report = new ThesisCheckPerformanceReport;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function member(string $name = 'Anggota'): User
    {
        return User::factory()->create(['name' => $name])->assignRole('anggota dbs');
    }

    protected function check(?User $assignee, ThesisCheckStatus $status = ThesisCheckStatus::InReview, $assignedAt = null): ThesisCheck
    {
        return ThesisCheck::create([
            'user_id' => User::factory()->create()->id,
            'kind' => ThesisCheckKind::Similarity,
            'status' => $status,
            'base_path' => ['2026-12', '202151001'],
            'assignee_id' => $assignee?->id,
            'assigned_at' => $assignedAt,
        ]);
    }

    protected function event(ThesisCheck $check, ?User $actor, string $type, string $at): ThesisCheckEvent
    {
        return ThesisCheckEvent::create([
            'thesis_check_id' => $check->id,
            'actor_id' => $actor?->id,
            'type' => $type,
            'created_at' => Carbon::parse($at),
        ]);
    }

    protected function row($rows, User $member): array
    {
        return $rows->first(fn ($r) => $r['member']->is($member));
    }

    protected function period(): array
    {
        return [Carbon::parse('2026-12-01 00:00:00'), Carbon::parse('2026-12-31 23:59:59')];
    }

    public function test_counts_active_and_finished(): void
    {
        $m = $this->member();
        $this->check($m, ThesisCheckStatus::Submitted);
        $this->check($m, ThesisCheckStatus::InReview);
        $this->check($m, ThesisCheckStatus::NeedsRevision);
        $this->check($m, ThesisCheckStatus::Met);
        $done = $this->check($m, ThesisCheckStatus::LetterIssued);
        $this->event($done, $m, 'met_declared', '2026-12-10 10:00:00');
        $this->event($done, $m, 'revision_requested', '2026-12-11 10:00:00');

        $row = $this->row($this->report->forPeriod(...$this->period()), $m);

        $this->assertSame(2, $row['active']); // perlu_revisi menunggu mahasiswa, bukan pekerjaan aktif
        $this->assertSame(2, $row['finished']);
    }

    public function test_average_hours_between_assignment_and_decision(): void
    {
        $m = $this->member();
        $a = $this->check($m);
        $this->event($a, null, 'assigned', '2026-12-07 10:00:00');
        $this->event($a, $m, 'revision_requested', '2026-12-07 16:30:00');

        $b = $this->check($m);
        $this->event($b, null, 'assigned', '2026-12-08 08:00:00');
        $this->event($b, null, 'reassigned', '2026-12-08 12:00:00');
        $this->event($b, $m, 'met_declared', '2026-12-08 14:00:00'); // 2 jam dari reassigned

        $c = $this->check($m); // tanpa event penugasan: tidak dihitung
        $this->event($c, $m, 'met_declared', '2026-12-09 09:00:00');

        $row = $this->row($this->report->forPeriod(...$this->period()), $m);

        $this->assertSame(3, $row['finished']);
        $this->assertSame(4.25, $row['avg_hours']); // (6.5 + 2) / 2
    }

    public function test_overdue_counts_only_business_days(): void
    {
        Carbon::setTestNow('2026-12-15 12:00:00'); // Selasa
        $m = $this->member();
        $this->check($m, ThesisCheckStatus::InReview, '2026-12-11 12:00:00'); // Jumat -> 2 hari kerja
        $this->check($m, ThesisCheckStatus::InReview, '2026-12-09 12:00:00'); // Rabu -> 4 hari kerja
        $this->check($m, ThesisCheckStatus::InReview, '2026-12-10 12:00:00'); // Kamis -> 3 hari kerja, belum terlambat
        $this->check($m, ThesisCheckStatus::Submitted, null);                 // belum ditugaskan
        $this->check($m, ThesisCheckStatus::Met, '2026-12-01 12:00:00');      // tidak aktif

        $row = $this->row($this->report->forPeriod(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31')), $m);

        $this->assertSame(1, $row['overdue']);
    }

    public function test_needs_revision_check_is_not_overdue(): void
    {
        Carbon::setTestNow('2026-12-15 12:00:00');
        $m = $this->member();
        $this->check($m, ThesisCheckStatus::NeedsRevision, '2026-12-01 12:00:00');

        $row = $this->row($this->report->forPeriod(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31')), $m);

        $this->assertSame(0, $row['overdue']);
        $this->assertSame(0, $row['active']);
    }

    public function test_resubmitted_round_restarts_the_overdue_clock(): void
    {
        Carbon::setTestNow('2026-12-15 12:00:00');
        $m = $this->member();
        $c = $this->check($m, ThesisCheckStatus::Submitted, '2026-12-01 12:00:00');
        $round = ThesisCheckRound::create(['thesis_check_id' => $c->id, 'round' => 2, 'files' => []]);
        $round->forceFill(['created_at' => '2026-12-14 09:00:00'])->save();

        $row = $this->row($this->report->forPeriod(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31')), $m);

        $this->assertSame(0, $row['overdue']);
        $this->assertSame(1, $row['active']);
    }

    public function test_submitted_check_assigned_long_ago_is_overdue(): void
    {
        Carbon::setTestNow('2026-12-15 12:00:00');
        $m = $this->member();
        $this->check($m, ThesisCheckStatus::Submitted, '2026-12-01 12:00:00');

        $row = $this->row($this->report->forPeriod(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31')), $m);

        $this->assertSame(1, $row['overdue']);
    }

    public function test_avg_hours_for_round_two_starts_at_round_submission(): void
    {
        $m = $this->member();
        $c = $this->check($m);
        $round = ThesisCheckRound::create(['thesis_check_id' => $c->id, 'round' => 2, 'files' => []]);
        $round->forceFill(['created_at' => '2026-12-10 08:00:00'])->save();
        $this->event($c, null, 'assigned', '2026-12-01 08:00:00');
        $e = $this->event($c, $m, 'met_declared', '2026-12-10 11:00:00');
        $e->forceFill(['round_id' => $round->id])->save();

        $row = $this->row($this->report->forPeriod(...$this->period()), $m);

        $this->assertSame(3.0, $row['avg_hours']);
    }

    public function test_revision_rate_null_when_no_decisions(): void
    {
        $m = $this->member();
        $this->check($m);

        $row = $this->row($this->report->forPeriod(...$this->period()), $m);

        $this->assertNull($row['revision_rate']);
        $this->assertNull($row['avg_hours']);

        $c = $this->check($m);
        $this->event($c, $m, 'revision_requested', '2026-12-10 10:00:00');
        $this->event($c, $m, 'met_declared', '2026-12-11 10:00:00');
        $this->event($c, $m, 'met_declared', '2026-12-12 10:00:00');

        $row = $this->row($this->report->forPeriod(...$this->period()), $m);
        $this->assertSame(0.3333, $row['revision_rate']);
    }

    public function test_period_filter(): void
    {
        $m = $this->member();
        $c = $this->check($m);
        $this->event($c, $m, 'met_declared', '2026-11-30 23:59:59');
        $this->event($c, $m, 'met_declared', '2026-12-01 00:00:00');
        $this->event($c, $m, 'revision_requested', '2026-12-31 23:59:59');
        $this->event($c, $m, 'met_declared', '2027-01-01 00:00:00');

        $row = $this->row($this->report->forPeriod(...$this->period()), $m);

        $this->assertSame(2, $row['finished']);
        $this->assertSame(0.5, $row['revision_rate']);
    }

    public function test_members_without_tasks_listed_with_zero(): void
    {
        $this->member('Budi');
        $this->member('Ani');
        User::factory()->create(['name' => 'Bukan Anggota']);

        $rows = $this->report->forPeriod(...$this->period());

        $this->assertSame(['Ani', 'Budi'], $rows->map(fn ($r) => $r['member']->name)->all());
        $this->assertSame(0, $rows[0]['active']);
        $this->assertSame(0, $rows[0]['finished']);
        $this->assertNull($rows[0]['avg_hours']);
        $this->assertSame(0, $rows[0]['overdue']);
        $this->assertNull($rows[0]['revision_rate']);
    }

    public function test_tasks_for_returns_active_checks_ordered_by_assigned_at(): void
    {
        $m = $this->member();
        $late = $this->check($m, ThesisCheckStatus::InReview, '2026-12-10 10:00:00');
        $early = $this->check($m, ThesisCheckStatus::Submitted, '2026-12-08 10:00:00');
        $this->check($m, ThesisCheckStatus::NeedsRevision, '2026-12-05 10:00:00');
        $this->check($m, ThesisCheckStatus::Met, '2026-12-01 10:00:00');
        $this->check($this->member('Lain'), ThesisCheckStatus::InReview, '2026-12-02 10:00:00');

        $tasks = $this->report->tasksFor($m);

        $this->assertSame([$early->id, $late->id], $tasks->pluck('id')->all());
        $this->assertTrue($tasks->first()->relationLoaded('student'));
    }
}
