<?php

declare(strict_types=1);

namespace App\Filament\App\Resources;

use App\Enums\TenantPlanType;
use App\Enums\TenantStatus;
use App\Filament\App\Resources\TenantResource\Pages;
use App\Models\Tenant;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;

class TenantResource extends Resource
{
    protected static ?string $model = Tenant::class;

    protected static \BackedEnum|string|null $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationLabel = 'Tenants';

    protected static ?string $modelLabel = 'Tenant';

    protected static ?string $pluralModelLabel = 'Tenants';

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->isAdmin() === true;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Información del Tenant')
                    ->schema([
                        TextInput::make('name')
                            ->label('Nombre')
                            ->required()
                            ->maxLength(255),
                        
                        TextInput::make('domain')
                            ->label('Dominio')
                            ->required()
                            ->unique()
                            ->maxLength(255)
                            ->helperText('Ej: cliente1.localhost'),
                        
                        Select::make('plan_type')
                            ->label('Plan')
                            ->options(TenantPlanType::class)
                            ->required()
                            ->default(TenantPlanType::Free),
                        
                        Select::make('status')
                            ->label('Estado')
                            ->options(TenantStatus::class)
                            ->required()
                            ->default(TenantStatus::Active),
                    ])->columns(2)
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('domain')
                    ->label('Dominio')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('plan_type')
                    ->label('Plan')
                    ->badge()
                    ->color(fn (TenantPlanType $state): string => match ($state) {
                        TenantPlanType::Enterprise => 'success',
                        TenantPlanType::Professional => 'info',
                        TenantPlanType::Starter => 'warning',
                        TenantPlanType::Free => 'gray',
                    })
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Estado')
                    ->badge()
                    ->color(fn (TenantStatus $state): string => match ($state) {
                        TenantStatus::Active => 'success',
                        TenantStatus::Pending  => 'warning',
                        TenantStatus::Suspended => 'danger',
                    })
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label('Creado el')
                    ->since()
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('plan_type')
                    ->label('Filtrar por Plan')
                    ->options(TenantPlanType::class),

                Tables\Filters\SelectFilter::make('status')
                    ->label('Filtrar por Estado')
                    ->options(TenantStatus::class),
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
            'index' => Pages\ListTenants::route('/'),
            'create' => Pages\CreateTenant::route('/create'),
            'edit' => Pages\EditTenant::route('/{record}/edit'),
        ];
    }
}
