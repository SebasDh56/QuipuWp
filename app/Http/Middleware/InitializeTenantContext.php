<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Tenancy\Resolvers\SessionOrSubdomainTenantResolver;
use Closure;
use Illuminate\Http\Request;
use Stancl\Tenancy\Middleware\IdentificationMiddleware;
use Stancl\Tenancy\Tenancy;
use Symfony\Component\HttpFoundation\Response;

final class InitializeTenantContext extends IdentificationMiddleware
{
    /** @var callable|null */
    public static $onFail;

    /** @var Tenancy */
    protected $tenancy;

    /** @var SessionOrSubdomainTenantResolver */
    protected $resolver;

    public function __construct(
        Tenancy $tenancy,
        SessionOrSubdomainTenantResolver $resolver
    ) {
        $this->tenancy = $tenancy;
        $this->resolver = $resolver;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->tenancy->initialized) {
            return $next($request);
        }

        if ($this->isCentralDomain($request)) {
            return $next($request);
        }

        return $this->initializeTenancy($request, $next, $request);
    }

    private function isCentralDomain(Request $request): bool
    {
        return in_array($request->getHost(), config('tenancy.central_domains', []), true);
    }
}
