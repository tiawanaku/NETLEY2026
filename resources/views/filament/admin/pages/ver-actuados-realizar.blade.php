{{-- Seguimiento › Ver actuados a realizar (ver Pages\VerActuadosRealizar). --}}
@php $grupos = $this->grupos; @endphp

<x-filament-panels::page>
    <div class="netley-lseg-barra">
        <p>
            @if ($this->conRegistro())
                Actuados pendientes de todos los clientes: usa <strong>Registrar informe</strong> en cada uno para anotar qué se hizo.
            @else
                Actuados pendientes de todos los clientes, por juzgado y fiscalía.
            @endif
        </p>
        <label class="netley-var-filtro">
            Hasta el
            <input type="date" wire:model.live="hasta" class="netley-pag-input" style="width:auto">
            @if ($hasta)
                <button type="button" wire:click="$set('hasta', null)" class="netley-var-limpiar">Quitar</button>
            @endif
        </label>
    </div>

    @forelse ($grupos as $titulo => $lista)
        <div class="netley-seg-bloques">
            <h4 class="netley-seg-instancia">{{ $titulo }}</h4>
            <div class="netley-lseg-tabla">
                <table>
                    <thead>
                        <tr>
                            <th>Fecha</th><th>Hora</th><th>Actuado</th><th>Detalle</th><th>Responsable</th>
                            <th>ID cliente</th><th>Nombre</th><th>NUREJ</th><th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lista as $a)
                            <tr wire:key="var-{{ $a->id }}" @class(['netley-seg-fila-vencida' => $a->vencido])>
                                <td style="white-space:nowrap">{{ $a->fecha?->format('d-m-Y') ?? '—' }}</td>
                                <td>{{ $a->hora_corta ?? '—' }}</td>
                                <td>{{ $a->tipo }}</td>
                                <td>{{ $a->detalle ?? '—' }}</td>
                                <td>{{ $a->personal?->nombre_completo ?? '—' }}</td>
                                <td>{{ $a->caso?->cliente?->numero ?? $a->caso?->cliente_id }}</td>
                                <td>{{ $a->caso?->cliente?->nombre_completo ?? '—' }}</td>
                                <td>{{ $this::nurej($a->caso) }}</td>
                                <td>
                                    <div class="netley-var-botones">
                                        @if ($this->conRegistro())
                                            <x-filament::button size="xs" color="success" icon="heroicon-m-pencil-square"
                                                wire:click="mountAction('registrarInforme', { actuado: {{ $a->id }} })">Registrar informe</x-filament::button>
                                        @endif
                                        <x-filament::button size="xs" color="gray" tag="a" :href="$this->urlCaso($a)" icon="heroicon-m-eye">Ver</x-filament::button>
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
