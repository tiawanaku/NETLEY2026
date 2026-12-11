{{-- Ver gastos › Por cliente › cliente › Ver detalle: cada ingreso y gasto de un caso (ver Pages/VerGastosCliente). --}}
@php
    $cliente = $this->cliente;
    $caso = $this->caso;
    $movs = $this->movimientosCaso;
    $bs = fn (float $m) => \App\Filament\Admin\Pages\RegistrarGastos::bs($m);
    $ingresos = (float) $movs->where('tipo', 'caja_chica')->sum('monto');
    $gastos = (float) $movs->where('tipo', 'gasto')->sum('monto');
    // Gastos que asume NETLEY (columna "Asume" = NETLEY).
    $asumidoNetley = (float) $movs->where('tipo', 'gasto')->where('asume', 'netley')->sum('monto');
@endphp

<div class="netley-pago-elegido">
    <div>
        <span class="netley-pago-elegido-etiqueta">Cliente · Proceso</span>
        <strong>{{ $cliente->nombre_completo }}</strong>
        <span class="netley-pago-elegido-datos">
            ID cliente {{ $cliente->numero }} · Proceso N° {{ $caso->id }}
            · {{ $caso->materia_legal ?: '—' }}{{ ($caso->delito?->delito ?? $caso->delito_texto) ? ' · '.($caso->delito?->delito ?? $caso->delito_texto) : '' }}
        </span>
    </div>
</div>

<div class="netley-seg-tarjetas">
    <div class="netley-seg-tarjeta">
        <span class="netley-seg-titulo">Ingresos (+)</span>
        <strong class="netley-seg-numero">{{ $bs($ingresos) }}</strong>
    </div>
    <div class="netley-seg-tarjeta">
        <span class="netley-seg-titulo">Gastos (−)</span>
        <strong class="netley-seg-numero">{{ $bs(-$gastos) }}</strong>
    </div>
    <div class="netley-seg-tarjeta {{ $ingresos - $gastos < 0 ? 'netley-seg-tarjeta--vencida' : '' }}">
        <span class="netley-seg-titulo">Saldo del proceso</span>
        <strong class="netley-seg-numero">{{ $bs($ingresos - $gastos) }}</strong>
    </div>
    <div class="netley-seg-tarjeta">
        <span class="netley-seg-titulo">Monto asumido por NETLEY</span>
        <strong class="netley-seg-numero" style="color:rgb(180 83 9)">{{ $bs($asumidoNetley) }}</strong>
    </div>
</div>

<div class="netley-lseg-tabla">
    @if ($movs->isEmpty())
        <p class="netley-lseg-vacio">Sin ingresos ni gastos en este proceso.</p>
    @else
        <table>
            <thead>
                <tr><th>Fecha</th><th>Proceso</th><th>Monto Bs.</th><th>Detalle</th><th>Recibo / factura</th><th>Asume</th></tr>
            </thead>
            <tbody>
                @foreach ($movs as $m)
                    <tr wire:key="mov-caso-{{ $m->id }}">
                        <td style="white-space:nowrap">{{ $m->fecha?->format('d-m-Y') }}</td>
                        <td style="white-space:nowrap">N° {{ $m->caso_id }}</td>
                        <td style="white-space:nowrap;font-weight:600;color:{{ $m->tipo === 'gasto' ? 'rgb(220 38 38)' : 'rgb(22 163 74)' }}">{{ $bs($m->importe) }}</td>
                        <td>{{ $m->detalle }}</td>
                        <td>{!! $m->con_recibo ? '<span class="netley-punto netley-punto--pendiente is-on"></span>' : '<span class="netley-punto"></span>' !!}</td>
                        <td>{{ \App\Models\GastoJudicial::ASUME[$m->asume] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="2" style="text-align:right;font-weight:600">Total</td>
                    <td colspan="4" style="white-space:nowrap;font-weight:700">{{ $bs($ingresos - $gastos) }}</td>
                </tr>
            </tfoot>
        </table>
    @endif
</div>
