<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Formulario de consulta NETLEY</title>
    {{-- Mismo diseño que la ficha de agendamiento (pdf.ficha-agendamiento), con
         los datos de la ficha de la consulta (EditConsulta) y las firmas del
         cliente y del abogado que inició sesión. --}}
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
        .cargo { font-size: 8px; letter-spacing: 1.5px; text-transform: uppercase; color: #6b7280; }
    </style>
</head>
<body>
    @php
        $fecha = ($consulta->fecha_registro ?? $consulta->created_at);
        $anio = ($fecha ?? now())->format('Y');
        $tipoProceso = $consulta->delito?->delito ?? $consulta->delito_texto;
        $nombreCliente = trim($consulta->nombres.' '.$consulta->ap_paterno.' '.$consulta->ap_materno);
        $tel = fn ($numero) => \App\Support\Telefono::formatear($numero) ?: '—';
        $logo = public_path('images/netley-logo-ficha.png');
    @endphp

    {{-- Encabezado: logo · título · placa con el N° --}}
    <table class="encabezado">
        <tr>
            <td style="width:130px;">
                @if (is_file($logo))
                    <img src="data:image/png;base64,{{ base64_encode(file_get_contents($logo)) }}" class="logo" alt="NETLEY">
                @endif
            </td>
            <td class="cabecera">
                <div class="sobretitulo">Formulario de consulta</div>
                <div class="titulo">Consultas directas {{ $anio }}</div>
                <div class="subtitulo">{{ $nombreCliente ?: '—' }}</div>
            </td>
            <td style="width:130px;padding-right:12px;">
                <div class="placa">
                    <div class="placa-etiqueta">Consulta</div>
                    <div class="placa-numero"><small>N°</small> {{ str_pad((string) $consulta->id, 4, '0', STR_PAD_LEFT) }}</div>
                    <div class="placa-pie">{{ $fecha?->format('d/m/Y') }}</div>
                </div>
            </td>
        </tr>
    </table>
    <table class="franja" style="margin:-12px 0 12px;"><tr><td style="background:#233f94;"></td><td style="background:#858686;"></td></tr></table>

    <div class="seccion">
        <h3>Datos de contacto</h3>
        <table class="datos">
            <tr>
                <td style="width:20%;"><span class="et">ID cliente</span><span class="va">{{ $consulta->caso?->cliente?->nro_cliente ?? '—' }}</span></td>
                <td style="width:27%;"><span class="et">Nombres</span><span class="va">{{ $consulta->nombres ?: '—' }}</span></td>
                <td style="width:26%;"><span class="et">Apellido paterno</span><span class="va">{{ $consulta->ap_paterno ?: '—' }}</span></td>
                <td style="width:27%;"><span class="et">Apellido materno</span><span class="va">{{ $consulta->ap_materno ?: '—' }}</span></td>
            </tr>
            <tr>
                <td><span class="et">Teléfono</span><span class="va">{{ $tel($consulta->telefono) }}</span></td>
                <td><span class="et">WhatsApp</span><span class="va">{{ $tel($consulta->whatsapp) }}</span></td>
                <td colspan="2"><span class="et">Correo</span><span class="va">{{ $consulta->correo ?: '—' }}</span></td>
            </tr>
            <tr>
                <td><span class="et">País</span><span class="va">{{ $consulta->pais ?: '—' }}</span></td>
                <td><span class="et">Provincia</span><span class="va">{{ $consulta->provincia ?: '—' }}</span></td>
                <td colspan="2"><span class="et">Ciudad</span><span class="va">{{ $consulta->ciudad ?: '—' }}</span></td>
            </tr>
        </table>
    </div>

    <div class="seccion">
        <h3>Consulta</h3>
        <table class="datos">
            <tr>
                <td style="width:33%;"><span class="et">Forma de ingreso</span><span class="va">{{ $consulta->forma_ingreso?->getLabel() ?? '—' }}</span></td>
                <td style="width:33%;"><span class="et">Materia legal</span><span class="va">{{ $consulta->materia_legal ?: '—' }}</span></td>
                <td style="width:34%;"><span class="et">Tipo de proceso</span><span class="va">{{ $tipoProceso ?: '—' }}</span></td>
            </tr>
        </table>
        @if (filled($consulta->consulta))
            <div style="margin-top:6px;">
                <span class="et">Consulta</span>
                <div class="nota">{!! nl2br(e($consulta->consulta)) !!}</div>
            </div>
        @endif
        <div style="margin-top:7px;">
            <span class="et">Nota interna</span>
            <div class="nota">{!! filled($consulta->nota_interna) ? nl2br(e($consulta->nota_interna)) : '<span class="vacio">Sin nota</span>' !!}</div>
        </div>
    </div>

    <div class="seccion">
        <h3>Seguimiento</h3>
        <table class="datos">
            <tr>
                <td style="width:25%;"><span class="et">Fecha de consulta</span><span class="va">{{ $consulta->fecha_consulta?->format('d/m/Y') ?? '—' }}</span></td>
                <td style="width:25%;"><span class="et">Origen</span><span class="va">{{ $consulta->origen ?: '—' }}</span></td>
                <td style="width:25%;"><span class="et">Detalle</span><span class="va">{{ $consulta->origen_detalle ?: '—' }}</span></td>
                <td style="width:25%;"><span class="et">Estado</span><span class="va">{{ $consulta->estado?->getLabel() ?? '—' }}</span></td>
            </tr>
            <tr>
                <td colspan="2"><span class="et">Agendado por</span><span class="va">{{ $consulta->atendidoPor?->nombre_completo ?: '—' }}</span></td>
                <td colspan="2"><span class="et">Fecha de impresión</span><span class="va">{{ now()->format('d/m/Y H:i') }}</span></td>
            </tr>
        </table>
    </div>

    {{-- Firmas del cliente que consultó y del abogado que inició sesión. --}}
    <table style="width:100%; margin-top:95px; border-collapse:collapse;">
        <tr>
            <td style="width:50%; text-align:center; vertical-align:top; padding:0 15px;">
                <div style="border-top:1px solid #6b7280; width:240px; margin:0 auto 5px;"></div>
                <div style="font-weight:bold;">{{ $nombreCliente ?: '—' }}</div>
                <div class="cargo">Cliente</div>
            </td>
            <td style="width:50%; text-align:center; vertical-align:top; padding:0 15px;">
                <div style="border-top:1px solid #6b7280; width:240px; margin:0 auto 5px;"></div>
                <div style="font-weight:bold;">{{ $abogado ?: '—' }}</div>
                <div class="cargo">Abogado</div>
            </td>
        </tr>
    </table>
</body>
</html>
