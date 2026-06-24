<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MessageStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property string $id
 * @property string $tenant_id
 * @property string $whatsapp_instance_id
 * @property string $message_id
 * @property string $from
 * @property string $to
 * @property string $content
 * @property string|null $media_url
 * @property string|null $media_type
 * @property MessageStatus $status
 * @property int|null $timestamp
 * @property array<string, mixed>|null $metadata
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Tenant $tenant
 * @property-read WhatsAppInstance $whatsappInstance
 */
class Message extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'whatsapp_instance_id',
        'message_id',
        'from',
        'to',
        'content',
        'media_url',
        'media_type',
        'status',
        'timestamp',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'status' => MessageStatus::class,
            'timestamp' => 'integer',
            'metadata' => 'array',
        ];
    }

    public function whatsappInstance(): BelongsTo
    {
        return $this->belongsTo(WhatsAppInstance::class);
    }

    public function isIncoming(): bool
    {
        return $this->from !== $this->whatsappInstance->instance_name;
    }

    public function isOutgoing(): bool
    {
        return $this->from === $this->whatsappInstance->instance_name;
    }

    public function hasMedia(): bool
    {
        return !empty($this->media_url);
    }

    public function markAsSent(): void
    {
        $this->status = MessageStatus::Sent;
        $this->save();
    }

    public function markAsDelivered(): void
    {
        $this->status = MessageStatus::Delivered;
        $this->save();
    }

    public function markAsRead(): void
    {
        $this->status = MessageStatus::Read;
        $this->save();
    }

    public function markAsFailed(): void
    {
        $this->status = MessageStatus::Failed;
        $this->save();
    }
}
