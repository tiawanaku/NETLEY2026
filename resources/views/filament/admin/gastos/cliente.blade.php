{{-- Gastos judiciales de un cliente (ver Pages/RegistrarGastos y, solo lectura, Pages/VerGastosCliente). --}}
@php
    $cliente = $this->cliente;
    $movs = $this->movimientos;
    $bs = fn (float $m) => \App\Filament\Admin\Pages\RegistrarGastos::bs($m);
    // Columna "Editar" (antes "Eliminar", a pedido).
    $puedeEditar = (bool) auth()->user()?->puede('editar') && ! $this->soloLectura();
@endphp

{{-- Nombre del cliente: arriba del formulario (gastos/cliente-cabecera). Sin tarjetas de Ingresos/Gastos/Saldo (a pedido). --}}
<div class="netley-lseg-tabla">
    @if ($movs->isEmpty())
        <p class="netley-lseg-vacio">Sin gastos judiciales todavía.{{ $this->soloLectura() ? '' : ' Regístralos con "Agregar ingreso o gasto +".' }}</p>
    @else
        <table>
            <thead>
                <tr><th>Fecha</th><th>Monto Bs.</th><th>Detalle</th><th>Recibo / factura</th><th>Proceso</th><th>Responsable</th>@if ($puedeEditar)<th></th>@endif</tr>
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
                        @if ($puedeEditar)
                            <td style="text-align:right">
                                <x-filament::button size="xs" color="gray" icon="heroicon-m-pencil-square"
                                    wire:click="mountAction('editarMovimiento', { id: {{ $m->id }} })">Editar</x-filament::button>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>

{{-- La tabla (oculta aquí) es la que suele dibujar los modales; sin ella, van aquí. --}}
<x-filament-actions::modals />
