{{-- Modal de las fichas "Requerimientos pendientes" y "Alarma" (SeguimientosRelationManager). --}}
@if ($actuados->isEmpty())
    <p class="netley-seg-vacio">{{ $vacio }}</p>
@else
    <div class="netley-seg-tabla-wrap">
        <table class="netley-seg-tabla">
            <thead>
                <tr><th>Fecha</th><th>Hora</th><th>Actuado</th><th>Detalle</th><th>Instancia</th><th>Responsable</th></tr>
            </thead>
            <tbody>
                @foreach ($actuados as $a)
                    @php
                        $solicitado = $a->esInforme() ? $a->origen : $a;
                        $ultimo = $solicitado?->informes()->with('personal')->get()->last();
                    @endphp
                    <tr class="{{ $a->vencido ? 'netley-seg-fila-vencida' : '' }}">
                        <td>{{ $a->fecha?->format('d/m/Y') ?? '—' }}</td>
                        <td>{{ $a->hora_corta ?? '—' }}</td>
                        <td>{{ $a->tipo }}{{ $a->esInforme() ? ' (informe)' : '' }}</td>
                        <td>
                            {{ $a->detalle ?? '—' }}
                            @if (! $a->esInforme() && $ultimo)
                                <span class="netley-seg-instancia-nombre">Último informe {{ $ultimo->fecha?->format('d/m/Y') }}: {{ $ultimo->detalle }}</span>
                            @endif
                        </td>
                        <td>{{ $a->instancia ?? \App\Models\ActuadoCaso::INSTANCIAS[$a->instancia_tipo] ?? '—' }}</td>
                        <td>{{ $a->personal?->nombre_completo ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
