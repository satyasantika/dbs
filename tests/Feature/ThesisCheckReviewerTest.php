<?php

namespace Tests\Feature;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Models\ThesisCheck;
use App\Models\User;
use App\Services\Drive\DriveUploader;
use App\Services\Thesis\ThesisCheckReviewer;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\FakeDriveUploader;
use Tests\TestCase;

class ThesisCheckReviewerTest extends TestCase
{
    use RefreshDatabase;

    protected FakeDriveUploader $drive;

    protected ThesisCheckReviewer $reviewer;

    protected User $member;

    protected User $ketua;

    protected User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->drive = new FakeDriveUploader;
        $this->app->instance(DriveUploader::class, $this->drive);
        $this->reviewer = $this->app->make(ThesisCheckReviewer::class);
        $this->member = User::factory()->create()->assignRole('anggota dbs');
        $this->ketua = User::factory()->create()->assignRole('ketua dbs');
        $this->student = User::factory()->create(['username' => '202151001']);
    }

    private function pdf(string $name = 'hasil.pdf'): array
    {
        $path = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($path, '%PDF-1.4');

        return ['path' => $path, 'name' => $name];
    }

    private function entry(string $id = 'x'): array
    {
        return ['url' => 'https://drive.google.com/file/d/'.$id.'/view', 'drive_file_id' => $id, 'uploaded_at' => now()->toIso8601String()];
    }

    private function allStudentFiles(): array
    {
        $files = [];
        foreach (['bab_1', 'bab_2', 'bab_3', 'bab_4', 'bab_5', 'skripsi', 'lembar_pengesahan'] as $c) {
            $files[$c] = $this->entry($c);
        }

        return $files;
    }

    private function allResultFiles(): array
    {
        $files = [];
        foreach (range(1, 5) as $k) {
            $files['hasil_bab_'.$k] = $this->entry('h'.$k);
        }

        return $files;
    }

    private function similarityCheck(ThesisCheckStatus $status = ThesisCheckStatus::InReview, ?User $assignee = null): ThesisCheck
    {
        $check = ThesisCheck::create([
            'user_id' => $this->student->id,
            'kind' => ThesisCheckKind::Similarity,
            'status' => $status,
            'assignee_id' => ($assignee ?? $this->member)->id,
            'base_path' => ['2026-12', '202151001'],
        ]);
        $check->rounds()->create(['round' => 1, 'files' => $this->allStudentFiles(), 'meta' => []]);

        return $check;
    }

    /** Ronde 1 lengkap (bahan, hasil, persentase aman). */
    private function completeCheck(): ThesisCheck
    {
        $check = $this->similarityCheck();
        $check->rounds()->first()->update([
            'files' => $this->allStudentFiles() + $this->allResultFiles(),
            'results' => ['bab_1' => 10, 'bab_2' => 20, 'bab_3' => 10, 'bab_4' => 10, 'bab_5' => 10],
        ]);

        return $check->fresh();
    }

    private function publicationCheck(array $files = ['loa' => true, 'korespondensi' => true], array $meta = ['evidence_kind' => 'LoA']): ThesisCheck
    {
        $check = ThesisCheck::create([
            'user_id' => $this->student->id,
            'kind' => ThesisCheckKind::Publication,
            'status' => ThesisCheckStatus::InReview,
            'assignee_id' => $this->member->id,
            'base_path' => ['2026-12', '202151001'],
        ]);
        $check->rounds()->create([
            'round' => 1,
            'files' => array_map(fn ($c) => $this->entry($c), array_combine(array_keys($files), array_keys($files))),
            'meta' => $meta,
        ]);

        return $check;
    }

    public function test_upload_result_stores_under_hasil_folder_and_replaces(): void
    {
        $check = $this->similarityCheck();

        $this->reviewer->uploadChapterResult($check, 3, $this->pdf(), $this->member);

        $this->assertSame(['2026-12', '202151001', 'similaritas-1', 'hasil-turnitin', 'bab-3'], $this->drive->uploads[0]['folders']);
        $this->assertSame('hasil_bab_3-202151001.pdf', $this->drive->uploads[0]['name']);
        $this->assertSame('fake-1', $check->latestRound()->first()->files['hasil_bab_3']['drive_file_id']);

        $this->reviewer->uploadChapterResult($check, 3, $this->pdf(), $this->member);

        $files = $check->latestRound()->first()->files;
        $this->assertSame('fake-2', $files['hasil_bab_3']['drive_file_id']);
        $this->assertArrayHasKey('bab_3', $files);
    }

    public function test_upload_rejects_non_pdf_bad_chapter_and_drive_failure(): void
    {
        $check = $this->similarityCheck();

        try {
            $this->reviewer->uploadChapterResult($check, 1, $this->pdf('x.docx'), $this->member);
            $this->fail('harus ditolak');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }

        try {
            $this->reviewer->uploadChapterResult($check, 6, $this->pdf(), $this->member);
            $this->fail('harus ditolak');
        } catch (ValidationException) {
            $this->assertTrue(true);
        }

        $this->drive->failOnName = 'hasil_bab_1-202151001.pdf';
        try {
            $this->reviewer->uploadChapterResult($check, 1, $this->pdf(), $this->member);
            $this->fail('harus ditolak');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
            $this->assertStringContainsString('Coba lagi beberapa saat', $e->errors()['file'][0]);
            $this->assertStringNotContainsString('Drive menolak unggahan', $e->errors()['file'][0]);
        }
        $this->assertArrayNotHasKey('hasil_bab_1', $check->latestRound()->first()->files);
    }

    public function test_percentage_bounds(): void
    {
        $check = $this->similarityCheck();

        $this->reviewer->setPercentage($check, 2, 0.0, $this->member);
        $this->reviewer->setPercentage($check, 3, 100.0, $this->member);
        $this->reviewer->setPercentage($check, 1, 12.5, $this->member);
        $this->assertSame(12.5, (float) $check->latestRound()->first()->results['bab_1']);

        foreach ([[1, -0.1], [1, 100.1], [0, 10.0], [6, 10.0]] as [$k, $p]) {
            try {
                $this->reviewer->setPercentage($check, $k, $p, $this->member);
                $this->fail("harus ditolak: $k $p");
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_cannot_declare_met_with_missing_percentage(): void
    {
        $check = $this->completeCheck();
        $round = $check->latestRound()->first();
        $results = $round->results;
        unset($results['bab_3']);
        $round->update(['results' => $results]);

        $verdict = $this->reviewer->canDeclareMet($check);

        $this->assertFalse($verdict['ok']);
        $this->assertContains('Persentase Bab III belum diisi', $verdict['reasons']);
        $this->expectException(ValidationException::class);
        $this->reviewer->declareMet($check, $this->member);
    }

    public function test_cannot_declare_met_with_percentage_over_threshold(): void
    {
        $check = $this->completeCheck();
        $round = $check->latestRound()->first();
        $round->update(['results' => ['bab_1' => 35.1] + $round->results]);

        $verdict = $this->reviewer->canDeclareMet($check->fresh());

        $this->assertFalse($verdict['ok']);
        $this->assertCount(1, $verdict['reasons']);
        $this->assertStringContainsString('Bab I', $verdict['reasons'][0]);
        $this->assertStringContainsString('35', $verdict['reasons'][0]);
    }

    public function test_boundary_equal_to_threshold_passes(): void
    {
        $check = $this->completeCheck();
        $round = $check->latestRound()->first();
        $round->update(['results' => ['bab_1' => 35, 'bab_2' => 45, 'bab_3' => 35, 'bab_4' => 35, 'bab_5' => 30]]);

        $this->assertSame(['ok' => true, 'reasons' => []], $this->reviewer->canDeclareMet($check->fresh()));
    }

    public function test_cannot_declare_met_without_result_file(): void
    {
        $check = $this->completeCheck();
        $round = $check->latestRound()->first();
        $files = $round->files;
        unset($files['hasil_bab_4']);
        $round->update(['files' => $files]);

        $verdict = $this->reviewer->canDeclareMet($check->fresh());

        $this->assertFalse($verdict['ok']);
        $this->assertContains('Berkas hasil Bab IV belum diunggah', $verdict['reasons']);
    }

    public function test_carryover_chapters_count_after_partial_revision(): void
    {
        $check = $this->completeCheck();
        $check->latestRound()->first()->update(['decision' => 'revision', 'revision_items' => ['bab_2' => 'perbaiki']]);
        $check->update(['status' => ThesisCheckStatus::Submitted]);
        $check->rounds()->create(['round' => 2, 'files' => ['bab_2' => $this->entry('bab2-r2')], 'meta' => []]);
        $check = $check->fresh();

        // bab_2 hasil ronde 1 basi: persentase dan berkas hasil dianggap kosong
        $verdict = $this->reviewer->canDeclareMet($check);
        $this->assertFalse($verdict['ok']);
        $this->assertContains('Persentase Bab II belum diisi', $verdict['reasons']);
        $this->assertContains('Berkas hasil Bab II belum diunggah', $verdict['reasons']);
        $this->assertCount(2, $verdict['reasons']);

        // hanya persentase diisi ulang: berkas hasil masih basi
        $this->reviewer->setPercentage($check, 2, 20.0, $this->member);
        $verdict = $this->reviewer->canDeclareMet($check->fresh());
        $this->assertSame(['Berkas hasil Bab II belum diunggah'], $verdict['reasons']);

        // berkas hasil diunggah ulang: lolos, bab lain terbawa dari ronde 1
        $this->reviewer->uploadChapterResult($check->fresh(), 2, $this->pdf(), $this->member);
        $this->assertSame(['ok' => true, 'reasons' => []], $this->reviewer->canDeclareMet($check->fresh()));
        $this->assertSame(
            ['url', 'drive_file_id', 'uploaded_at'],
            array_keys($check->fresh()->latestRound()->first()->files['hasil_bab_2']),
        );
        $this->assertSame(
            'similaritas-2',
            $this->drive->uploads[0]['folders'][2],
        );
    }

    public function test_declare_met_sets_status_and_event(): void
    {
        $check = $this->completeCheck();

        $this->reviewer->declareMet($check, $this->member);

        $check->refresh();
        $round = $check->latestRound()->first();
        $this->assertSame(ThesisCheckStatus::Met, $check->status);
        $this->assertSame('met', $round->decision);
        $this->assertSame($this->member->id, $round->decided_by);
        $this->assertNotNull($round->decided_at);
        $event = $check->events()->latest('id')->first();
        $this->assertSame('met_declared', $event->type);
        $this->assertSame('diperiksa', $event->from_status);
        $this->assertSame('memenuhi', $event->to_status);
        $this->assertSame($this->member->id, $event->actor_id);
        $this->assertSame($round->id, $event->round_id);
    }

    public function test_publication_declare_met(): void
    {
        $check = $this->publicationCheck(meta: []);
        $verdict = $this->reviewer->canDeclareMet($check);
        $this->assertFalse($verdict['ok']);

        $check = ThesisCheck::query()->find($check->id);
        $check->rounds()->first()->update(['meta' => ['evidence_kind' => 'LoA']]);
        $this->assertTrue($this->reviewer->canDeclareMet($check->fresh())['ok']);

        $this->reviewer->declareMet($check->fresh(), $this->member);
        $this->assertSame(ThesisCheckStatus::Met, $check->fresh()->status);
    }

    public function test_publication_missing_file_blocks_declaration(): void
    {
        $check = $this->publicationCheck(['loa' => true]);

        $verdict = $this->reviewer->canDeclareMet($check);

        $this->assertFalse($verdict['ok']);
        $this->assertCount(1, $verdict['reasons']);
    }

    public function test_request_revision_creates_token_and_status(): void
    {
        $check = $this->similarityCheck();

        $round = $this->reviewer->requestRevision($check, $this->member, ['bab_2' => '  Perbaiki daftar pustaka ', 'skripsi' => 'Halaman kurang']);

        $this->assertSame(48, strlen($round->revision_token));
        $this->assertSame('revision', $round->decision);
        $this->assertSame(['bab_2' => 'Perbaiki daftar pustaka', 'skripsi' => 'Halaman kurang'], $round->revision_items);
        $this->assertSame($this->member->id, $round->decided_by);
        $check->refresh();
        $this->assertSame(ThesisCheckStatus::NeedsRevision, $check->status);
        $event = $check->events()->latest('id')->first();
        $this->assertSame('revision_requested', $event->type);
        $this->assertSame('perlu_revisi', $event->to_status);
    }

    public function test_request_revision_rejects_empty_note_and_unknown_code(): void
    {
        $check = $this->similarityCheck();

        foreach ([[], ['bab_1' => '  '], ['bab_9' => 'x'], ['hasil_bab_1' => 'x'], ['bab_1' => 'ok', 'loa' => 'x']] as $items) {
            try {
                $this->reviewer->requestRevision($check, $this->member, $items);
                $this->fail('harus ditolak: '.json_encode($items));
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }

        $this->assertSame(ThesisCheckStatus::InReview, $check->fresh()->status);
        $this->assertNull($check->latestRound()->first()->decision);
    }

    public function test_only_assignee_can_act(): void
    {
        $check = $this->completeCheck();
        $other = User::factory()->create()->assignRole('anggota dbs');
        $admin = User::factory()->create()->assignRole('admin');

        foreach ([$other, $admin, $this->student, $this->ketua] as $actor) {
            foreach ([
                fn () => $this->reviewer->uploadChapterResult($check, 1, $this->pdf(), $actor),
                fn () => $this->reviewer->setPercentage($check, 1, 5.0, $actor),
                fn () => $this->reviewer->declareMet($check, $actor),
                fn () => $this->reviewer->requestRevision($check, $actor, ['bab_1' => 'x']),
            ] as $act) {
                try {
                    $act();
                    $this->fail('harus ditolak untuk '.$actor->id);
                } catch (ValidationException) {
                    $this->assertTrue(true);
                }
            }
        }

        $this->assertSame(ThesisCheckStatus::InReview, $check->fresh()->status);
        $this->assertSame([], $this->drive->uploads);
    }

    public function test_return_to_member_requires_note_and_ketua(): void
    {
        $check = $this->completeCheck();
        $this->reviewer->declareMet($check, $this->member);
        $check->refresh();

        foreach ([[$this->member, 'catatan'], [$this->ketua, '   ']] as [$actor, $note]) {
            try {
                $this->reviewer->returnToMember($check, $actor, $note);
                $this->fail('harus ditolak');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
        $this->assertSame(ThesisCheckStatus::Met, $check->fresh()->status);

        $this->reviewer->returnToMember($check, $this->ketua, 'Bab 2 perlu dicek ulang');

        $check->refresh();
        $round = $check->latestRound()->first();
        $this->assertSame(ThesisCheckStatus::InReview, $check->status);
        $this->assertNull($round->decision);
        $this->assertNull($round->decided_by);
        $this->assertNull($round->decided_at);
        $this->assertSame('Bab 2 perlu dicek ulang', $round->note);
        $event = $check->events()->latest('id')->first();
        $this->assertSame('returned', $event->type);
        $this->assertSame('memenuhi', $event->from_status);
        $this->assertSame('diperiksa', $event->to_status);
        $this->assertSame('Bab 2 perlu dicek ulang', $event->note);
        $this->assertSame($this->ketua->id, $event->actor_id);
    }

    public function test_return_to_member_rejects_letter_issued(): void
    {
        $check = $this->completeCheck();
        $check->update(['status' => ThesisCheckStatus::LetterIssued]);

        $this->expectException(ValidationException::class);
        $this->reviewer->returnToMember($check, $this->ketua, 'catatan');
    }

    public function test_actions_rejected_when_status_not_reviewable(): void
    {
        $check = $this->completeCheck();
        foreach ([ThesisCheckStatus::NeedsRevision, ThesisCheckStatus::Met, ThesisCheckStatus::LetterIssued] as $status) {
            $check->update(['status' => $status]);
            foreach ([
                fn () => $this->reviewer->uploadChapterResult($check, 1, $this->pdf(), $this->member),
                fn () => $this->reviewer->setPercentage($check, 1, 5.0, $this->member),
                fn () => $this->reviewer->declareMet($check, $this->member),
                fn () => $this->reviewer->requestRevision($check, $this->member, ['bab_1' => 'x']),
            ] as $act) {
                try {
                    $act();
                    $this->fail('harus ditolak pada status '.$status->value);
                } catch (ValidationException) {
                    $this->assertTrue(true);
                }
            }
        }
    }

    public function test_actions_rejected_when_round_already_decided(): void
    {
        $check = $this->completeCheck();
        $check->latestRound()->first()->update(['decision' => 'met']);

        $this->expectException(ValidationException::class);
        $this->reviewer->setPercentage($check->fresh(), 1, 5.0, $this->member);
    }
}
