<?php

namespace App\Filament\Pemeriksaan\Pages;

use App\Filament\Pemeriksaan\Widgets\PemeriksaanWelcomeWidget;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?string $navigationIcon = 'heroicon-o-home';

    protected static ?string $title = 'Dashboard Pemeriksaan';

    public function getWidgets(): array
    {
        return [PemeriksaanWelcomeWidget::class];
    }

    public function getColumns(): int|string|array
    {
        return 1;
    }
}
