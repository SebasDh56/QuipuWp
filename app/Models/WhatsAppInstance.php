<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WhatsAppInstanceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $instance_name
 * @property string $apikey
 * @property string $evolution_api_url
 * @property WhatsAppInstanceStatus $status
 * @property array<string, mixed>|null $metadata
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Tenant $tenant
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Message> $messages
 */
class WhatsAppInstance extends Model
{
    use BelongsToTenant;

    protected $table = 'whatsapp_instances';

    protected $fillable = [
        'tenant_id',
        'instance_name',
        'apikey',
        'evolution_api_url',
        'status',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'status' => WhatsAppInstanceStatus::class,
            'metadata' => 'array',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function isActive(): bool
    {
        return $this->status->isActive();
    }

    public function isDisconnected(): bool
    {
        return $this->status->isDisconnected();
    }

    public function isError(): bool
    {
        return $this->status->isError();
    }

    public function markAsActive(): void
    {
        $this->status = WhatsAppInstanceStatus::Active;
        $this->save();
    }

    public function markAsInactive(): void
    {
        $this->status = WhatsAppInstanceStatus::Inactive;
        $this->save();
    }

    public function markAsConnecting(): void
    {
        $this->status = WhatsAppInstanceStatus::Connecting;
        $this->save();
    }

    public function markAsDisconnected(): void
    {
        $this->status = WhatsAppInstanceStatus::Disconnected;
        $this->save();
    }

    public function markAsError(): void
    {
        $this->status = WhatsAppInstanceStatus::Error;
        $this->save();
    }
}
