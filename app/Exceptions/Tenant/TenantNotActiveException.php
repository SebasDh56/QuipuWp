<?php

declare(strict_types=1);

namespace App\Exceptions\Tenant;

use Exception;

final class TenantNotActiveException extends Exception
{
    public function __construct(string $tenantId)
    {
        parent::__construct("Tenant [{$tenantId}] is not active.");
    }
}
