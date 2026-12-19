<?php

namespace App\Http\Controllers;

use App\Filament\Mahasiswa\Pages\Tagihan;
use App\Models\ClearanceLetter;
use App\Models\ThesisCheckRound;
use App\Support\ThesisCheck\ThesisCheckCatalog;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

class PublicThesisController extends Controller
{
    public function letter(string $token): Response
    {
        $letter = ClearanceLetter::where('token', $token)->firstOrFail();
        $snapshot = $letter->snapshot ?? [];

        return $this->page(view('public.thesis-letter', [
            'letter' => $letter,
            's' => $snapshot,
            'revoked' => $letter->revoked_at !== null,
            'dateLong' => $this->longDate($snapshot['date'] ?? null),
            'revokedOn' => $letter->revoked_at ? $this->longDate($letter->revoked_at) : null,
            'letterhead' => (array) config('thesis_checks.letterhead', []),
        ])->render());
    }

    public function revision(string $token): Response
    {
        $round = ThesisCheckRound::where('revision_token', $token)->where('decision', 'revision')->firstOrFail();
        $check = $round->check()->with('student')->firstOrFail();

        $labels = ThesisCheckCatalog::requirements($check->kind);
        $items = [];
        foreach ((array) $round->revision_items as $code => $note) {
            $items[] = ['label' => $labels[$code] ?? (string) $code, 'note' => (string) $note];
        }

        return $this->page(view('public.thesis-revision', [
            'studentName' => $check->student?->name,
            'kindLabel' => $check->kind->label(),
            'roundNumber' => $round->round,
            'items' => $items,
            'resubmitted' => $check->rounds()->where('round', '>', $round->round)->exists(),
            'tagihanUrl' => Tagihan::getUrl(),
        ])->render());
    }

    private function page(string $html): Response
    {
        return response($html)->withHeaders([
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function longDate(Carbon|string|null $date): string
    {
        if ($date === null || $date === '') {
            return '';
        }

        try {
            return Carbon::parse($date)->locale('id')->translatedFormat('j F Y');
        } catch (\Throwable) {
            return '';
        }
    }
}
