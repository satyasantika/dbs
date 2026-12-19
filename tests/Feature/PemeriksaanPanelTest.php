<?php

namespace Tests\Feature;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Filament\Pemeriksaan\Resources\ThesisCheckResource;
use App\Filament\Pemeriksaan\Resources\ThesisCheckResource\Pages\ListThesisChecks;
use App\Filament\Pemeriksaan\Resources\ThesisCheckResource\Pages\ViewThesisCheck;
use App\Models\ThesisCheck;
use App\Models\User;
use App\Services\Drive\DriveUploader;
use Database\Seeders\PermissionSeeder;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\Support\FakeDriveUploader;
use Tests\TestCase;

class PemeriksaanPanelTest extends TestCase
{
    use RefreshDatabase;

    protected FakeDriveUploader $drive;

    protected User $member;

    protected User $other;

    protected User $ketua;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->drive = new FakeDriveUploader;
        $this->app->instance(DriveUploader::class, $this->drive);
        $this->member = User::factory()->create()->assignRole('anggota dbs');
        $this->other = User::factory()->create()->assignRole('anggota dbs');
        $this->ketua = User::factory()->create()->assignRole('ketua dbs');
        Filament::setCurrentPanel(Filament::getPanel('pemeriksaan'));
    }

    private function entry(string $id): array
    {
        return ['url' => 'https://drive.google.com/file/d/'.$id.'/view', 'drive_file_id' => $id, 'uploaded_at' => now()->toIso8601String()];
    }

    private function similarity(string $npm, ?User $assignee, ThesisCheckStatus $status = ThesisCheckStatus::InReview): ThesisCheck
    {
        $student = User::factory()->create(['username' => $npm]);
        $check = ThesisCheck::create([
            'user_id' => $student->id,
            'kind' => ThesisCheckKind::Similarity,
            'status' => $status,
            'assignee_id' => $assignee?->id,
            'base_path' => ['2026-12', $npm],
        ]);
        $files = [];
        foreach (['bab_1', 'bab_2', 'bab_3', 'bab_4', 'bab_5', 'skripsi', 'lembar_pengesahan'] as $c) {
            $files[$c] = $this->entry($c.'-'.$npm);
        }
        $check->rounds()->create(['round' => 1, 'files' => $files, 'meta' => []]);

        return $check;
    }

    private function publication(string $npm, User $assignee): ThesisCheck
    {
        $student = User::factory()->create(['username' => $npm]);
        $check = ThesisCheck::create([
            'user_id' => $student->id,
            'kind' => ThesisCheckKind::Publication,
            'status' => ThesisCheckStatus::InReview,
            'assignee_id' => $assignee->id,
            'base_path' => ['2026-12', $npm],
        ]);
        $check->rounds()->create([
            'round' => 1,
            'files' => ['loa' => $this->entry('loa-'.$npm), 'korespondensi' => $this->entry('kor-'.$npm)],
            'meta' => ['evidence_kind' => 'LoA', 'journal_name' => 'Jurnal Uji', 'volume' => '3', 'number' => '2', 'year' => '2026'],
        ]);

        return $check;
    }

    private function completeResults(ThesisCheck $check): void
    {
        $round = $check->rounds()->first();
        $files = $round->files;
        foreach (range(1, 5) as $k) {
            $files['hasil_bab_'.$k] = $this->entry('h'.$k);
        }
        $round->update(['files' => $files, 'results' => ['bab_1' => 10, 'bab_2' => 20, 'bab_3' => 10, 'bab_4' => 10, 'bab_5' => 10]]);
    }

    public function test_anggota_sees_only_own_tasks_in_list(): void
    {
        $mine = $this->similarity('202151001', $this->member);
        $theirs = $this->similarity('202151002', $this->other);
        $unassigned = $this->similarity('202151003', null, ThesisCheckStatus::Submitted);

        Livewire::actingAs($this->member)->test(ListThesisChecks::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$theirs, $unassigned]);
    }

    public function test_ketua_sees_all(): void
    {
        $a = $this->similarity('202151001', $this->member);
        $b = $this->similarity('202151002', $this->other);
        $c = $this->similarity('202151003', null, ThesisCheckStatus::Submitted);

        Livewire::actingAs($this->ketua)->test(ListThesisChecks::class)
            ->assertCanSeeTableRecords([$a, $b, $c]);
    }

    public function test_anggota_gets_403_on_other_members_check_url(): void
    {
        $theirs = $this->similarity('202151002', $this->other);
        $mine = $this->similarity('202151001', $this->member);

        $this->actingAs($this->member)->get(ThesisCheckResource::getUrl('view', ['record' => $theirs->id]))->assertForbidden();
        $this->actingAs($this->member)->get(ThesisCheckResource::getUrl('view', ['record' => $mine->id]))->assertOk();
    }

    public function test_dbs_role_cannot_open_panel(): void
    {
        $dbs = User::factory()->create()->assignRole('dbs');

        $this->actingAs($dbs)->get('/pemeriksaan')->assertForbidden();
        $this->actingAs($this->member)->get('/pemeriksaan')->assertOk();
    }

    public function test_anggota_cannot_call_actions_on_other_members_check(): void
    {
        $theirs = $this->similarity('202151002', $this->other);
        $this->completeResults($theirs);

        // Anggota lain: halaman tidak dapat dibuka sama sekali.
        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $theirs->id])->assertForbidden();

        // Ketua boleh melihat tetapi bukan petugas: aksi tidak tersedia dan DB tidak berubah.
        $component = Livewire::actingAs($this->ketua)->test(ViewThesisCheck::class, ['record' => $theirs->id]);
        $component->assertActionHidden('declareMet')->assertActionHidden('requestRevision')->assertActionHidden('uploadResult');
        $component->set('percents.1', '10')->call('savePercentage', 1)->call('mountAction', 'requestRevision')->call('callMountedAction')->call('mountAction', 'declareMet')->call('callMountedAction');

        $theirs->refresh();
        $this->assertSame(ThesisCheckStatus::InReview, $theirs->status);
        $this->assertNull($theirs->rounds()->first()->decision);
        $this->assertSame(0, $theirs->events()->count());
    }

    public function test_view_page_shows_preview_and_download_links_for_each_file(): void
    {
        $check = $this->similarity('202151001', $this->member);

        $component = Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $check->id]);

        foreach (['bab_1', 'bab_5', 'skripsi', 'lembar_pengesahan'] as $c) {
            $id = $c.'-202151001';
            $component->assertSeeHtml('https://drive.google.com/uc?export=download&amp;id='.$id);
            $component->assertSee('Pratinjau');
        }
        $component->assertSee('Unduh')->assertSee('ambang 35%');

        $pub = $this->publication('202251001', $this->member);
        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $pub->id])
            ->assertSeeHtml('https://drive.google.com/uc?export=download&amp;id=loa-202251001')
            ->assertSeeHtml('https://drive.google.com/uc?export=download&amp;id=kor-202251001')
            ->assertSee('LoA di Jurnal Uji 3(2) 2026');
    }

    public function test_preview_action_renders_iframe(): void
    {
        $check = $this->similarity('202151001', $this->member);
        $round = $check->rounds()->first();

        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $check->id])
            ->mountAction('preview', ['round' => $round->id, 'code' => 'skripsi'])
            ->assertSeeHtml('https://drive.google.com/file/d/skripsi-202151001/preview');
    }

    public function test_declare_met_button_disabled_until_requirements_met(): void
    {
        $check = $this->similarity('202151001', $this->member);

        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $check->id])
            ->assertActionDisabled('declareMet')
            ->assertSee('Persentase Bab I belum diisi');

        $this->completeResults($check);

        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $check->id])
            ->assertActionEnabled('declareMet')
            ->callAction('declareMet');

        $this->assertSame(ThesisCheckStatus::Met, $check->fresh()->status);
    }

    public function test_request_revision_action_creates_round_token(): void
    {
        $check = $this->similarity('202151001', $this->member);
        $undo = Repeater::fake();

        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $check->id])
            ->callAction('requestRevision', ['items' => [['code' => 'bab_2', 'note' => 'Hasil tidak terbaca']]])
            ->assertHasNoActionErrors();
        $undo();

        $check->refresh();
        $round = $check->rounds()->first();
        $this->assertSame(ThesisCheckStatus::NeedsRevision, $check->status);
        $this->assertSame('revision', $round->decision);
        $this->assertNotEmpty($round->revision_token);
        $this->assertSame(['bab_2' => 'Hasil tidak terbaca'], $round->revision_items);
    }

    public function test_upload_result_action_for_chapter(): void
    {
        $check = $this->similarity('202151001', $this->member);

        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $check->id])
            ->callAction('uploadResult', ['file' => UploadedFile::fake()->create('hasil.pdf', 50, 'application/pdf')], ['chapter' => 3])
            ->assertHasNoActionErrors();

        $this->assertSame(['2026-12', '202151001', 'similaritas-1', 'hasil-turnitin', 'bab-3'], $this->drive->uploads[0]['folders']);
        $this->assertSame('fake-1', $check->rounds()->first()->files['hasil_bab_3']['drive_file_id']);
    }

    public function test_set_percentage_action(): void
    {
        $check = $this->similarity('202151001', $this->member);

        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $check->id])
            ->set('percents.4', '12,5')
            ->call('savePercentage', 4);

        $this->assertEquals(12.5, $check->rounds()->first()->results['bab_4']);
    }

    public function test_publication_reminder_for_generation_2022_plus(): void
    {
        $new = $this->publication('202251001', $this->member);
        $old = $this->publication('202151002', $this->member);

        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $new->id])
            ->assertSee('Mulai angkatan 2022, korespondensi wajib atas nama dosen pembimbing');
        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $old->id])
            ->assertDontSee('Mulai angkatan 2022, korespondensi wajib atas nama dosen pembimbing');
    }

    public function test_stored_javascript_journal_url_is_not_linked(): void
    {
        $check = $this->publication('202251001', $this->member);
        $check->latestRound()->first()->update(['meta' => ['evidence_kind' => 'LoA', 'journal_name' => 'Jurnal Uji', 'journal_url' => 'javascript:alert(1)']]);

        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $check->id])
            ->assertOk()
            ->assertSee('javascript:alert(1)')
            ->assertDontSeeHtml('href="javascript:');
    }

    public function test_stored_http_journal_url_is_linked(): void
    {
        $check = $this->publication('202251001', $this->member);
        $check->latestRound()->first()->update(['meta' => ['evidence_kind' => 'LoA', 'journal_url' => 'https://jurnal.example/x']]);

        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $check->id])
            ->assertSeeHtml('href="https://jurnal.example/x"');
    }

    public function test_history_shows_indonesian_event_labels(): void
    {
        $check = $this->publication('202251001', $this->member);
        foreach (['met_declared', 'revision_requested', 'notified'] as $type) {
            $check->events()->create(['actor_id' => $this->member->id, 'type' => $type, 'from_status' => 'diperiksa', 'to_status' => 'diperiksa']);
        }

        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $check->id])
            ->assertSee('Dinyatakan memenuhi')
            ->assertSee('Revisi diminta')
            ->assertSee('Pemberitahuan dikirim')
            ->assertDontSee('met_declared');
    }
}
