<?php

namespace App\Support\ThesisCheck;

use App\Enums\ThesisCheckKind;
use App\Models\ClearanceLetter;
use App\Models\ThesisCheckRound;
use App\Models\User;
use App\Support\ExamWhatsappMessageData;
use Illuminate\Support\Str;

class ThesisCheckWhatsappLinks
{
    public static function letterUrl(ClearanceLetter $letter): ?string
    {
        $student = $letter->check?->student;
        $kind = $letter->kind === ThesisCheckKind::Publication
            ? 'surat keterangan publikasi artikel'
            : 'surat keterangan similarity index';

        $text = 'Saudara *'.static::name($student)."*,\n"
            ."Kami informasikan bahwa {$kind} Anda sudah terbit dan dapat dibuka pada tautan berikut.\n"
            .route('public.letter', $letter->token)."\n\n"
            ."Demikian informasi ini Kami sampaikan. Terima kasih.\n"
            .'*DBS Pendidikan Matematika*';

        return static::build($student, $text);
    }

    public static function revisionUrl(ThesisCheckRound $round): ?string
    {
        if (blank($round->revision_token)) {
            return null;
        }
        $student = $round->check?->student;

        $text = 'Saudara *'.static::name($student)."*,\n"
            ."Pemeriksaan berkas Anda memerlukan revisi. Daftar berkas yang perlu diperbaiki ada pada tautan berikut.\n"
            .route('public.revision', $round->revision_token)."\n\n"
            ."Silakan buka menu Tagihan di DBS untuk mengunggah ulang.\n"
            .'*DBS Pendidikan Matematika*';

        return static::build($student, $text);
    }

    private static function build(?User $student, string $text): ?string
    {
        $phone = ExamWhatsappMessageData::phoneDigits($student?->phone);

        if ($phone !== null && str_starts_with($phone, '62')) {
            $phone = substr($phone, 2) ?: null;
        }

        return $phone ? 'https://api.whatsapp.com/send/?phone=62'.$phone.'&text='.rawurlencode($text) : null;
    }

    private static function name(?User $student): string
    {
        return Str::title(mb_strtolower(trim($student?->name ?? '')));
    }
}
