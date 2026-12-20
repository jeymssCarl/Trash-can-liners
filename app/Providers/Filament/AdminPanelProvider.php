<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\AdminLogin;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Profile;
use App\Filament\Pages\Settings;
use App\Filament\Resources\Administrators\AdministratorResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Inquiries\InquiryResource;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\ProductResource;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Tables\View\TablesRenderHook;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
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
            ->login(AdminLogin::class)
            ->authGuard('web')
            ->darkMode(false)
            ->topbar(false)
            ->globalSearch(false)
            ->userMenu(false)
            ->brandLogo(fn (): View => view('filament.brand'))
            ->brandLogoHeight('2.5rem')
            ->sidebarWidth('15rem')
            ->sidebarCollapsibleOnDesktop()
            ->collapsibleNavigationGroups(false)
            ->navigationGroups(['Workspace', 'Administration'])
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn (): View => view('filament.logout'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn (): View => view('filament.login-footer'))
            ->renderHook(
                TablesRenderHook::TOOLBAR_SEARCH_AFTER,
                fn (): View => view('filament.tables.delete-selected-button'),
                scopes: ListProducts::class,
            )
            ->colors([
                'primary' => [
                    50 => '#eef6f1',
                    100 => '#dceee3',
                    200 => '#b6d9c5',
                    300 => '#8cc3a4',
                    400 => '#55a37e',
                    500 => '#31785a',
                    600 => '#215c46',
                    700 => '#194b39',
                    800 => '#163d31',
                    900 => '#15342b',
                    950 => '#0c231c',
                ],
            ])
            ->pages([
                Dashboard::class,
                Settings::class,
                Profile::class,
            ])
            ->resources([
                ProductResource::class,
                CategoryResource::class,
                InquiryResource::class,
                AdministratorResource::class,
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
