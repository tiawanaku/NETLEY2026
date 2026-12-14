<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Resumen de pago</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 12px; color: #1a2537; }
        .header { text-align: center; margin-bottom: 16px; }
        .header h1 { margin: 0; font-size: 20px; letter-spacing: 2px; }
        .bloque { page-break-inside: avoid; margin-bottom: 22px; }
        h2 { font-size: 14px; margin: 0 0 8px; }
        h3 { font-size: 12px; margin: 14px 0 4px; }
        table.datos td { padding: 2px 10px 2px 0; vertical-align: top; }
        table.datos td.l { width: 140px; }
        table.montos td { padding: 3px 18px 3px 0; font-family: 'Times New Roman', serif; font-size: 14px; }
        table.montos td.l { color: #6b7280; width: 170px; }
        table.plan { width: 100%; border-collapse: collapse; }
        table.plan th { text-align: left; font-family: 'Times New Roman', serif; font-size: 13px; padding: 4px 6px; border-bottom: 1px solid #1a2537; }
        table.plan td { padding: 4px 6px; border-bottom: 1px solid #e5e7eb; }
    </style>
</head>
<body>
    <div class="header"><h1>NETLEY</h1></div>

    @php $bs = fn ($m) => \App\Filament\Admin\Support\ResumenPago::bs((float) $m); @endphp

    @foreach ($resumenes as $r)
        @php $caso = $r['caso']; @endphp
        <div class="bloque">
            <h2>RESUMEN DE PAGO</h2>
            <table class="datos">
                <tr><td class="l">ID cliente:</td><td>{{ $caso->cliente?->numero ?? $caso->cliente_id }}</td></tr>
                <tr><td class="l">Cliente:</td><td>{{ $caso->cliente?->nombre_completo }}</td></tr>
                <tr><td class="l">Materia legal</td><td>{{ $caso->materia_legal }}</td></tr>
                <tr><td class="l">Tipo de proceso</td><td>{{ $caso->delito?->delito ?? $caso->delito_texto ?? '—' }}</td></tr>
                <tr><td class="l">Inicio del proceso</td><td>{{ $caso->fecha_inicio?->format('d-m-y') ?? '—' }}</td></tr>
            </table>

            <h3>Resumen:</h3>
            <table class="montos">
                <tr><td class="l">Iguala profesional</td><td>{{ $bs($r['iguala_profesional']) }}</td></tr>
                @if ($r['patrocinio'] > 0)
                    <tr><td class="l">Patrocinio HiH{{ \App\Filament\Admin\Support\ResumenPago::porcentaje($r['porcentaje_patrocinio']) }}</td><td>{{ $bs($r['patrocinio']) }}</td></tr>
                @endif
                <tr><td class="l">Iguala Netley</td><td><strong>{{ $bs($r['iguala_netley']) }}</strong></td></tr>
                <tr><td class="l">Total pagado</td><td>{{ $bs($r['pagado']) }}</td></tr>
                <tr><td class="l">Saldo</td><td><strong>{{ $bs($r['saldo']) }}</strong></td></tr>
            </table>

            <h3>Plan de pagos</h3>
            <table class="plan">
                <thead><tr><th>N° recibo</th><th>Cuota #</th><th>Fecha</th><th>Monto Bs.</th><th>Saldo restante Bs.</th></tr></thead>
                <tbody>
                    @forelse ($r['filas'] as $f)
                        <tr>
                            <td>{{ $f['recibo'] ?? '—' }}</td>
                            <td>{{ $f['cuota'] }}</td>
                            <td>{{ $f['fecha'] ?? '—' }}</td>
                            <td>{{ number_format($f['monto'], 0, ',', '.') }}</td>
                            <td>{{ number_format($f['saldo'], 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">Sin pagos registrados.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endforeach
</body>
</html>
