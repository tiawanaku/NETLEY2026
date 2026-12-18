<?php

namespace App\Support;

use App\Enums\Rol;
use App\Models\Personal;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * A qué ids de `personal` debe limitarse la vista de un usuario: un Abogado
 * ve solo lo suyo; una Procuradora ve lo de los abogados que tiene asignados
 * (ver Personal::abogadosAsignados()); el resto de roles no tiene
 * restricción. Usado tanto por ScopesToAssignedAbogado (listados) como por
 * los widgets del Escritorio.
 */
class AlcancePersonal
{
    /**
     * @return array<int, int>|null null = sin restricción, ve todo
     */
    public static function idsRelevantes(?User $user): ?array
    {
        if (! $user || ! $user->personal_id) {
            return null;
        }

        if ($user->hasRole(Rol::Abogado)) {
            return [$user->personal_id];
        }

        if ($user->hasRole(Rol::Procurador)) {
            return Personal::find($user->personal_id)?->abogadosAsignados()->pluck('personal.id')->all() ?? [];
        }

        return null;
    }

    /**
     * personal_id del usuario si es Abogado (ve solo lo que tiene asignado:
     * menú reducido y datos filtrados); null para cualquier otro rol.
     */
    public static function abogado(?User $user = null): ?int
    {
        $user ??= auth()->user();

        return $user?->personal_id && $user->hasRole(Rol::Abogado) ? (int) $user->personal_id : null;
    }

    /**
     * Procuradora: menú fijo con solo Seguimiento, Gastos judiciales y
     * Agenda, sin interruptor de menú (ver AdminPanelProvider) y sin acceso
     * a Consultas, Clientes ejecutivos, Pagos ni Estadísticas (User::puede()).
     */
    public static function procuradora(?User $user = null): bool
    {
        $user ??= auth()->user();

        return (bool) $user?->hasRole(Rol::Procurador);
    }

    /** Casos (tabla casos) donde el abogado está asignado. */
    public static function casosDelAbogado(Builder $query): Builder
    {
        $id = self::abogado();

        return $id === null
            ? $query
            : $query->whereHas('personal', fn (Builder $q) => $q->where('personal.id', $id));
    }

    /** Clientes con al menos un caso asignado al abogado. */
    public static function clientesDelAbogado(Builder $query): Builder
    {
        return self::abogado() === null
            ? $query
            : $query->whereHas('casos', fn (Builder $q) => self::casosDelAbogado($q));
    }

    /** Registros con caso_id (pagos, documentos…) de casos del abogado. */
    public static function delCasoDelAbogado(Builder $query): Builder
    {
        return self::abogado() === null
            ? $query
            : $query->whereHas('caso', fn (Builder $q) => self::casosDelAbogado($q));
    }

    /** Citas donde el abogado figura como asignado. */
    public static function citasDelAbogado(Builder $query): Builder
    {
        $id = self::abogado();

        return $id === null
            ? $query
            : $query->whereHas('personal', fn (Builder $q) => $q->where('personal.id', $id));
    }

    /**
     * Consultas del abogado: las nuevas (abiertas y sin cita vigente: aún
     * no son de nadie, cualquier abogado puede atenderlas), las que tienen
     * una cita suya (Agendados) o que ya pasaron a un caso suyo.
     */
    public static function consultasDelAbogado(Builder $query): Builder
    {
        if (self::abogado() === null) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q
            ->where(fn (Builder $n) => $n
                ->whereIn('estado', \App\Enums\EstadoConsulta::abiertos())
                ->whereDoesntHave('citas', fn (Builder $c) => $c->where('anulada', false)))
            ->orWhereHas('citas', fn (Builder $c) => self::citasDelAbogado($c))
            ->orWhereHas('caso', fn (Builder $c) => self::casosDelAbogado($c)));
    }
}
