<?php

namespace App\Filament\Admin\Resources\Tallers\Pages;

use App\Filament\Admin\Resources\Tallers\TallerResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTallers extends ListRecords
{
    use \App\Filament\Admin\Concerns\BusquedaPorCampo;

    /** Campos del selector "buscar en" de la barra de búsqueda (ver Support\BusquedaGenerica). */
    public function camposBusqueda(): array
    {
        return [
            'nombre' => ['Nombre', ['nombres', 'ap_paterno', 'ap_materno']],
            'telefono' => ['Teléfono', ['#telefono', '#whatsapp']],
            'consulta' => ['N° consulta', ['=numero_consulta']],
            'ciudad' => ['Ciudad', ['ciudad']],
        ];
    }

    use \App\Filament\Admin\Concerns\MigasSimples;

    protected static string $resource = TallerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
