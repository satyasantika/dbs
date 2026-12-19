<?php

namespace App\Enums;

enum ThesisCheckKind: string
{
    case Similarity = 'similarity';
    case Publication = 'publication';

    public function label(): string
    {
        return match ($this) {
            self::Similarity => 'Similaritas',
            self::Publication => 'Publikasi',
        };
    }
}
