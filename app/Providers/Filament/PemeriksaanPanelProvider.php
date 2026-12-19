<?php

namespace App\Providers\Filament;

use App\Filament\Pemeriksaan\Pages\Dashboard;
use App\Http\Middleware\FilamentAuthenticate as Authenticate;
use App\Support\FilamentBrand;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\MenuItem;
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

class PemeriksaanPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('pemeriksaan')
            ->path('pemeriksaan')
            ->login(false)
            ->brandName(fn () => FilamentBrand::withHomeIcon('Portal Pemeriksaan DBS'))
            ->homeUrl(fn () => \App\Filament\Informasi\Pages\Beranda::getUrl())
            ->colors([
                'primary' => Color::Indigo,
            ])
            ->darkMode(false)
            ->sidebarCollapsibleOnDesktop()
            ->collapsedSidebarWidth('3.5rem')
            ->maxContentWidth(MaxWidth::Full)
            ->discoverResources(in: app_path('Filament/Pemeriksaan/Resources'), for: 'App\\Filament\\Pemeriksaan\\Resources')
            ->discoverPages(in: app_path('Filament/Pemeriksaan/Pages'), for: 'App\\Filament\\Pemeriksaan\\Pages')
            ->discoverWidgets(in: app_path('Filament/Pemeriksaan/Widgets'), for: 'App\\Filament\\Pemeriksaan\\Widgets')
            ->pages([
                Dashboard::class,
                \App\Filament\Shared\Pages\EditProfile::class,
                \App\Filament\Shared\Pages\ChangePassword::class,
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
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): string => '<link rel="stylesheet" href="'.e(asset('css/pemeriksaan.css')).'?v='.filemtime(public_path('css/pemeriksaan.css')).'">',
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
