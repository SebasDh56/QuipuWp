<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\WhatsAppInstanceResource\Pages;

use App\Filament\App\Resources\WhatsAppInstanceResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditWhatsAppInstance extends EditRecord
{
    protected static string $resource = WhatsAppInstanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
