<?php

declare(strict_types=1);

namespace App\Filament\App\Resources;

use App\Enums\MessageStatus;
use App\Filament\App\Resources\MessageResource\Pages;
use App\Models\Message;
use Filament\Forms\Components\DatePicker;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Builder;

class MessageResource extends Resource
{
    protected static ?string $model = Message::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationLabel = 'Historial de Mensajes';

    protected static ?string $modelLabel = 'Mensaje';

    protected static ?string $pluralModelLabel = 'Historial de Mensajes';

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

    public static function form(Schema $schema): Schema
    {
        // El historial es de solo lectura, por lo que el formulario se queda vacío.
        return $schema->schema([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('whatsappInstance.instance_name')
                    ->label('Instancia Origen')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('to')
                    ->label('Destinatario')
                    ->searchable()
                    ->copyable()
                    ->sortable(),

                TextColumn::make('content')
                    ->label('Mensaje')
                    ->limit(50)
                    ->searchable(),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->color(fn (MessageStatus $state): string => match ($state) {
                        MessageStatus::Read => 'success',      // Doble check azul
                        MessageStatus::Delivered => 'info',    // Doble check gris
                        MessageStatus::Sent => 'warning',     // Un check
                        MessageStatus::Failed => 'danger',     // Error
                        default => 'gray',
                    })
                    ->sortable(),

                TextColumn::make('timestamp')
                    ->label('Fecha Envío')
                    ->since()
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Filtrar por Estado')
                    ->options(MessageStatus::class),

                Tables\Filters\Filter::make('timestamp')
                    ->form([
                        DatePicker::make('created_from')->label('Desde'),
                        DatePicker::make('created_until')->label('Hasta'),
                    ])
                    ->query(function ($query, array $data) {
                        return $query
                            ->when($data['created_from'], fn ($q, $date) => $q->whereDate('timestamp', '>=', $date))
                            ->when($data['created_until'], fn ($q, $date) => $q->whereDate('timestamp', '<=', $date));
                    })
            ])
            ->actions([])
            ->bulkActions([]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMessages::route('/'),
        ];
    }
}
