<?php

namespace App\Providers\Filament;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The admin panel for whoever runs Ekin: users and plans, plants, AI use and cost, plant pictures and an audit log of admin actions.
 * It exists only when ADMIN_ENABLED=true; every admin needs a confirmed email and must set up an authenticator app.
 */
class AdminPanelProvider extends PanelProvider
{
    public function register(): void
    {
        if (! config('garden.admin_enabled')) {
            return;
        }
        parent::register();
    }

    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->default()
            ->id('admin')
            ->path(config('garden.admin_path', 'admin'))
            ->brandName('Ekin Admin')
            ->login()
            ->profile()
            ->multiFactorAuthentication([AppAuthentication::make()->recoverable()], isRequired: true)
            ->colors(['primary' => Color::Green])
            ->globalSearch(false)
            ->navigationGroups(['People', 'Garden', 'AI', 'System'])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([Dashboard::class])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->renderHook(PanelsRenderHook::HEAD_END, fn () => '<meta name="robots" content="noindex,nofollow">')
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
            ->authMiddleware([Authenticate::class]);

        if ($domain = config('garden.admin_domain')) {
            $panel->domain($domain);
        }

        return $panel;
    }
}
