<?php

declare(strict_types=1);

namespace App\Enums;

enum MessageStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';

    public function isPending(): bool
    {
        return $this === self::Pending;
    }

    public function isSent(): bool
    {
        return $this === self::Sent;
    }

    public function isDelivered(): bool
    {
        return $this === self::Delivered;
    }

    public function isRead(): bool
    {
        return $this === self::Read;
    }

    public function isFailed(): bool
    {
        return $this === self::Failed;
    }

    public function isFinalStatus(): bool
    {
        return in_array($this, [self::Read, self::Failed]);
    }
}
