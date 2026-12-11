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
 * exacto), '#col' (teléfono: solo dígitos, sin +591) y '@col' (fecha: con
 * ese campo elegido la barra muestra Día / Mes / Año, ver
 * filament.admin.busqueda.selector-campo). "Buscar en: todos" prueba todos
 * los campos (menos los de fecha).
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

        if ($campo !== null && self::esCampoFecha($campos, $campo)) {
            return self::porFecha($query, $texto, $campos[$campo][1]);
        }

        $columnas = $campo !== null && isset($campos[$campo])
            ? $campos[$campo][1]
            // "Todos": sin las fechas (un número suelto es ID, N° o teléfono).
            : array_values(array_filter(
                array_merge(...array_values(array_map(fn (array $c) => $c[1], $campos))),
                fn (string $col) => ! str_starts_with($col, '@')
            ));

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

    /** Si el campo es de fecha (todas sus columnas con '@'). */
    public static function esCampoFecha(array $campos, ?string $campo): bool
    {
        $columnas = $campos[(string) $campo][1] ?? [];

        return $columnas !== [] && collect($columnas)->every(fn (string $c) => str_starts_with($c, '@'));
    }

    /**
     * Patrón "dd/mm/aaaa" para LIKE. Acepta lo que arma el selector Día / Mes /
     * Año ("04/__/____", "__/12/2026": el "_" es cualquier dígito) o una fecha
     * escrita a mano, completa o en parte: "04/12/2026", "4-12-2026", "04/12",
     * "12/2026" o "2026-12-04". Null si no parece fecha.
     */
    public static function patronFecha(string $texto): ?string
    {
        $texto = trim($texto);

        if (preg_match('#^[\d_]{2}/[\d_]{2}/[\d_]{4}$#', $texto)) {
            return $texto === '__/__/____' ? null : $texto;
        }

        // Año primero (2026-12-04): se da vuelta a día/mes/año.
        if (preg_match('/^(\d{4})[\/\-.](\d{1,2})(?:[\/\-.](\d{1,2}))?$/', $texto, $m)) {
            return (isset($m[3]) ? sprintf('%02d/', $m[3]) : '').sprintf('%02d/%s', $m[2], $m[1]);
        }

        if (! preg_match('/^\d{1,4}(?:[\/\-.]\d{1,4}){0,2}$/', $texto)) {
            return null;
        }

        // Día y mes de un dígito como en las tablas (4 → 04); el año se deja.
        return implode('/', array_map(fn (string $p) => strlen($p) === 1 ? '0'.$p : $p, preg_split('/[\/\-.]/', $texto)));
    }

    /** Filtra por fecha (columnas '@col' o 'rel.col'); sin patrón válido, no trae nada. */
    public static function porFecha(Builder $query, string $texto, array $columnas): Builder
    {
        $patron = self::patronFecha($texto);

        if ($patron === null) {
            return $query->whereRaw('1 = 0');
        }

        $like = '%'.$patron.'%';

        return $query->where(function (Builder $q) use ($columnas, $like) {
            foreach ($columnas as $columna) {
                $columna = ltrim($columna, '@');

                if (str_contains($columna, '.')) {
                    [$relacion, $col] = explode('.', $columna, 2);
                    $q->orWhereHas($relacion, fn (Builder $r) => $r->whereRaw("DATE_FORMAT({$r->getModel()->qualifyColumn($col)}, '%d/%m/%Y') like ?", [$like]));
                } else {
                    $q->orWhereRaw("DATE_FORMAT({$q->getModel()->qualifyColumn($columna)}, '%d/%m/%Y') like ?", [$like]);
                }
            }
        });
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
