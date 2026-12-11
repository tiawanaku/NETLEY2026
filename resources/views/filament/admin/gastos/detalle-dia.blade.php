{{-- Ver gastos › General › "Ver": cada ingreso y gasto de un responsable en una fecha. --}}
@php
    $bs = fn (float $m) => \App\Filament\Admin\Pages\RegistrarGastos::bs($m);
    $ingresos = (float) $movimientos->where('tipo', 'caja_chica')->sum('monto');
    $gastos = (float) $movimientos->where('tipo', 'gasto')->sum('monto');
@endphp

<div class="netley-lseg-tabla">
    <table>
        <thead>
            <tr>
                <th>ID cliente</th><th>Cliente</th><th>Proceso</th><th>Tipo</th><th>Monto Bs.</th><th>Detalle</th><th>Recibo / factura</th><th>Asume</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($movimientos as $m)
                <tr wire:key="det-{{ $m->id }}">
                    <td class="netley-lseg-id">ID {{ $m->cliente?->numero ?? $m->cliente_id }}</td>
                    <td>{{ $m->cliente?->nombre_completo ?? '—' }}</td>
                    <td>{{ $m->caso_id ? 'N° '.$m->caso_id : '—' }}</td>
                    <td>{{ \App\Models\GastoJudicial::TIPOS[$m->tipo] ?? $m->tipo }}</td>
                    <td style="white-space:nowrap;font-weight:600;color:{{ $m->tipo === 'gasto' ? 'rgb(220 38 38)' : 'rgb(22 163 74)' }}">{{ $bs($m->importe) }}</td>
                    <td>{{ $m->detalle }}</td>
                    <td>{!! $m->con_recibo ? '<span class="netley-punto netley-punto--pendiente is-on"></span>' : '<span class="netley-punto"></span>' !!}</td>
                    <td>{{ \App\Models\GastoJudicial::ASUME[$m->asume] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="netley-lseg-vacio">Sin movimientos.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" style="text-align:right;font-weight:600">Total</td>
                <td colspan="4" style="font-weight:700">{{ $bs($ingresos - $gastos) }}</td>
            </tr>
        </tfoot>
    </table>
</div>
