<?php

namespace App\Filament\Admin\Support;

use App\Models\Caso;
use App\Models\Pago;

/**
 * "Resumen de pago" de un caso (Pagos › Resumen de pagos y su PDF): datos del
 * proceso, iguala profesional, patrocinio HiH, iguala Netley, anticipo y
 * saldo, y el plan de pagos ya cobrado (N° recibo, cuota, fecha, monto y
 * saldo restante después de cada pago). Solo recibos vigentes.
 */
class ResumenPago
{
    /**
     * @return array{caso: Caso, iguala_profesional: float, patrocinio: float, porcentaje_patrocinio: ?float, iguala_netley: float, anticipo: float, pagado: float, saldo: float, filas: array<int, array{recibo: ?string, cuota: mixed, fecha: ?string, monto: float, saldo: float, tipo: ?string}>}
     */
    public static function de(Caso $caso): array
    {
        $profesional = $caso->igualaProfesional();
        $patrocinio = $caso->patrocinio_hih ? (float) $caso->monto_patrocinio : 0.0;
        $base = (float) $caso->iguala;

        $pagos = Pago::query()->where('caso_id', $caso->id)
            ->orderBy('fecha_pago')->orderBy('id')
            ->get();

        $restante = $base;
        $filas = $pagos->map(function (Pago $p) use (&$restante) {
            $restante -= (float) $p->monto;

            return [
                'recibo' => $p->nro_recibo !== null ? (string) $p->nro_recibo : null,
                'cuota' => $p->tipo_pago === 'anticipo' ? 'Anticipo' : ($p->nro_cuota ?? '—'),
                'fecha' => $p->fecha_pago?->format('d-m-Y'),
                'monto' => (float) $p->monto,
                'saldo' => max(0, $restante),
                'tipo' => $p->tipo_pago,
            ];
        })->all();

        return [
            'caso' => $caso,
            'iguala_profesional' => $profesional,
            'patrocinio' => $patrocinio,
            'porcentaje_patrocinio' => $caso->patrocinio_hih && $caso->porcentaje_patrocinio !== null ? (float) $caso->porcentaje_patrocinio : null,
            'iguala_netley' => $profesional - $patrocinio,
            'anticipo' => (float) $pagos->where('tipo_pago', 'anticipo')->sum('monto'),
            'pagado' => (float) $pagos->sum('monto'),
            'saldo' => (float) $caso->saldo,
            'filas' => $filas,
        ];
    }

    public static function bs(float $monto): string
    {
        return 'Bs. '.number_format($monto, 0, ',', '.');
    }

    public static function porcentaje(?float $valor): string
    {
        return $valor === null ? '' : ' ('.rtrim(rtrim(number_format($valor, 2, '.', ''), '0'), '.').'%)';
    }
}
