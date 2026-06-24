<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Middleware\InitializeTenantContext;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Stancl\Tenancy\Events;
use Stancl\Tenancy\Listeners;

final class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        InitializeTenantContext::$onFail = static function ($exception, $request, $next) {
            abort(404, $exception->getMessage());
        };

        $this->bootTenancyEvents();
        $this->prioritizeTenancyMiddleware();
    }

    private function bootTenancyEvents(): void
    {
        Event::listen(Events\TenancyInitialized::class, Listeners\BootstrapTenancy::class);
        Event::listen(Events\TenancyEnded::class, Listeners\RevertToCentralContext::class);
    }

    private function prioritizeTenancyMiddleware(): void
    {
        /** @var Kernel $kernel */
        $kernel = $this->app->make(Kernel::class);

        $kernel->prependToMiddlewarePriority(InitializeTenantContext::class);
    }
}
