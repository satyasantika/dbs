<?php

namespace App\Support\ThesisCheck;

/** Keterangan publikasi yang dicetak di surat keterangan. */
final class PublicationNote
{
    /** @param array<string, mixed> $meta */
    public static function from(array $meta): string
    {
        $prefix = ($meta['evidence_kind'] ?? null) === 'Published' ? 'Artikel sudah terbit di' : 'LoA di';

        $volume = trim((string) ($meta['volume'] ?? ''));
        $number = trim((string) ($meta['number'] ?? ''));
        $issue = $volume;
        if ($number !== '') {
            $issue .= '('.$number.')';
        }

        $parts = [$prefix, trim((string) ($meta['journal_name'] ?? '')), $issue, trim((string) ($meta['year'] ?? ''))];

        return implode(' ', array_filter($parts, fn (string $part) => $part !== ''));
    }
}
