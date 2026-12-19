<?php

namespace App\Filament\Pemeriksaan\Pages;

use App\Models\User;
use App\Services\Thesis\ThesisCheckPerformanceReport;
use Carbon\Carbon;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

class KinerjaAnggota extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationGroup = 'Ketua DBS';

    protected static ?string $navigationLabel = 'Kinerja Anggota';

    protected static ?string $title = 'Kinerja Anggota';

    protected static ?string $slug = 'kinerja';

    protected static ?int $navigationSort = 2;

    protected static string $view = 'filament.pemeriksaan.pages.kinerja-anggota';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public ?int $memberId = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('view all thesis checks') ?? false;
    }

    public function mount(): void
    {
        $this->from = $this->from ?: now()->startOfMonth()->toDateString();
        $this->to = $this->to ?: now()->toDateString();
    }

    public function showTasks(int $memberId): void
    {
        $this->memberId = $this->memberId === $memberId ? null : $memberId;
    }

    /** @return Collection<int, array> */
    public function rows(): Collection
    {
        try {
            $from = Carbon::parse($this->from)->startOfDay();
            $to = Carbon::parse($this->to)->endOfDay();
        } catch (\Throwable) {
            return collect();
        }

        return app(ThesisCheckPerformanceReport::class)->forPeriod($from, $to);
    }

    public function tasks(): Collection
    {
        $member = $this->memberId ? User::role('anggota dbs')->find($this->memberId) : null;

        return $member ? app(ThesisCheckPerformanceReport::class)->tasksFor($member) : collect();
    }

    public function hours(?float $value): string
    {
        return $value === null ? '-' : number_format($value, 1, ',', '.').' jam';
    }

    public function percent(?float $value): string
    {
        return $value === null ? '-' : number_format($value * 100, 1, ',', '.').'%';
    }
}
