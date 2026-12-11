{{-- Ver gastos › Por cliente › cliente › proceso › Imprimir: ingresos y gastos de un proceso. --}}
@php
    $bs = fn (float $m) => \App\Filament\Admin\Pages\RegistrarGastos::bs($m);
    $ingresos = (float) $movimientos->where('tipo', 'caja_chica')->sum('monto');
    $gastos = (float) $movimientos->where('tipo', 'gasto')->sum('monto');
    $asumidoNetley = (float) $movimientos->where('tipo', 'gasto')->where('asume', 'netley')->sum('monto');
    $delito = $caso->delito?->delito ?? $caso->delito_texto;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Ingresos y gastos judiciales</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10.5px; color: #1a2537; }
        .header { text-align: center; margin-bottom: 14px; }
        .header h1 { margin: 0; font-size: 16px; letter-spacing: 1px; }
        .header p { margin: 2px 0; color: #666; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 10px; padding: 4px 6px; border-bottom: 1px solid #1a2537; }
        td { padding: 4px 6px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        .monto { white-space: nowrap; font-weight: bold; }
        .gasto { color: #dc2626; }
        .ingreso { color: #16a34a; }
        tfoot td { border-bottom: 0; border-top: 1px solid #1a2537; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header">
        <h1>INGRESOS Y GASTOS JUDICIALES</h1>
        <p>{{ $cliente->nombre_completo }} — ID cliente {{ $cliente->numero }}</p>
        <p>Proceso N° {{ $caso->id }} · {{ $caso->materia_legal ?: '—' }}{{ $delito ? ' · '.$delito : '' }}</p>
        <p>Ingresos {{ $bs($ingresos) }} · Gastos {{ $bs(-$gastos) }} · Saldo {{ $bs($ingresos - $gastos) }} · <strong>Monto asumido por NETLEY {{ $bs($asumidoNetley) }}</strong></p>
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:60px">Fecha</th><th style="width:60px">Proceso</th><th style="width:75px">Monto Bs.</th>
                <th>Detalle</th><th style="width:55px">Recibo / factura</th><th style="width:55px">Asume</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($movimientos as $m)
                <tr>
                    <td>{{ $m->fecha?->format('d-m-Y') }}</td>
                    <td>N° {{ $m->caso_id }}</td>
                    <td class="monto {{ $m->tipo === 'gasto' ? 'gasto' : 'ingreso' }}">{{ $bs($m->importe) }}</td>
                    <td>{{ $m->detalle }}</td>
                    <td style="text-align:center">{{ $m->con_recibo ? 'Sí' : 'No' }}</td>
                    <td style="text-align:center">{{ \App\Models\GastoJudicial::ASUME[$m->asume] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6">Sin movimientos.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" style="text-align:right">Total</td>
                <td colspan="4">{{ $bs($ingresos - $gastos) }}</td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
