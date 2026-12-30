<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName('ACPM Training Hub')
            ->brandLogo(asset('images/acpm-training-hub-logo.png'))
            ->brandLogoHeight('2.4rem')
            ->favicon(asset('images/favicon.png'))
            ->font('Open Sans')
            ->colors(self::brandColors())
            ->sidebarCollapsibleOnDesktop()
            // Brand is a light design; dark mode hid the navy logo and muted text.
            ->darkMode(false)
            ->maxContentWidth('full')
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->navigationGroups([
                NavigationGroup::make('Learning'),
                NavigationGroup::make('Learners'),
                NavigationGroup::make('Marketing'),
                NavigationGroup::make('Commerce'),
                NavigationGroup::make('Website'),
                NavigationGroup::make('Design'),
                NavigationGroup::make('Insights'),
                NavigationGroup::make('System')->collapsed(),
            ])
            ->navigationItems([
                NavigationItem::make('Structured Candidacy')
                    ->url(fn () => url('/candidacy-admin'))
                    ->icon(Heroicon::OutlinedAcademicCap)
                    ->group('Learners')
                    ->sort(90),
                NavigationItem::make('View website')
                    ->url(fn () => url('/'), shouldOpenInNewTab: true)
                    ->icon(Heroicon::OutlinedGlobeAlt)
                    ->sort(100),
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.theme-overrides'))
            ->renderHook(PanelsRenderHook::SCRIPTS_BEFORE, fn () => view('components.session-keeper'))
            ->renderHook(PanelsRenderHook::BODY_END, fn () => auth()->user()?->hasAnyRole(['admin', 'editor', 'facilitator']) ? view('filament.material-converter')->render().view('filament.video-upload-script')->render() : '')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    /** ACPM colours, shared with the Structured Candidacy panel. */
    public static function brandColors(): array
    {
        return [
            // Hand-tuned so shade 600 (buttons, links) is ACPM navy #012D6B;
            // Color::hex() put 600 at ~60% lightness, which rendered sky blue.
            'primary' => [
                50 => 'oklch(0.97 0.012 260)', 100 => 'oklch(0.93 0.03 260)', 200 => 'oklch(0.86 0.055 260)',
                300 => 'oklch(0.75 0.09 260)', 400 => 'oklch(0.58 0.12 260)', 500 => 'oklch(0.42 0.13 260)',
                600 => 'oklch(0.305 0.12 260)', 700 => 'oklch(0.27 0.11 260)', 800 => 'oklch(0.235 0.095 260)',
                900 => 'oklch(0.205 0.08 260)', 950 => 'oklch(0.16 0.06 260)',
            ],
            // Shade 600 = ACPM gold #A29061 (generated palette came out mustard).
            'warning' => [
                50 => 'oklch(0.98 0.01 85)', 100 => 'oklch(0.95 0.025 85)', 200 => 'oklch(0.9 0.045 85)',
                300 => 'oklch(0.84 0.06 85)', 400 => 'oklch(0.76 0.07 85)', 500 => 'oklch(0.7 0.07 85)',
                600 => 'oklch(0.66 0.065 85)', 700 => 'oklch(0.56 0.06 85)', 800 => 'oklch(0.46 0.05 85)',
                900 => 'oklch(0.38 0.04 85)', 950 => 'oklch(0.27 0.03 85)',
            ],
            'gray' => Color::Slate,
            'success' => Color::Emerald,
            'danger' => Color::Rose,
            'info' => Color::Sky,
        ];
    }
}
