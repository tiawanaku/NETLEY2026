<?php

namespace App\Support;

use App\Models\BloqueoAgenda;
use App\Models\Cita;
use Carbon\Carbon;
use Closure;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Las citas duran 30 minutos (o de "hora" a "hora_hasta" en las de clientes
 * ejecutivos, que tienen horario desde–hasta) y un mismo abogado no puede tener dos que se
 * crucen (ej. 10:00 y 10:15). Dos abogados distintos sí pueden atender a la
 * misma hora. Las citas anuladas no cuentan. Tampoco se puede agendar en un
 * horario bloqueado de su agenda (BloqueoAgenda, Agenda › Bloquear horario).
 *
 * Se usa en: Agendar cita de clientes ejecutivos (CasoActions::agendarCita),
 * Agendar cita y Reagendar de consultas, y el formulario de Citas.
 */
class ChoqueCitas
{
    public const DURACION_MINUTOS = 30;

    /**
     * Primera cita (no anulada) de alguno de esos abogados que se cruza con
     * la nueva; null si el horario está libre.
     *
     * @param  array<int, int|string>  $personal
     */
    public static function buscar(array $personal, mixed $fecha, ?string $hora, ?int $excluirCitaId = null, ?string $horaHasta = null): ?Cita
    {
        $personal = array_values(array_filter(array_map('intval', $personal)));
        [$inicio, $fin] = self::rango($hora, $horaHasta) ?? [null, null];

        if ($personal === [] || blank($fecha) || $inicio === null) {
            return null;
        }

        return Cita::query()
            ->whereDate('fecha', Carbon::parse($fecha)->toDateString())
            ->where('anulada', false)
            ->whereNotNull('hora')
            ->when($excluirCitaId, fn ($q) => $q->whereKeyNot($excluirCitaId))
            ->whereHas('personal', fn ($q) => $q->whereIn('personal.id', $personal))
            ->with('personal')
            ->orderBy('hora')
            ->get()
            ->first(function (Cita $cita) use ($inicio, $fin): bool {
                $otra = $cita->rangoMinutos();

                return $otra !== null && $inicio < $otra[1] && $fin > $otra[0];
            });
    }

    /**
     * [inicio, fin] en minutos de una cita nueva: hasta "hora hasta" si es
     * posterior a "hora"; si no, DURACION_MINUTOS. null si no hay hora.
     *
     * @return array{0: int, 1: int}|null
     */
    public static function rango(?string $hora, ?string $horaHasta = null): ?array
    {
        $inicio = self::minutos($hora);

        if ($inicio === null) {
            return null;
        }

        $fin = self::minutos($horaHasta);

        return [$inicio, $fin !== null && $fin > $inicio ? $fin : $inicio + self::DURACION_MINUTOS];
    }

    /** "Ese horario ya está ocupado: Juan Pérez tiene cita el 05/12/2026 de 10:00 a 10:30. Elige otra hora." */
    public static function mensaje(Cita $cita, array $personal): string
    {
        $ids = array_map('intval', $personal);
        $quien = $cita->personal->filter(fn ($p) => in_array((int) $p->id, $ids, true))
            ->map(fn ($p) => $p->nombre_completo)->implode(', ') ?: 'El abogado';
        [$inicio, $fin] = $cita->rangoMinutos() ?? [0, 0];
        $hhmm = fn (int $m): string => sprintf('%02d:%02d', intdiv($m, 60), $m % 60);

        return 'Ese horario ya está ocupado: '.$quien.' tiene cita el '.$cita->fecha?->format('d/m/Y')
            .' de '.$hhmm($inicio).' a '.$hhmm($fin).'. Elige otra hora.';
    }

    /** Minutos desde las 00:00 de "HH:MM" (o "HH:MM:SS"); null si no es una hora. */
    protected static function minutos(?string $hora): ?int
    {
        return preg_match('/^(\d{1,2}):(\d{2})/', (string) $hora, $m) ? (int) $m[1] * 60 + (int) $m[2] : null;
    }

    /**
     * Horario bloqueado (Agenda › Bloquear horario) de alguno de esos
     * abogados que se cruza con una cita de 30 min a esa hora; null si no.
     *
     * @param  array<int, int|string>  $personal
     */
    public static function buscarBloqueo(array $personal, mixed $fecha, ?string $hora, ?string $horaHasta = null): ?BloqueoAgenda
    {
        $personal = array_values(array_filter(array_map('intval', $personal)));
        [$inicio, $fin] = self::rango($hora, $horaHasta) ?? [null, null];

        if ($personal === [] || blank($fecha) || $inicio === null) {
            return null;
        }

        return BloqueoAgenda::query()
            ->whereIn('personal_id', $personal)
            ->whereDate('fecha', Carbon::parse($fecha)->toDateString())
            ->with('personal')
            ->orderBy('hora_desde')
            ->get()
            ->first(fn (BloqueoAgenda $b) => $inicio < self::minutos($b->hora_hasta)
                && $fin > self::minutos($b->hora_desde));
    }

    /** "Ese horario está bloqueado: Juan Pérez no atiende el 05/12/2026 de 14:00 a 16:00 (Audiencia). Elige otra hora." */
    public static function mensajeBloqueo(BloqueoAgenda $b): string
    {
        return 'Ese horario está bloqueado: '.($b->personal?->nombre_completo ?? 'el abogado').' no atiende el '.$b->fecha?->format('d/m/Y')
            .' de '.$b->desde.' a '.$b->hasta.' ('.$b->motivo.'). Elige otra hora.';
    }

    /**
     * Motivo por el que no se puede agendar (otra cita que se cruza u horario
     * bloqueado); null si el horario está libre.
     *
     * @param  array<int, int|string>  $personal
     */
    public static function conflicto(array $personal, mixed $fecha, ?string $hora, ?int $excluirCitaId = null, ?string $horaHasta = null): ?string
    {
        if ($cita = self::buscar($personal, $fecha, $hora, $excluirCitaId, $horaHasta)) {
            return self::mensaje($cita, $personal);
        }

        if ($bloqueo = self::buscarBloqueo($personal, $fecha, $hora, $horaHasta)) {
            return self::mensajeBloqueo($bloqueo);
        }

        return null;
    }

    /**
     * Regla para el campo "hora" de un formulario que también tiene
     * "personal" (abogados) y "fecha" (y opcionalmente "hora_hasta").
     * $excluir: la cita que se está editando.
     */
    public static function regla(?Closure $excluir = null): Closure
    {
        return fn (Get $get, mixed $record = null) => function (string $attribute, mixed $value, Closure $fail) use ($get, $record, $excluir): void {
            $motivo = self::conflicto((array) ($get('personal') ?? []), $get('fecha'), $value, $excluir ? $excluir($record) : null, $get('hora_hasta'));

            if ($motivo) {
                $fail($motivo);
            }
        };
    }
}
