<?php

namespace App\Filament\Admin\Resources\Contactos\Pages;

use App\Filament\Admin\Resources\Contactos\ContactoResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListContactos extends ListRecords
{
    use \App\Filament\Admin\Concerns\BusquedaPorCampo;

    /** Campos del selector "buscar en" de la barra de búsqueda (ver Support\BusquedaGenerica). */
    public function camposBusqueda(): array
    {
        return [
            'nombre' => ['Nombre', ['nombre', 'apellido']],
            'institucion' => ['Institución', ['institucion', 'entidad', 'unidad']],
            'cargo' => ['Cargo', ['cargo', 'profesion']],
            'ciudad' => ['Ciudad', ['ciudad']],
            'telefono' => ['Teléfono', ['#telefono']],
            'correo' => ['Correo', ['correo']],
        ];
    }

    use \App\Filament\Admin\Concerns\MigasSimples;

    protected static string $resource = ContactoResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
