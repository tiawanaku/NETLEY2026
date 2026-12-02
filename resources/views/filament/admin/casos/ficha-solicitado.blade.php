{{--
    Vista del actuado SOLICITADO arriba de cada tarjeta del informe (ver
    SeguimientoProceso::formularioInforme). $actuado: ActuadoCaso o null
    (actuado realizado que no estaba solicitado).
--}}
@if ($actuado)
    @php $ultimo = $actuado->informes->sortBy('id')->last(); @endphp
    <div class="netley-sol">
        <div class="netley-sol-titulo">
            <span>Solicitado</span>
            @if ($actuado->vencido)
                <b class="netley-lseg-vencido">Vencido</b>
            @endif
        </div>
        {{-- Los seis datos en una sola fila (a pedido); en pantallas angostas se acomodan. --}}
        <dl class="netley-sol-datos netley-sol-fila">
            <div><dt>Fecha</dt><dd>{{ $actuado->fecha?->format('d/m/Y') ?? '—' }}</dd></div>
            <div><dt>Hora</dt><dd>{{ $actuado->hora_corta ?? '—' }}</dd></div>
            <div><dt>Responsable</dt><dd>{{ $actuado->personal?->nombre_completo ?? '—' }}</dd></div>
            <div><dt>Instancia</dt><dd>{{ $actuado->instancia ?: '—' }}</dd></div>
            <div><dt>Actuado</dt><dd class="netley-sol-destacado">{{ $actuado->tipo }}</dd></div>
            <div><dt>Detalle</dt><dd class="netley-sol-destacado">{{ $actuado->detalle ?: '—' }}</dd></div>
            @if ($ultimo)
                <div class="netley-sol-ancho"><dt>Último informe</dt><dd>{{ $ultimo->fecha?->format('d/m/Y') }} · {{ $ultimo->detalle ?: '—' }}{{ $ultimo->pendiente ? ' (quedó pendiente)' : '' }}</dd></div>
            @endif
        </dl>
    </div>
@else
    <div class="netley-sol netley-sol--nuevo">
        <div class="netley-sol-titulo"><span>Nuevo</span></div>
        <p class="netley-sol-nota">Actuado realizado que no estaba solicitado: al guardar se registra también como solicitado.</p>
    </div>
@endif
