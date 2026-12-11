{{--
    Ficha del caso › Datos financieros de la contraparte (ver CasoForm y EditCaso):
    - Procesos judiciales, Propiedades, Vehículos: cantidad de documentos y
      "Ver" (lista flotante; al pulsar un documento se descarga). Al editar,
      también "Agregar" para subir un documento.
    - Cuentas bancarias, Trabajo con contrato: solo Sí / No (al editar se
      elige; se guarda con "Guardar").
    Estilos en línea: no dependen de compilar el CSS.
--}}
@php
    $caso = $this->getRecord();
    $editando = (bool) ($this->editando ?? false);
    $siNo = $this->data['financieros_contraparte'] ?? [];
    $celda = 'padding:8px 12px;border-bottom:1px solid rgb(229 231 235);vertical-align:middle;';
    $boton = 'display:inline-flex;align-items:center;gap:4px;padding:4px 12px;font-size:13px;font-weight:600;border-radius:7px;cursor:pointer;';
@endphp

<div style="overflow-x:auto;border:1px solid rgb(229 231 235);border-radius:10px;">
    <table style="width:100%;border-collapse:collapse;font-size:14px;">
        <thead>
            <tr style="background:#1a2537;color:#fff;text-align:left;">
                <th style="padding:8px 12px;font-weight:600;width:40%;">Dato</th>
                <th style="padding:8px 12px;font-weight:600;width:20%;">Cantidad / Tiene</th>
                <th style="padding:8px 12px;font-weight:600;"></th>
            </tr>
        </thead>
        <tbody>
            @foreach (\App\Models\Caso::BIENES_CONTRAPARTE as $tipo => $etiqueta)
                @php $cantidad = count($caso->documentosBienContraparte($tipo)); @endphp
                <tr wire:key="fin-{{ $tipo }}">
                    <td style="{{ $celda }}font-weight:600;color:#1a2537;">{{ $etiqueta }}</td>
                    <td style="{{ $celda }}font-weight:700;font-size:16px;">{{ $cantidad }}</td>
                    <td style="{{ $celda }}text-align:right;white-space:nowrap;">
                        <button type="button" wire:click="mountAction('verBienesContraparte', { tipo: '{{ $tipo }}' })"
                            style="{{ $boton }}background:#fff;color:#1a2537;border:1px solid #1a2537;">
                            Ver
                        </button>
                        @if ($editando)
                            <button type="button" wire:click="mountAction('agregarBienContraparte', { tipo: '{{ $tipo }}' })"
                                style="{{ $boton }}background:#1a2537;color:#fff;border:1px solid #1a2537;margin-left:6px;">
                                + Agregar
                            </button>
                        @endif
                    </td>
                </tr>
            @endforeach

            @foreach (\App\Models\Caso::SI_NO_CONTRAPARTE as $clave => $etiqueta)
                @php $valor = $siNo[$clave] ?? null; @endphp
                <tr wire:key="fin-{{ $clave }}">
                    <td style="{{ $celda }}font-weight:600;color:#1a2537;">{{ $etiqueta }}</td>
                    <td style="{{ $celda }}" colspan="2">
                        @if ($editando)
                            @foreach (['si' => 'Sí', 'no' => 'No'] as $opcion => $texto)
                                <button type="button" wire:click="$set('data.financieros_contraparte.{{ $clave }}', '{{ $opcion }}')"
                                    style="{{ $boton }}margin-right:6px;border:1px solid {{ $valor === $opcion ? ($opcion === 'si' ? '#16a34a' : '#6b7280') : '#d1d5db' }};
                                        background:{{ $valor === $opcion ? ($opcion === 'si' ? '#16a34a' : '#6b7280') : '#fff' }};
                                        color:{{ $valor === $opcion ? '#fff' : '#374151' }};">
                                    {{ $texto }}
                                </button>
                            @endforeach
                        @else
                            <strong style="color:{{ $valor === 'si' ? '#16a34a' : ($valor === 'no' ? '#6b7280' : '#9ca3af') }};">
                                {{ ['si' => 'Sí', 'no' => 'No'][$valor] ?? '—' }}
                            </strong>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
