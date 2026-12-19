<?php

namespace App\Filament\Pemeriksaan\Widgets;

use App\Enums\ThesisCheckStatus;
use App\Models\ThesisCheck;
use Filament\Widgets\Widget;

class PemeriksaanWelcomeWidget extends Widget
{
    protected static bool $isLazy = false;

    protected static string $view = 'filament.pemeriksaan.widgets.welcome-widget';

    protected int|string|array $columnSpan = 'full';

    /** @return array<string, int> label => jumlah */
    public function getCounts(): array
    {
        $user = auth()->user();
        $counts = [];

        if ($user->can('view all thesis checks')) {
            $counts['Belum ditugaskan'] = ThesisCheck::query()
                ->whereNull('assignee_id')
                ->whereIn('status', [ThesisCheckStatus::Submitted, ThesisCheckStatus::InReview])
                ->count();
            $counts['Menunggu surat'] = ThesisCheck::query()->where('status', ThesisCheckStatus::Met)->count();
        }

        if ($user->can('work thesis checks')) {
            $counts['Tugas saya yang aktif'] = ThesisCheck::query()
                ->where('assignee_id', $user->id)
                ->whereIn('status', [ThesisCheckStatus::Submitted, ThesisCheckStatus::InReview])
                ->count();
        }

        return $counts;
    }
}
