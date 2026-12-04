{{-- Seguimiento › Ver actuados a realizar (ver Pages\VerActuadosRealizar). --}}
@php $grupos = $this->grupos; @endphp

<x-filament-panels::page>
    {{-- Sin texto ni filtro "Hasta el" (a pedido). Ver actuados a realizar: casillas para imprimir solo las filas marcadas. --}}
    @php $conCasillas = ! $this->conRegistro(); @endphp

    @if ($conCasillas && $grupos->isNotEmpty())
        <div class="netley-var-marcar">
            <x-filament::button color="gray" size="sm" icon="heroicon-m-check-circle" wire:click="marcarTodos">Marcar todos</x-filament::button>
            <x-filament::button color="gray" size="sm" icon="heroicon-m-x-circle" wire:click="desmarcarTodos" :disabled="! count($seleccionados)">Desmarcar todos</x-filament::button>
            @if (count($seleccionados))
                <span class="netley-var-marcar-info">{{ count($seleccionados) }} {{ count($seleccionados) === 1 ? 'marcado' : 'marcados' }}</span>
            @endif
        </div>
    @endif

    @forelse ($grupos as $titulo => $lista)
        <div class="netley-seg-bloques">
            <h4 class="netley-seg-instancia">{{ $titulo }}</h4>
            <div class="netley-lseg-tabla">
                <table class="netley-var-tabla">
                    <thead>
                        <tr>
                            @if ($conCasillas)
                                @php $idsGrupo = $lista->pluck('id')->map(fn ($id) => (string) $id)->all(); @endphp
                                <th class="netley-lseg-check">
                                    <input type="checkbox" title="Marcar / desmarcar todo el grupo"
                                        @checked(array_diff($idsGrupo, $seleccionados) === [])
                                        x-data x-bind:checked="@js($idsGrupo).every(id => $wire.seleccionados.map(String).includes(id))"
                                        wire:click="alternarGrupo(@js($idsGrupo))">
                                </th>
                            @endif
                            <th>Fecha</th><th>Hora</th><th>ID cliente</th><th class="netley-var-nombre">Nombre</th><th class="netley-var-actuado">Actuado</th>
                            <th class="netley-var-detalle">Detalle</th><th>NUREJ</th><th class="netley-var-nombre">Responsable</th><th class="netley-c">Pendiente</th><th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lista as $a)
                            <tr wire:key="var-{{ $a->id }}" @class(['netley-seg-fila-vencida' => $a->vencido, 'netley-var-marcada' => in_array((string) $a->id, $seleccionados, true)])>
                                @if ($conCasillas)
                                    <td class="netley-lseg-check">
                                        <input type="checkbox" wire:model.live="seleccionados" value="{{ $a->id }}">
                                    </td>
                                @endif
                                <td style="white-space:nowrap">{{ $a->fecha?->format('d-m-Y') ?? '—' }}</td>
                                <td style="white-space:nowrap">{{ $a->hora_corta ?? '—' }}</td>
                                <td>{{ $a->caso?->cliente?->numero ?? $a->caso?->cliente_id }}</td>
                                <td class="netley-var-nombre">{{ $a->caso?->cliente?->nombre_completo ?? '—' }}</td>
                                <td class="netley-var-actuado">{{ $a->tipo }}</td>
                                <td class="netley-var-detalle">{{ $a->detalle ?? '—' }}</td>
                                <td class="netley-var-nurej">{{ $this::nurej($a->caso) }}</td>
                                <td class="netley-var-nombre">{{ $a->personal?->nombre_completo ?? '—' }}</td>
                                {{-- Pendiente: en rojo si es Sí. --}}
                                <td class="netley-c">
                                    @if ($a->pendiente || $a->informe_pendiente)
                                        <span class="netley-var-pendiente">Sí</span>
                                    @else
                                        <span class="netley-var-no">No</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="netley-var-botones">
                                        @if ($this->conRegistro())
                                            <x-filament::button size="xs" color="success" icon="heroicon-m-pencil-square"
                                                wire:click="mountAction('registrarInforme', { actuado: {{ $a->id }} })">Registrar informe</x-filament::button>
                                        @else
                                            {{-- "Ver" solo en Ver actuados a realizar (se quitó de Registrar actuados realizados). --}}
                                            <x-filament::button size="xs" color="gray" tag="a" :href="$this->urlCaso($a)" icon="heroicon-m-eye">Ver</x-filament::button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <p class="netley-lseg-vacio">No hay actuados pendientes{{ $hasta ? ' hasta esa fecha' : '' }}.</p>
    @endforelse
</x-filament-panels::page>
