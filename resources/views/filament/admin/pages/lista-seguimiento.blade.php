{{--
    Seguimiento diario / Informe seguimiento diario (ver Concerns\ListaSeguimientoCasos).
    "Registrar" abre Datos judiciales del caso con el formulario ya abierto; "Ver" solo lo muestra.
--}}
@php
    $informe = $this->modo() === 'informe';
    $casos = $this->casos;
@endphp

<x-filament-panels::page>
    {{-- Registrar actuados: sin texto de ayuda, sin Marcar/Desmarcar ni
         casillas (servían para "Imprimir", que se quitó a pedido). --}}
    @if ($informe)
        <div class="netley-lseg-barra">
            <p>Registra en cada cliente los <strong>actuados realizados</strong>. Lo que no se concluya sigue pendiente mañana.</p>
            <div class="netley-lseg-botones">
                <x-filament::button color="gray" size="sm" wire:click="marcarTodos">Marcar todos</x-filament::button>
                <x-filament::button color="gray" size="sm" wire:click="desmarcarTodos">Desmarcar todos</x-filament::button>
            </div>
        </div>
    @endif

    <div class="netley-pago-buscar">
        <label for="netley-lseg-busqueda" class="netley-pago-buscar-etiqueta">Buscar cliente</label>
        {{-- Barra y, al borde derecho, "buscar por" (Todos, ID cliente, …). --}}
        <div class="netley-buscar-fila">
            @include('filament.admin.busqueda.selector-campo')
            <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                <x-filament::input
                    id="netley-lseg-busqueda"
                    type="search"
                    autocomplete="off"
                    placeholder="Buscar…"
                    wire:model.live.debounce.300ms="busqueda"
                />
            </x-filament::input.wrapper>
        </div>
    </div>

    <div class="netley-lseg-tabla">
        @if ($casos->isEmpty())
            <p class="netley-lseg-vacio">
                {{ filled(trim($busqueda)) ? 'Ningún cliente coincide con "'.trim($busqueda).'".' : 'No tienes casos vigentes asignados.' }}
            </p>
        @else
            <table>
                <thead>
                    <tr>
                        @if ($informe)<th class="netley-lseg-check"></th>@endif
                        <th>ID Cliente</th>
                        <th>Nombre</th>
                        <th>Materia legal</th>
                        <th>Tipo de proceso</th>
                        <th>{{ $informe ? 'Actuados realizados' : 'Actuados a realizar' }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($casos as $caso)
                        @php
                            $hecho = $informe ? $caso->informe_hoy_count > 0 : $caso->seguimiento_hoy_count > 0;
                        @endphp
                        <tr wire:key="lseg-{{ $caso->id }}" @class(['netley-lseg-hecho' => $hecho])>
                            @if ($informe)
                                <td class="netley-lseg-check">
                                    <input type="checkbox" wire:model.live="seleccionados" value="{{ $caso->id }}">
                                </td>
                            @endif
                            <td class="netley-lseg-id">ID {{ $caso->cliente?->numero ?? $caso->cliente_id }}<span>Caso N° {{ $caso->id }}</span></td>
                            <td>{{ $caso->cliente?->nombre_completo ?? 'Sin cliente' }}</td>
                            <td>{{ $caso->materia_legal }}</td>
                            <td>{{ $this::tipoProceso($caso) }}</td>
                            <td>
                                <div class="netley-lseg-ver">
                                    {{-- Registrar: abre la ventana aquí mismo (SeguimientoDiario::registrarActuadosAction); Ver: el seguimiento del caso. --}}
                                    <x-filament::button size="sm" :color="$informe ? 'success' : 'primary'" icon="heroicon-m-pencil-square"
                                        wire:click="mountAction('registrarActuados', { caso: {{ $caso->id }} })">
                                        Registrar
                                    </x-filament::button>
                                    <x-filament::button size="sm" color="gray" tag="a" :href="$this->urlVer($caso)" icon="heroicon-m-eye">
                                        Ver
                                    </x-filament::button>
                                    <span class="netley-lseg-info">
                                        @if ($informe)
                                            {{ $caso->concluidos_hoy_count }} {{ $caso->concluidos_hoy_count === 1 ? 'realizado' : 'realizados' }} hoy
                                            · {{ $caso->pendientes_count }} {{ $caso->pendientes_count === 1 ? 'pendiente' : 'pendientes' }}
                                        @else
                                            {{ $caso->pendientes_count }} {{ $caso->pendientes_count === 1 ? 'pendiente' : 'pendientes' }}
                                        @endif
                                        @if ($caso->vencidos_count)
                                            <b class="netley-lseg-vencido">· {{ $caso->vencidos_count }} {{ $caso->vencidos_count === 1 ? 'vencido' : 'vencidos' }}</b>
                                        @endif
                                        @if ($hecho)
                                            <b class="netley-lseg-ok">✓ {{ $informe ? 'Informe hoy' : 'Registrado hoy' }}</b>
                                        @endif
                                    </span>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if ($informe && count($seleccionados))
        <p class="netley-lseg-nota">{{ count($seleccionados) }} {{ count($seleccionados) === 1 ? 'cliente marcado' : 'clientes marcados' }}: "Imprimir" saldrá solo con {{ count($seleccionados) === 1 ? 'ese' : 'esos' }}.</p>
    @endif
</x-filament-panels::page>
