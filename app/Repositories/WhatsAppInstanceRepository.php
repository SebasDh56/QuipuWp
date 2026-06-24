<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Enums\WhatsAppInstanceStatus;
use App\Models\Tenant;
use App\Models\WhatsAppInstance;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class WhatsAppInstanceRepository
{
    /**
     * Get all instances for a tenant
     */
    public function getByTenant(Tenant $tenant): Collection
    {
        return WhatsAppInstance::where('tenant_id', $tenant->id)
            ->orderBy('created_at', 'desc')
            ->get();
    }

    /**
     * Get paginated instances for a tenant
     */
    public function getPaginatedByTenant(Tenant $tenant, int $perPage = 15): LengthAwarePaginator
    {
        return WhatsAppInstance::where('tenant_id', $tenant->id)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Find instance by ID
     */
    public function findById(string $id): ?WhatsAppInstance
    {
        return WhatsAppInstance::find($id);
    }

    /**
     * Find instance by instance name
     */
    public function findByInstanceName(string $instanceName): ?WhatsAppInstance
    {
        return WhatsAppInstance::where('instance_name', $instanceName)->first();
    }

    /**
     * Find instance by instance name and tenant
     */
    public function findByInstanceNameAndTenant(string $instanceName, Tenant $tenant): ?WhatsAppInstance
    {
        return WhatsAppInstance::where('instance_name', $instanceName)
            ->where('tenant_id', $tenant->id)
            ->first();
    }

    /**
     * Create new instance
     */
    public function create(array $data): WhatsAppInstance
    {
        return WhatsAppInstance::create($data);
    }

    /**
     * Update instance
     */
    public function update(WhatsAppInstance $instance, array $data): bool
    {
        return $instance->update($data);
    }

    /**
     * Delete instance
     */
    public function delete(WhatsAppInstance $instance): bool
    {
        return $instance->delete();
    }

    /**
     * Get active instances for a tenant
     */
    public function getActiveByTenant(Tenant $tenant): Collection
    {
        return WhatsAppInstance::where('tenant_id', $tenant->id)
            ->where('status', WhatsAppInstanceStatus::Active)
            ->get();
    }

    /**
     * Get disconnected instances for a tenant
     */
    public function getDisconnectedByTenant(Tenant $tenant): Collection
    {
        return WhatsAppInstance::where('tenant_id', $tenant->id)
            ->where('status', WhatsAppInstanceStatus::Disconnected)
            ->get();
    }

    /**
     * Update instance status
     */
    public function updateStatus(WhatsAppInstance $instance, WhatsAppInstanceStatus $status): bool
    {
        return $instance->update(['status' => $status]);
    }

    /**
     * Check if instance name exists for tenant
     */
    public function instanceNameExistsForTenant(string $instanceName, Tenant $tenant, ?string $excludeId = null): bool
    {
        $query = WhatsAppInstance::where('instance_name', $instanceName)
            ->where('tenant_id', $tenant->id);

        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->exists();
    }
}
