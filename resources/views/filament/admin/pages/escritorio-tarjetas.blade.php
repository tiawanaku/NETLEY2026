{{-- Escritorio: tarjetas-botón (ver Pages\Dashboard). La activa se resalta; pulsarla otra vez vuelve a los clientes ejecutivos. --}}
@php
    $conteos = $this->conteos();
    $usuario = auth()->user();
    $ficha = $usuario?->personal;
    $nombre = $ficha?->nombre_completo ?: $usuario?->name;
    // Cargo(s) de la ficha de personal; si no tiene, el rol del sistema.
    $cargo = collect($ficha?->cargo ?? [])->filter(fn ($c) => filled($c) && $c !== 'Otros')->implode(' · ')
        ?: $usuario?->rol()?->getLabel();
    $saludo = $ficha?->genero === 'Femenino' ? 'Bienvenida' : ($ficha?->genero === 'Masculino' ? 'Bienvenido' : 'Bienvenido(a)');
@endphp

@php $cerrados = $this->cerrados(); @endphp

<div class="netley-esc-cabecera">
{{-- Tarjeta de bienvenida: nombre completo y cargo de quien ingresó. --}}
<div class="netley-esc-bienvenida">
    <span class="netley-esc-avatar">{{ mb_strtoupper(mb_substr((string) $ficha?->nombres ?: (string) $nombre, 0, 1).mb_substr((string) $ficha?->ap_paterno, 0, 1)) }}</span>
    <div class="netley-esc-bienvenida-texto">
        <span class="netley-esc-saludo">{{ $saludo }}</span>
        <strong class="netley-esc-nombre">{{ $nombre }}</strong>
        @if (filled($cargo))
            <span class="netley-esc-cargo">{{ $cargo }}</span>
        @endif
    </div>
    <form action="{{ filament()->getLogoutUrl() }}" method="post" class="netley-esc-salir">
        @csrf
        <x-filament::button type="submit" color="gray" icon="heroicon-m-arrow-left-on-rectangle" size="sm">Salir</x-filament::button>
    </form>
</div>

{{-- Casos cerrados: total y, debajo, por resultado del informe de cierre. Pulsar la tarjeta abre su lista; cada cuadrito la filtra. --}}
<div role="button" tabindex="0" wire:click="elegir('cerrados')" wire:keydown.enter="elegir('cerrados')" title="Casos cerrados"
    @class(['netley-esc-cerrados', 'is-activa' => $this->panel === 'cerrados'])>
    <div class="netley-esc-cerrados-total">
        <span class="netley-esc-icono">@svg('heroicon-o-archive-box', '', ['style' => 'width:1.4rem;height:1.4rem'])</span>
        <span class="netley-esc-texto">
            <span class="netley-esc-titulo">Casos cerrados</span>
            <strong class="netley-esc-numero">{{ $cerrados['total'] }}</strong>
        </span>
    </div>
    <div class="netley-esc-cerrados-detalle">
        @foreach ([['ganados', 'Ganados', 'heroicon-o-trophy'], ['perdidos', 'Perdidos', 'heroicon-o-x-circle'], ['conciliados', 'Conciliados', 'heroicon-o-scale'], ['abandonados', 'Abandonados', 'heroicon-o-archive-box-x-mark']] as [$k, $etiqueta, $icono])
            <button type="button" wire:click.stop="elegirFiltro('cerrados', '{{ $k }}')" title="Ver solo {{ mb_strtolower($etiqueta) }}"
                @class(['netley-esc-resultado', 'is-elegida' => $this->panel === 'cerrados' && $this->filtro === $k])>
                <span class="netley-esc-resultado-icono">@svg($icono, '', ['style' => 'width:1rem;height:1rem'])</span>
                <strong>{{ $cerrados[$k] }}</strong>
                <span>{{ $etiqueta }}</span>
            </button>
        @endforeach
    </div>
</div>
</div>

{{--
    Tarjetas: pulsar la tarjeta abre su lista (otra vez: vuelve a clientes).
    Dentro de cada una, su detalle (vencidos, por vencer, …): pulsar una
    línea filtra la lista con eso; pulsarla otra vez quita el filtro.
--}}
{{-- 9 tarjetas: 5 por fila en pantalla ancha (como la ficha pedida). Estilo aquí para no depender de compilar el CSS. --}}
<style>
    @media (min-width: 80rem) { .netley-esc-tarjetas { grid-template-columns: repeat(5, minmax(0, 1fr)) !important; } }
    .netley-esc-sub-fila span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
</style>
<div class="netley-esc-tarjetas">
    @foreach ($this->paneles() as $clave => [$titulo, $icono, $ayuda])
        @php $detalle = $this->conteosDetalle($clave); @endphp
        <div role="button" tabindex="0" wire:click="elegir('{{ $clave }}')" wire:keydown.enter="elegir('{{ $clave }}')" title="{{ $ayuda }}"
            @class(['netley-esc-tarjeta', 'is-activa' => $this->panel === $clave, 'is-alerta' => $conteos[$clave] > 0 && in_array($clave, ['pagos', 'por_cobrar', 'documentos', 'requerimientos'], true)])>
            <div class="netley-esc-tarjeta-cabeza">
                <span class="netley-esc-icono">@svg($icono, '', ['style' => 'width:1.4rem;height:1.4rem'])</span>
                <span class="netley-esc-texto">
                    <span class="netley-esc-titulo">{{ $titulo }}</span>
                    <strong class="netley-esc-numero">{{ $conteos[$clave] }}</strong>
                </span>
            </div>
            @if ($detalle)
                <div class="netley-esc-sub">
                    @foreach ($this->detalles($clave) as $k => [$texto, $tono, $explica])
                        <button type="button" wire:click.stop="elegirFiltro('{{ $clave }}', '{{ $k }}')" title="{{ $explica }}"
                            @class(['netley-esc-sub-fila', 'is-'.$tono => $detalle[$k] > 0, 'is-elegida' => $this->panel === $clave && $this->filtro === $k])>
                            <span>{{ $texto }}</span>
                            <strong>{{ $detalle[$k] }}</strong>
                        </button>
                    @endforeach
                </div>
            @endif
        </div>
    @endforeach
</div>

@if ($this->panel !== $this->panelInicial())
    <div class="netley-esc-volver">
        <button type="button" wire:click="elegir('{{ $this->panel }}')">← Volver a {{ $this->panelInicial() === 'casos' ? 'casos' : 'clientes ejecutivos' }}</button>
    </div>
@endif
