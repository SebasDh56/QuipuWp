<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\WhatsAppInstanceResource\Pages;

use App\Filament\App\Resources\WhatsAppInstanceResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListWhatsAppInstances extends ListRecords
{
    protected static string $resource = WhatsAppInstanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
