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
    $fichaFs = function (?\App\Models\DocumentoCliente $doc) {
        return $doc ? route('admin.documentos-caso.ver', $doc) : null;
    };
@endphp

{{-- Un encabezado propio reemplaza al de la tabla: título y botones van aquí. --}}
<div class="fi-ta-header fi-ta-header-adaptive-actions-position">
    <div>
        <h3 class="fi-ta-header-heading">Etapa del proceso</h3>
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

    {{-- Los actuados de cada instancia van en las tablas Fiscalías / Juzgados / Otras instancias, más abajo (ver el trait ConActuadosDeInstancia). --}}
</div>
