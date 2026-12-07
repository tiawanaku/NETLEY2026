{{--
    Listado de clientes ejecutivos con buscador (ver Concerns\ListaClientesEjecutivos).
    $boton: texto del botón de cada fila ("Pagos" / "Ver resumen").
--}}
@php $clientes = $this->clientes; @endphp

<div class="netley-pago-buscar">
    <label for="netley-pago-busqueda" class="netley-pago-buscar-etiqueta">Buscar cliente</label>
    {{-- "Buscar por" (Todos, ID cliente, …) a la izquierda y la barra a su derecha. --}}
    <div class="netley-buscar-fila">
        @include('filament.admin.busqueda.selector-campo')
        <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
            <x-filament::input
                id="netley-pago-busqueda"
                type="search"
                autofocus
                autocomplete="off"
                placeholder="Buscar…"
                wire:model.live.debounce.300ms="busqueda"
            />
        </x-filament::input.wrapper>
    </div>
</div>

<div class="netley-lseg-tabla netley-lseg-tabla--normal">
    @if ($clientes->isEmpty())
        <p class="netley-lseg-vacio">
            {{ filled(trim($busqueda)) ? 'Ningún cliente coincide con "'.trim($busqueda).'".' : 'Todavía no hay clientes ejecutivos.' }}
        </p>
    @else
        <table>
            <thead>
                <tr>
                    <th>ID cliente</th>
                    <th>Nombre</th>
                    <th>CI</th>
                    <th>Teléfono</th>
                    <th>Procesos</th>
                    <th>Saldo por cobrar</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($clientes as $c)
                    <tr wire:key="cli-{{ $c->id }}" class="netley-fila-clic" wire:click="elegirCliente({{ $c->id }})">
                        <td class="netley-lseg-id">ID {{ $c->numero }}</td>
                        <td>{{ $c->nombre_completo }}</td>
                        <td>{{ $c->ci ?: '—' }}</td>
                        <td>{{ $c->telefono ?: ($c->whatsapp ?: '—') }}</td>
                        <td>{{ $c->casos_count }}</td>
                        <td style="white-space:nowrap">Bs. {{ number_format((float) $c->saldo_total, 0, ',', '.') }}</td>
                        <td>
                            <x-filament::button size="xs" :icon="$icono" wire:click.stop="elegirCliente({{ $c->id }})">{{ $boton }}</x-filament::button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>

@if ($clientes->hasPages())
    <x-filament::pagination :paginator="$clientes" />
@endif
