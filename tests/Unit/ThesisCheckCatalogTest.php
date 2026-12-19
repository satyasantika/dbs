<?php

namespace Tests\Unit;

use App\Enums\ThesisCheckKind;
use App\Support\ThesisCheck\ThesisCheckCatalog;
use Tests\TestCase;

class ThesisCheckCatalogTest extends TestCase
{
    public function test_similarity_requires_seven_files(): void
    {
        $req = ThesisCheckCatalog::requirements(ThesisCheckKind::Similarity);

        $this->assertSame(
            ['bab_1', 'bab_2', 'bab_3', 'bab_4', 'bab_5', 'skripsi', 'lembar_pengesahan'],
            array_keys($req),
        );
        $this->assertSame('Bab I (Word)', $req['bab_1']);
        $this->assertSame('Skripsi lengkap (PDF)', $req['skripsi']);
    }

    public function test_publication_requires_loa_and_korespondensi(): void
    {
        $this->assertSame(
            ['loa' => 'LoA atau artikel terbit (PDF)', 'korespondensi' => 'Bukti korespondensi (PDF)'],
            ThesisCheckCatalog::requirements(ThesisCheckKind::Publication),
        );
    }

    public function test_only_chapters_are_word(): void
    {
        $this->assertTrue(ThesisCheckCatalog::isWord('bab_3'));
        $this->assertFalse(ThesisCheckCatalog::isWord('skripsi'));
        $this->assertFalse(ThesisCheckCatalog::isWord('loa'));
        $this->assertSame(['bab_1', 'bab_2', 'bab_3', 'bab_4', 'bab_5'], ThesisCheckCatalog::chapterCodes());
    }

    public function test_thresholds_match_spec(): void
    {
        $actual = [];
        foreach (range(1, 5) as $k) {
            $actual[$k] = ThesisCheckCatalog::threshold($k);
        }
        $this->assertSame([1 => 35, 2 => 45, 3 => 35, 4 => 35, 5 => 30], $actual);
    }

    public function test_result_code(): void
    {
        $this->assertSame('hasil_bab_2', ThesisCheckCatalog::resultCode(2));
    }
}
