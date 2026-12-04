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

{{-- Casos cerrados: total y, debajo, por resultado del informe de cierre. --}}
<div class="netley-esc-cerrados">
    <div class="netley-esc-cerrados-total">
        <span class="netley-esc-icono">@svg('heroicon-o-archive-box', '', ['style' => 'width:1.4rem;height:1.4rem'])</span>
        <span class="netley-esc-texto">
            <span class="netley-esc-titulo">Casos cerrados</span>
            <strong class="netley-esc-numero">{{ $cerrados['total'] }}</strong>
        </span>
    </div>
    <div class="netley-esc-cerrados-detalle">
        @foreach ([['ganados', 'Ganados', 'is-ganado'], ['perdidos', 'Perdidos', 'is-perdido'], ['conciliados', 'Conciliados', 'is-conciliado'], ['abandonados', 'Abandonados', 'is-abandonado']] as [$k, $etiqueta, $clase])
            <div class="netley-esc-resultado {{ $clase }}">
                <strong>{{ $cerrados[$k] }}</strong>
                <span>{{ $etiqueta }}</span>
            </div>
        @endforeach
    </div>
</div>
</div>

<div class="netley-esc-tarjetas">
    @foreach (\App\Filament\Admin\Pages\Dashboard::PANELES as $clave => [$titulo, $icono, $ayuda])
        <button type="button" wire:click="elegir('{{ $clave }}')" title="{{ $ayuda }}"
            @class(['netley-esc-tarjeta', 'is-activa' => $this->panel === $clave, 'is-alerta' => $conteos[$clave] > 0 && in_array($clave, ['pagos', 'documentos', 'requerimientos'], true)])>
            <span class="netley-esc-icono">@svg($icono, '', ['style' => 'width:1.4rem;height:1.4rem'])</span>
            <span class="netley-esc-texto">
                <span class="netley-esc-titulo">{{ $titulo }}</span>
                <strong class="netley-esc-numero">{{ $conteos[$clave] }}</strong>
            </span>
        </button>
    @endforeach
</div>

@if ($this->panel !== 'clientes')
    <div class="netley-esc-volver">
        <button type="button" wire:click="elegir('{{ $this->panel }}')">← Volver a clientes ejecutivos</button>
    </div>
@endif
