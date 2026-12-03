<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Búsqueda con selector "buscar en" para las pantallas que no son de
 * clientes ejecutivos (Consultas, Personal, Contactos, Llamadas, Talleres,
 * Pagos, Lista gastos). Cada pantalla declara sus campos
 * (camposBusqueda(), ver Concerns\BusquedaPorCampo):
 *
 *   ['nombre' => ['Nombre', ['nombres', 'ap_paterno', 'ap_materno']], ...]
 *
 * Columnas: 'col' (contiene), 'rel.col' (en la relación), '=col' (número
 * exacto) y '#col' (teléfono: solo dígitos, sin +591). "Buscar en: todos"
 * prueba todos los campos.
 */
class BusquedaGenerica
{
    /** @param  array<string, array{0: string, 1: array<int, string>}>  $campos */
    public static function opciones(array $campos): array
    {
        return ['todos' => 'Buscar en: todos'] + array_map(fn (array $c) => $c[0], $campos);
    }

    /** @param  array<string, array{0: string, 1: array<int, string>}>  $campos */
    public static function aplicar(Builder $query, string $texto, ?string $campo, array $campos): Builder
    {
        $texto = trim($texto);

        if ($texto === '') {
            return $query;
        }

        $columnas = $campo !== null && isset($campos[$campo])
            ? $campos[$campo][1]
            : array_merge(...array_values(array_map(fn (array $c) => $c[1], $campos)));

        // Teléfono / número escrito con espacios, +591 o guiones: una sola "palabra".
        $palabras = preg_match('/^[\d\s+\-().]+$/', $texto) ? [$texto] : preg_split('/\s+/', $texto);

        foreach ($palabras as $palabra) {
            if ($palabra === '') {
                continue;
            }

            $query->where(function (Builder $q) use ($columnas, $palabra) {
                $hubo = false;

                foreach ($columnas as $columna) {
                    $hubo = self::condicion($q, $columna, $palabra) || $hubo;
                }

                // Ningún campo aplica a este texto (ej. letras en un campo de número).
                if (! $hubo) {
                    $q->whereRaw('1 = 0');
                }
            });
        }

        return $query;
    }

    /** Agrega "o esta columna coincide"; false si la columna no aplica a ese texto. */
    private static function condicion(Builder $q, string $columna, string $palabra): bool
    {
        $tipo = in_array($columna[0], ['=', '#'], true) ? $columna[0] : '';
        $columna = ltrim($columna, '=#');

        if ($tipo === '=') {
            // Número exacto; se acepta escrito como "N° 12" o "#12".
            $numero = preg_replace('/^(n[°º]?|#)\s*/iu', '', $palabra);

            return ctype_digit($numero) && self::donde($q, $columna, '=', (int) $numero);
        }

        if ($tipo === '#') {
            $digitos = preg_replace('/\D/', '', $palabra);
            $digitos = strlen($digitos) > 8 ? preg_replace('/^591/', '', $digitos) : $digitos;

            if ($digitos === '') {
                return false;
            }

            return self::donde($q, $columna, 'like', '%'.$digitos.'%');
        }

        return self::donde($q, $columna, 'like', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $palabra).'%');
    }

    private static function donde(Builder $q, string $columna, string $operador, mixed $valor): bool
    {
        if (str_contains($columna, '.')) {
            [$relacion, $col] = explode('.', $columna, 2);
            $q->orWhereHas($relacion, fn (Builder $r) => $r->where($col, $operador, $valor));
        } else {
            $q->orWhere($q->getModel()->qualifyColumn($columna), $operador, $valor);
        }

        return true;
    }
}
