<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CampaignStatus;
use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property string $tenant_id
 * @property string $name
 * @property string $message_template
 * @property CampaignStatus $status
 * @property int $total_messages
 * @property int $sent_messages
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Tenant $tenant
 */
class Campaign extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'name',
        'message_template',
        'status',
        'total_messages',
        'sent_messages',
    ];

    protected function casts(): array
    {
        return [
            'status' => CampaignStatus::class,
            'total_messages' => 'integer',
            'sent_messages' => 'integer',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === CampaignStatus::Pending;
    }

    public function isProcessing(): bool
    {
        return $this->status === CampaignStatus::Processing;
    }

    public function isCompleted(): bool
    {
        return $this->status === CampaignStatus::Completed;
    }

    public function isPaused(): bool
    {
        return $this->status === CampaignStatus::Paused;
    }
}
