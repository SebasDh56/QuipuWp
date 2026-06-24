<?php

declare(strict_types=1);

namespace App\Enums;

enum CampaignStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Paused = 'paused';
}
