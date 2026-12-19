<?php

namespace Tests\Feature;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Models\ClearanceLetter;
use App\Models\ThesisCheck;
use App\Models\ThesisCheckEvent;
use App\Models\ThesisCheckRound;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThesisCheckModelTest extends TestCase
{
    use RefreshDatabase;

    private function makeCheck(?User $user = null, ThesisCheckKind $kind = ThesisCheckKind::Similarity): ThesisCheck
    {
        return ThesisCheck::create([
            'user_id' => ($user ?? User::factory()->create())->id,
            'kind' => $kind,
        ]);
    }

    private function makeRound(ThesisCheck $check, int $round, array $attrs = []): ThesisCheckRound
    {
        return ThesisCheckRound::create(['thesis_check_id' => $check->id, 'round' => $round] + $attrs);
    }

    public function test_unique_check_per_student_and_kind(): void
    {
        $user = User::factory()->create();
        $check = $this->makeCheck($user);

        $this->assertSame(ThesisCheckKind::Similarity, $check->fresh()->kind);
        $this->assertSame(ThesisCheckStatus::Submitted, $check->fresh()->status);

        $this->makeCheck($user, ThesisCheckKind::Publication);

        $this->expectException(QueryException::class);
        $this->makeCheck($user);
    }

    public function test_effective_file_falls_back_to_earlier_round(): void
    {
        $check = $this->makeCheck();
        $a = ['url' => 'u1', 'drive_file_id' => 'd1', 'uploaded_at' => '2026-01-01'];
        $b = ['url' => 'u2', 'drive_file_id' => 'd2', 'uploaded_at' => '2026-01-02'];
        $c = ['url' => 'u3', 'drive_file_id' => 'd3', 'uploaded_at' => '2026-01-03'];
        $this->makeRound($check, 1, ['files' => ['laporan' => $a, 'bukti' => $b]]);
        $this->makeRound($check, 2, ['files' => ['bukti' => $c]]);

        $this->assertSame($c, $check->effectiveFile('bukti'));
        $this->assertSame($a, $check->effectiveFile('laporan'));
        $this->assertNull($check->effectiveFile('tidak_ada'));
        $this->assertSame(2, $check->latestRound->round);
    }

    public function test_effective_percentages_carry_over_unreplaced_chapters(): void
    {
        $check = $this->makeCheck();
        $this->makeRound($check, 1, ['results' => ['bab_1' => 10, 'bab_2' => 20, 'bab_3' => 30, 'bab_4' => 40, 'bab_5' => 5]]);
        $this->makeRound($check, 2, ['results' => ['bab_2' => 8.5]]);

        $this->assertSame([1 => 10.0, 2 => 8.5, 3 => 30.0, 4 => 40.0, 5 => 5.0], $check->effectivePercentages());

        $other = $this->makeCheck(null, ThesisCheckKind::Publication);
        $this->makeRound($other, 1, ['results' => ['bab_3' => 12]]);
        $this->assertSame([3 => 12.0], $other->effectivePercentages());
    }

    public function test_unique_letter_number_per_kind_year(): void
    {
        $check = $this->makeCheck();
        $round = $this->makeRound($check, 1);
        $attrs = fn (string $token) => [
            'thesis_check_id' => $check->id, 'round_id' => $round->id, 'kind' => ThesisCheckKind::Similarity,
            'year' => 2026, 'number' => 1, 'full_number' => '001/2026', 'token' => $token,
            'snapshot' => ['a' => 1], 'issued_at' => now(),
        ];
        $first = ClearanceLetter::create($attrs('t1'));
        $this->assertSame(['a' => 1], $first->fresh()->snapshot);
        $this->assertSame($first->id, $check->activeLetter->id);

        $first->update(['revoked_at' => now()]);
        $this->assertNull($check->fresh()->activeLetter);

        $this->expectException(QueryException::class);
        ClearanceLetter::create($attrs('t2'));
    }

    public function test_deleting_check_cascades_rounds_and_events(): void
    {
        $check = $this->makeCheck();
        $round = $this->makeRound($check, 1);
        $event = ThesisCheckEvent::create(['thesis_check_id' => $check->id, 'round_id' => $round->id, 'type' => 'submitted']);
        $this->assertNotNull($event->fresh()->created_at);

        $check->delete();

        $this->assertSame(0, ThesisCheckRound::count());
        $this->assertSame(0, ThesisCheckEvent::count());
    }

    public function test_assignee_id_cast_to_integer(): void
    {
        $this->assertSame('integer', (new ThesisCheck)->getCasts()['assignee_id']);
    }

    public function test_event_type_label_falls_back_to_raw_type(): void
    {
        $this->assertSame('Dinyatakan memenuhi', (new \App\Models\ThesisCheckEvent(['type' => 'met_declared']))->typeLabel());
        $this->assertSame('tipe_baru', (new \App\Models\ThesisCheckEvent(['type' => 'tipe_baru']))->typeLabel());
    }
}
