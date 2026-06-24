<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TenantPlanType;
use App\Enums\TenantStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Contracts\Tenant as TenantContract;
use Stancl\Tenancy\Database\Concerns\HasInternalKeys;
use Stancl\Tenancy\Database\Concerns\TenantRun;
use Stancl\Tenancy\Database\Models\Domain as DomainModel;

/**
 * @property string $id
 * @property string $name
 * @property string $domain
 * @property TenantPlanType $plan_type
 * @property TenantStatus $status
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Tenant extends Model implements TenantContract
{
    use HasInternalKeys;
    use HasUuids;
    use TenantRun;

    protected $fillable = [
        'name',
        'domain',
        'plan_type',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'plan_type' => TenantPlanType::class,
            'status' => TenantStatus::class,
        ];
    }

    public function getTenantKeyName(): string
    {
        return 'id';
    }

    public function getTenantKey(): string
    {
        return (string) $this->getAttribute($this->getTenantKeyName());
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    public function campaigns(): HasMany
    {
        return $this->hasMany(Campaign::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function domains(): HasMany
    {
        return $this->hasMany(DomainModel::class);
    }

    public function isActive(): bool
    {
        return $this->status === TenantStatus::Active;
    }
}
