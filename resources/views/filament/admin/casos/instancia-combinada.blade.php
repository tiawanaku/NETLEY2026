{{--
    Fiscalías / Juzgados / Otras instancias combinadas con sus actuados (ver
    RelationManagers\Concerns\ConActuadosDeInstancia): una sola tabla con las
    columnas de los actuados; cada instancia es una fila título con sus datos
    y botones, y debajo sus actuados (solicitado + informes).
--}}
@php
    $punto = fn (bool $lleno, string $tipoPunto) => '<span class="netley-punto netley-punto--'.$tipoPunto.($lleno ? ' is-on' : '').'" title="'.($lleno ? 'Sí' : 'No').'"></span>';
@endphp

<div class="netley-actuados-instancia">
    <div class="netley-seg-tabla-wrap">
        <table class="netley-seg-tabla netley-inst-tabla">
            <colgroup>
                <col style="width:6.5rem"><col style="width:6rem"><col style="width:4rem"><col style="width:8.5rem"><col><col style="width:9rem"><col style="width:5.5rem"><col style="width:4.5rem"><col style="width:2.5rem">
            </colgroup>
            <thead>
                <tr>
                    <th></th><th>Fecha</th><th>Hora</th><th>Actuado</th><th>Detalle</th><th>Responsable</th><th class="netley-c">Pendiente</th><th class="netley-c">Alarma</th><th></th>
                </tr>
            </thead>

            @if ($grupos === [])
                <tbody>
                    <tr><td colspan="9" class="netley-seg-vacio">{{ $sinRegistros }} Sin actuados registrados.</td></tr>
                </tbody>
            @endif

            @foreach ($grupos as $g)
                {{-- Fila título: la fiscalía / juzgado / instancia, sus datos y sus botones. --}}
                <tbody class="netley-inst-grupo" wire:key="grupo-{{ $g['clave'] }}">
                    @if ($g['cabecera'] ?? true)
                    <tr>
                        <td colspan="9">
                            <div class="netley-inst-cabecera">
                                <div class="netley-inst-datos">
                                    <strong class="netley-inst-nombre">{{ $g['titulo'] }}</strong>
                                    @foreach ($g['detalles'] as $etiqueta => $valor)
                                        <span class="netley-inst-dato"><span>{{ $etiqueta }}:</span> {{ $valor }}</span>
                                    @endforeach
                                </div>
                                @if ($g['acciones'])
                                    <div class="netley-inst-acciones">
                                        @foreach ($g['acciones'] as $accion)
                                            {{ $accion }}
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @endif
                    @if ($g['actuados']->isEmpty())
                        <tr><td colspan="9" class="netley-seg-vacio">Sin actuados registrados.</td></tr>
                    @endif
                </tbody>

                @foreach ($g['actuados'] as $a)
                    <tbody class="netley-seg-bloque {{ $a->concluido ? '' : ($a->vencido ? 'is-vencido' : 'is-pendiente') }}" wire:key="actuado-{{ $a->id }}">
                        <tr>
                            <th>Solicitado</th>
                            <td>{{ $a->fecha?->format('d/m/Y') ?? '—' }}</td>
                            <td>{{ $a->hora_corta ?? '—' }}</td>
                            <td>{{ $a->tipo }}</td>
                            <td>{{ $a->detalle ?? '—' }}</td>
                            <td>{{ $a->personal?->nombre_completo ?? '—' }}</td>
                            <td class="netley-c">{!! $punto(! $a->concluido, 'pendiente') !!}</td>
                            <td class="netley-c">{!! $punto($a->alarma, 'alarma') !!}</td>
                            <td class="netley-c" rowspan="{{ 1 + max(1, $a->informes->count()) }}">
                                @if ($puedeEliminar)
                                    <button type="button" class="netley-seg-borrar" title="Eliminar este actuado y sus informes"
                                        wire:click="mountAction('eliminarActuado', { actuado: {{ $a->id }} })">✕</button>
                                @endif
                            </td>
                        </tr>
                        @forelse ($a->informes as $inf)
                            <tr class="netley-seg-informe">
                                <th>Informe</th>
                                <td>{{ $inf->fecha?->format('d/m/Y') ?? '—' }}</td>
                                <td>{{ $inf->hora_corta ?? '—' }}</td>
                                <td>{{ $inf->tipo }}</td>
                                <td>{{ $inf->detalle ?? '—' }}</td>
                                <td>{{ $inf->personal?->nombre_completo ?? '—' }}</td>
                                <td class="netley-c">{!! $punto($inf->pendiente, 'pendiente') !!}</td>
                                <td class="netley-c">{!! $punto($inf->alarma, 'alarma') !!}</td>
                            </tr>
                        @empty
                            <tr class="netley-seg-informe netley-seg-sin-informe">
                                <th>Informe</th>
                                <td colspan="7">{{ $a->concluido ? 'Concluido' : 'Falta registrar el informe' }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                @endforeach
            @endforeach
        </table>
    </div>
</div>
