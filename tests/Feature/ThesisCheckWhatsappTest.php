<?php

namespace Tests\Feature;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Filament\Pemeriksaan\Pages\HasilMasuk;
use App\Filament\Pemeriksaan\Resources\ThesisCheckResource\Pages\ViewThesisCheck;
use App\Models\ClearanceLetter;
use App\Models\ThesisCheck;
use App\Models\ThesisCheckRound;
use App\Models\User;
use App\Services\Thesis\ThesisCheckNotifier;
use App\Support\ThesisCheck\ThesisCheckWhatsappLinks;
use Database\Seeders\PermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ThesisCheckWhatsappTest extends TestCase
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

    private function check(ThesisCheckStatus $status, ?string $phone = '081234567890', ?User $assignee = null, ThesisCheckKind $kind = ThesisCheckKind::Similarity): ThesisCheck
    {
        $student = User::factory()->create(['username' => (string) random_int(202100000, 202999999), 'name' => 'SITI RAHMA', 'phone' => $phone]);

        return ThesisCheck::create([
            'user_id' => $student->id, 'kind' => $kind, 'status' => $status,
            'assignee_id' => ($assignee ?? $this->member)->id, 'base_path' => ['2026-12', $student->username],
        ]);
    }

    private function revisionRound(ThesisCheck $check): ThesisCheckRound
    {
        return ThesisCheckRound::create([
            'thesis_check_id' => $check->id, 'round' => 1, 'files' => [], 'decision' => 'revision',
            'revision_items' => ['bab_1' => 'Ganti'], 'revision_token' => 'rev-token-abc',
        ]);
    }

    private function letter(ThesisCheck $check, ThesisCheckKind $kind = ThesisCheckKind::Similarity, ?string $token = null): ClearanceLetter
    {
        $round = ThesisCheckRound::create(['thesis_check_id' => $check->id, 'round' => 1, 'files' => [], 'decision' => 'met']);

        return ClearanceLetter::create([
            'thesis_check_id' => $check->id, 'round_id' => $round->id, 'kind' => $kind, 'year' => 2026, 'number' => $n = random_int(1, 999999),
            'full_number' => $n.'/X/2026', 'token' => $token ?? 'tok'.$n, 'snapshot' => [], 'issued_at' => now(),
        ]);
    }

    public function test_letter_url_contains_phone_and_token_link(): void
    {
        $letter = $this->letter($this->check(ThesisCheckStatus::LetterIssued), token: 'let-token-xyz');
        $url = ThesisCheckWhatsappLinks::letterUrl($letter);

        $this->assertStringStartsWith('https://api.whatsapp.com/send/?phone=6281234567890&text=', $url);
        $this->assertStringContainsString(rawurlencode(route('public.letter', 'let-token-xyz')), $url);
        $this->assertStringContainsString(rawurlencode('Siti Rahma'), $url);
    }

    public function test_publication_letter_message_differs(): void
    {
        $check = $this->check(ThesisCheckStatus::LetterIssued, kind: ThesisCheckKind::Publication);
        $url = ThesisCheckWhatsappLinks::letterUrl($this->letter($check, ThesisCheckKind::Publication));

        $this->assertStringContainsString(rawurlencode('publikasi'), $url);
    }

    public function test_revision_url(): void
    {
        $round = $this->revisionRound($this->check(ThesisCheckStatus::NeedsRevision));
        $url = ThesisCheckWhatsappLinks::revisionUrl($round);

        $this->assertStringStartsWith('https://api.whatsapp.com/send/?phone=62', $url);
        $this->assertStringContainsString(rawurlencode(route('public.revision', 'rev-token-abc')), $url);
        $this->assertStringContainsString(rawurlencode('Tagihan'), $url);
    }

    public function test_no_phone_returns_null_and_button_hidden(): void
    {
        $check = $this->check(ThesisCheckStatus::NeedsRevision, phone: null);
        $round = $this->revisionRound($check);
        $this->assertNull(ThesisCheckWhatsappLinks::revisionUrl($round));

        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $check->id])
            ->assertDontSee('Bagikan lewat WA');

        $issued = $this->check(ThesisCheckStatus::LetterIssued, phone: '');
        $this->assertNull(ThesisCheckWhatsappLinks::letterUrl($this->letter($issued)));
    }

    public function test_record_creates_notified_event_with_actor(): void
    {
        $check = $this->check(ThesisCheckStatus::NeedsRevision);
        $round = $this->revisionRound($check);

        app(ThesisCheckNotifier::class)->record($check, $this->member, 'revisi');

        $this->assertDatabaseHas('thesis_check_events', [
            'thesis_check_id' => $check->id, 'type' => 'notified', 'note' => 'revisi',
            'actor_id' => $this->member->id, 'round_id' => $round->id,
            'from_status' => 'perlu_revisi', 'to_status' => 'perlu_revisi',
        ]);
    }

    public function test_only_assignee_can_record_revision_notice_and_only_ketua_letter_notice(): void
    {
        $check = $this->check(ThesisCheckStatus::NeedsRevision);
        $this->revisionRound($check);
        $notifier = app(ThesisCheckNotifier::class);
        $other = User::factory()->create()->assignRole('anggota dbs');
        $admin = User::factory()->create()->assignRole('admin');

        foreach ([$other, $admin, $this->ketua] as $who) {
            try {
                $notifier->record($check, $who, 'revisi');
                $this->fail('revisi seharusnya ditolak');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }

        $issued = $this->check(ThesisCheckStatus::LetterIssued);
        $this->letter($issued);
        $this->expectLetter($notifier, $issued, $this->member, false);
        $this->expectLetter($notifier, $issued, $this->ketua, true);
        $this->assertDatabaseCount('thesis_check_events', 1);
    }

    private function expectLetter(ThesisCheckNotifier $notifier, ThesisCheck $check, User $who, bool $ok): void
    {
        try {
            $notifier->record($check, $who, 'surat');
            $this->assertTrue($ok);
        } catch (ValidationException) {
            $this->assertFalse($ok);
        }
    }

    public function test_invalid_kind_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(ThesisCheckNotifier::class)->record($this->check(ThesisCheckStatus::NeedsRevision), $this->member, 'lain');
    }

    public function test_notified_event_does_not_change_status(): void
    {
        $check = $this->check(ThesisCheckStatus::LetterIssued);
        $this->letter($check);
        app(ThesisCheckNotifier::class)->record($check, $this->ketua, 'surat');

        $this->assertSame(ThesisCheckStatus::LetterIssued, $check->fresh()->status);
    }

    public function test_view_page_button_visible_only_to_assignee_when_revision(): void
    {
        $check = $this->check(ThesisCheckStatus::NeedsRevision);
        $this->revisionRound($check);
        $other = User::factory()->create()->assignRole('anggota dbs');

        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $check->id])
            ->assertSee('Bagikan lewat WA')
            ->call('notifyRevision');
        $this->assertDatabaseHas('thesis_check_events', ['type' => 'notified', 'note' => 'revisi', 'actor_id' => $this->member->id]);

        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $check->id])
            ->assertSee('Terakhir diberitahu');

        Livewire::actingAs($other)->test(ViewThesisCheck::class, ['record' => $check->id])
            ->assertDontSee('Bagikan lewat WA');
        Livewire::actingAs($this->ketua)->test(ViewThesisCheck::class, ['record' => $check->id])
            ->assertDontSee('Bagikan lewat WA');
    }

    public function test_hasil_masuk_wa_action_records_notice(): void
    {
        $check = $this->check(ThesisCheckStatus::LetterIssued);
        $this->letter($check);

        Livewire::actingAs($this->ketua)->test(HasilMasuk::class, ['tab' => 'terbit'])
            ->assertTableActionVisible('shareWa', $check)
            ->call('recordLetterNotice', $check->id);

        $this->assertDatabaseHas('thesis_check_events', ['thesis_check_id' => $check->id, 'type' => 'notified', 'note' => 'surat', 'actor_id' => $this->ketua->id]);
    }

    public function test_letter_notice_rejected_without_active_letter_or_wrong_status(): void
    {
        $notifier = app(ThesisCheckNotifier::class);

        $noLetter = $this->check(ThesisCheckStatus::LetterIssued);
        $this->expectLetter($notifier, $noLetter, $this->ketua, false);

        $wrongStatus = $this->check(ThesisCheckStatus::Met);
        $this->letter($wrongStatus);
        $this->expectLetter($notifier, $wrongStatus, $this->ketua, false);

        $revoked = $this->check(ThesisCheckStatus::LetterIssued);
        $this->letter($revoked)->update(['revoked_at' => now()]);
        $this->expectLetter($notifier, $revoked, $this->ketua, false);

        $this->assertDatabaseCount('thesis_check_events', 0);
    }

    public function test_record_letter_notice_scoped_and_authorized(): void
    {
        $noLetter = $this->check(ThesisCheckStatus::Met);
        $this->letter($noLetter);
        $issued = $this->check(ThesisCheckStatus::LetterIssued);
        $this->letter($issued, ThesisCheckKind::Similarity);

        Livewire::actingAs($this->ketua)->test(HasilMasuk::class, ['tab' => 'terbit'])
            ->call('recordLetterNotice', $noLetter->id);
        $this->assertDatabaseCount('thesis_check_events', 0);

        // Non-issuer: halaman tidak dapat diakses, dan notifier menolak (lihat tes lain).
        $this->actingAs($this->member)->get('/pemeriksaan/hasil-masuk')->assertForbidden();
        $this->assertDatabaseCount('thesis_check_events', 0);
    }

    public function test_revision_notice_rejected_when_not_active_revision(): void
    {
        $check = $this->check(ThesisCheckStatus::InReview);
        ThesisCheckRound::create(['thesis_check_id' => $check->id, 'round' => 1, 'files' => []]);
        $this->expectException(ValidationException::class);
        app(ThesisCheckNotifier::class)->record($check, $this->member, 'revisi');
    }

    public function test_phone_prefix_variants_and_name_encoding(): void
    {
        foreach (['0812345678', '62812345678', '+62812345678'] as $phone) {
            $round = $this->revisionRound($this->check(ThesisCheckStatus::NeedsRevision, $phone));
            $round->update(['revision_token' => 't'.random_int(1, 999999)]);
            $this->assertStringStartsWith('https://api.whatsapp.com/send/?phone=62812345678&text=', ThesisCheckWhatsappLinks::revisionUrl($round));
        }

        $check = $this->check(ThesisCheckStatus::NeedsRevision);
        $check->student->update(['name' => "O'Brien & Sons <b>"]);
        $url = ThesisCheckWhatsappLinks::revisionUrl($this->revisionRound($check));
        $this->assertStringContainsString(rawurlencode("O'brien & Sons <B>"), $url);
        $this->assertStringNotContainsString('<B>', $url);
    }

    public function test_view_page_hides_revision_button_when_status_is_not_needs_revision(): void
    {
        $check = $this->check(ThesisCheckStatus::Met);
        $this->revisionRound($check);

        Livewire::actingAs($this->member)->test(ViewThesisCheck::class, ['record' => $check->id])
            ->assertDontSee('Bagikan lewat WA');
    }
}
