<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Juzgado, tribunal o sala del catálogo (TDJ La Paz): se elige en "Datos
 * del proceso" y en la pestaña Juzgados del caso (ver
 * App\Filament\Admin\Support\CatalogoJuzgados). `nombre` es el nombre
 * completo con la sede, tal como se guarda en juzgados.juzgado_num.
 */
class CatalogoJuzgado extends Model
{
    protected $table = 'catalogo_juzgados';

    protected $fillable = ['nombre', 'grupo', 'sede', 'orden', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }
}
