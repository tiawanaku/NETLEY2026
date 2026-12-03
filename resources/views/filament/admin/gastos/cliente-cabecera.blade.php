{{-- Registrar gastos: primero el nombre del cliente elegido (luego el formulario). --}}
@php $cliente = $this->cliente; @endphp

<div class="netley-pago-elegido">
    <div>
        <span class="netley-pago-elegido-etiqueta">Cliente</span>
        <strong>{{ $cliente->nombre_completo }}</strong>
        <span class="netley-pago-elegido-datos">ID cliente {{ $cliente->numero }}{{ $cliente->ci ? ' · CI '.$cliente->ci : '' }}</span>
    </div>
</div>
