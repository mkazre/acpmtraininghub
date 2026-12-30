<?php

namespace App\Providers\Filament;

use App\Filament\Candidacy\Pages\CandidacyOverview;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** The admin area of the Structured Candidacy Programme, for coordinators, programme leaders and admins. */
class CandidacyPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('candidacy')
            ->path('candidacy-admin')
            ->login()
            ->homeUrl(fn () => CandidacyOverview::getUrl())
            ->brandName('Structured Candidacy')
            ->brandLogo(asset('images/acpm-training-hub-logo.png'))
            ->brandLogoHeight('2.4rem')
            ->favicon(asset('images/favicon.png'))
            ->font('Open Sans')
            ->colors(AdminPanelProvider::brandColors())
            ->sidebarCollapsibleOnDesktop()
            ->darkMode(false)
            ->maxContentWidth('full')
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->navigationGroups([
                NavigationGroup::make('Structured Candidacy'),
                NavigationGroup::make('Structured Candidacy set-up'),
                NavigationGroup::make('Links')->collapsed(),
            ])
            ->navigationItems([
                NavigationItem::make('Main admin')->url(fn () => url('/admin'))->icon(Heroicon::OutlinedSquares2x2)->group('Links')
                    ->visible(fn () => auth()->user()?->hasAnyRole(['admin', 'editor', 'facilitator'])),
                NavigationItem::make('Form builder')->url(fn () => url('/admin/form-definitions'))->icon(Heroicon::OutlinedClipboardDocumentList)->group('Links')
                    ->visible(fn () => auth()->user()?->hasAnyRole(['admin', 'editor'])),
                NavigationItem::make('Programme page on the website')->url(fn () => url('/structured-candidacy-programme'), shouldOpenInNewTab: true)->icon(Heroicon::OutlinedGlobeAlt)->group('Links'),
            ])
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => view('filament.theme-overrides'))
            ->renderHook(PanelsRenderHook::SCRIPTS_BEFORE, fn () => view('components.session-keeper'))
            ->discoverResources(in: app_path('Filament/Candidacy/Resources'), for: 'App\Filament\Candidacy\Resources')
            ->discoverPages(in: app_path('Filament/Candidacy/Pages'), for: 'App\Filament\Candidacy\Pages')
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
            ->authMiddleware([Authenticate::class]);
    }
}
