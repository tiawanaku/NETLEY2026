{{-- Calendario › horario bloqueado › Imprimir: declaración jurada del abogado (ver BloquearHorario::opcionesAction). --}}
@php
    $p = $bloqueo->personal;
    $esMujer = $p?->genero === 'Femenino';
    $titulo = $esMujer ? 'Abogada' : 'Abogado';
    $ci = trim(($p?->ci ?? '').' '.($p?->ci_expedido ?? ''));
    $logo = public_path('images/netley-logo-ficha.png');
    $fechaBloqueo = $bloqueo->fecha?->translatedFormat('l j \d\e F \d\e Y');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Declaración jurada</title>
    <style>
        @page { margin: 50px 60px; }
        body { font-family: 'Times New Roman', serif; font-size: 13px; color: #1f2937; line-height: 1.7; }
        .logo { width: 130px; }
        h1 { text-align: center; font-size: 18px; letter-spacing: 2px; margin: 24px 0 4px; color: #233f94; }
        .sub { text-align: center; font-size: 11px; color: #6b7280; margin-bottom: 26px; letter-spacing: 1px; text-transform: uppercase; }
        p { text-align: justify; margin: 0 0 14px; }
        .datos { width: 100%; border-collapse: collapse; margin: 6px 0 18px; font-family: Helvetica, Arial, sans-serif; font-size: 11.5px; }
        .datos td { border: 1px solid #d1d5db; padding: 6px 10px; }
        .datos td.et { width: 32%; background: #f3f4f6; font-weight: bold; }
        .firma { margin-top: 90px; text-align: center; }
        .firma .linea { border-top: 1px solid #374151; width: 300px; margin: 0 auto 6px; }
        .firma .pie { font-family: Helvetica, Arial, sans-serif; font-size: 11px; }
        .lugar { margin-top: 30px; }
    </style>
</head>
<body>
    @if (is_file($logo))
        <img src="data:image/png;base64,{{ base64_encode(file_get_contents($logo)) }}" class="logo" alt="NETLEY">
    @endif

    <h1>DECLARACIÓN JURADA</h1>
    <div class="sub">Horario bloqueado en agenda</div>

    <p>
        Yo, <strong>{{ $p?->nombre_completo ?? '…………………………………' }}</strong>,
        con C.I. <strong>{{ $ci !== '' ? $ci : '……………' }}</strong>, en mi calidad de {{ mb_strtolower($titulo) }} de NETLEY,
        declaro bajo juramento que realizaré la acción que me fue asignada <strong>únicamente en el horario predefinido por mí</strong>
        en la agenda, de acuerdo con el siguiente detalle:
    </p>

    <table class="datos">
        <tr><td class="et">Fecha</td><td>{{ $fechaBloqueo ? ucfirst($fechaBloqueo) : '—' }}</td></tr>
        <tr><td class="et">Horario</td><td>De {{ $bloqueo->desde }} a {{ $bloqueo->hasta }}</td></tr>
        <tr><td class="et">Acción asignada</td><td>{{ $bloqueo->motivo ?: '—' }}</td></tr>
        @if ($bloqueo->cliente)
            <tr><td class="et">Cliente</td><td>ID {{ $bloqueo->cliente->numero }} · {{ $bloqueo->cliente->nombre_completo }}</td></tr>
        @endif
        @if ($bloqueo->caso_id)
            <tr><td class="et">Caso</td><td>N° {{ $bloqueo->caso_id }}</td></tr>
        @endif
    </table>

    <p>
        Durante ese horario no atenderé otras citas de la agenda. Asumo la responsabilidad de cumplir con la acción
        indicada dentro del tiempo señalado y declaro que la información consignada es verdadera.
    </p>

    <p class="lugar">Lugar y fecha: ……………………………, {{ now()->translatedFormat('j \d\e F \d\e Y') }}</p>

    <div class="firma">
        <div class="linea"></div>
        <div class="pie"><strong>{{ $p?->nombre_completo ?? '' }}</strong></div>
        <div class="pie">{{ $titulo }}{{ $ci !== '' ? ' · C.I. '.$ci : '' }}</div>
    </div>
</body>
</html>
