<?php

declare(strict_types=1);

namespace App\Exceptions\Tenant;

use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException as TenantCouldNotBeIdentifiedExceptionContract;

final class TenantCouldNotBeIdentifiedException extends TenantCouldNotBeIdentifiedExceptionContract
{
    public function __construct(string $message = 'Tenant could not be identified for the current request context.')
    {
        parent::__construct($message);
    }
}
