<?php

namespace App\Filament\Admin\Resources\Clientes;

use App\Enums\Rol;
use App\Filament\Admin\Resources\Clientes\Pages\CreateCliente;
use App\Filament\Admin\Resources\Clientes\Pages\EditCliente;
use App\Filament\Admin\Resources\Clientes\Pages\ListClientes;
use App\Filament\Admin\Resources\Clientes\RelationManagers\CasosRelationManager;
use App\Filament\Admin\Resources\Clientes\Schemas\ClienteForm;
use App\Filament\Admin\Resources\Clientes\Tables\ClientesTable;
use App\Filament\Admin\Support\ModoMenu;
use App\Models\Caso;
use App\Models\Cliente;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class ClienteResource extends Resource
{
    protected static ?string $model = Cliente::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $navigationLabel = 'Clientes';

    protected static \UnitEnum|string|null $navigationGroup = 'Clientes ejecutivos';

    protected static ?int $navigationSort = 30;

    protected static ?string $recordTitleAttribute = 'nombres';

    public static function canAccess(): bool
    {
        return auth()->user()?->puede('clientes') ?? false;
    }

    /** Un abogado solo ve los clientes con casos que tiene asignados. */
    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Support\AlcancePersonal::clientesDelAbogado(parent::getEloquentQuery());
    }

    /** En modo simple (ver ModoMenu) el ítem del menú se llama "Lista clientes ejecutivos". */
    public static function getNavigationLabel(): string
    {
        return ModoMenu::esSimple() ? 'Lista clientes ejecutivos' : (static::$navigationLabel ?? 'Clientes');
    }

    /** Pasantes y procuradoras no pueden dar de alta clientes nuevos. */
    public static function canCreate(): bool
    {
        return ! (auth()->user()?->hasRole(Rol::Pasante, Rol::Procurador) ?? false);
    }

    /**
     * Número de casos con "documentos_pendientes" (ver ClienteCasoWizard),
     * como aviso en el ítem del menú lateral — nada si no hay ninguno.
     */
    public static function getNavigationBadge(): ?string
    {
        $pendientes = \App\Support\AlcancePersonal::casosDelAbogado(Caso::query())->where('documentos_pendientes', true)->count();

        return $pendientes > 0 ? (string) $pendientes : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Casos con documento pendiente de subir';
    }

    public static function form(Schema $schema): Schema
    {
        return ClienteForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ClientesTable::configure($table);
    }

    public static function getRelations(): array
    {
        // Ficha organizada en pestañas: "Datos personales" (el formulario,
        // ver EditCliente) y "Casos". Pagos, documentación y seguimiento van
        // DENTRO de cada caso (ver CasoResource::getRelations()).
        return [
            CasosRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListClientes::route('/'),
            'cerrados' => Pages\ListClientesCerrados::route('/cerrados'),
            'create' => CreateCliente::route('/create'),
            'edit' => EditCliente::route('/{record}/edit'),
        ];
    }
}
