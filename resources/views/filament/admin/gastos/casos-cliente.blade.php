{{--
    Ver gastos › Por cliente › cliente: la misma tabla de casos que "Datos del
    proceso" de su ficha (Caso, Materia legal, Tipo de proceso, Abogado,
    fechas, Estado, Alerta), más el saldo de gastos judiciales de cada caso y
    "Ver detalle" (ver Pages/VerGastosCliente).
--}}
@php
    $cliente = $this->cliente;
    $casos = $this->casosCliente;
    $bs = fn (float $m) => \App\Filament\Admin\Pages\RegistrarGastos::bs($m);
    $ingresos = (float) $casos->sum('ingresos');
    $gastos = (float) $casos->sum('gastos_total');
@endphp

<div class="netley-pago-elegido">
    <div>
        <span class="netley-pago-elegido-etiqueta">Cliente</span>
        <strong>{{ $cliente->nombre_completo }}</strong>
        <span class="netley-pago-elegido-datos">ID cliente {{ $cliente->numero }}</span>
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
        <span class="netley-seg-titulo">Saldo</span>
        <strong class="netley-seg-numero">{{ $bs($ingresos - $gastos) }}</strong>
    </div>
</div>

<div class="netley-lseg-tabla netley-lseg-tabla--normal">
    @if ($casos->isEmpty())
        <p class="netley-lseg-vacio">Este cliente no tiene casos.</p>
    @else
        <table>
            <thead>
                <tr>
                    {{-- Sin Abogado, fechas, Estado ni Alerta (a pedido). --}}
                    <th>Caso</th><th>Materia legal</th><th>Tipo de proceso</th>
                    <th>Saldo gastos</th><th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($casos as $c)
                    @php $saldo = (float) $c->ingresos - (float) $c->gastos_total; @endphp
                    <tr wire:key="caso-gastos-{{ $c->id }}">
                        <td>{{ $c->caso_texto ?: '—' }}<span class="netley-lseg-sub">Proceso N° {{ $c->id }}</span></td>
                        <td>
                            @if ($c->especialidad || $c->materia_texto)
                                <x-filament::badge>{{ $c->especialidad?->getLabel() ?? $c->materia_texto }}</x-filament::badge>
                            @else
                                —
                            @endif
                        </td>
                        <td>{!! collect($c->tiposProceso())->map(fn ($t) => e($t))->implode('<br>') ?: '—' !!}</td>
                        <td style="white-space:nowrap;font-weight:600;color:{{ $saldo < 0 ? 'rgb(220 38 38)' : 'inherit' }}">
                            {{ $c->movimientos ? $bs($saldo) : '—' }}
                            @if ($c->movimientos)
                                <span class="netley-lseg-sub">{{ $c->movimientos }} {{ $c->movimientos === 1 ? 'movimiento' : 'movimientos' }}</span>
                            @endif
                        </td>
                        <td>
                            <x-filament::button size="xs" color="gray" tag="a" :href="$this->urlDetalleCaso($c->id)" icon="heroicon-m-eye">Ver detalle</x-filament::button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
