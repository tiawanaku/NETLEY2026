<?php

namespace App\Filament\Admin\Resources\Casos\RelationManagers;

/**
 * Pestaña "Citas", segunda tabla: las citas ya pasadas o anuladas (ver
 * CitasRelationManager, que muestra las pendientes).
 */
class CitasCerradasRelationManager extends CitasRelationManager
{
    protected static ?string $title = 'Citas cerradas';

    protected static function cerradas(): bool
    {
        return true;
    }
}
