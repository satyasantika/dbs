<?php

namespace Tests\Feature;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Filament\Mahasiswa\Pages\Tagihan;
use App\Models\ClearanceLetter;
use App\Models\ExamRegistration;
use App\Models\ExamType;
use App\Models\ThesisCheck;
use App\Models\ThesisCheckRound;
use App\Models\User;
use App\Services\Drive\DriveUploader;
use App\Support\ThesisCheck\ThesisCheckCatalog;
use Database\Seeders\ExamSeeder;
use Database\Seeders\PermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Support\FakeDriveUploader;
use Tests\TestCase;

class TagihanPageTest extends TestCase
{
    use RefreshDatabase;

    protected FakeDriveUploader $drive;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->seed(ExamSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-12-19 10:00:00', 'Asia/Jakarta'));
        $this->drive = new FakeDriveUploader;
        $this->app->instance(DriveUploader::class, $this->drive);
        Filament::setCurrentPanel(Filament::getPanel('mahasiswa'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function eligibleStudent(): User
    {
        $student = User::factory()->create(['username' => '202151001'])->assignRole('mahasiswa');
        ExamRegistration::factory()
            ->forStudent($student)
            ->forExamType(ExamType::where('code', 'semhas')->firstOrFail())
            ->withoutSync()
            ->create(['exam_date' => '2026-12-01', 'pass_exam' => false]);

        return $student;
    }

    /** @return array<string, UploadedFile> */
    protected function fakeFiles(ThesisCheckKind $kind): array
    {
        $out = [];
        foreach (array_keys(ThesisCheckCatalog::requirements($kind)) as $code) {
            $out[$code] = ThesisCheckCatalog::isWord($code)
                ? UploadedFile::fake()->create($code.'.docx', 50, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
                : UploadedFile::fake()->create($code.'.pdf', 50, 'application/pdf');
        }

        return $out;
    }

    protected function revisionCheck(User $student, array $items, ThesisCheckKind $kind = ThesisCheckKind::Similarity, array $meta = []): ThesisCheck
    {
        $check = ThesisCheck::create(['user_id' => $student->id, 'kind' => $kind, 'status' => ThesisCheckStatus::NeedsRevision]);
        ThesisCheckRound::create([
            'thesis_check_id' => $check->id, 'round' => 1, 'files' => [], 'meta' => $meta,
            'decision' => 'revision', 'revision_items' => $items, 'revision_token' => 'tok-rev-1',
        ]);

        return $check;
    }

    public function test_page_hidden_from_non_mahasiswa(): void
    {
        foreach (['dosen', 'dbs'] as $role) {
            $this->actingAs(User::factory()->create()->assignRole($role));
            $this->assertFalse(Tagihan::canAccess());
            $this->get(Tagihan::getUrl())->assertForbidden();
        }

        $this->actingAs($this->eligibleStudent());
        $this->assertTrue(Tagihan::canAccess());
    }

    public function test_ineligible_student_sees_explanation_not_form(): void
    {
        $this->actingAs(User::factory()->create(['username' => '202151002'])->assignRole('mahasiswa'));

        Livewire::test(Tagihan::class)
            ->assertSee('Tagihan muncul setelah seminar hasil.')
            ->assertSee('Belum diajukan')
            ->assertDontSee('Kirim similaritas')
            ->assertFormFieldDoesNotExist('files.bab_1', 'similarityForm');
    }

    public function test_similarity_upload_creates_check_and_round(): void
    {
        $student = $this->eligibleStudent();
        $this->actingAs($student);

        Livewire::test(Tagihan::class)
            ->fillForm(['files' => $this->fakeFiles(ThesisCheckKind::Similarity)], 'similarityForm')
            ->call('submitSimilarity')
            ->assertHasNoFormErrors(formName: 'similarityForm');

        $check = ThesisCheck::where('user_id', $student->id)->where('kind', 'similarity')->firstOrFail();
        $this->assertSame(1, $check->rounds()->count());
        $this->assertSame(1, $check->rounds()->first()->round);
        $this->assertCount(7, $this->drive->uploads);
    }

    public function test_failed_upload_shows_error_and_keeps_form(): void
    {
        $student = $this->eligibleStudent();
        $this->actingAs($student);
        $this->drive->failOnName = 'bab_3-202151001.docx';

        Livewire::test(Tagihan::class)
            ->fillForm(['files' => $this->fakeFiles(ThesisCheckKind::Similarity)], 'similarityForm')
            ->call('submitSimilarity')
            ->assertNotified()
            ->assertFormFieldExists('files.bab_1', 'similarityForm')
            ->assertNotSet('similarityData.files.bab_1', null);

        $this->assertSame(0, ThesisCheck::count());
    }

    public function test_revision_card_lists_flagged_files_only(): void
    {
        $student = $this->eligibleStudent();
        $this->actingAs($student);
        $this->revisionCheck($student, ['bab_2' => 'Perbaiki kutipan langsung di halaman 12']);

        Livewire::test(Tagihan::class)
            ->assertSee('Perlu revisi')
            ->assertSee('Perbaiki kutipan langsung di halaman 12')
            ->assertFormFieldExists('files.bab_2', 'similarityForm')
            ->assertFormFieldDoesNotExist('files.bab_1', 'similarityForm')
            ->assertFormFieldDoesNotExist('files.skripsi', 'similarityForm');
    }

    public function test_revision_resubmission_uploads_only_flagged_file(): void
    {
        $student = $this->eligibleStudent();
        $this->actingAs($student);
        $check = $this->revisionCheck($student, ['bab_2' => 'Perbaiki']);

        Livewire::test(Tagihan::class)
            ->fillForm(['files' => ['bab_2' => $this->fakeFiles(ThesisCheckKind::Similarity)['bab_2']]], 'similarityForm')
            ->call('submitSimilarity');

        $this->assertSame(2, $check->rounds()->count());
        $this->assertCount(1, $this->drive->uploads);
    }

    public function test_awaiting_review_shows_status_without_form(): void
    {
        $student = $this->eligibleStudent();
        $this->actingAs($student);
        $check = ThesisCheck::create(['user_id' => $student->id, 'kind' => 'similarity', 'status' => ThesisCheckStatus::Submitted]);
        ThesisCheckRound::create(['thesis_check_id' => $check->id, 'round' => 1, 'files' => []]);

        Livewire::test(Tagihan::class)
            ->assertSee('Diajukan')
            ->assertDontSee('Kirim similaritas')
            ->assertFormFieldDoesNotExist('files.bab_1', 'similarityForm');
    }

    public function test_letter_link_shown_when_issued(): void
    {
        $student = $this->eligibleStudent();
        $this->actingAs($student);
        $check = ThesisCheck::create(['user_id' => $student->id, 'kind' => 'similarity', 'status' => ThesisCheckStatus::LetterIssued]);
        $round = ThesisCheckRound::create(['thesis_check_id' => $check->id, 'round' => 1, 'files' => [], 'decision' => 'met']);
        ClearanceLetter::create([
            'thesis_check_id' => $check->id, 'round_id' => $round->id, 'kind' => ThesisCheckKind::Similarity,
            'year' => 2026, 'number' => 1, 'full_number' => '001/Sim.Index/2026', 'token' => 'tok-letter-1',
            'snapshot' => ['a' => 1], 'issued_at' => now(),
        ]);

        Livewire::test(Tagihan::class)
            ->assertSee('Surat terbit')
            ->assertSee('001/Sim.Index/2026')
            ->assertDontSee('/surat/tok-letter-1');

        Route::get('/surat/{token}', fn () => 'x')->name('public.letter');

        Livewire::test(Tagihan::class)->assertSee('/surat/tok-letter-1', false);
    }

    public function test_publication_happy_path(): void
    {
        $student = $this->eligibleStudent();
        $this->actingAs($student);

        Livewire::test(Tagihan::class)
            ->fillForm([
                'journal_name' => 'Jurnal Uji',
                'journal_url' => 'https://jurnal.example',
                'sinta_level' => 'S3',
                'year' => 2026,
                'volume' => '1',
                'number' => '2',
                'article_title' => 'Judul Artikel',
                'accreditation_status' => 'Terakreditasi',
                'evidence_kind' => 'LoA',
                'files' => $this->fakeFiles(ThesisCheckKind::Publication),
            ], 'publicationForm')
            ->call('submitPublication')
            ->assertHasNoFormErrors(formName: 'publicationForm');

        $check = ThesisCheck::where('user_id', $student->id)->where('kind', 'publication')->firstOrFail();
        $round = $check->rounds()->firstOrFail();
        $this->assertSame('Jurnal Uji', $round->meta['journal_name']);
        $this->assertCount(2, $this->drive->uploads);
    }
}
