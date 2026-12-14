<?php

namespace App\Filament\Admin\Resources\Casos\Actions;

use App\Enums\EstadoCaso;
use App\Filament\Admin\Resources\Casos\Schemas\CierreCasoSchema;
use App\Filament\Admin\Resources\Clientes\ClienteResource;
use App\Filament\Admin\Support\AgendaPreview;
use App\Filament\Admin\Support\CampoHora;
use App\Filament\Admin\Support\CamposDenuncia;
use App\Filament\Admin\Support\CamposPago;
use App\Filament\Admin\Support\PlanPagoRecalculo;
use App\Models\Caso;
use App\Models\Pago;
use App\Models\PlanPago;
use App\Support\PersonalEspecialidades;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\DB;

/**
 * Acciones de caso compartidas entre la tabla de Casos (fila) y la ficha
 * individual (Editar caso), para que "Cerrar caso" / "Reactivar" / "Informe
 * PDF" estén visibles tanto en el listado como al abrir un caso puntual.
 */
class CasoActions
{
    /** Botón "Ver" (reemplaza el enlace de texto plano y el .btn-accion-ver legacy). */
    public static function verCliente(): Action
    {
        return Action::make('verCliente')
            ->label('Ver')
            ->icon('heroicon-o-eye')
            ->color('info')
            ->url(fn (Caso $record) => ClienteResource::getUrl('edit', ['record' => $record->cliente_id]));
    }

    public static function cerrar(): Action
    {
        return Action::make('cerrarCaso')
            ->label('Cerrar caso')
            ->icon('heroicon-o-archive-box')
            ->color('danger')
            ->visible(fn (Caso $record) => ! $record->estado?->esCerrado())
            ->schema(CierreCasoSchema::make())
            // Cabecera: ID del cliente y N° de proceso.
            ->modalHeading(fn (Caso $record): string => 'Cerrar caso')
            ->modalDescription(fn (Caso $record): \Illuminate\Support\HtmlString => new \Illuminate\Support\HtmlString(
                '<span style="display:inline-flex;gap:.5rem;flex-wrap:wrap;margin-top:.25rem;">'
                .'<span style="padding:.15rem .6rem;border-radius:999px;background:rgb(35 63 148 / .1);color:rgb(35 63 148);font-weight:600;">ID cliente '.e($record->cliente?->nro_cliente ?? $record->cliente_id).'</span>'
                .'<span style="padding:.15rem .6rem;border-radius:999px;background:rgb(35 63 148 / .1);color:rgb(35 63 148);font-weight:600;">Proceso N° '.e($record->id).'</span>'
                .($record->cliente ? '<span style="padding:.15rem 0;color:rgb(107 114 128);">'.e($record->cliente->nombre_completo).'</span>' : '')
                .'</span>'
            ))
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('Guardar')
            ->modalCancelActionLabel('Cancelar')
            ->action(function (Caso $record, array $data, $livewire): void {
                $documentos = $data['documentos'] ?? [];
                $iniciarCostas = (bool) ($data['iniciar_costas'] ?? false);
                unset($data['documentos'], $data['iniciar_costas']);

                // Perdido / acuerdo / desistimiento / abandono: la pérdida es el
                // saldo más el patrocinio Hand i Hand.
                // Por organización: HiH = patrocinio, Netley = saldo, cada una
                // con su responsable; sin pérdida no se guardan.
                if (in_array($data['resultado'] ?? null, CierreCasoSchema::CON_PERDIDA, true)) {
                    $data['perdida'] = CierreCasoSchema::perdida($data['saldo'] ?? 0, $record);
                    $data['perdida_hih'] = CierreCasoSchema::perdidaHih($record, $data['saldo'] ?? 0);
                    $data['perdida_netley'] = CierreCasoSchema::perdidaNetley($data['saldo'] ?? 0, $record);

                    // Sin patrocinio HiH no hay fila de HiH (ni responsable).
                    if (! CierreCasoSchema::tienePatrocinio($record)) {
                        $data['perdida_hih'] = $data['responsable_hih'] = null;
                    }
                } else {
                    // Sin pérdida (ganado u otro): ya no se carga a mano.
                    $data['perdida'] = 0;
                    $data['perdida_hih'] = $data['perdida_netley'] = $data['responsable_hih'] = $data['responsable_netley'] = null;
                }

                DB::transaction(function () use ($record, $data, $documentos): void {
                    $record->informesCierre()->create([
                        'cliente_id' => $record->cliente_id,
                        'creado_por' => auth()->user()?->username,
                        ...$data,
                    ]);
                    $record->update(['estado' => EstadoCaso::Cerrado]);
                    // Ganado con patrocinio HiH y sin costas: queda "Pendiente".
                    $record->fresh()->actualizarEstadoCostas();

                    // Documentos del cierre: a la pestaña Documentos del caso.
                    foreach ($documentos as $documento) {
                        if (blank($documento['ruta'] ?? null)) {
                            continue;
                        }

                        $record->documentos()->create([
                            'cliente_id' => $record->cliente_id,
                            'ruta' => is_array($documento['ruta']) ? collect($documento['ruta'])->first() : $documento['ruta'],
                            'descripcion' => filled($documento['descripcion'] ?? null) ? $documento['descripcion'] : 'Cierre del caso',
                            'fecha_origen' => now(),
                        ]);
                    }
                });

                // Ganado con patrocinio HiH y marcado "Iniciar proceso de costas
                // y costos": abre el asistente de 4 pasos en la ficha del cliente.
                if ($iniciarCostas && $record->fresh()->requiereCostasYCostos() && \App\Filament\Admin\Resources\Casos\CasoResource::canCreate()) {
                    Notification::make()->title('Caso cerrado')->body('Continúa con el proceso de costas y costos.')->success()->send();

                    $livewire->redirect(ClienteResource::getUrl('edit', ['record' => $record->cliente_id])
                        .'?'.http_build_query(['action' => 'anadirCaso', 'actionArguments' => ['origen' => $record->id]]));

                    return;
                }

                Notification::make()->title('Caso cerrado')->success()->send();
            });
    }

    /**
     * Elimina el caso (borrado lógico): pasa a "Casos eliminados", con sus
     * pagos, documentos y seguimientos intactos, y se puede restaurar.
     */
    public static function eliminar(): Action
    {
        return Action::make('eliminarCaso')
            ->label('Eliminar caso')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->visible(fn (Caso $record) => ! $record->trashed() && auth()->user()?->puede('eliminar'))
            ->modalIcon('heroicon-o-trash')
            ->modalIconColor('danger')
            ->modalHeading(fn (Caso $record) => '¿Eliminar el caso N° '.$record->id.'?')
            ->modalDescription('El caso pasa a "Casos eliminados" y se puede restaurar desde ahí. Sus pagos, documentos y seguimientos no se borran.')
            ->modalWidth('lg')
            ->fillForm(fn (): array => \App\Filament\Admin\Support\Eliminacion::valoresIniciales())
            ->schema(\App\Filament\Admin\Support\Eliminacion::campos())
            ->modalSubmitActionLabel('Eliminar')
            ->modalCancelActionLabel('Cancelar')
            ->modalFooterActionsAlignment(\Filament\Support\Enums\Alignment::Start)
            ->extraModalWindowAttributes(['class' => 'netley-eliminar-personal'])
            ->action(function (Caso $record, array $data, $livewire): void {
                \App\Filament\Admin\Support\Eliminacion::eliminar($record, $data);
                Notification::make()->title('Caso eliminado')->body('Lo encuentras en "Casos eliminados".')->success()->send();

                // Desde la ficha del cliente (tabla de Casos) se queda ahí.
                if ($livewire instanceof \Filament\Resources\RelationManagers\RelationManager) {
                    return;
                }

                $livewire->redirect(\App\Filament\Admin\Resources\Casos\CasoResource::getUrl('index').'?tab=eliminados');
            });
    }

    /** Documento de respaldo que se subió al eliminar el caso. */
    public static function descargarDocumentoEliminacion(): Action
    {
        return Action::make('descargarDocumentoEliminacion')
            ->label('Descargar documento')
            ->icon('heroicon-o-arrow-down-tray')
            ->color('gray')
            ->visible(fn (Caso $record) => $record->trashed() && filled($record->documento_eliminacion))
            ->action(fn (Caso $record) => \App\Filament\Admin\Support\Eliminacion::descargar($record->documento_eliminacion, 'eliminacion-caso-'.$record->id));
    }

    /** Devuelve un caso eliminado a su lista normal. */
    public static function restaurar(): Action
    {
        return Action::make('restaurarCaso')
            ->label('Restaurar')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('success')
            ->visible(fn (Caso $record) => $record->trashed() && auth()->user()?->puede('eliminar'))
            ->requiresConfirmation()
            ->modalHeading(fn (Caso $record) => '¿Restaurar el caso N° '.$record->id.'?')
            ->modalSubmitActionLabel('Restaurar')
            ->modalCancelActionLabel('Cancelar')
            ->modalFooterActionsAlignment(\Filament\Support\Enums\Alignment::Start)
            ->extraModalWindowAttributes(['class' => 'netley-eliminar-personal'])
            ->action(function (Caso $record, $livewire): void {
                $record->restore();
                Notification::make()->title('Caso restaurado')->success()->send();
                $livewire->redirect(\App\Filament\Admin\Resources\Casos\CasoResource::getUrl('edit', ['record' => $record]));
            });
    }

    public static function reactivar(): Action
    {
        return Action::make('reactivarCaso')
            ->label('Reactivar')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            // Pendiente (falta iniciar costas y costos): reactivarPendiente().
            ->visible(fn (Caso $record) => $record->estado === EstadoCaso::Cerrado)
            ->requiresConfirmation()
            ->action(function (Caso $record): void {
                $record->update(['estado' => EstadoCaso::Activo]);
                Notification::make()->title('Caso reactivado')->success()->send();
            });
    }

    /**
     * "Continuar proceso" (antes "Reactivar") de un caso Pendiente: abre en la ficha del cliente los 4
     * pasos con lo que ya tenía el caso (EditCliente::reactivarCasoAction()).
     */
    public static function reactivarPendiente(): Action
    {
        return Action::make('reactivarPendiente')
            ->label('Continuar proceso')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->visible(fn (Caso $record) => $record->estado === EstadoCaso::Pendiente && ! $record->trashed())
            // Con saldo pendiente no se puede reactivar: en lugar del
            // asistente, un aviso con "Ir a pagar" (pestaña Pagos del caso).
            ->url(fn (Caso $record): ?string => self::tieneSaldo($record) ? null : self::urlReactivarPendiente($record))
            ->modalHeading('No se puede continuar el proceso todavía')
            ->modalDescription(fn (Caso $record): string => 'El caso N° '.$record->id.' tiene un saldo pendiente de Bs. '
                .number_format((float) $record->saldo, 0, '', '').'. Primero debe pagarse el saldo; después se puede continuar el proceso.')
            ->modalIcon('heroicon-o-banknotes')
            ->modalIconColor('warning')
            ->modalWidth('md')
            ->modalSubmitActionLabel('Ir a pagar')
            ->modalCancelActionLabel('Cancelar')
            ->action(function (Caso $record, $livewire): void {
                $livewire->redirect(self::urlPagarSaldo($record));
            });
    }

    /** ¿Le queda saldo por pagar? (impide reactivar un caso pendiente). */
    public static function tieneSaldo(Caso $caso): bool
    {
        return round((float) $caso->saldo) > 0;
    }

    /**
     * Pestaña Pagos del caso, para pagar el saldo. Si no quedó ninguna
     * cuota pendiente donde registrarlo, se agrega una con el saldo (ver
     * PlanPagoRecalculo::recalcular()).
     */
    public static function urlPagarSaldo(Caso $caso): string
    {
        if (self::tieneSaldo($caso) && ! \App\Filament\Admin\Support\PlanPagoRecalculo::proximaCuota($caso)) {
            \App\Filament\Admin\Support\PlanPagoRecalculo::recalcular($caso->fresh());
        }

        return \App\Filament\Admin\Resources\Casos\CasoResource::getUrl('edit', ['record' => $caso]).'?relation=0';
    }

    public static function urlReactivarPendiente(Caso $caso): string
    {
        return \App\Filament\Admin\Resources\Clientes\ClienteResource::getUrl('edit', ['record' => $caso->cliente_id])
            .'?'.http_build_query(['action' => 'reactivarCaso', 'actionArguments' => ['caso' => $caso->getKey()]]);
    }

    public static function informeCierrePdf(): Action
    {
        return Action::make('informeCierrePdf')
            ->label('Informe de cierre PDF')
            ->icon('heroicon-o-document-arrow-down')
            ->visible(fn (Caso $record) => $record->estado?->esCerrado() && $record->informeCierre)
            ->action(fn (Caso $record) => response()->streamDownload(
                fn () => print(Pdf::loadView('pdf.informe-cierre', ['informe' => $record->informeCierre->load('caso.cliente')])->output()),
                "informe-cierre-caso-{$record->id}.pdf"
            ));
    }

    /** Imprime, en cualquier estado del caso, un resumen de una página con
     * los datos del cliente, la ficha del caso y sus finanzas — a diferencia
     * de informeCierrePdf(), no requiere que el caso esté cerrado.
     */
    public static function informeRapido(): Action
    {
        return Action::make('informeRapido')
            ->label('Resumen del Caso')
            ->icon('heroicon-o-printer')
            ->color('gray')
            ->action(fn (Caso $record) => response()->streamDownload(
                fn () => print(Pdf::loadView('pdf.informe-rapido-caso', [
                    'caso' => $record->load(['cliente', 'personal', 'delito', 'delitosDenunciados', 'planesPago', 'pagos']),
                ])->output()),
                "informe-rapido-caso-{$record->id}.pdf"
            ));
    }

    /** Agenda una cita ligada directamente al caso (no a una consulta), con
     * la misma vista previa de agenda de 14 días que en Consultas.
     */
    /**
     * El caso de una acción: el registro de la fila/ficha o, desde la
     * pestaña "Citas" de la ficha (CitasRelationManager, botón de la
     * cabecera, sin registro), el caso dueño de esa pestaña.
     */
    protected static function casoDe(mixed $livewire, mixed $record): Caso
    {
        return $record instanceof Caso ? $record : $livewire->getOwnerRecord();
    }

    /** Ids del personal asignado al caso que figura como abogado (opciones del selector). @return array<int, int|string> */
    protected static function abogadosDelCaso(Caso $caso): array
    {
        $opciones = array_keys(PersonalEspecialidades::personalOptionsPlain(null, [], 'Abogado'));
        $asignados = $caso->personal()->pluck('personal.id')->all();

        return array_values(array_filter($opciones, fn ($id) => in_array((int) $id, array_map('intval', $asignados), true)));
    }

    /** "Hora hasta" debe ser posterior a "Hora desde" (mismo formulario). */
    public static function reglaHoraHasta(string $campoDesde = 'hora'): \Closure
    {
        return fn (Get $get) => function (string $attribute, mixed $value, \Closure $fail) use ($get, $campoDesde): void {
            $desde = (string) $get($campoDesde);

            if (CampoHora::esValida($desde) && CampoHora::esValida((string) $value) && strcmp((string) $value, $desde) <= 0) {
                $fail('"Hora hasta" debe ser posterior a "Hora desde".');
            }
        };
    }

    public static function agendarCita(): Action
    {
        return Action::make('agendarCitaCaso')
            ->label('Agendar cita')
            ->icon('heroicon-o-calendar-days')
            ->color('info')
            ->schema([
                Select::make('personal')
                    ->label('Abogado(s) asignado(s)')
                    ->options(fn () => PersonalEspecialidades::personalOptionsPlain(null, [], 'Abogado'))
                    ->multiple()
                    ->searchable()
                    // Ya cargado con el/los abogado(s) asignados al caso.
                    ->default(fn ($livewire, $record = null) => self::abogadosDelCaso(self::casoDe($livewire, $record)))
                    ->live(),
                Placeholder::make('agenda_personal')
                    ->label('Agenda (próximos 14 días)')
                    ->content(fn (Get $get) => AgendaPreview::render($get('personal')))
                    ->columnSpanFull(),
                // El id fijo lo usa agenda-preview.blade.php para escribir la
                // fecha directo al hacer clic en un día del mini-calendario.
                DatePicker::make('fecha')->required()->default(now())->extraInputAttributes(['id' => 'agendar-cita-fecha']),
                // Horario desde–hasta: no se cruza con otra cita ni con un
                // horario bloqueado del mismo abogado.
                \Filament\Schemas\Components\Grid::make(2)->schema([
                    CampoHora::make('hora')->label('Hora desde')->required()->live(onBlur: true)->rule(\App\Support\ChoqueCitas::regla()),
                    CampoHora::make('hora_hasta')->label('Hora hasta')->required()->rule(self::reglaHoraHasta()),
                ]),
                // "Nota" (se guarda en citas.detalle). Sin denunciado ni
                // denunciante en este formulario (a pedido).
                Textarea::make('detalle')->label('Nota')->rows(3),
            ])
            ->action(function (array $data, $livewire, $record = null): void {
                $record = self::casoDe($livewire, $record);

                DB::transaction(function () use ($record, $data): void {
                    $cita = $record->citas()->create([
                        'fecha' => $data['fecha'],
                        'hora' => $data['hora'],
                        'hora_hasta' => $data['hora_hasta'],
                        'detalle' => $data['detalle'] ?? null,
                    ]);

                    if (filled($data['personal'] ?? null)) {
                        $cita->personal()->sync($data['personal']);
                    }
                });

                Notification::make()->title('Cita agendada')->success()->send();
            });
    }

    /** Registra un pago contra la cuota pendiente elegida del plan de pagos
     * (o un pago libre si no hay ninguna pendiente), actualizando el saldo
     * del caso automáticamente vía PagoObserver.
     */
    public static function realizarPago(): Action
    {
        return Action::make('realizarPago')
            ->label('Registrar pago')
            ->icon('heroicon-o-banknotes')
            ->color('success')
            ->visible(fn (Caso $record) => $record->planesPago()->where('estado', 'pendiente')->exists())
            ->schema([
                Select::make('plan_pago_id')
                    ->label('Cuota a pagar')
                    ->options(fn (Caso $record) => $record->planesPago()
                        ->where('estado', 'pendiente')
                        ->orderBy('numero')
                        ->get()
                        ->mapWithKeys(fn (PlanPago $p) => [
                            $p->id => 'Cuota '.$p->numero.' — Bs. '.number_format($p->monto, 0).' — '.$p->fecha->format('d/m/Y'),
                        ]))
                    ->default(fn (Caso $record) => $record->planesPago()->where('estado', 'pendiente')->orderBy('numero')->value('id'))
                    ->required()
                    ->live()
                    ->afterStateUpdated(function ($state, $set, $get): void {
                        $set('monto', PlanPago::find($state)?->monto);
                        CamposPago::sincronizar($get, $set, PlanPago::find($state)?->monto);
                    }),
                TextInput::make('monto')
                    ->numeric()->integer()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, $set, $get) => CamposPago::sincronizar($get, $set, $state))
                    ->prefix('Bs.')
                    ->required()
                    ->minValue(1)
                    ->maxValue(fn (Caso $record) => (float) $record->saldo)
                    ->validationMessages(['max' => 'No puede pagar más del saldo pendiente (Bs. :max).'])
                    ->default(fn (Caso $record) => $record->planesPago()->where('estado', 'pendiente')->orderBy('numero')->value('monto')),
                ...CamposPago::components(),
                DatePicker::make('fecha_pago')->default(now())->required(),
                Select::make('sucursal')
                    ->options(['LA PAZ' => 'La Paz', 'SANTA CRUZ' => 'Santa Cruz', 'COCHABAMBA' => 'Cochabamba'])
                    ->default('LA PAZ')
                    ->required(),
            ])
            ->action(function (Caso $record, array $data): void {
                $plan = $record->planesPago()->find($data['plan_pago_id']);
                $monto = (float) $data['monto'];

                Pago::create([
                    'caso_id' => $record->id,
                    'cliente_id' => $record->cliente_id,
                    'monto' => $monto,
                    ...CamposPago::datos($data),
                    'fecha_pago' => $data['fecha_pago'],
                    'nro_cuota' => $plan?->numero ?? 0,
                    'nro_recibo' => Pago::siguienteRecibo(),
                    'sucursal' => $data['sucursal'],
                    'registrado_por' => auth()->user()?->username,
                ]);

                $plan?->update(['estado' => 'pagado']);

                // Si se pagó de más respecto a lo que correspondía a esta
                // cuota, el excedente se descuenta del saldo y el plan de
                // pagos restante se recalcula en partes iguales.
                if ($plan && $monto > (float) $plan->monto) {
                    PlanPagoRecalculo::redistribuir($record);
                }

                Notification::make()->title('Pago registrado')->success()->send();
            });
    }
}
