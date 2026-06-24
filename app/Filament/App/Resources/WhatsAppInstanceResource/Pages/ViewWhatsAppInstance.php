<?php

declare(strict_types=1);

namespace App\Filament\App\Resources\WhatsAppInstanceResource\Pages;

use App\Enums\WhatsAppInstanceStatus;
use App\Filament\App\Resources\WhatsAppInstanceResource;
use App\Services\EvolutionApiService;
use Filament\Actions;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;


class ViewWhatsAppInstance extends ViewRecord
{
    protected static string $resource = WhatsAppInstanceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('show_qr')
                ->label('Mostrar QR')
                ->icon('heroicon-o-qr-code')
                ->color('primary')
                ->visible(fn(): bool => $this->record->status === WhatsAppInstanceStatus::Connecting)
                ->modalHeading('Código QR de Conexión')
                ->modalContent(function () {
                    try {
                        $service = app(EvolutionApiService::class);

                        $response = $service->getQRCode(
                            $this->record->evolution_api_url,
                            $this->record->apikey,
                            $this->record->instance_name
                        );

                        // Protección contra null
                        if (!$response) {
                            return view('filament.error-message', [
                                'message' => 'No se pudo obtener respuesta de Evolution API. Revisa los logs.',
                            ]);
                        }

                        if ($response->successful()) {
                            $data = $response->json();
                            $qrCode = $data['qrcode'] ?? $data['base64'] ?? $data['code'] ?? null;
                            $pairingCode = $data['pairingCode'] ?? null;

                            if ($qrCode) {
                                return view('filament.whatsapp-qr', [
                                    'qrCode' => $qrCode,
                                    'pairingCode' => $pairingCode,
                                    'instanceName' => $this->record->instance_name,
                                ]);
                            } else {
                                return view('filament.error-message', [
                                    'message' => 'La instancia está conectando pero aún no generó el QR. Intenta de nuevo en unos segundos.',
                                ]);
                            }
                        } else {
                            return view('filament.error-message', [
                                'message' => 'Error del servidor: ' . $response->status() . ' - ' . $response->body(),
                            ]);
                        }
                    } catch (\Exception $e) {
                        Log::error('Error mostrando QR', [
                            'instance' => $this->record->instance_name,
                            'error' => $e->getMessage()
                        ]);

                        return view('filament.error-message', [
                            'message' => 'Error al obtener QR: ' . $e->getMessage(),
                        ]);
                    }
                }),

            Action::make('regenerate_qr')
                ->label('Regenerar QR')
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->visible(fn(): bool => $this->record->status === WhatsAppInstanceStatus::Connecting)
                ->requiresConfirmation()
                ->modalHeading('¿Regenerar QR?')
                ->modalDescription('Esto generará un nuevo código QR. El código anterior dejará de funcionar.')
                ->action(function () {
                    try {
                        $service = app(EvolutionApiService::class);
                        $response = $service->restartInstance(
                            $this->record->evolution_api_url,
                            $this->record->apikey,
                            $this->record->instance_name
                        );

                        if ($response->successful()) {
                            Notification::make()
                                ->title('QR regenerado')
                                ->success()
                                ->body('El código QR se ha regenerado correctamente')
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Error al regenerar QR')
                                ->danger()
                                ->body('No se pudo regenerar el código QR')
                                ->send();
                        }
                    } catch (\Exception $e) {
                        Notification::make()
                            ->title('Error de conexión')
                            ->danger()
                            ->body('No se pudo conectar con Evolution API')
                            ->send();
                    }
                }),

            Action::make('pairing_code')
                ->label('Conectar con Código')
                ->icon('heroicon-o-device-phone-mobile')
                ->color('success')
                ->visible(fn() => $this->record->status === WhatsAppInstanceStatus::Connecting)
                ->form([
                    TextInput::make('phone')
                        ->label('Número de teléfono (con código de país)')
                        ->placeholder('59171234567')
                        ->required()
                        ->tel()
                        ->default('591') // cambia según tu país
                ])
                ->action(function (array $data, $record, EvolutionApiService $service) {
                    $pairingCode = $service->getPairingCode(
                        $record->evolution_api_url,
                        $record->apikey,
                        $record->instance_name,
                        $data['phone']
                    );

                    if ($pairingCode) {
                        Notification::make()
                            ->title('Código de Emparejamiento Generado')
                            ->body("**Código:** {$pairingCode}\n\n1. Abre WhatsApp en tu teléfono\n2. Ve a Ajustes → Dispositivos vinculados\n3. Toca \"Vincular un dispositivo\"\n4. Ingresa este código")
                            ->success()
                            ->persistent()
                            ->send();
                    } else {
                        Notification::make()
                            ->title('Error')
                            ->body('No se pudo generar el código. Revisa los logs.')
                            ->danger()
                            ->send();
                    }
                }),

            Action::make('sync_status')
                ->label('Sincronizar Estado')
                ->icon('heroicon-o-arrow-path')
                ->color('info')
                ->action(function () {
                    $this->record->markAsConnecting();
                    \App\Jobs\CheckWhatsAppInstanceStatus::dispatch($this->record);
                    Notification::make()
                        ->title('Estado sincronizado')
                        ->success()
                        ->body('El estado de la instancia se está actualizando')
                        ->send();
                }),

            Action::make('send_test_message')
                ->label('Enviar Mensaje de Prueba')
                ->icon('heroicon-o-paper-airplane')
                ->color('success')
                ->visible(fn(): bool => $this->record->status === WhatsAppInstanceStatus::Active)
                ->form([
                    TextInput::make('number')
                        ->label('Número de Teléfono')
                        ->required()
                        ->placeholder('ej: +51999999999')
                        ->tel(),
                    TextInput::make('message')
                        ->label('Mensaje')
                        ->required()
                        ->placeholder('Escribe tu mensaje de prueba')
                        ->maxLength(1000),
                ])
                ->action(function (array $data) {
                    try {
                        $service = app(EvolutionApiService::class);
                        $response = $service->sendTextMessage(
                            $this->record->evolution_api_url,
                            $this->record->apikey,
                            $this->record->instance_name,
                            $data['number'],
                            $data['message']
                        );

                        if ($response->successful()) {
                            Notification::make()
                                ->title('Mensaje enviado')
                                ->success()
                                ->body('El mensaje de prueba se envió correctamente')
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Error al enviar mensaje')
                                ->danger()
                                ->body('No se pudo enviar el mensaje')
                                ->send();
                        }
                    } catch (\Exception $e) {
                        Notification::make()
                            ->title('Error de conexión')
                            ->danger()
                            ->body('No se pudo conectar con Evolution API')
                            ->send();
                    }
                }),

            Action::make('restart')
                ->label('Reiniciar')
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('¿Reiniciar instancia?')
                ->modalDescription('Esta acción reiniciará la conexión de la instancia. ¿Deseas continuar?')
                ->action(function () {
                    try {
                        $service = app(EvolutionApiService::class);
                        $response = $service->restartInstance(
                            $this->record->evolution_api_url,
                            $this->record->apikey,
                            $this->record->instance_name
                        );

                        if ($response->successful()) {
                            $this->record->markAsConnecting();
                            Notification::make()
                                ->title('Instancia reiniciada')
                                ->success()
                                ->body('La instancia se está reiniciando')
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Error al reiniciar')
                                ->danger()
                                ->body('No se pudo reiniciar la instancia')
                                ->send();
                        }
                    } catch (\Exception $e) {
                        Notification::make()
                            ->title('Error de conexión')
                            ->danger()
                            ->body('No se pudo conectar con Evolution API')
                            ->send();
                    }
                }),

            Action::make('disconnect')
                ->label('Desconectar')
                ->icon('heroicon-o-power')
                ->color('danger')
                ->visible(fn(): bool => $this->record->status === WhatsAppInstanceStatus::Active)
                ->requiresConfirmation()
                ->modalHeading('¿Desconectar instancia?')
                ->modalDescription('Esta acción desconectará la instancia de WhatsApp. ¿Deseas continuar?')
                ->action(function () {
                    try {
                        $service = app(EvolutionApiService::class);
                        $response = $service->disconnectInstance(
                            $this->record->evolution_api_url,
                            $this->record->apikey,
                            $this->record->instance_name
                        );

                        if ($response->successful()) {
                            $this->record->markAsDisconnected();
                            Notification::make()
                                ->title('Instancia desconectada')
                                ->success()
                                ->body('La instancia se ha desconectado correctamente')
                                ->send();
                        } else {
                            Notification::make()
                                ->title('Error al desconectar')
                                ->danger()
                                ->body('No se pudo desconectar la instancia')
                                ->send();
                        }
                    } catch (\Exception $e) {
                        Notification::make()
                            ->title('Error de conexión')
                            ->danger()
                            ->body('No se pudo conectar con Evolution API')
                            ->send();
                    }
                }),

            Actions\EditAction::make(),
            Actions\DeleteAction::make()
                ->modalHeading('¿Eliminar instancia?')
                ->modalDescription('Esta acción eliminará permanentemente la instancia. ¿Deseas continuar?'),
        ];
    }

    protected function getFooterWidgets(): array
    {
        return [
            // Aquí se pueden agregar widgets para mostrar estadísticas
        ];
    }
}
