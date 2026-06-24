<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\App\Resources\MessageResource;
use App\Filament\App\Resources\TenantResource;
use App\Filament\App\Resources\UserResource;
use App\Filament\App\Resources\WhatsAppInstanceResource;
use App\Filament\App\Widgets\WhatsAppInstanceStatsWidget;
use App\Http\Middleware\InitializeTenantFromUser;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AppPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('app')
            ->path('app')
            ->login()
            ->brandName('QuipuWp')
            ->resources([
                TenantResource::class,
                UserResource::class,
                WhatsAppInstanceResource::class,
                MessageResource::class,
            ])
            ->pages([
                Pages\Dashboard::class,
            ])
            ->widgets([
                WhatsAppInstanceStatsWidget::class,
            ])
            ->discoverResources(in: app_path('Filament/App/Resources'), for: 'App\\Filament\\App\\Resources')
            ->discoverPages(in: app_path('Filament/App/Pages'), for: 'App\\Filament\\App\\Pages')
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
                // Tenancy middleware - solo para rutas autenticadas
            ])
            ->authMiddleware([
                Authenticate::class,
                InitializeTenantFromUser::class,
            ])
            ->colors([
                'primary' => Color::Amber,
                'danger' => Color::Rose,
                'success' => Color::Emerald,
                'warning' => Color::Amber,
                'info' => Color::Blue,
            ])
            ->sidebarCollapsibleOnDesktop()
            ->maxContentWidth('full');
    }
}
