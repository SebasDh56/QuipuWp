<?php

declare(strict_types=1);

namespace App\Tenancy\Resolvers;

use App\Enums\TenantStatus;
use App\Exceptions\Tenant\TenantCouldNotBeIdentifiedException;
use App\Exceptions\Tenant\TenantNotActiveException;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Stancl\Tenancy\Contracts\Tenant as TenantContract;
use Stancl\Tenancy\Resolvers\Contracts\CachedTenantResolver;

final class SessionOrSubdomainTenantResolver extends CachedTenantResolver
{
    public static $cacheTTL = 3600;

    public function resolveWithoutCache(...$args): TenantContract
    {
        /** @var Request $request */
        $request = $args[0];

        $tenant = $this->resolveFromAuthenticatedSession($request)
            ?? $this->resolveFromSubdomain($request);

        if ($tenant === null) {
            throw new TenantCouldNotBeIdentifiedException(
                'No tenant could be resolved from the authenticated session or request subdomain.'
            );
        }

        if ($tenant->status !== TenantStatus::Active) {
            throw new TenantNotActiveException($tenant->getTenantKey());
        }

        return $tenant;
    }

    public function getCacheKey(...$args): string
    {
        /** @var Request $request */
        $request = $args[0];

        $userId = $request->user()?->id ?? 'guest';

        return '_tenancy_resolver:'.static::class.":{$userId}:{$request->getHost()}";
    }

    public function getArgsForTenant(TenantContract $tenant): array
    {
        /** @var Tenant $tenant */
        return [
            [$this->createSyntheticRequest($tenant->domain)],
        ];
    }

    private function createSyntheticRequest(string $domain): Request
    {
        return Request::create("https://{$domain}.localhost");
    }

    private function resolveFromAuthenticatedSession(Request $request): ?Tenant
    {
        $user = $request->user();

        if ($user === null || $user->tenant_id === null) {
            return null;
        }

        return Tenant::query()->find($user->tenant_id);
    }

    private function resolveFromSubdomain(Request $request): ?Tenant
    {
        $subdomain = $this->extractSubdomain($request->getHost());

        if ($subdomain === null) {
            return null;
        }

        return Tenant::query()
            ->where('domain', $subdomain)
            ->first();
    }

    private function extractSubdomain(string $host): ?string
    {
        $centralDomains = config('tenancy.central_domains', []);

        if (in_array($host, $centralDomains, true)) {
            return null;
        }

        $parts = explode('.', $host);

        if (count($parts) < 3) {
            return null;
        }

        return $parts[0] !== '' ? $parts[0] : null;
    }
}
