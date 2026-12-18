<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Concerns\ListaSeguimientoCasos;
use App\Filament\Admin\Support\SeguimientoProceso;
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

    /** Las procuradoras no ven "Registrar actuados" (solo Ejecutar actuados y Registrar actuados realizados). */
    public static function canAccess(): bool
    {
        return (auth()->user()?->puede('seguimiento_diario') ?? false) && ! \App\Support\AlcancePersonal::procuradora();
    }

    public function getTitle(): string
    {
        return 'Registrar actuados';
    }

    public function modo(): string
    {
        return 'realizar';
    }

    /** Sin "Imprimir actuados a realizar" (a pedido): la lista impresa está en Ver actuados a realizar. */
    protected function getHeaderActions(): array
    {
        return [];
    }

    /**
     * "Registrar" de cada cliente: la ventana Registrar actuados se abre aquí
     * mismo, sobre la lista (antes llevaba a la ficha del caso). Solo casos
     * de esta lista (mismo alcance: un abogado, los suyos).
     */
    public function registrarActuadosAction(): Action
    {
        return SeguimientoProceso::accionRegistrarActuados(
            Action::make('registrarActuados'),
            fn (array $arguments) => $this->casos->firstWhere('id', (int) ($arguments['caso'] ?? 0)),
            function (): void {
                // La lista se calculó antes de guardar: se recalcula ("Registrado hoy", pendientes).
                unset($this->casos);
            },
        );
    }
}
