{{-- Ficha › Citas pendientes › Imprimir: formulario de una cita de cliente ejecutivo (ver CitasRelationManager). --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Formulario de cita</title>
    <style>
        @page { margin: 28px 34px; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10.5px; color: #1f2937; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        .encabezado { border: 1px solid #e5e7eb; border-radius: 10px; margin-bottom: 12px; }
        .encabezado td { vertical-align: middle; padding: 12px 14px; }
        .logo { width: 118px; }
        .cabecera { border-left: 1px solid #e5e7eb; padding-left: 16px !important; }
        .sobretitulo { font-size: 8px; font-weight: bold; letter-spacing: 2px; text-transform: uppercase; color: #858686; }
        .titulo { font-family: 'Times New Roman', serif; font-size: 19px; letter-spacing: 1px; text-transform: uppercase; color: #233f94; margin: 3px 0; }
        .subtitulo { font-size: 11px; font-weight: bold; color: #4b5563; }
        .placa { width: 118px; background: #233f94; color: #fff; text-align: center; border-radius: 8px; padding: 8px 6px !important; }
        .placa-etiqueta { font-size: 7.5px; font-weight: bold; letter-spacing: 3px; text-transform: uppercase; color: #c7d2fe; }
        .placa-numero { font-family: 'Times New Roman', serif; font-size: 30px; line-height: 1; margin: 3px 0 4px; padding-bottom: 4px; border-bottom: 1px solid #5b6fb8; }
        .placa-numero small { font-size: 11px; color: #c7d2fe; }
        .placa-pie { font-size: 8px; color: #dbe2fb; letter-spacing: 1px; }
        .franja td { height: 5px; padding: 0 !important; }
        .seccion { border: 1px solid #e5e7eb; border-radius: 8px; padding: 9px 12px 10px; margin-bottom: 9px; }
        .seccion h3 { margin: 0 0 7px; padding-bottom: 5px; border-bottom: 1px solid #e5e7eb; font-size: 8.5px; letter-spacing: 1.5px; text-transform: uppercase; color: #233f94; }
        .datos td { vertical-align: top; padding: 3px 8px 5px 0; }
        .et { display: block; font-size: 7.5px; font-weight: bold; letter-spacing: .6px; text-transform: uppercase; color: #6b7280; margin-bottom: 1px; }
        .va { font-weight: bold; font-size: 10.5px; }
        .nota { margin-top: 3px; padding: 6px 8px; min-height: 26px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 6px; }
        .vacio { color: #9ca3af; font-style: italic; font-weight: normal; }
        .check { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #233f94; }
        .cierre td { padding: 4px 6px 2px 0; font-size: 9.5px; }
        .firma { margin-top: 95px; text-align: center; }
        .firma .linea { border-top: 1px solid #6b7280; width: 280px; margin: 0 auto 5px; }
        .firma .cargo { font-size: 8px; letter-spacing: 1.5px; text-transform: uppercase; color: #6b7280; }
    </style>
</head>
<body>
    @php
        $cliente = $caso->cliente;
        $logo = public_path('images/netley-logo-ficha.png');
        $abogados = $cita->personal->pluck('nombre_completo')->join(', ');
        $tipoProceso = $caso->delito?->delito ?? $caso->delito_texto;
        $historial = collect(explode("\n", (string) $cita->observaciones))->filter();
    @endphp

    <table class="encabezado">
        <tr>
            <td style="width:130px;">
                @if (is_file($logo))
                    <img src="data:image/png;base64,{{ base64_encode(file_get_contents($logo)) }}" class="logo" alt="NETLEY">
                @endif
            </td>
            <td class="cabecera">
                <div class="sobretitulo">Formulario de cita</div>
                <div class="titulo">Cliente ejecutivo</div>
                <div class="subtitulo">{{ $cliente?->nombre_completo ?? '—' }}</div>
            </td>
            <td style="width:130px;padding-right:12px;">
                <div class="placa">
                    <div class="placa-etiqueta">Proceso</div>
                    <div class="placa-numero"><small>N°</small> {{ str_pad((string) $caso->id, 4, '0', STR_PAD_LEFT) }}</div>
                    <div class="placa-pie">{{ now()->format('d/m/Y') }}</div>
                </div>
            </td>
        </tr>
    </table>
    <table class="franja" style="margin:-12px 0 12px;"><tr><td style="background:#233f94;"></td><td style="background:#858686;"></td></tr></table>

    <div class="seccion">
        <h3>Datos del cliente</h3>
        <table class="datos">
            <tr>
                <td style="width:20%;"><span class="et">ID cliente</span><span class="va">{{ $cliente?->nro_cliente ?? '—' }}</span></td>
                <td style="width:45%;"><span class="et">Nombre</span><span class="va">{{ $cliente?->nombre_completo ?? '—' }}</span></td>
                <td style="width:35%;"><span class="et">Teléfono</span><span class="va">{{ \App\Support\Telefono::formatear($cliente?->telefono) ?: '—' }}</span></td>
            </tr>
            <tr>
                <td><span class="et">Proceso</span><span class="va">N° {{ $caso->id }}</span></td>
                <td><span class="et">Materia legal</span><span class="va">{{ $caso->materia_legal ?: '—' }}</span></td>
                <td><span class="et">Tipo de proceso</span><span class="va">{{ $tipoProceso ?: '—' }}</span></td>
            </tr>
        </table>
    </div>

    <div class="seccion">
        <h3>Cita</h3>
        <table class="datos">
            <tr>
                <td style="width:20%;"><span class="et">Fecha</span><span class="va">{{ $cita->fecha?->format('d/m/Y') ?? '—' }}</span></td>
                <td style="width:15%;"><span class="et">Hora</span><span class="va">{{ $cita->horario ?: '—' }}</span></td>
                <td style="width:65%;"><span class="et">Abogado(a)</span><span class="va">{{ $abogados ?: '—' }}</span></td>
            </tr>
        </table>
        <div style="margin-top:7px;">
            <span class="et">Nota</span>
            <div class="nota">{!! filled($cita->detalle) ? nl2br(e($cita->detalle)) : '<span class="vacio">Sin nota</span>' !!}</div>
        </div>
        @if ($historial->isNotEmpty())
            <div style="margin-top:7px;">
                <span class="et">Historial</span>
                <div class="nota">{!! $historial->map(fn ($l) => e($l))->join('<br>') !!}</div>
            </div>
        @endif
    </div>

    <div class="seccion">
        <h3>Resultado de la cita</h3>
        <table class="cierre">
            <tr>
                {{-- Siempre vacías: se marcan a mano en el papel. --}}
                <td><span class="check">☐</span> Realizada</td>
                <td><span class="check">☐</span> Reprogramar</td>
                <td><span class="check">☐</span> No asistió</td>
                <td><span class="check">☐</span> Cancelada</td>
                <td><span class="check">☐</span> Anulada</td>
            </tr>
        </table>
        <div style="margin-top:7px;">
            <span class="et">Observaciones</span>
            <div class="nota" style="min-height:60px;"></div>
        </div>
    </div>

    {{-- Firmas del cliente y del abogado, lado a lado. --}}
    <table class="firmas" style="width:100%; margin-top:95px; border-collapse:collapse;">
        <tr>
            <td style="width:50%; text-align:center; vertical-align:top; padding:0 15px;">
                <div class="linea" style="border-top:1px solid #6b7280; width:240px; margin:0 auto 5px;"></div>
                <div style="font-weight:bold;">{{ $cliente?->nombre_completo ?? '—' }}</div>
                <div class="cargo" style="font-size:8px; letter-spacing:1.5px; text-transform:uppercase; color:#6b7280;">Cliente</div>
            </td>
            <td style="width:50%; text-align:center; vertical-align:top; padding:0 15px;">
                <div class="linea" style="border-top:1px solid #6b7280; width:240px; margin:0 auto 5px;"></div>
                <div style="font-weight:bold;">{{ $abogados ?: '—' }}</div>
                <div class="cargo" style="font-size:8px; letter-spacing:1.5px; text-transform:uppercase; color:#6b7280;">Abogado responsable</div>
            </td>
        </tr>
    </table>
</body>
</html>
