<?php

namespace Tests\Feature;

use App\Enums\ThesisCheckKind;
use App\Enums\ThesisCheckStatus;
use App\Models\ClearanceLetter;
use App\Models\ThesisCheck;
use App\Models\ThesisCheckRound;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicThesisPagesTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'AbCdEfGh1234567890AbCdEfGh1234567890AbCdEfGh12';

    private const RTOKEN = 'ZyXwVuTs9876543210ZyXwVuTs9876543210ZyXwVuTs98';

    /** @return array<string, mixed> */
    protected function snapshot(array $override = []): array
    {
        return array_merge([
            'number' => 7,
            'full_number' => '007/Sim.Index/DBS/P.Mat/FKIP/UN.58/2026',
            'kind' => 'similarity',
            'student_name' => 'Budi Santoso',
            'npm' => '202151001',
            'program' => 'Pendidikan Matematika',
            'level' => 'S1',
            'title' => 'Pengembangan Media Ajar',
            'rows' => [
                ['chapter' => 'Bab I', 'percent' => 30.5, 'threshold' => 35, 'result' => 'Memenuhi syarat'],
                ['chapter' => 'Bab II', 'percent' => 12, 'threshold' => 45, 'result' => 'Memenuhi syarat'],
            ],
            'checker_name' => 'Dewi Pemeriksa',
            'signatory_name' => 'Dr. Ketua DBS',
            'signatory_title' => 'Ketua DBS',
            'city' => 'Tasikmalaya',
            'date' => '2026-12-19',
            'attachments' => [['label' => 'Laporan Turnitin Bab I', 'url' => 'https://drive.example/abc']],
        ], $override);
    }

    protected function letter(array $snapshot = [], array $attrs = [], ?ThesisCheckKind $kind = null): ClearanceLetter
    {
        $kind ??= ThesisCheckKind::Similarity;
        $student = User::factory()->create(['username' => '202151001', 'name' => 'Budi Santoso']);
        $check = ThesisCheck::create(['user_id' => $student->id, 'kind' => $kind, 'status' => ThesisCheckStatus::LetterIssued]);

        $round = ThesisCheckRound::create(['thesis_check_id' => $check->id, 'round' => 1, 'files' => [], 'decision' => 'met']);

        return ClearanceLetter::create(array_merge([
            'thesis_check_id' => $check->id, 'round_id' => $round->id, 'kind' => $kind, 'year' => 2026, 'number' => 7,
            'full_number' => '007/Sim.Index/DBS/P.Mat/FKIP/UN.58/2026', 'token' => self::TOKEN,
            'snapshot' => $this->snapshot($snapshot), 'issued_at' => now(),
        ], $attrs));
    }

    protected function revisionRound(array $items = ['bab_1' => 'Ganti grafik'], string $decision = 'revision', ?string $name = null): ThesisCheckRound
    {
        $student = User::factory()->create(['username' => '202151777', 'name' => $name ?? 'Siti Rahma', 'phone' => '081234567890']);
        $check = ThesisCheck::create(['user_id' => $student->id, 'kind' => ThesisCheckKind::Similarity, 'status' => ThesisCheckStatus::NeedsRevision]);

        return ThesisCheckRound::create([
            'thesis_check_id' => $check->id, 'round' => 1, 'files' => [], 'decision' => $decision,
            'revision_items' => $items, 'revision_token' => $decision === 'revision' ? self::RTOKEN : null,
        ]);
    }

    public function test_letter_renders_snapshot_values(): void
    {
        $this->letter();

        $this->get(route('public.letter', self::TOKEN))
            ->assertOk()
            ->assertSee('KETERANGAN SIMILARITY INDEX')
            ->assertSee('Nomor: 007/Sim.Index/DBS/P.Mat/FKIP/UN.58/2026')
            ->assertSee('Budi Santoso')
            ->assertSee('202151001')
            ->assertSee('Pengembangan Media Ajar')
            ->assertSee('Dewi Pemeriksa')
            ->assertSee('Tasikmalaya, 19 Desember 2026')
            ->assertSee('Dr. Ketua DBS')
            ->assertSee('UNIVERSITAS SILIWANGI')
            ->assertSee('Tembusan');
    }

    public function test_letter_has_noindex_meta_and_header(): void
    {
        $this->letter();

        $response = $this->get(route('public.letter', self::TOKEN));
        $response->assertSee('<meta name="robots" content="noindex,nofollow">', false);
        $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));

        $this->revisionRound();
        $rev = $this->get(route('public.revision', self::RTOKEN));
        $rev->assertSee('<meta name="robots" content="noindex,nofollow">', false);
        $this->assertSame('noindex, nofollow', $rev->headers->get('X-Robots-Tag'));
        $this->assertSame('no-referrer', $rev->headers->get('Referrer-Policy'));
    }

    public function test_unknown_token_404(): void
    {
        $this->get('/surat/'.self::TOKEN)->assertNotFound();
        $this->get('/revisi/'.self::RTOKEN)->assertNotFound();
        $this->get('/surat/pendek')->assertNotFound();
        $this->get('/revisi/abc-def')->assertNotFound();
    }

    public function test_revoked_letter_shows_invalid_notice(): void
    {
        $this->letter([], ['revoked_at' => '2026-12-20 09:00:00']);

        $this->get(route('public.letter', self::TOKEN))
            ->assertOk()
            ->assertSee('Surat ini tidak berlaku')
            ->assertSee('007/Sim.Index/DBS/P.Mat/FKIP/UN.58/2026')
            ->assertSee('20 Desember 2026')
            ->assertDontSee('Budi Santoso')
            ->assertDontSee('202151001')
            ->assertDontSee('Pengembangan Media Ajar');
    }

    public function test_revision_page_lists_notes_without_full_npm(): void
    {
        $this->revisionRound(['bab_1' => 'Ganti grafik', 'skripsi' => 'Berkas rusak']);

        $this->get(route('public.revision', self::RTOKEN))
            ->assertOk()
            ->assertSee('Permintaan Revisi')
            ->assertSee('Siti Rahma')
            ->assertSee('Similaritas')
            ->assertSee('Ajuan ke-1')
            ->assertSee('Ganti grafik')
            ->assertSee('Berkas rusak')
            ->assertSee('Bab I (Word)')
            ->assertSee('Buka menu Tagihan di DBS')
            ->assertSee('/mahasiswa/tagihan')
            ->assertDontSee('202151777')
            ->assertDontSee('081234567890');
    }

    public function test_pages_need_no_login(): void
    {
        $this->letter();
        $this->revisionRound();

        $this->assertGuest();
        $this->get(route('public.letter', self::TOKEN))->assertOk();
        $this->get(route('public.revision', self::RTOKEN))->assertOk();
    }

    public function test_letter_table_shows_each_chapter_threshold_and_percent(): void
    {
        $this->letter();

        $this->get(route('public.letter', self::TOKEN))
            ->assertSee('Bab I')
            ->assertSee('30,5%')
            ->assertSee('maks. 35%')
            ->assertSee('Bab II')
            ->assertSee('12%')
            ->assertSee('maks. 45%')
            ->assertSee('Memenuhi syarat');
    }

    public function test_publication_letter_shows_note_and_journal(): void
    {
        $this->letter([
            'kind' => 'publication',
            'rows' => null,
            'attachments' => [],
            'publication' => [
                'journal_name' => 'Jurnal Pendidikan Uji', 'journal_url' => 'https://jurnal.example',
                'sinta_level' => 'S3', 'year' => 2026, 'volume' => '4', 'number' => '2',
                'article_title' => 'Artikel Saya', 'accreditation_status' => 'Terakreditasi',
                'evidence_kind' => 'LoA', 'note' => 'Artikel telah diterima (LoA).',
            ],
        ], ['kind' => ThesisCheckKind::Publication], ThesisCheckKind::Publication);

        $this->get(route('public.letter', self::TOKEN))
            ->assertOk()
            ->assertSee('KETERANGAN PUBLIKASI')
            ->assertSee('Jurnal Pendidikan Uji')
            ->assertSee('Artikel Saya')
            ->assertSee('Artikel telah diterima (LoA).')
            ->assertSee('persyaratan publikasi')
            ->assertDontSee('Similarity Checker');
    }

    public function test_revision_page_404_for_round_without_revision(): void
    {
        $this->revisionRound([], 'met');

        $this->get('/revisi/'.self::RTOKEN)->assertNotFound();
    }

    public function test_revision_banner_when_resubmitted(): void
    {
        $round = $this->revisionRound();
        $this->get(route('public.revision', self::RTOKEN))->assertDontSee('Revisi ini sudah diperbarui mahasiswa');

        ThesisCheckRound::create(['thesis_check_id' => $round->thesis_check_id, 'round' => 2, 'files' => []]);

        $this->get(route('public.revision', self::RTOKEN))
            ->assertSee('Revisi ini sudah diperbarui mahasiswa')
            ->assertSee('Ganti grafik');
    }

    public function test_html_is_escaped(): void
    {
        $this->letter(['student_name' => '<script>alert(1)</script>', 'title' => '<b>Judul</b>']);
        $this->get(route('public.letter', self::TOKEN))
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<b>Judul</b>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);

        $this->revisionRound(['bab_1' => '<script>x()</script>'], 'revision', '<i>Nama</i>');
        $this->get(route('public.revision', self::RTOKEN))
            ->assertDontSee('<script>x()</script>', false)
            ->assertDontSee('<i>Nama</i>', false)
            ->assertSee('&lt;script&gt;x()&lt;/script&gt;', false);
    }

    public function test_non_http_attachment_not_linked(): void
    {
        $this->letter(['attachments' => [
            ['label' => 'Aman', 'url' => 'https://drive.example/ok'],
            ['label' => 'Jahat', 'url' => 'javascript:alert(1)'],
        ]]);

        $this->get(route('public.letter', self::TOKEN))
            ->assertSee('href="https://drive.example/ok"', false)
            ->assertDontSee('href="javascript:', false)
            ->assertSee('Jahat');
    }

    public function test_tricky_attachment_schemes_not_linked(): void
    {
        $this->letter(['attachments' => [
            ['label' => 'Satu', 'url' => 'JavaScript:alert(1)'],
            ['label' => 'Dua', 'url' => 'data:text/html,x'],
            ['label' => 'Tiga', 'url' => ' https://drive.example/spasi'],
        ]]);

        $this->get(route('public.letter', self::TOKEN))
            ->assertOk()
            ->assertDontSee('href="JavaScript:', false)
            ->assertDontSee('href="data:', false)
            ->assertDontSee('href=" https:', false)
            ->assertSee('Satu')->assertSee('Dua')->assertSee('Tiga');
    }

    public function test_malformed_snapshot_date_does_not_break_letter(): void
    {
        $this->letter(['date' => 'bukan-tanggal']);

        $this->get(route('public.letter', self::TOKEN))->assertOk();
    }
}
