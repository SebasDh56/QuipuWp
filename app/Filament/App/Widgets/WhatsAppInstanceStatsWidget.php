<?php

declare(strict_types=1);

namespace App\Filament\App\Widgets;

use App\Enums\WhatsAppInstanceStatus;
use App\Models\WhatsAppInstance;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

class WhatsAppInstanceStatsWidget extends BaseWidget
{
    protected ?string $pollingInterval = '30s';

    protected function getStats(): array
    {
        $total = $this->instancesQuery()->count();
        $active = $this->instancesQuery()->where('status', WhatsAppInstanceStatus::Active)->count();
        $connecting = $this->instancesQuery()->where('status', WhatsAppInstanceStatus::Connecting)->count();
        $disconnected = $this->instancesQuery()->where('status', WhatsAppInstanceStatus::Disconnected)->count();
        $error = $this->instancesQuery()->where('status', WhatsAppInstanceStatus::Error)->count();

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

    private function instancesQuery(): Builder
    {
        $query = WhatsAppInstance::query();
        $user = auth()->user();

        if ($user?->isAdmin()) {
            return $query;
        }

        if ($user?->tenant_id) {
            return $query->where('tenant_id', $user->tenant_id);
        }

        return $query->whereRaw('1 = 0');
    }
}
