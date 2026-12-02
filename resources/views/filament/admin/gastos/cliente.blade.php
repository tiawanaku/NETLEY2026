{{-- Gastos judiciales de un cliente (ver Pages/RegistrarGastos y, solo lectura, Pages/VerGastosCliente). --}}
@php
    $cliente = $this->cliente;
    $movs = $this->movimientos;
    $bs = fn (float $m) => \App\Filament\Admin\Pages\RegistrarGastos::bs($m);
    $caja = (float) $movs->where('tipo', 'caja_chica')->sum('monto');
    $gastos = (float) $movs->where('tipo', 'gasto')->sum('monto');
    $puedeEliminar = (bool) auth()->user()?->puede('eliminar') && ! $this->soloLectura();
@endphp

<div class="netley-pago-elegido">
    <div>
        <span class="netley-pago-elegido-etiqueta">Cliente</span>
        <strong>{{ $cliente->nombre_completo }}</strong>
        <span class="netley-pago-elegido-datos">ID cliente {{ $cliente->numero }}{{ $cliente->ci ? ' · CI '.$cliente->ci : '' }}</span>
    </div>
</div>

<div class="netley-seg-tarjetas">
    <div class="netley-seg-tarjeta">
        <span class="netley-seg-titulo">Ingresos (+)</span>
        <strong class="netley-seg-numero">{{ $bs($caja) }}</strong>
    </div>
    <div class="netley-seg-tarjeta">
        <span class="netley-seg-titulo">Gastos (−)</span>
        <strong class="netley-seg-numero">{{ $bs(-$gastos) }}</strong>
    </div>
    <div class="netley-seg-tarjeta {{ $caja - $gastos < 0 ? 'netley-seg-tarjeta--vencida' : '' }}">
        <span class="netley-seg-titulo">Saldo</span>
        <strong class="netley-seg-numero">{{ $bs($caja - $gastos) }}</strong>
        <span class="netley-seg-sub">{{ $caja - $gastos < 0 ? 'Se gastó más de lo que dejó el cliente' : 'Aparte de los pagos del caso' }}</span>
    </div>
</div>

<div class="netley-lseg-tabla">
    @if ($movs->isEmpty())
        <p class="netley-lseg-vacio">Sin gastos judiciales todavía.{{ $this->soloLectura() ? '' : ' Regístralos con el formulario de arriba.' }}</p>
    @else
        <table>
            <thead>
                <tr><th>Fecha</th><th>Monto Bs.</th><th>Detalle</th><th>Recibo / factura</th><th>Proceso</th><th>Responsable</th><th></th></tr>
            </thead>
            <tbody>
                @foreach ($movs as $m)
                    <tr wire:key="gasto-{{ $m->id }}">
                        <td style="white-space:nowrap">{{ $m->fecha?->format('d-m-Y') }}</td>
                        <td style="white-space:nowrap;font-weight:600;color:{{ $m->tipo === 'gasto' ? 'rgb(220 38 38)' : 'rgb(22 163 74)' }}">{{ $bs($m->importe) }}</td>
                        <td>{{ $m->detalle }}</td>
                        <td>{!! $m->con_recibo ? '<span class="netley-punto netley-punto--pendiente is-on"></span>' : '<span class="netley-punto"></span>' !!}</td>
                        <td>{{ $m->caso_id ? 'N° '.$m->caso_id : '—' }}</td>
                        <td>{{ $m->personal?->nombre_completo ?? '—' }}</td>
                        <td>
                            @if ($puedeEliminar)
                                <button type="button" class="netley-seg-borrar" title="Eliminar" wire:click="mountAction('eliminarMovimiento', { id: {{ $m->id }} })">✕</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>

{{-- La tabla (oculta aquí) es la que suele dibujar los modales; sin ella, van aquí. --}}
<x-filament-actions::modals />
