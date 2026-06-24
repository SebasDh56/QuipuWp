<?php

declare(strict_types=1);

namespace App\Enums;

enum WhatsAppInstanceStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Connecting = 'connecting';
    case Disconnected = 'disconnected';
    case Error = 'error';

    public function isActive(): bool
    {
        return $this === self::Active;
    }

    public function isDisconnected(): bool
    {
        return $this === self::Disconnected;
    }

    public function isError(): bool
    {
        return $this === self::Error;
    }
}
