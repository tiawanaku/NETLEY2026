{{-- Ventana "Ver" de Datos financieros de la contraparte: los documentos; al pulsar uno se descarga (EditCaso::descargarBienContraparte). --}}
@if (empty($documentos))
    <p style="color:#6b7280;font-size:14px;">Todavía no hay documentos registrados.</p>
@else
    <ul style="list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:6px;">
        @foreach ($documentos as $i => $doc)
            <li wire:key="bien-{{ $tipo }}-{{ $i }}">
                <button type="button" wire:click="descargarBienContraparte('{{ $tipo }}', {{ $i }})" title="Descargar"
                    style="display:flex;align-items:center;gap:10px;width:100%;padding:10px 12px;text-align:left;cursor:pointer;
                        background:#fff;border:1px solid rgb(229 231 235);border-radius:8px;">
                    @svg('heroicon-o-arrow-down-tray', '', ['style' => 'width:1.1rem;height:1.1rem;color:#1a2537;flex-shrink:0'])
                    <span style="display:flex;flex-direction:column;min-width:0;">
                        <strong style="color:#1a2537;font-size:14px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                            {{ $doc['descripcion'] ?? null ?: ($doc['nombre'] ?? 'Documento') }}
                        </strong>
                        <span style="color:#6b7280;font-size:12px;">
                            {{ $doc['nombre'] ?? '' }}{{ !empty($doc['fecha']) ? ' · '.\Illuminate\Support\Carbon::parse($doc['fecha'])->format('d/m/Y') : '' }}
                        </span>
                    </span>
                </button>
            </li>
        @endforeach
    </ul>
@endif
