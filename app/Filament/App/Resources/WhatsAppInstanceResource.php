<?php

declare(strict_types=1);

namespace App\Filament\App\Resources;

use App\Enums\WhatsAppInstanceStatus;
use App\Filament\App\Resources\WhatsAppInstanceResource\Pages;
use App\Models\WhatsAppInstance;
use App\Services\EvolutionApiService;
use Filament\Actions\Action;
use Filament\Schemas\Schema;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class WhatsAppInstanceResource extends Resource
{
    protected static ?string $model = WhatsAppInstance::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?string $navigationLabel = 'Instancias WhatsApp';

    protected static ?string $modelLabel = 'Instancia de WhatsApp';

    protected static ?string $pluralModelLabel = 'Instancias de WhatsApp';

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if ($user?->isAdmin()) {
            return $query;
        }

        if ($user?->tenant_id) {
            return $query->where('tenant_id', $user->tenant_id);
        }

        return $query->whereRaw('1 = 0');
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user?->isAdmin() === true || filled($user?->tenant_id);
    }

    public static function canCreate(): bool
    {
        $user = auth()->user();

        return $user?->isAdmin() === true || filled($user?->tenant_id);
    }

    public static function canEdit(Model $record): bool
    {
        $user = auth()->user();

        return $user?->isAdmin() === true || $record->tenant_id === $user?->tenant_id;
    }

    public static function canDelete(Model $record): bool
    {
        $user = auth()->user();

        return $user?->isAdmin() === true || $record->tenant_id === $user?->tenant_id;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Section::make()->schema([
                TextInput::make('instance_name')
                    ->label('Nombre de la Instancia')
                    ->required()
                    ->unique(ignoreRecord: true)
                    ->placeholder('ej: ventas-quipu')
                    ->maxLength(255),
            ])->columns(1),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('instance_name')
                    ->label('Nombre Instancia')
                    ->searchable()
                    ->sortable()
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->tooltip('Nombre de la instancia de WhatsApp'),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->color(fn(WhatsAppInstanceStatus $state): string => match ($state) {
                        WhatsAppInstanceStatus::Active => 'success',
                        WhatsAppInstanceStatus::Connecting => 'warning',
                        WhatsAppInstanceStatus::Error, WhatsAppInstanceStatus::Disconnected => 'danger',
                        default => 'gray',
                    })
                    ->icon(fn(WhatsAppInstanceStatus $state): string => match ($state) {
                        WhatsAppInstanceStatus::Active => 'heroicon-o-check-circle',
                        WhatsAppInstanceStatus::Connecting => 'heroicon-o-clock',
                        WhatsAppInstanceStatus::Error => 'heroicon-o-exclamation-triangle',
                        WhatsAppInstanceStatus::Disconnected => 'heroicon-o-x-circle',
                        default => 'heroicon-o-question-mark-circle',
                    })
                    ->sortable()
                    ->tooltip('Estado actual de la conexión'),

                TextColumn::make('evolution_api_url')
                    ->label('URL API')
                    ->limit(30)
                    ->tooltip(fn($record): string => $record->evolution_api_url)
                    ->copyable(),

                TextColumn::make('created_at')
                    ->label('Creado el')
                    ->since()
                    ->sortable()
                    ->tooltip('Fecha de creación de la instancia'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Filtrar por Estado')
                    ->options(WhatsAppInstanceStatus::class)
                    ->indicator(fn(WhatsAppInstanceStatus $state): string => match ($state) {
                        WhatsAppInstanceStatus::Active => 'Activo',
                        WhatsAppInstanceStatus::Connecting => 'Conectando',
                        WhatsAppInstanceStatus::Disconnected => 'Desconectado',
                        WhatsAppInstanceStatus::Error => 'Error',
                        WhatsAppInstanceStatus::Inactive => 'Inactivo',
                    }),
            ])
            ->actions([



                Action::make('view')
                    ->label('Ver Detalles')
                    ->icon('heroicon-o-eye')
                    ->url(fn($record): string => WhatsAppInstanceResource::getUrl('view', ['record' => $record]))
                    ->tooltip('Ver detalles de la instancia'),

                Action::make('show_qr')
                    ->label('Mostrar QR')
                    ->icon('heroicon-o-qr-code')
                    ->color('primary')
                    ->visible(fn($record): bool => $record->status === WhatsAppInstanceStatus::Connecting)
                    ->action(function ($record) {
                        return redirect()->route('filament.app.resources.whats-app-instances.view', ['record' => $record]);
                    })
                    ->tooltip('Mostrar código QR para conectar'),

                Action::make('sync_status')
                    ->label('Sincronizar')
                    ->icon('heroicon-o-arrow-path')
                    ->color('info')
                    ->action(function ($record) {
                        try {
                            $record->markAsConnecting();
                            \App\Jobs\CheckWhatsAppInstanceStatus::dispatch($record);
                            Notification::make()
                                ->title('Estado sincronizado')
                                ->success()
                                ->body('El estado de la instancia se está actualizando')
                                ->send();
                        } catch (\Throwable $e) {
                            Log::error('Error en WhatsAppInstanceResource [Acción: sync_status]: ' . $e->getMessage(), [
                                'tenant_id' => auth()->user()->tenant_id ?? 'N/A',
                                'exception' => $e,
                            ]);
                            Notification::make()
                                ->title('Error de comunicación')
                                ->body('No se pudo procesar la solicitud con el servidor de WhatsApp. El administrador ha sido notificado.')
                                ->danger()
                                ->send();
                        }
                    })
                    ->tooltip('Sincronizar estado con Evolution API'),

                Action::make('restart')
                    ->label('Reiniciar')
                    ->icon('heroicon-o-arrow-uturn-right')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->action(function ($record) {
                        try {
                            $service = app(EvolutionApiService::class);
                            $response = $service->restartInstance(
                                $record->evolution_api_url,
                                $record->apikey,
                                $record->instance_name
                            );

                            if ($response->successful()) {
                                $record->markAsConnecting();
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
                        } catch (\Throwable $e) {
                            Log::error('Error en WhatsAppInstanceResource [Acción: restart]: ' . $e->getMessage(), [
                                'tenant_id' => auth()->user()->tenant_id ?? 'N/A',
                                'exception' => $e,
                            ]);
                            Notification::make()
                                ->title('Error de comunicación')
                                ->body('No se pudo procesar la solicitud con el servidor de WhatsApp. El administrador ha sido notificado.')
                                ->danger()
                                ->send();
                        }
                    })
                    ->tooltip('Reiniciar la conexión de la instancia'),

                Action::make('disconnect')
                    ->label('Desconectar')
                    ->icon('heroicon-o-power')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('¿Desconectar instancia?')
                    ->modalDescription('Esta acción desconectará la instancia de WhatsApp. ¿Deseas continuar?')
                    ->modalSubmitActionLabel('Sí, desconectar')
                    ->action(function ($record) {
                        try {
                            $service = app(EvolutionApiService::class);
                            $response = $service->disconnectInstance(
                                $record->evolution_api_url,
                                $record->apikey,
                                $record->instance_name
                            );

                            if ($response->successful()) {
                                $record->markAsDisconnected();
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
                        } catch (\Throwable $e) {
                            Log::error('Error en WhatsAppInstanceResource [Acción: disconnect]: ' . $e->getMessage(), [
                                'tenant_id' => auth()->user()->tenant_id ?? 'N/A',
                                'exception' => $e,
                            ]);
                            Notification::make()
                                ->title('Error de comunicación')
                                ->body('No se pudo procesar la solicitud con el servidor de WhatsApp. El administrador ha sido notificado.')
                                ->danger()
                                ->send();
                        }
                    })
                    ->tooltip('Desconectar la instancia de WhatsApp'),

                EditAction::make()
                    ->tooltip('Editar instancia'),

                DeleteAction::make()
                    ->modalHeading('¿Eliminar instancia?')
                    ->modalDescription('Esta acción eliminará permanentemente la instancia. ¿Deseas continuar?')
                    ->tooltip('Eliminar instancia')
                    ->before(function ($record) {
                        try {
                            $service = app(EvolutionApiService::class);
                            $service->deleteInstance(
                                $record->evolution_api_url,
                                $record->apikey,
                                $record->instance_name
                            );
                        } catch (\Throwable $e) {
                            Log::error('Error al eliminar instancia en Evolution API: ' . $e->getMessage());
                        }
                    }),
            ])
            ->bulkActions([
                DeleteBulkAction::make()
                    ->modalHeading('¿Eliminar instancias seleccionadas?')
                    ->modalDescription('Esta acción eliminará permanentemente las instancias seleccionadas. ¿Deseas continuar?'),
            ])
            ->emptyStateHeading('No hay instancias de WhatsApp')
            ->emptyStateDescription('Crea tu primera instancia de WhatsApp para comenzar')
            ->emptyStateIcon('heroicon-o-chat-bubble-left-right')
            ->emptyStateActions([
                Action::make('create')
                    ->label('Crear Instancia')
                    ->icon('heroicon-o-plus')
                    ->url(WhatsAppInstanceResource::getUrl('create')),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWhatsAppInstances::route('/'),
            'create' => Pages\CreateWhatsAppInstance::route('/create'),
            'view' => Pages\ViewWhatsAppInstance::route('/{record}'),
            'edit' => Pages\EditWhatsAppInstance::route('/{record}/edit'),
        ];
    }
}
