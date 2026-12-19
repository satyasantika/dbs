<?php

namespace Tests\Unit;

use App\Support\ThesisCheck\PublicationNote;
use PHPUnit\Framework\TestCase;

class PublicationNoteTest extends TestCase
{
    public function test_publication_note_loa(): void
    {
        $note = PublicationNote::from([
            'evidence_kind' => 'LoA', 'journal_name' => 'Jurnal X', 'volume' => '9', 'number' => '1', 'year' => '2026',
        ]);

        $this->assertSame('LoA di Jurnal X 9(1) 2026', $note);
    }

    public function test_publication_note_published(): void
    {
        $note = PublicationNote::from([
            'evidence_kind' => 'Published', 'journal_name' => ' Jurnal X ', 'volume' => '9', 'number' => '1', 'year' => 2026,
        ]);

        $this->assertSame('Artikel sudah terbit di Jurnal X 9(1) 2026', $note);
    }

    public function test_publication_note_omits_blank_volume_and_number(): void
    {
        $note = PublicationNote::from(['evidence_kind' => 'LoA', 'journal_name' => 'Jurnal X', 'volume' => '', 'number' => '', 'year' => '2026']);
        $this->assertSame('LoA di Jurnal X 2026', $note);

        $note = PublicationNote::from(['evidence_kind' => 'LoA', 'journal_name' => 'Jurnal X', 'volume' => '9', 'year' => '2026']);
        $this->assertSame('LoA di Jurnal X 9 2026', $note);
    }
}
