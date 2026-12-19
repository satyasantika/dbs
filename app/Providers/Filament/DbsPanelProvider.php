<?php

namespace App\Providers\Filament;

use App\Filament\Dbs\Pages\Dashboard;
use App\Filament\Resources\ExamApplicationResource;
use App\Filament\Resources\ExamRegistrationResource;
use App\Filament\Resources\GuideAllocationResource;
use App\Filament\Resources\GuideExaminerResource;
use App\Filament\Resources\GuideGroupResource;
use App\Filament\Resources\ReadyExamResultsResource;
use App\Filament\Resources\SelectionElementCommentResource;
use App\Filament\Resources\SelectionElementResource;
use App\Filament\Resources\SetScoringToExaminerResource;
use App\Http\Middleware\FilamentAuthenticate as Authenticate;
use App\Support\FilamentBrand;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
use Filament\Navigation\NavigationGroup;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\MaxWidth;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class DbsPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('dbs')
            ->path('dbs')
            ->login(false)
            ->brandName(fn () => FilamentBrand::withHomeIcon('Portal DBS'))
            ->homeUrl(fn () => \App\Filament\Informasi\Pages\Beranda::getUrl())
            ->colors([
                'primary' => Color::Blue,
            ])
            ->darkMode(false)
            ->sidebarCollapsibleOnDesktop()
            ->collapsedSidebarWidth('3.5rem')
            ->maxContentWidth(MaxWidth::Full)
            ->discoverResources(in: app_path('Filament/Dbs/Resources'), for: 'App\\Filament\\Dbs\\Resources')
            ->resources([
                GuideAllocationResource::class,
                GuideGroupResource::class,
                SelectionElementResource::class,
                SelectionElementCommentResource::class,
                ExamApplicationResource::class,
                \App\Filament\Resources\ExaminerUnavailabilityResource::class,
                ExamRegistrationResource::class,
                GuideExaminerResource::class,
                SetScoringToExaminerResource::class,
                ReadyExamResultsResource::class,
            ])
            ->discoverPages(in: app_path('Filament/Dbs/Pages'), for: 'App\\Filament\\Dbs\\Pages')
            ->pages([
                Dashboard::class,
                \App\Filament\Shared\Pages\EditProfile::class,
                \App\Filament\Shared\Pages\ChangePassword::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->navigationGroups([
                // Tanpa icon di level grup — menghindari icon anggota grup
                // disembunyikan oleh mode dropdown grup di Filament.
                NavigationGroup::make('Manajemen Seleksi'),
                NavigationGroup::make('Manajemen NUIR'),
                NavigationGroup::make('Manajemen Ujian')->collapsed(),
            ])
            ->userMenuItems([
                MenuItem::make()
                    ->label('Edit Profil')
                    ->icon('heroicon-o-user-circle')
                    ->url(fn (): string => \App\Filament\Shared\Pages\EditProfile::getUrl()),
                MenuItem::make()
                    ->label('Ubah Password')
                    ->icon('heroicon-o-key')
                    ->url(fn (): string => \App\Filament\Shared\Pages\ChangePassword::getUrl()),
            ])
            ->renderHook(
                PanelsRenderHook::SIDEBAR_FOOTER,
                fn (): string => view('filament.shared.sidebar-footer')->render(),
            )
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
