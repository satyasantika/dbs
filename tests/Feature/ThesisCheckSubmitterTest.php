<?php

namespace Tests\Feature;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Models\ExamRegistration;
use App\Models\ExamType;
use App\Models\ThesisCheck;
use App\Models\ThesisCheckEvent;
use App\Models\ThesisCheckRound;
use App\Models\User;
use App\Services\Drive\DriveUploader;
use App\Services\Thesis\ThesisCheckSubmitter;
use App\Support\ThesisCheck\ThesisCheckCatalog;
use Database\Seeders\ExamSeeder;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\FakeDriveUploader;
use Tests\TestCase;

class ThesisCheckSubmitterTest extends TestCase
{
    use RefreshDatabase;

    protected FakeDriveUploader $drive;

    /** @var list<string> */
    protected array $temps = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->seed(ExamSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-19 10:00:00', 'Asia/Jakarta'));
        $this->drive = new FakeDriveUploader;
        $this->app->instance(DriveUploader::class, $this->drive);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach ($this->temps as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    protected function student(string $username = '202151001'): User
    {
        $student = User::factory()->create(['username' => $username])->assignRole('mahasiswa');
        ExamRegistration::factory()
            ->forStudent($student)
            ->forExamType(ExamType::where('code', 'semhas')->firstOrFail())
            ->withoutSync()
            ->create(['exam_date' => '2026-12-01', 'pass_exam' => false]);

        return $student;
    }

    protected function tmp(string $content = 'x'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tcs');
        file_put_contents($path, $content);

        return $this->temps[] = $path;
    }

    /** @return array<string, array{path: string, name: string}> */
    protected function files(ThesisCheckKind $kind, ?array $only = null): array
    {
        $out = [];
        foreach (array_keys(ThesisCheckCatalog::requirements($kind)) as $code) {
            if ($only !== null && ! in_array($code, $only, true)) {
                continue;
            }
            $out[$code] = [
                'path' => $this->tmp(),
                'name' => 'asli-'.$code.(ThesisCheckCatalog::isWord($code) ? '.docx' : '.pdf'),
            ];
        }

        return $out;
    }

    protected function pubMeta(array $override = []): array
    {
        return $override + [
            'journal_name' => 'Jurnal Uji',
            'journal_url' => 'https://jurnal.example',
            'sinta_level' => 'S3',
            'year' => 2026,
            'volume' => '1',
            'number' => '2',
            'article_title' => 'Judul',
            'accreditation_status' => 'Terakreditasi',
            'evidence_kind' => 'LoA',
        ];
    }

    protected function submitter(): ThesisCheckSubmitter
    {
        return app(ThesisCheckSubmitter::class);
    }

    protected function assertErrorKey(callable $fn, string $key): ValidationException
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());

            return $e;
        }
        $this->fail('ValidationException tidak dilempar.');
    }

    protected function decide(ThesisCheckRound $round, string $decision, array $items = []): void
    {
        $round->update(['decision' => $decision, 'revision_items' => $decision === 'revision' ? $items : null]);
        $round->check->update([
            'status' => $decision === 'met' ? ThesisCheckStatus::Met : ThesisCheckStatus::NeedsRevision,
        ]);
    }

    public function test_first_round_uploads_seven_files_to_expected_folders(): void
    {
        $student = $this->student();
        $round = $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $this->files(ThesisCheckKind::Similarity));

        $this->assertSame(1, $round->round);
        $this->assertCount(7, $this->drive->uploads);
        foreach ($this->drive->uploads as $u) {
            $this->assertSame(['2026-12', '202151001', 'similaritas-1', 'bahan'], $u['folders']);
        }
        $byName = collect($this->drive->uploads)->keyBy('name');
        $this->assertSame('application/vnd.openxmlformats-officedocument.wordprocessingml.document', $byName['bab_1-202151001.docx']['mime']);
        $this->assertSame('application/pdf', $byName['skripsi-202151001.pdf']['mime']);
        $this->assertCount(7, $round->files);
        $this->assertSame('diajukan', $round->check->status->value);
        $event = ThesisCheckEvent::first();
        $this->assertSame('submitted', $event->type);
        $this->assertSame($student->id, $event->actor_id);
        $this->assertNull($event->from_status);
        $this->assertSame('diajukan', $event->to_status);
        $this->assertSame($round->id, $event->round_id);
    }

    public function test_publication_folder(): void
    {
        $student = $this->student();
        $round = $this->submitter()->submit($student, ThesisCheckKind::Publication, $this->pubMeta(), $this->files(ThesisCheckKind::Publication));

        $this->assertCount(2, $this->drive->uploads);
        $this->assertSame(['2026-12', '202151001', 'publikasi-1'], $this->drive->uploads[0]['folders']);
        $this->assertSame('Jurnal Uji', $round->meta['journal_name']);
    }

    public function test_base_path_month_reused_in_later_round(): void
    {
        $student = $this->student();
        $round = $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $this->files(ThesisCheckKind::Similarity));
        $this->decide($round, 'revision', ['bab_2' => 'perbaiki']);

        Carbon::setTestNow(Carbon::parse('2027-02-03 10:00:00', 'Asia/Jakarta'));
        $this->drive->uploads = [];
        $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $this->files(ThesisCheckKind::Similarity, ['bab_2']));

        $this->assertSame(['2026-12', '202151001', 'similaritas-2', 'bahan'], $this->drive->uploads[0]['folders']);
    }

    public function test_failed_upload_creates_nothing(): void
    {
        $student = $this->student();
        $this->drive->failOnName = 'bab_3-202151001.docx';

        $e = $this->assertErrorKey(
            fn () => $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $this->files(ThesisCheckKind::Similarity)),
            'files.bab_3',
        );
        $this->assertStringContainsString('Bab III', $e->errors()['files.bab_3'][0]);
        $this->assertStringContainsString('Coba lagi beberapa saat', $e->errors()['files.bab_3'][0]);
        $this->assertStringNotContainsString('Drive menolak unggahan', $e->errors()['files.bab_3'][0]);
        $this->assertSame(0, ThesisCheck::count());
        $this->assertSame(0, ThesisCheckRound::count());
        $this->assertSame(0, ThesisCheckEvent::count());
    }

    public function test_word_required_for_chapters_pdf_for_others(): void
    {
        $student = $this->student();
        $files = $this->files(ThesisCheckKind::Similarity);
        $files['bab_1']['name'] = 'bab1.pdf';
        $this->assertErrorKey(fn () => $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $files), 'files.bab_1');

        $files = $this->files(ThesisCheckKind::Similarity);
        $files['skripsi']['name'] = 'skripsi.docx';
        $this->assertErrorKey(fn () => $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $files), 'files.skripsi');
        $this->assertSame([], $this->drive->uploads);
    }

    public function test_missing_file_rejected(): void
    {
        $student = $this->student();
        $files = $this->files(ThesisCheckKind::Similarity);
        unset($files['lembar_pengesahan']);
        $this->assertErrorKey(fn () => $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $files), 'files.lembar_pengesahan');
    }

    public function test_oversized_rejected(): void
    {
        config(['thesis_checks.max_file_kb' => 1]);
        $student = $this->student();
        $files = $this->files(ThesisCheckKind::Similarity);
        $files['skripsi']['path'] = $this->tmp(str_repeat('a', 2048));
        $this->assertErrorKey(fn () => $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $files), 'files.skripsi');
        $this->assertSame([], $this->drive->uploads);
    }

    public function test_ineligible_student_rejected(): void
    {
        $student = User::factory()->create(['username' => '202151009'])->assignRole('mahasiswa');
        $this->assertErrorKey(
            fn () => $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $this->files(ThesisCheckKind::Similarity)),
            'kind',
        );
    }

    public function test_cannot_submit_while_round_undecided(): void
    {
        $student = $this->student();
        $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $this->files(ThesisCheckKind::Similarity));
        $this->assertErrorKey(
            fn () => $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $this->files(ThesisCheckKind::Similarity)),
            'kind',
        );
    }

    public function test_cannot_submit_after_met(): void
    {
        $student = $this->student();
        $round = $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $this->files(ThesisCheckKind::Similarity));
        $this->decide($round, 'met');
        $this->assertErrorKey(
            fn () => $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $this->files(ThesisCheckKind::Similarity, ['bab_2'])),
            'kind',
        );
    }

    public function test_revision_round_requires_exactly_flagged_files(): void
    {
        $student = $this->student();
        $first = $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $this->files(ThesisCheckKind::Similarity));
        $this->decide($first, 'revision', ['bab_2' => 'turunkan']);
        $first->check->update(['assignee_id' => $student->id]);
        $this->drive->uploads = [];

        $this->assertErrorKey(
            fn () => $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $this->files(ThesisCheckKind::Similarity, ['bab_2', 'bab_3'])),
            'files.bab_3',
        );
        $this->assertErrorKey(
            fn () => $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], []),
            'files.bab_2',
        );
        $this->assertSame([], $this->drive->uploads);

        $round = $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $this->files(ThesisCheckKind::Similarity, ['bab_2']));
        $this->assertSame(2, $round->round);
        $this->assertSame(['bab_2'], array_keys($round->files));
        $this->assertSame(['2026-12', '202151001', 'similaritas-2', 'bahan'], $this->drive->uploads[0]['folders']);
        $check = $round->check->fresh();
        $this->assertSame(ThesisCheckStatus::Submitted, $check->status);
        $this->assertSame($student->id, $check->assignee_id);
        $this->assertSame('perlu_revisi', ThesisCheckEvent::latest('id')->first()->from_status);
    }

    public function test_publication_requires_meta(): void
    {
        $student = $this->student();
        $this->assertErrorKey(
            fn () => $this->submitter()->submit($student, ThesisCheckKind::Publication, $this->pubMeta(['journal_name' => '']), $this->files(ThesisCheckKind::Publication)),
            'meta.journal_name',
        );
        $this->assertErrorKey(
            fn () => $this->submitter()->submit($student, ThesisCheckKind::Publication, $this->pubMeta(['evidence_kind' => 'Lain']), $this->files(ThesisCheckKind::Publication)),
            'meta.evidence_kind',
        );
        $this->assertSame(0, ThesisCheck::count());
    }

    public function test_revision_without_flagged_items_rejected(): void
    {
        $student = $this->student();
        $first = $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $this->files(ThesisCheckKind::Similarity));
        $this->decide($first, 'revision', []);
        $this->drive->uploads = [];

        $this->assertErrorKey(
            fn () => $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], []),
            'kind',
        );
        $this->assertSame(1, ThesisCheckRound::count());
    }

    public function test_state_change_between_validation_and_transaction_rejected(): void
    {
        $student = $this->student();
        $first = $this->submitter()->submit($student, ThesisCheckKind::Similarity, [], $this->files(ThesisCheckKind::Similarity));
        $this->decide($first, 'revision', ['bab_2' => 'perbaiki']);

        $racing = new class($this->drive, app(\App\Services\Thesis\ThesisCheckEligibility::class)) extends ThesisCheckSubmitter
        {
            public ?\Closure $hook = null;

            protected function beforePersist(): void
            {
                ($this->hook)();
            }
        };
        $racing->hook = fn () => $first->check->rounds()->create(['round' => 2, 'files' => []]);

        $this->assertErrorKey(
            fn () => $racing->submit($student, ThesisCheckKind::Similarity, [], $this->files(ThesisCheckKind::Similarity, ['bab_2'])),
            'kind',
        );
        $this->assertSame(2, ThesisCheckRound::count());
    }

    public function test_non_http_journal_url_rejected(): void
    {
        $student = $this->student();
        foreach (['javascript:alert(1)', 'data:text/html,x', ' https://x', 'ftp://x'] as $url) {
            $this->assertErrorKey(
                fn () => $this->submitter()->submit($student, ThesisCheckKind::Publication, $this->pubMeta(['journal_url' => $url]), $this->files(ThesisCheckKind::Publication)),
                'meta.journal_url',
            );
        }
        $this->assertSame(0, ThesisCheck::count());
    }

    public function test_http_journal_url_case_insensitive_accepted(): void
    {
        $round = $this->submitter()->submit($this->student(), ThesisCheckKind::Publication, $this->pubMeta(['journal_url' => 'HTTPS://jurnal.example']), $this->files(ThesisCheckKind::Publication));

        $this->assertSame('HTTPS://jurnal.example', $round->meta['journal_url']);
    }

    public function test_non_scalar_meta_rejected(): void
    {
        $student = $this->student();
        $this->assertErrorKey(
            fn () => $this->submitter()->submit($student, ThesisCheckKind::Publication, $this->pubMeta(['journal_name' => ['x']]), $this->files(ThesisCheckKind::Publication)),
            'meta.journal_name',
        );
        $this->assertSame(0, ThesisCheck::count());
    }
}
