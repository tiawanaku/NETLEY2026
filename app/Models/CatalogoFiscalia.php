<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Fiscalía del catálogo (Ministerio Público): se elige en "Datos del
 * proceso" y en la pestaña Fiscalías del caso (ver
 * App\Filament\Admin\Support\CatalogoJuzgados::fiscalia()).
 */
class CatalogoFiscalia extends Model
{
    protected $table = 'catalogo_fiscalias';

    protected $fillable = ['nombre', 'grupo', 'sede', 'orden', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }
}
