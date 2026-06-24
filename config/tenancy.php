<?php

declare(strict_types=1);

use App\Models\Tenant;

return [
    'tenant_model' => Tenant::class,

  /** Disabled: Tenant model uses Laravel HasUuids for UUID v4 primary keys. */
    'id_generator' => null,

    'domain_model' => null,

    'central_domains' => [
        '127.0.0.1',
        'localhost',
    ],

  /**
   * Single-database tenancy: no database/cache/filesystem bootstrappers required.
   * Tenant isolation is enforced via BelongsToTenant global scopes on tenant_id.
   */
    'bootstrappers' => [
        Stancl\Tenancy\Bootstrappers\QueueTenancyBootstrapper::class,
    ],

    'database' => [
        'central_connection' => env('DB_CONNECTION', 'sqlite'),
        'template_tenant_connection' => null,
        'prefix' => 'tenant',
        'suffix' => '',
        'managers' => [],
    ],

    'cache' => [
        'tag_base' => 'tenant',
    ],

    'filesystem' => [
        'suffix_base' => 'tenant',
        'disks' => [],
        'root_override' => [],
        'suffix_storage_path' => false,
        'asset_helper_tenancy' => false,
    ],

    'redis' => [
        'prefix_base' => 'tenant',
        'prefixed_connections' => [],
    ],

    'features' => [],

    'routes' => false,

    'migration_parameters' => [
        '--force' => true,
        '--path' => [database_path('migrations/tenant')],
        '--realpath' => true,
    ],

    'seeder_parameters' => [
        '--class' => 'DatabaseSeeder',
    ],
];
