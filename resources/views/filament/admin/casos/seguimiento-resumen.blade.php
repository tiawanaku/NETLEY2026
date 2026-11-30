@php
    /** @var array<int, string> $etapas */
    $actual = $ultimo?->etapa_proceso;
    $indice = $actual !== null ? array_search($actual, $etapas, true) : false;
    // $pendientes: solicitados no concluidos, el más antiguo primero.
    // $alarmas: actuados con alarma activa (ActuadoCaso::alarmasActivas), el más próximo primero.
    $proximo = $alarmas->first(fn ($a) => $a->fecha) ?? $alarmas->first();
    $vencido = $proximo?->fecha && $proximo->fecha->isPast() && ! $proximo->fecha->isToday();
    $hoy = $proximo?->fecha?->isToday();
    $dias = $proximo?->fecha ? (int) now()->startOfDay()->diffInDays($proximo->fecha, false) : null;
    $vencidas = $pendientes->filter(fn ($a) => $a->vencido)->count();
    $masAntiguo = $pendientes->first();
    $punto = fn (bool $lleno, string $tipo) => '<span class="netley-punto netley-punto--'.$tipo.($lleno ? ' is-on' : '').'" title="'.($lleno ? 'Sí' : 'No').'"></span>';
    $fichaFs = function (?\App\Models\DocumentoCliente $doc) {
        return $doc ? route('admin.documentos-caso.ver', $doc) : null;
    };
@endphp

{{-- Un encabezado propio reemplaza al de la tabla: título y botones van aquí. --}}
<div class="fi-ta-header fi-ta-header-adaptive-actions-position">
    <div>
        <h3 class="fi-ta-header-heading">Seguimiento del proceso</h3>
        <p class="fi-ta-header-description">Actuados a realizar y actuados realizados del caso.</p>
    </div>
    @if (count($acciones))
        <div class="fi-ta-actions fi-align-start fi-wrapped">
            @foreach ($acciones as $accion)
                {{ $accion }}
            @endforeach
        </div>
    @endif
</div>

<div class="netley-seg">
    {{-- Barra de avance: etapas de la materia, la actual resaltada. --}}
    <div class="netley-seg-etapas">
        @foreach ($etapas as $i => $etapa)
            @php
                $estado = $indice === false ? 'pendiente' : ($i < $indice ? 'hecha' : ($i === $indice ? 'actual' : 'pendiente'));
            @endphp
            <div class="netley-seg-etapa netley-seg-etapa--{{ $estado }}" title="{{ $etapa }}">
                <span class="netley-seg-punto">{{ $estado === 'hecha' ? '✓' : $i + 1 }}</span>
                <span class="netley-seg-nombre">{{ $etapa }}</span>
            </div>
        @endforeach
    </div>

    @if ($actual !== null && $indice === false)
        <p class="netley-seg-nota">Etapa registrada: <strong>{{ $actual }}</strong></p>
    @endif

    {{-- Fichas. Fs.: última foja subida en Documentos (cuaderno Juzgado / Ministerio Público); clic la abre. --}}
    <div class="netley-seg-tarjetas">
        @foreach ([['Fs. Juzgado', $fsJuzgado, 'Juzgado'], ['Fs. Fiscalía', $fsFiscalia, 'Ministerio Público']] as [$titulo, $doc, $cuaderno])
            @if ($doc)
                <a href="{{ $fichaFs($doc) }}" target="_blank" class="netley-seg-tarjeta netley-seg-tarjeta--clic" title="Ver el documento con la última foja">
                    <span class="netley-seg-titulo">{{ $titulo }}</span>
                    <strong class="netley-seg-numero">Última fs. {{ number_format((int) $doc->fojas_hasta, 0, '.', '.') }}</strong>
                    <span class="netley-seg-sub">{{ \Illuminate\Support\Str::limit($doc->descripcion ?: basename((string) $doc->ruta), 40) }} · {{ $doc->fojas_texto }}</span>
                </a>
            @else
                <div class="netley-seg-tarjeta">
                    <span class="netley-seg-titulo">{{ $titulo }}</span>
                    <strong>{{ $titulo === 'Fs. Fiscalía' && ! $esPenal ? 'No aplica' : 'Sin fojas' }}</strong>
                    <span class="netley-seg-sub">Se toma de Documentos › Añadir documentos (cuaderno {{ $cuaderno }})</span>
                </div>
            @endif
        @endforeach

        <button type="button" wire:click="mountAction('verPendientes')" class="netley-seg-tarjeta netley-seg-tarjeta--clic {{ $vencidas ? 'netley-seg-tarjeta--vencida' : '' }}">
            <span class="netley-seg-titulo">Requerimientos pendientes</span>
            <strong class="netley-seg-numero">{{ $pendientes->count() }}</strong>
            <span class="netley-seg-sub">
                @if ($pendientes->isEmpty())
                    Nada pendiente
                @else
                    Falta registrar: {{ $masAntiguo?->fecha?->format('d/m/Y') ?? 'sin fecha' }}{{ $vencidas ? ' · '.$vencidas.' '.($vencidas === 1 ? 'vencido' : 'vencidos') : '' }}
                @endif
            </span>
        </button>

        <button type="button" wire:click="mountAction('verAlarmas')" class="netley-seg-tarjeta netley-seg-tarjeta--clic {{ $vencido ? 'netley-seg-tarjeta--vencida' : ($proximo && ($hoy || ($dias !== null && $dias <= 3)) ? 'netley-seg-tarjeta--pronto' : '') }}">
            <span class="netley-seg-titulo">Alarma</span>
            @if ($proximo)
                <strong>{{ $proximo->cuando ?? 'Sin fecha' }} · N° {{ $alarmas->count() }}</strong>
                <span class="netley-seg-sub">
                    {{ $proximo->tipo }}{{ $proximo->detalle ? ': '.\Illuminate\Support\Str::limit($proximo->detalle, 50) : '' }}
                    —
                    @if ($vencido) vencida hace {{ abs($dias) }} {{ abs($dias) === 1 ? 'día' : 'días' }}
                    @elseif ($hoy) es hoy
                    @elseif ($dias === null) sin fecha
                    @else faltan {{ $dias }} {{ $dias === 1 ? 'día' : 'días' }}
                    @endif
                </span>
            @else
                <strong>Sin alarmas</strong>
                <span class="netley-seg-sub">Ningún actuado con alarma activa</span>
            @endif
        </button>
    </div>

    {{-- Actuados por instancia: cada bloque es un solicitado con sus informes. --}}
    @foreach (\App\Models\ActuadoCaso::INSTANCIAS as $tipo => $etiqueta)
        @php $lista = $bloques[$tipo]; @endphp
        <div class="netley-seg-bloques">
            <h4 class="netley-seg-instancia">{{ mb_strtoupper($etiqueta) }}:</h4>
            @if ($lista->isEmpty())
                <p class="netley-seg-vacio">Sin actuados registrados.</p>
            @else
                <div class="netley-seg-tabla-wrap">
                    <table class="netley-seg-tabla">
                        <colgroup>
                            <col style="width:6.5rem"><col style="width:6rem"><col style="width:4rem"><col style="width:8.5rem"><col><col style="width:9rem"><col style="width:5.5rem"><col style="width:4.5rem"><col style="width:2.5rem">
                        </colgroup>
                        <thead>
                            <tr>
                                <th></th><th>Fecha</th><th>Hora</th><th>Actuado</th><th>Detalle</th><th>Responsable</th><th class="netley-c">Pendiente</th><th class="netley-c">Alarma</th><th></th>
                            </tr>
                        </thead>
                        @foreach ($lista as $a)
                            <tbody class="netley-seg-bloque {{ $a->concluido ? '' : ($a->vencido ? 'is-vencido' : 'is-pendiente') }}">
                                <tr>
                                    <th>Solicitado</th>
                                    <td>{{ $a->fecha?->format('d/m/Y') ?? '—' }}</td>
                                    <td>{{ $a->hora_corta ?? '—' }}</td>
                                    <td>{{ $a->tipo }}</td>
                                    <td>
                                        {{ $a->detalle ?? '—' }}
                                        @if ($a->instancia && $tipo !== 'otros')
                                            <span class="netley-seg-instancia-nombre">{{ $a->instancia }}</span>
                                        @endif
                                    </td>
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
                    </table>
                </div>
            @endif
        </div>
    @endforeach
</div>
