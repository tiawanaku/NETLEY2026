{{-- Gastos judiciales › Ver gastos: totales de lo filtrado (ver Pages\VerGastos). --}}
@php
    $t = $this->totales;
    $bs = fn (float $m) => ($m < 0 ? '- ' : '').'Bs. '.number_format(abs($m), 0, ',', '.');
@endphp
<div class="netley-seg-tarjetas">
    <div class="netley-seg-tarjeta">
        <span class="netley-seg-titulo">Caja chica (+)</span>
        <strong class="netley-seg-numero">{{ $bs($t['caja']) }}</strong>
    </div>
    <div class="netley-seg-tarjeta">
        <span class="netley-seg-titulo">Gastos (−)</span>
        <strong class="netley-seg-numero">{{ $bs(-$t['gastos']) }}</strong>
    </div>
    <div class="netley-seg-tarjeta {{ $t['saldo'] < 0 ? 'netley-seg-tarjeta--vencida' : '' }}">
        <span class="netley-seg-titulo">Saldo</span>
        <strong class="netley-seg-numero">{{ $bs($t['saldo']) }}</strong>
        <span class="netley-seg-sub">{{ $t['saldo'] < 0 ? 'Se gastó más de lo que dejó el cliente' : 'De lo que se ve en la lista (según los filtros)' }}</span>
    </div>
</div>
