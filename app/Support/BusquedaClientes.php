<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Búsqueda de clientes ejecutivos con selector de campo (al borde derecho de
 * la barra de búsqueda en Clientes ejecutivos, Seguimiento, Pagos y Gastos
 * judiciales; ver Concerns\BusquedaPorCampo y
 * filament/admin/busqueda/selector-campo):
 *
 * - Todos (por defecto): ID cliente exacto, nombre y apellidos (cada
 *   palabra), CI, teléfono / WhatsApp, NUREJ y CUD.
 * - ID cliente: el ID oficial exacto (nro_cliente).
 * - Nombre, CI, Teléfono: solo ese dato.
 * - NUREJ / CUD: el código del caso ("Caso" de Datos del proceso) o el N°
 *   de caso del juzgado (NUREJ) / de la fiscalía (CUD).
 */
class BusquedaClientes
{
    public const CAMPOS = [
        'todos' => 'Todos',
        'id' => 'ID cliente',
        'nombre' => 'Nombre',
        'ci' => 'CI',
        'telefono' => 'Teléfono',
        'nurej' => 'NUREJ',
        'cud' => 'CUD',
    ];

    public static function campoValido(?string $campo): string
    {
        return array_key_exists((string) $campo, self::CAMPOS) ? $campo : 'todos';
    }

    /** Sobre una consulta de Cliente. */
    public static function clientes(Builder $query, string $texto, ?string $campo): Builder
    {
        $texto = trim($texto);

        if ($texto === '') {
            return $query;
        }

        $campo = self::campoValido($campo);

        $query->where(fn (Builder $q) => self::condicionCliente($q, $texto, $campo, conCasos: true));

        // Un número: el cliente con ese ID cliente exacto va primero.
        if (in_array($campo, ['todos', 'id'], true) && ctype_digit($texto)) {
            $query->orderByRaw($query->getModel()->qualifyColumn('nro_cliente').' = ? desc', [(int) $texto]);
        }

        return $query;
    }

    /** Sobre una consulta de Caso (Seguimiento): datos del cliente o del caso. */
    public static function casos(Builder $query, string $texto, ?string $campo, bool $conContraparte = false): Builder
    {
        $texto = trim($texto);

        if ($texto === '') {
            return $query;
        }

        // Lista de casos: "Contraparte" como campo propio, y también en "Todos".
        if ($conContraparte && $campo === 'contraparte') {
            return $query->whereIn($query->getModel()->qualifyColumn('id'), self::casosPorContraparte($texto));
        }

        $campo = self::campoValido($campo);

        $query->where(function (Builder $q) use ($texto, $campo, $conContraparte) {
            if (in_array($campo, ['nurej', 'cud'], true)) {
                self::condicionCodigo($q, $texto, $campo);

                return;
            }

            $q->whereHas('cliente', fn (Builder $c) => self::condicionCliente($c, $texto, $campo, conCasos: false));

            if ($campo === 'todos') {
                $q->orWhere(fn (Builder $c) => self::condicionCodigo($c, $texto, 'todos'));

                if ($conContraparte) {
                    $q->orWhereIn($q->getModel()->qualifyColumn('id'), self::casosPorContraparte($texto));
                }
            }
        });

        if (in_array($campo, ['todos', 'id'], true) && ctype_digit($texto)) {
            $query->orderByRaw('(select clientes.nro_cliente from clientes where clientes.id = casos.cliente_id) = ? desc', [(int) $texto]);
        }

        return $query;
    }

    /**
     * IDs de los casos cuya contraparte (nombre, CI, abogado o teléfono)
     * contiene todas las palabras buscadas, sin distinguir mayúsculas ni
     * tildes. Se filtra en PHP porque la columna es JSON (con las tildes
     * escapadas, un LIKE no las encontraría).
     *
     * @return array<int, int>
     */
    public static function casosPorContraparte(string $texto): array
    {
        $normalizar = fn (string $v): string => mb_strtolower(\Illuminate\Support\Str::ascii($v));
        $palabras = array_filter(preg_split('/\s+/', $normalizar(trim($texto))));

        if ($palabras === []) {
            return [];
        }

        return \App\Models\Caso::withTrashed()
            ->whereNotNull('contraparte')
            ->get(['id', 'contraparte'])
            ->filter(function ($caso) use ($palabras, $normalizar): bool {
                foreach ($caso->contraparte ?? [] as $persona) {
                    if (! is_array($persona)) {
                        continue;
                    }

                    $datos = $normalizar(implode(' ', array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $persona)));

                    if (collect($palabras)->every(fn (string $p) => str_contains($datos, $p))) {
                        return true;
                    }
                }

                return false;
            })
            ->pluck('id')
            ->all();
    }

    /** Condición sobre un Cliente según el campo elegido. */
    private static function condicionCliente(Builder $q, string $texto, string $campo, bool $conCasos): void
    {
        $like = fn (string $v) => '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $v).'%';
        $digitos = preg_replace('/\D/', '', $texto);
        // Teléfono escrito con +591 o espacios: se buscan solo los dígitos.
        $telefono = strlen($digitos) > 8 ? preg_replace('/^591/', '', $digitos) : $digitos;

        match ($campo) {
            'id' => ctype_digit($texto) ? $q->where('nro_cliente', (int) $texto) : $q->whereRaw('1 = 0'),
            'nombre' => self::porPalabras($q, $texto, fn (Builder $p, string $l) => $p
                ->where('nombres', 'like', $l)->orWhere('ap_paterno', 'like', $l)->orWhere('ap_materno', 'like', $l)),
            'ci' => $q->where('ci', 'like', $like($texto)),
            'telefono' => $telefono === ''
                ? $q->whereRaw('1 = 0')
                : $q->where(fn (Builder $p) => $p->where('telefono', 'like', $like($telefono))->orWhere('whatsapp', 'like', $like($telefono))),
            'nurej', 'cud' => $q->whereHas('casos', fn (Builder $c) => self::condicionCodigo($c, $texto, $campo)),
            default => self::porPalabras($q, $texto, function (Builder $p, string $l, string $palabra) use ($conCasos) {
                $p->where('nombres', 'like', $l)
                    ->orWhere('ap_paterno', 'like', $l)
                    ->orWhere('ap_materno', 'like', $l)
                    ->orWhere('ci', 'like', $l)
                    ->orWhere('telefono', 'like', $l)
                    ->orWhere('whatsapp', 'like', $l);

                if (ctype_digit($palabra)) {
                    $p->orWhere('nro_cliente', (int) $palabra);
                }

                if ($conCasos) {
                    $p->orWhereHas('casos', fn (Builder $c) => self::condicionCodigo($c, $palabra, 'todos'));
                }
            }),
        };
    }

    /** NUREJ / CUD (o ambos) sobre un Caso. */
    private static function condicionCodigo(Builder $q, string $texto, string $campo): void
    {
        $l = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($texto)).'%';

        $q->where(function (Builder $c) use ($l, $campo) {
            if ($campo !== 'cud') {
                $c->orWhere(fn (Builder $x) => $x->where('caso_tipo', 'nurej')->where('caso_detalle', 'like', $l))
                    ->orWhereHas('juzgados', fn (Builder $j) => $j->where('num_caso', 'like', $l));
            }

            if ($campo !== 'nurej') {
                $c->orWhere(fn (Builder $x) => $x->where('caso_tipo', 'cud')->where('caso_detalle', 'like', $l))
                    ->orWhereHas('fiscalias', fn (Builder $f) => $f->where('num_caso', 'like', $l));
            }
        });
    }

    /** Cada palabra del texto tiene que cumplir la condición. */
    private static function porPalabras(Builder $q, string $texto, \Closure $condicion): void
    {
        foreach (preg_split('/\s+/', trim($texto)) as $palabra) {
            if ($palabra === '') {
                continue;
            }

            $l = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $palabra).'%';
            $q->where(fn (Builder $p) => $condicion($p, $l, $palabra));
        }
    }
}
