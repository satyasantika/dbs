<?php

namespace Tests\Feature;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Filament\Pemeriksaan\Pages\HasilMasuk;
use App\Models\ClearanceLetter;
use App\Models\ExamApplication;
use App\Models\ExamType;
use App\Models\ThesisCheck;
use App\Models\ThesisCheckEvent;
use App\Models\User;
use App\Services\Thesis\LetterIssuer;
use Carbon\Carbon;
use Database\Seeders\PermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class LetterIssuerTest extends TestCase
{
    use RefreshDatabase;

    protected User $ketua;

    protected User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->ketua = User::factory()->create(['name' => 'Dr. Ketua'])->assignRole('ketua dbs');
        $this->member = User::factory()->create(['name' => 'Anggota Satu'])->assignRole('anggota dbs');
        Carbon::setTestNow('2026-12-20 10:00:00');
        Filament::setCurrentPanel(Filament::getPanel('pemeriksaan'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function check(ThesisCheckKind $kind = ThesisCheckKind::Similarity, ThesisCheckStatus $status = ThesisCheckStatus::Met, string $npm = '202151001'): ThesisCheck
    {
        $student = User::factory()->create(['username' => $npm, 'name' => 'Mahasiswa '.$npm]);
        $check = ThesisCheck::create([
            'user_id' => $student->id, 'kind' => $kind, 'status' => $status,
            'assignee_id' => $this->member->id, 'base_path' => ['2026-12', $npm],
        ]);
        if ($kind === ThesisCheckKind::Similarity) {
            $files = [];
            $results = [];
            foreach (range(1, 5) as $k) {
                $files['hasil_bab_'.$k] = ['url' => 'https://drive.test/'.$npm.'/'.$k, 'drive_file_id' => 'f'.$k, 'uploaded_at' => now()->toIso8601String()];
                $results['bab_'.$k] = 10 + $k;
            }
            $check->rounds()->create(['round' => 1, 'files' => $files, 'results' => $results, 'meta' => []]);
        } else {
            $check->rounds()->create(['round' => 1, 'results' => [], 'files' => [
                'loa' => ['url' => 'https://drive.test/loa', 'drive_file_id' => 'a', 'uploaded_at' => now()->toIso8601String()],
                'korespondensi' => ['url' => 'https://drive.test/kor', 'drive_file_id' => 'b', 'uploaded_at' => now()->toIso8601String()],
            ], 'meta' => [
                'journal_name' => 'Jurnal Edu', 'journal_url' => 'https://jurnal.test', 'sinta_level' => 'S3', 'year' => '2026',
                'volume' => '5', 'number' => '2', 'article_title' => 'Artikel Saya', 'accreditation_status' => 'Terakreditasi', 'evidence_kind' => 'Published',
            ]]);
        }

        return $check;
    }

    private function issuer(): LetterIssuer
    {
        return app(LetterIssuer::class);
    }

    public function test_number_format_and_sequence_per_kind_per_year(): void
    {
        $a = $this->issuer()->issue($this->check(npm: '1'), $this->ketua);
        $b = $this->issuer()->issue($this->check(npm: '2'), $this->ketua);
        $p = $this->issuer()->issue($this->check(ThesisCheckKind::Publication, npm: '3'), $this->ketua);

        $this->assertSame('0001/Sim.Index/DBS/P.Mat/FKIP/UN.58/2026', $a->full_number);
        $this->assertSame('0002/Sim.Index/DBS/P.Mat/FKIP/UN.58/2026', $b->full_number);
        $this->assertSame('0001/Pub/DBS/P.Mat/FKIP/UN.58/2026', $p->full_number);
    }

    public function test_numbers_restart_each_year(): void
    {
        Carbon::setTestNow('2026-12-31 12:00:00');
        $this->issuer()->issue($this->check(npm: '1'), $this->ketua);
        Carbon::setTestNow('2027-01-02 12:00:00');
        $b = $this->issuer()->issue($this->check(npm: '2'), $this->ketua);

        $this->assertSame(2027, $b->year);
        $this->assertSame(1, $b->number);
        $this->assertSame('0001/Sim.Index/DBS/P.Mat/FKIP/UN.58/2027', $b->full_number);
    }

    public function test_start_number_from_config(): void
    {
        config(['thesis_checks.letters.start.similarity' => 7]);
        $a = $this->issuer()->issue($this->check(npm: '1'), $this->ketua);
        $b = $this->issuer()->issue($this->check(npm: '2'), $this->ketua);

        $this->assertSame('0007/Sim.Index/DBS/P.Mat/FKIP/UN.58/2026', $a->full_number);
        $this->assertSame(8, $b->number);
    }

    public function test_start_number_applies_only_once_per_kind(): void
    {
        config(['thesis_checks.letters.start.similarity' => 7]);
        $this->assertSame(7, $this->issuer()->issue($this->check(npm: '1'), $this->ketua)->number);

        Carbon::setTestNow('2027-01-02 12:00:00');
        $this->assertSame('0001/Sim.Index/DBS/P.Mat/FKIP/UN.58/2027', $this->issuer()->issue($this->check(npm: '2'), $this->ketua)->full_number);
    }

    public function test_existing_counter_row_is_reused(): void
    {
        \App\Models\ThesisLetterCounter::create(['kind' => 'similarity', 'year' => 2026, 'last_number' => 41]);
        config(['thesis_checks.letters.start.similarity' => 7]);

        $this->assertSame(42, $this->issuer()->issue($this->check(npm: '1'), $this->ketua)->number);
        $this->assertSame(1, \App\Models\ThesisLetterCounter::where('kind', 'similarity')->count());
    }

    public function test_reissue_revokes_old_and_takes_new_number(): void
    {
        $check = $this->check();
        $old = $this->issuer()->issue($check, $this->ketua);
        $new = $this->issuer()->issue($check->fresh(), $this->ketua);

        $this->assertSame(2, $new->number);
        $this->assertNotNull($old->fresh()->revoked_at);
        $this->assertNull($new->fresh()->revoked_at);
        $this->assertSame($new->id, $check->fresh()->activeLetter->id);
        $this->assertSame(ThesisCheckStatus::LetterIssued, $check->fresh()->status);
    }

    public function test_two_issuances_never_share_a_number(): void
    {
        $one = $this->check(npm: '1');
        $two = $this->check(npm: '2');
        $letters = [
            $this->issuer()->issue($one, $this->ketua),
            $this->issuer()->issue($two, $this->ketua),
            $this->issuer()->issue($one->fresh(), $this->ketua),
        ];

        $this->assertSame([1, 2, 3], array_map(fn ($l) => $l->number, $letters));
        $this->assertCount(3, array_unique(array_map(fn ($l) => $l->full_number, $letters)));
        $this->expectException(QueryException::class);
        ClearanceLetter::create([
            'thesis_check_id' => $one->id, 'round_id' => $one->latestRound->id, 'kind' => 'similarity', 'year' => 2026,
            'number' => 1, 'full_number' => 'x', 'token' => 'dup-token', 'snapshot' => [], 'issued_at' => now(),
        ]);
    }

    public function test_rejected_unless_status_memenuhi(): void
    {
        foreach ([ThesisCheckStatus::Submitted, ThesisCheckStatus::InReview, ThesisCheckStatus::NeedsRevision] as $i => $status) {
            $check = $this->check(status: $status, npm: 'x'.$i);
            try {
                $this->issuer()->issue($check, $this->ketua);
                $this->fail('Seharusnya ditolak untuk '.$status->value);
            } catch (ValidationException) {
                $this->assertSame(0, $check->letters()->count());
            }
        }
        $this->assertSame(0, ClearanceLetter::count());
    }

    public function test_rejected_without_issue_permission(): void
    {
        $dbs = User::factory()->create()->assignRole('dbs');
        foreach ([$this->member, $dbs] as $user) {
            try {
                $this->issuer()->issue($this->check(npm: 'p'.$user->id), $user);
                $this->fail('Seharusnya ditolak');
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, ClearanceLetter::count());
    }

    public function test_rejected_when_zero_or_two_ketua(): void
    {
        $check = $this->check();
        $admin = User::factory()->create()->assignRole('admin');

        $second = User::factory()->create()->assignRole('ketua dbs');
        try {
            $this->issuer()->issue($check, $this->ketua);
            $this->fail('Dua ketua harus ditolak');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('ketua', mb_strtolower(collect($e->errors())->flatten()->implode(' ')));
        }

        $second->removeRole('ketua dbs');
        $this->ketua->removeRole('ketua dbs');
        try {
            $this->issuer()->issue($check, $admin);
            $this->fail('Nol ketua harus ditolak');
        } catch (ValidationException) {
        }
        $this->assertSame(0, ClearanceLetter::count());
    }

    public function test_snapshot_freezes_data(): void
    {
        $check = $this->check(npm: '202151009');
        $student = $check->student;
        $student->update(['name' => 'Nama Lama']);
        ExamApplication::create([
            'user_id' => $student->id, 'exam_type_id' => ExamType::create(['name' => 'Skripsi'])->id,
            'application_order' => 1, 'title' => 'Judul Lama',
        ]);

        $letter = $this->issuer()->issue($check, $this->ketua);
        $student->update(['name' => 'Nama Baru']);
        ExamApplication::where('user_id', $student->id)->update(['title' => 'Judul Baru']);
        $this->ketua->update(['name' => 'Ketua Baru']);

        $snap = $letter->fresh()->snapshot;
        $this->assertSame('Nama Lama', $snap['student_name']);
        $this->assertSame('Judul Lama', $snap['title']);
        $this->assertSame('Dr. Ketua', $snap['signatory_name']);
        $this->assertSame('Anggota Satu', $snap['checker_name']);
        $this->assertSame('Pendidikan Matematika', $snap['program']);
        $this->assertSame('S1', $snap['level']);
        $this->assertSame('2026-12-20', $snap['date']);
        $this->assertSame('Tasikmalaya', $snap['city']);
        $this->assertSame('Ketua DBS', $snap['signatory_title']);
    }

    public function test_title_falls_back_to_dash(): void
    {
        $letter = $this->issuer()->issue($this->check(), $this->ketua);
        $this->assertSame('-', $letter->snapshot['title']);
    }

    public function test_token_length_and_uniqueness(): void
    {
        $a = $this->issuer()->issue($this->check(npm: '1'), $this->ketua);
        $b = $this->issuer()->issue($this->check(npm: '2'), $this->ketua);

        $this->assertSame(48, strlen($a->token));
        $this->assertNotSame($a->token, $b->token);
    }

    public function test_publication_snapshot_has_note(): void
    {
        $letter = $this->issuer()->issue($this->check(ThesisCheckKind::Publication), $this->ketua);
        $snap = $letter->snapshot;

        $this->assertSame('Artikel sudah terbit di Jurnal Edu 5(2) 2026', $snap['publication']['note']);
        $this->assertSame('Jurnal Edu', $snap['publication']['journal_name']);
        $this->assertSame('S3', $snap['publication']['sinta_level']);
        $this->assertArrayNotHasKey('rows', $snap);
        $this->assertSame([['label' => 'LoA atau artikel terbit', 'url' => 'https://drive.test/loa'], ['label' => 'Bukti korespondensi', 'url' => 'https://drive.test/kor']], $snap['attachments']);
    }

    public function test_event_letter_issued_written(): void
    {
        $check = $this->check();
        $letter = $this->issuer()->issue($check, $this->ketua);

        $event = ThesisCheckEvent::where('thesis_check_id', $check->id)->where('type', 'letter_issued')->sole();
        $this->assertSame('memenuhi', $event->from_status);
        $this->assertSame('surat_terbit', $event->to_status);
        $this->assertSame($this->ketua->id, $event->actor_id);
        $this->assertSame($letter->full_number, $event->note);
    }

    public function test_percentages_in_snapshot_match_effective(): void
    {
        $check = $this->check();
        $letter = $this->issuer()->issue($check, $this->ketua);
        $rows = $letter->snapshot['rows'];

        $this->assertCount(5, $rows);
        foreach ($check->effectivePercentages() as $k => $percent) {
            $row = $rows[$k - 1];
            $this->assertSame('Bab '.['I', 'II', 'III', 'IV', 'V'][$k - 1], $row['chapter']);
            $this->assertEquals($percent, $row['percent']);
            $this->assertSame((int) config('thesis_checks.thresholds.'.$k), $row['threshold']);
            $this->assertSame('Memenuhi syarat', $row['result']);
        }
        $this->assertSame('Hasil Turnitin Bab I', $letter->snapshot['attachments'][0]['label']);
        $this->assertSame('https://drive.test/202151001/1', $letter->snapshot['attachments'][0]['url']);
    }

    public function test_revoke_sets_revoked_at_and_writes_event(): void
    {
        $check = $this->check();
        $letter = $this->issuer()->issue($check, $this->ketua);
        $this->issuer()->revoke($letter, $this->ketua);

        $this->assertNotNull($letter->fresh()->revoked_at);
        $this->assertSame(ThesisCheckStatus::LetterIssued, $check->fresh()->status);
        $this->assertSame(1, ThesisCheckEvent::where('type', 'letter_revoked')->count());

        $this->expectException(ValidationException::class);
        $this->issuer()->revoke($this->issuer()->issue($check->fresh(), $this->ketua), $this->member);
    }

    public function test_page_issue_action_for_ketua(): void
    {
        $check = $this->check();
        Livewire::actingAs($this->ketua)->test(HasilMasuk::class)
            ->callTableAction('issueLetter', $check)->assertHasNoTableActionErrors();

        $this->assertSame(ThesisCheckStatus::LetterIssued, $check->fresh()->status);
        $this->assertSame(1, $check->letters()->count());
    }

    public function test_page_issue_action_hidden_for_anggota(): void
    {
        $check = $this->check();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('view all thesis checks');
        Livewire::actingAs($viewer)->test(HasilMasuk::class)
            ->assertTableActionHidden('issueLetter', $check);
    }

    public function test_issued_tab_lists_and_reissue_works(): void
    {
        $check = $this->check();
        $old = $this->issuer()->issue($check, $this->ketua);

        $page = Livewire::actingAs($this->ketua)->test(HasilMasuk::class)
            ->assertCanNotSeeTableRecords([$check])
            ->call('setTab', 'terbit')
            ->assertCanSeeTableRecords([$check])
            ->assertSee($old->full_number)
            ->callTableAction('reissueLetter', $check)->assertHasNoTableActionErrors();

        $this->assertNotNull($old->fresh()->revoked_at);
        $this->assertSame(2, $check->fresh()->activeLetter->number);
    }

    public function test_reissue_writes_letter_revoked_event_with_old_number(): void
    {
        $check = $this->check();
        $old = $this->issuer()->issue($check, $this->ketua);
        $this->issuer()->issue($check->fresh(), $this->ketua);

        $event = ThesisCheckEvent::where('type', 'letter_revoked')->sole();
        $this->assertSame($old->full_number, $event->note);
        $this->assertSame('surat_terbit', $event->from_status);
        $this->assertSame('surat_terbit', $event->to_status);
        $this->assertSame($check->id, $event->thesis_check_id);
    }
}
