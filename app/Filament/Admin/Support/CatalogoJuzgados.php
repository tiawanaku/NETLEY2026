<?php

namespace App\Filament\Admin\Support;

use App\Models\CatalogoFiscalia;
use App\Models\CatalogoJuzgado;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Model;

/**
 * Listas desplegables con buscador de los catálogos de juzgados (tabla
 * catalogo_juzgados) y de fiscalías (catalogo_fiscalias), agrupadas.
 * Guardan el nombre completo con la sede (ej. "Juzgado Público de Familia
 * 3° - El Alto"). Un valor antiguo escrito a mano se sigue mostrando, y
 * "+" agrega al catálogo uno que no esté.
 */
class CatalogoJuzgados
{
    public const GRUPO_AGREGADOS = 'Agregados por el despacho';

    /** Juzgado, tribunal o sala. */
    public static function make(string $nombre, bool|\Closure $deshabilitado = false): Select
    {
        return self::lista($nombre, CatalogoJuzgado::class, $deshabilitado,
            'Buscar juzgado, tribunal o sala…', 'Agregar juzgado al catálogo', 'Ej.: Juzgado Público de Familia 3° - El Alto');
    }

    /** Fiscalía (Ministerio Público). */
    public static function fiscalia(string $nombre, bool|\Closure $deshabilitado = false): Select
    {
        return self::lista($nombre, CatalogoFiscalia::class, $deshabilitado,
            'Buscar fiscalía…', 'Agregar fiscalía al catálogo', 'Ej.: Fiscalía Especializada en Delitos contra la Vida - El Alto');
    }

    /**
     * @param  class-string<Model>  $modelo
     * @return array<string, array<string, string>> grupo => [nombre => nombre]
     */
    public static function opciones(?string $actual = null, string $modelo = CatalogoJuzgado::class): array
    {
        $opciones = $modelo::query()
            ->where('activo', true)
            ->orderBy('orden')
            ->orderBy('nombre')
            ->get(['nombre', 'grupo'])
            ->groupBy('grupo')
            ->map(fn ($grupo) => $grupo->pluck('nombre', 'nombre')->all())
            ->all();

        // Valor guardado que no está en el catálogo (escrito antes a mano).
        if (filled($actual) && ! collect($opciones)->contains(fn ($g) => array_key_exists($actual, $g))) {
            $opciones = ['Valor actual' => [$actual => $actual]] + $opciones;
        }

        return $opciones;
    }

    /** @param  class-string<Model>  $modelo */
    private static function lista(string $nombre, string $modelo, bool|\Closure $deshabilitado, string $placeholder, string $tituloAgregar, string $ejemplo): Select
    {
        return Select::make($nombre)
            ->options(fn (?string $state) => self::opciones($state, $modelo))
            ->searchable()
            ->optionsLimit(400)
            ->placeholder($placeholder)
            ->disabled($deshabilitado)
            // "+" junto a la lista: agrega uno que no esté en el catálogo.
            ->createOptionForm([
                TextInput::make('nombre')
                    ->label('Nombre completo (con la sede)')
                    ->placeholder($ejemplo)
                    ->required()
                    ->maxLength(255),
            ])
            ->createOptionUsing(function (array $data) use ($modelo): string {
                $nuevo = trim(preg_replace('/\s+/', ' ', $data['nombre']));

                $modelo::query()->firstOrCreate(['nombre' => $nuevo], [
                    'grupo' => self::GRUPO_AGREGADOS,
                    'orden' => (int) $modelo::query()->max('orden') + 1,
                ]);

                return $nuevo;
            })
            ->createOptionModalHeading($tituloAgregar)
            ->extraAttributes(['data-enter-nav-field' => 'true']);
    }
}
