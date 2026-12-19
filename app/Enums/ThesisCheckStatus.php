<?php

namespace App\Enums;

enum ThesisCheckStatus: string
{
    case Submitted = 'diajukan';
    case InReview = 'diperiksa';
    case NeedsRevision = 'perlu_revisi';
    case Met = 'memenuhi';
    case LetterIssued = 'surat_terbit';

    /** Status ketika bola ada pada anggota DBS (pekerjaan aktif anggota); selain itu menunggu mahasiswa/ketua. */
    public static function memberWork(): array
    {
        return [self::Submitted, self::InReview];
    }

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'Diajukan',
            self::InReview => 'Diperiksa',
            self::NeedsRevision => 'Perlu revisi',
            self::Met => 'Memenuhi',
            self::LetterIssued => 'Surat terbit',
        };
    }

    /** Warna lencana Filament untuk status ini. */
    public function color(): string
    {
        return match ($this) {
            self::Submitted => 'gray',
            self::InReview => 'info',
            self::NeedsRevision => 'warning',
            self::Met, self::LetterIssued => 'success',
        };
    }
}
