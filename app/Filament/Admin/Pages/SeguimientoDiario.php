<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Concerns\ListaSeguimientoCasos;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Seguimiento › Registrar actuados: los casos vigentes con sus actuados a
 * realizar. "Ver" abre Datos judiciales del caso con "Registrar
 * seguimiento" ya abierto; al guardar se vuelve aquí para el próximo cliente.
 */
class SeguimientoDiario extends Page
{
    use \App\Filament\Admin\Concerns\MigasDeNavegacion;
    use ListaSeguimientoCasos;

    protected function migas(): array
    {
        return [['Seguimiento'], ['Registrar actuados']];
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $navigationLabel = 'Registrar actuados';

    // Grupo propio "Seguimiento", después de Cliente ejecutivo y antes de Pagos,
    // junto a "Ver actuados a realizar" y "Registrar actuados realizados".
    protected static \UnitEnum|string|null $navigationGroup = 'Seguimiento';

    protected static ?int $navigationSort = 37;

    protected static ?string $slug = 'seguimiento-diario';

    protected string $view = 'filament.admin.pages.lista-seguimiento';

    public static function canAccess(): bool
    {
        return auth()->user()?->puede('seguimiento_diario') ?? false;
    }

    public function getTitle(): string
    {
        return 'Registrar actuados';
    }

    public function modo(): string
    {
        return 'realizar';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('imprimir')
                ->label('Imprimir actuados a realizar')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->action(fn () => $this->imprimir('Actuados a realizar')),
        ];
    }
}
