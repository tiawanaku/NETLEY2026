<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ ucfirst(mb_strtolower($titulo ?? 'Lista de actuados a realizar')) }}</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10.5px; color: #1a2537; }
        .header { text-align: center; margin-bottom: 14px; }
        .header h1 { margin: 0; font-size: 16px; letter-spacing: 1px; }
        .header p { margin: 2px 0; color: #666; }
        h2 { font-size: 12px; margin: 14px 0 4px; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 10px; padding: 4px 6px; border-bottom: 1px solid #1a2537; }
        td { padding: 4px 6px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        .vencido td { color: #b91c1c; }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $titulo ?? 'LISTA ACTUADOS A REALIZAR' }}</h1>
        <p>{{ ucfirst($fecha->translatedFormat('l d \d\e F, Y')) }}{{ $hasta ? ' · hasta el '.\Illuminate\Support\Carbon::parse($hasta)->format('d-m-Y') : '' }}{{ $responsable ? ' — '.$responsable : '' }}</p>
    </div>

    @forelse ($grupos as $titulo => $lista)
        <h2>{{ $titulo }}</h2>
        <table>
            <thead>
                <tr>
                    <th style="width:45px">ID cliente</th><th style="width:120px">Nombre</th><th style="width:62px">Fecha</th><th style="width:34px">Hora</th>
                    <th style="width:80px">Actuado</th><th style="width:35%">Detalle</th><th style="width:85px">NUREJ</th><th style="width:90px">Responsable</th><th style="width:50px">Pendiente</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($lista as $a)
                    <tr class="{{ $a->vencido ? 'vencido' : '' }}">
                        <td>{{ $a->caso?->cliente?->numero ?? $a->caso?->cliente_id }}</td>
                        <td>{{ $a->caso?->cliente?->nombre_completo }}</td>
                        <td>{{ $a->fecha?->format('d-m-Y') ?? '—' }}</td>
                        <td>{{ $a->hora_corta ?? '' }}</td>
                        <td>{{ $a->tipo }}</td>
                        <td>{{ $a->detalle }}</td>
                        <td>{{ \App\Filament\Admin\Pages\VerActuadosRealizar::nurej($a->caso) }}</td>
                        <td>{{ $a->personal?->nombre_completo }}</td>
                        <td style="text-align:center;{{ ($a->pendiente || $a->informe_pendiente) ? 'color:#dc2626;font-weight:bold' : '' }}">{{ ($a->pendiente || $a->informe_pendiente) ? 'Sí' : 'No' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <p>{{ $vacio ?? 'No hay actuados pendientes.' }}</p>
    @endforelse
</body>
</html>
