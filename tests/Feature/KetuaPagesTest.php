<?php

namespace Tests\Feature;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Filament\Pemeriksaan\Pages\HasilMasuk;
use App\Filament\Pemeriksaan\Pages\KinerjaAnggota;
use App\Filament\Pemeriksaan\Pages\PenugasanKetua;
use App\Models\GuideExaminer;
use App\Models\ThesisCheck;
use App\Models\ThesisCheckEvent;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class KetuaPagesTest extends TestCase
{
    use RefreshDatabase;

    protected User $ketua;

    protected User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->ketua = User::factory()->create()->assignRole('ketua dbs');
        $this->member = User::factory()->create(['name' => 'Anggota Satu'])->assignRole('anggota dbs');
        Filament::setCurrentPanel(Filament::getPanel('pemeriksaan'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function check(ThesisCheckStatus $status = ThesisCheckStatus::Submitted, ?User $assignee = null, string $npm = '202151001', ThesisCheckKind $kind = ThesisCheckKind::Similarity, ?string $at = null): ThesisCheck
    {
        $student = User::factory()->create(['username' => $npm]);

        return ThesisCheck::create([
            'user_id' => $student->id, 'kind' => $kind, 'status' => $status,
            'assignee_id' => $assignee?->id, 'assigned_at' => $assignee ? now() : null,
            'base_path' => ['2026-12', $npm], 'created_at' => $at ?? now(),
        ]);
    }

    public function test_anggota_cannot_open_ketua_pages(): void
    {
        $this->actingAs($this->member);
        foreach (['penugasan', 'kinerja', 'hasil-masuk'] as $slug) {
            $this->get('/pemeriksaan/'.$slug)->assertForbidden();
        }
    }

    public function test_ketua_can_open_ketua_pages(): void
    {
        $this->actingAs($this->ketua);
        foreach (['penugasan', 'kinerja', 'hasil-masuk'] as $slug) {
            $this->get('/pemeriksaan/'.$slug)->assertOk();
        }
    }

    public function test_queue_lists_unassigned_oldest_first(): void
    {
        $newer = $this->check(npm: '202151002', at: '2026-12-10 10:00:00');
        $older = $this->check(npm: '202151003', at: '2026-12-01 10:00:00');
        $assigned = $this->check(ThesisCheckStatus::InReview, $this->member, '202151004');

        Livewire::actingAs($this->ketua)->test(PenugasanKetua::class)
            ->assertCanSeeTableRecords([$older, $newer], inOrder: true)
            ->assertCanNotSeeTableRecords([$assigned])
            ->call('setTab', 'berjalan')
            ->assertCanSeeTableRecords([$assigned])
            ->assertCanNotSeeTableRecords([$older, $newer]);
    }

    public function test_bulk_assign_action(): void
    {
        $a = $this->check(npm: '202151002');
        $b = $this->check(npm: '202151003');

        Livewire::actingAs($this->ketua)->test(PenugasanKetua::class)
            ->callTableBulkAction('assignMany', [$a, $b], ['assignee_id' => $this->member->id])
            ->assertHasNoTableBulkActionErrors();

        foreach ([$a, $b] as $check) {
            $check->refresh();
            $this->assertSame($this->member->id, $check->assignee_id);
            $this->assertSame(ThesisCheckStatus::InReview, $check->status);
            $this->assertSame(1, ThesisCheckEvent::where('thesis_check_id', $check->id)->where('type', 'assigned')->count());
        }
    }

    public function test_conflicting_member_not_offered(): void
    {
        $check = $this->check();
        $free = User::factory()->create(['name' => 'Anggota Bebas'])->assignRole('anggota dbs');
        GuideExaminer::create(['user_id' => $check->user_id, 'year_generation' => 2021, 'guide1_id' => $this->member->id]);

        $component = Livewire::actingAs($this->ketua)->test(PenugasanKetua::class);
        $component->callTableAction('assign', $check, ['assignee_id' => $this->member->id])
            ->assertHasTableActionErrors(['assignee_id']);
        $this->assertNull($check->fresh()->assignee_id);

        $component->callTableAction('assign', $check, ['assignee_id' => $free->id])->assertHasNoTableActionErrors();
        $this->assertSame($free->id, $check->fresh()->assignee_id);
    }

    public function test_reassign_action_moves_assignee(): void
    {
        $other = User::factory()->create()->assignRole('anggota dbs');
        $check = $this->check(ThesisCheckStatus::InReview, $this->member);

        Livewire::actingAs($this->ketua)->test(PenugasanKetua::class)
            ->call('setTab', 'berjalan')
            ->callTableAction('reassign', $check, ['assignee_id' => $other->id])
            ->assertHasNoTableActionErrors();

        $this->assertSame($other->id, $check->fresh()->assignee_id);
    }

    public function test_performance_page_renders_report_rows(): void
    {
        Carbon::setTestNow('2026-12-20 12:00:00');
        $check = $this->check(ThesisCheckStatus::Met, $this->member);
        ThesisCheckEvent::create(['thesis_check_id' => $check->id, 'actor_id' => $this->member->id, 'type' => 'assigned', 'created_at' => '2026-12-31 12:00:00']);
        ThesisCheckEvent::create(['thesis_check_id' => $check->id, 'actor_id' => $this->member->id, 'type' => 'met_declared', 'created_at' => '2026-12-31 18:00:00']);
        $this->check(ThesisCheckStatus::InReview, $this->member, '202151009');

        Livewire::actingAs($this->ketua)->test(KinerjaAnggota::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-31')
            ->assertSee('Anggota Satu')
            ->assertSee('6,0 jam')
            ->assertSee('0,0%')
            ->call('showTasks', $this->member->id)
            ->assertSee('Tugas aktif anggota')
            ->assertSee('202151009');

        Livewire::actingAs($this->ketua)->test(KinerjaAnggota::class)
            ->set('from', '2026-12-01')->set('to', '2026-12-30')
            ->assertDontSee('6,0 jam');
    }

    public function test_hasil_masuk_lists_only_memenuhi(): void
    {
        $met = $this->check(ThesisCheckStatus::Met, $this->member, '202151002');
        $met->rounds()->create(['round' => 1, 'files' => [], 'results' => ['bab_1' => 30], 'meta' => []]);
        $review = $this->check(ThesisCheckStatus::InReview, $this->member, '202151003');
        $issued = $this->check(ThesisCheckStatus::LetterIssued, $this->member, '202151004');

        Livewire::actingAs($this->ketua)->test(HasilMasuk::class)
            ->assertCanSeeTableRecords([$met])
            ->assertCanNotSeeTableRecords([$review, $issued])
            ->assertSee('Bab I 30% (≤'.config('thesis_checks.thresholds.1').'%)');
    }

    public function test_return_to_member_action_requires_note(): void
    {
        $check = $this->check(ThesisCheckStatus::Met, $this->member);
        $check->rounds()->create(['round' => 1, 'files' => [], 'meta' => []]);

        $component = Livewire::actingAs($this->ketua)->test(HasilMasuk::class);
        $component->callTableAction('returnToMember', $check, ['note' => ''])->assertHasTableActionErrors(['note']);
        $this->assertSame(ThesisCheckStatus::Met, $check->fresh()->status);

        $component->callTableAction('returnToMember', $check, ['note' => 'Periksa ulang Bab II'])->assertHasNoTableActionErrors();
        $this->assertSame(ThesisCheckStatus::InReview, $check->fresh()->status);
    }

    public function test_ketua_with_view_only_has_no_mutation_actions(): void
    {
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(Permission::findByName('view all thesis checks'));
        $check = $this->check();

        Livewire::actingAs($viewer)->test(PenugasanKetua::class)
            ->assertTableActionHidden('assign', $check)
            ->assertTableBulkActionHidden('assignMany');

        $met = $this->check(ThesisCheckStatus::Met, $this->member, '202151005');
        Livewire::actingAs($viewer)->test(HasilMasuk::class)
            ->assertTableActionHidden('returnToMember', $met);
    }

    public function test_performance_page_empty_dates_fall_back_to_defaults(): void
    {
        Carbon::setTestNow('2026-12-20 12:00:00');

        Livewire::actingAs($this->ketua)->test(KinerjaAnggota::class, ['from' => '', 'to' => ''])
            ->assertSet('from', '2026-12-01')
            ->assertSet('to', '2026-12-20');
    }
}
