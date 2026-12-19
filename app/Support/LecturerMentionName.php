<?php

namespace App\Support;

/**
 * Nama dosen untuk @mention di grup WA: dua kata pertama setelah gelar dibuang
 * (gelar depan seperti Dr./Prof./H. dan semua setelah koma pertama).
 */
final class LecturerMentionName
{
    private const FRONT_TITLES = ['prof', 'dr', 'dra', 'drs', 'ir', 'h', 'hj', 'kh'];

    public static function from(string $name): string
    {
        $beforeComma = explode(',', $name, 2)[0];
        $words = preg_split('/\s+/', trim($beforeComma), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        while ($words !== [] && in_array(mb_strtolower(rtrim($words[0], '.')), self::FRONT_TITLES, true)) {
            array_shift($words);
        }

        $words = array_values(array_filter($words, fn (string $word) => ! self::isDegree($word)));

        return implode(' ', array_slice($words, 0, 2));
    }

    /**
     * Gelar belakang yang ditulis tanpa koma, mis. S.Pd. atau M.Pd (huruf, titik, huruf).
     */
    private static function isDegree(string $word): bool
    {
        return (bool) preg_match('/^\p{L}{1,3}\.\p{L}+\.?$/u', $word);
    }
}
