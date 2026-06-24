<?php

declare(strict_types=1);

namespace App\Filament\App\Widgets;

use App\Enums\WhatsAppInstanceStatus;
use App\Models\WhatsAppInstance;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class WhatsAppInstanceStatsWidget extends BaseWidget
{
    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $total = WhatsAppInstance::count();
        $active = WhatsAppInstance::where('status', WhatsAppInstanceStatus::Active)->count();
        $connecting = WhatsAppInstance::where('status', WhatsAppInstanceStatus::Connecting)->count();
        $disconnected = WhatsAppInstance::where('status', WhatsAppInstanceStatus::Disconnected)->count();
        $error = WhatsAppInstance::where('status', WhatsAppInstanceStatus::Error)->count();

        return [
            Stat::make('Total Instancias', $total)
                ->description('Todas las instancias')
                ->descriptionIcon('heroicon-o-chat-bubble-left-right')
                ->color('gray'),

            Stat::make('Activas', $active)
                ->description('Conectadas y funcionando')
                ->descriptionIcon('heroicon-o-check-circle')
                ->color('success'),

            Stat::make('Conectando', $connecting)
                ->description('En proceso de conexión')
                ->descriptionIcon('heroicon-o-clock')
                ->color('warning'),

            Stat::make('Desconectadas', $disconnected)
                ->description('Sin conexión')
                ->descriptionIcon('heroicon-o-x-circle')
                ->color('danger'),

            Stat::make('Con Errores', $error)
                ->description('Requieren atención')
                ->descriptionIcon('heroicon-o-exclamation-triangle')
                ->color('danger'),
        ];
    }
}
