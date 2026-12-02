<?php

namespace App\Filament\Admin\Pages;

use BackedEnum;
use Filament\Support\Icons\Heroicon;

/**
 * Seguimiento › Registrar actuados realizados: la misma lista de actuados
 * pendientes que "Ver actuados a realizar" (por juzgado, fiscalía y otros),
 * y en cada uno "Registrar informe": ventana con el actuado solicitado
 * arriba y el informe debajo (ver VerActuadosRealizar::registrarInformeAction).
 * "Ver actuados a realizar" queda solo para consultar e imprimir.
 */
class InformeSeguimientoDiario extends VerActuadosRealizar
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?string $navigationLabel = 'Registrar actuados realizados';

    protected static ?int $navigationSort = 39;

    protected static ?string $slug = 'seguimiento/informe-diario';

    public function getTitle(): string
    {
        return 'Registrar actuados realizados';
    }

    protected function migas(): array
    {
        return [['Seguimiento'], ['Registrar actuados realizados']];
    }

    public function conRegistro(): bool
    {
        return true;
    }

    /** Sin botones arriba: el informe se registra desde cada actuado. */
    protected function getHeaderActions(): array
    {
        return [];
    }
}
