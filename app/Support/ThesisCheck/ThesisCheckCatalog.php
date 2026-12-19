<?php

namespace App\Support\ThesisCheck;

use App\Enums\ThesisCheckKind;

/**
 * Berkas persyaratan pemeriksaan similaritas dan publikasi skripsi.
 *
 * Sengaja di kode, bukan tabel, mengikuti ExamRequirementCatalog: daftarnya
 * jarang berubah dan tidak dikelola admin. Hanya berkas bab yang berformat Word
 * (agar bisa diperiksa per bab); sisanya PDF.
 */
final class ThesisCheckCatalog
{
    private const CHAPTERS = [
        'bab_1' => 'Bab I (Word)',
        'bab_2' => 'Bab II (Word)',
        'bab_3' => 'Bab III (Word)',
        'bab_4' => 'Bab IV (Word)',
        'bab_5' => 'Bab V (Word)',
    ];

    /**
     * @return array<string, string> kode berkas => label
     */
    public static function requirements(ThesisCheckKind $kind): array
    {
        return match ($kind) {
            ThesisCheckKind::Similarity => self::CHAPTERS + [
                'skripsi' => 'Skripsi lengkap (PDF)',
                'lembar_pengesahan' => 'Lembar pengesahan (PDF)',
            ],
            ThesisCheckKind::Publication => [
                'loa' => 'LoA atau artikel terbit (PDF)',
                'korespondensi' => 'Bukti korespondensi (PDF)',
            ],
        };
    }

    public static function isWord(string $code): bool
    {
        return isset(self::CHAPTERS[$code]);
    }

    /**
     * @return list<string>
     */
    public static function chapterCodes(): array
    {
        return array_keys(self::CHAPTERS);
    }

    public static function resultCode(int $chapter): string
    {
        return 'hasil_bab_'.$chapter;
    }

    public static function threshold(int $chapter): int
    {
        return (int) config("thesis_checks.thresholds.$chapter");
    }
}
