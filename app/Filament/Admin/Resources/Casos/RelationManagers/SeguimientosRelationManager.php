<?php

namespace App\Filament\Admin\Resources\Casos\RelationManagers;

use App\Enums\Especialidad;
use App\Filament\Admin\Pages\InformeSeguimientoDiario;
use App\Filament\Admin\Pages\SeguimientoDiario;
use App\Filament\Admin\Support\EtapasProceso;
use App\Filament\Admin\Support\SeguimientoProceso;
use App\Models\ActuadoCaso;
use App\Models\Caso;
use App\Models\DocumentoCliente;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;

/**
 * Seguimiento del proceso (ver Support\SeguimientoProceso): "Registrar
 * actuados" planifica los actuados a realizar y "Registrar actuados
 * realizados" deja el informe de cada uno. Arriba, la barra de etapas y las
 * fichas Fs. Juzgado / Fs. Fiscalía / Requerimientos pendientes / Alarma;
 * debajo, los actuados por instancia (Juzgado / Fiscalía / Otros), cada
 * solicitado con sus informes.
 *
 * Todo se dibuja en el encabezado de la tabla
 * (casos/seguimiento-resumen.blade.php); la tabla en sí queda vacía.
 *
 * Desde Seguimiento › Registrar actuados / Registrar actuados realizados
 * se llega con el formulario ya abierto (argumento "volver"): al guardar,
 * se vuelve a esa lista para seguir con el próximo cliente.
 */
class SeguimientosRelationManager extends RelationManager
{
    protected static string $relationship = 'actuados';

    protected static ?string $title = 'Etapa del proceso';

    protected static ?string $modelLabel = 'actuado';

    protected function caso(): Caso
    {
        /** @var Caso */
        return $this->getOwnerRecord();
    }

    /** Tras guardar: vuelve a la lista de donde vino, si vino de una. */
    /** Actuado eliminado desde Fiscalías / Juzgados / Otras instancias: refresca las fichas. */
    #[\Livewire\Attributes\On('netley-actuados-actualizados')]
    public function refrescarActuados(): void
    {
        // Solo re-renderiza.
    }

    protected function volver(array $arguments): void
    {
        match ($arguments['volver'] ?? null) {
            'diario' => $this->redirect(SeguimientoDiario::getUrl()),
            'informe' => $this->redirect(InformeSeguimientoDiario::getUrl()),
            default => null,
        };
    }

    public function table(Table $table): Table
    {
        return $table
            ->header(fn (): View => view('filament.admin.casos.seguimiento-resumen', $this->datosVista()))
            // Los bloques se dibujan en el encabezado; la tabla no lista filas.
            ->modifyQueryUsing(fn ($query) => $query->whereRaw('1 = 0'))
            ->paginated(false)
            ->emptyState(new HtmlString(''))
            ->columns([])
            ->headerActions([
                // Cambia la etapa sin registrar actuados (la barra de etapas
                // de arriba muestra la nueva). Procuradoras: solo con permiso.
                Action::make('actualizarEtapa')
                    ->label('Actualizar etapa del proceso')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->visible(fn () => SeguimientoProceso::puedeCambiarEtapa())
                    ->modalHeading('Actualizar etapa del proceso')
                    ->modalWidth(Width::Medium)
                    ->schema(fn () => [
                        \Filament\Forms\Components\Select::make('etapa_proceso')
                            ->label('Etapa del proceso')
                            ->options(EtapasProceso::opciones($this->caso()))
                            ->default(SeguimientoProceso::ultimo($this->caso())?->etapa_proceso)
                            ->searchable()
                            ->required(),
                    ])
                    ->modalSubmitActionLabel('Guardar')
                    ->modalCancelActionLabel('Cancelar')
                    ->action(function (array $data): void {
                        if ($data['etapa_proceso'] === SeguimientoProceso::ultimo($this->caso())?->etapa_proceso) {
                            Notification::make()->title('La etapa no cambió')->info()->send();

                            return;
                        }

                        SeguimientoProceso::actualizarEtapa($this->caso(), $data['etapa_proceso']);
                        Notification::make()->title('Etapa del proceso actualizada')->success()->send();
                    }),
                Action::make('registrarSeguimiento')
                    ->label('Registrar actuados')
                    ->icon('heroicon-o-plus')
                    ->modalHeading('Registrar actuados')
                    ->modalWidth(Width::SevenExtraLarge)
                    ->schema(fn () => [
                        // Al principio: ID y nombre del cliente (y N° de caso).
                        \Filament\Forms\Components\Placeholder::make('cliente_registro')
                            ->hiddenLabel()
                            ->content(fn () => new HtmlString(
                                '<div class="netley-reg-cliente"><span>Cliente</span><strong>ID '.e($this->caso()->cliente?->numero ?? $this->caso()->cliente_id).' · '
                                .e($this->caso()->cliente?->nombre_completo ?? 'Sin cliente').'</strong><span>Caso N° '.e($this->caso()->id).'</span></div>'
                            )),
                        ...SeguimientoProceso::formularioSeguimiento($this->caso()),
                        \Filament\Schemas\Components\View::make('filament.admin.casos.confirmar-guardar')
                            ->viewData([
                                'mensaje' => '¿Guardar los actuados registrados?',
                                'mensajeCancelar' => '¿Cancelar el registro de actuados? Lo que llenaste no se guardará.',
                            ]),
                    ])
                    // Cerrar (X, Cancelar, clic fuera o Escape) pregunta antes
                    // (ver casos/confirmar-guardar.blade.php): el modal no se
                    // cierra solo.
                    ->closeModalByClickingAway(false)
                    ->closeModalByEscaping(false)
                    ->modalCancelAction(fn (Action $action) => $action->extraAttributes(['data-confirmar-cancelar' => 'true']))
                    // Guardar pide confirmación (Sí a la izquierda, No a la
                    // derecha); "Sí" envía el formulario. Con Enter: los
                    // campos avanzan solos hasta Guardar, y Enter otra vez
                    // abre la confirmación con "Sí" enfocado.
                    ->modalSubmitAction(false)
                    ->extraModalFooterActions([
                        Action::make('guardarConConfirmacion')
                            ->label('Guardar')
                            ->color('primary')
                            ->extraAttributes(['data-enter-submit' => 'true'])
                            ->alpineClickHandler("\$dispatch('netley-confirmar-guardar')"),
                    ])
                    ->modalCancelActionLabel('Cancelar')
                    ->action(function (array $data, array $arguments): void {
                        SeguimientoProceso::guardarSeguimiento($this->caso(), $data);
                        Notification::make()->title('Actuados registrados')->success()->send();
                        $this->dispatch('netley-actuados-actualizados');
                        $this->volver($arguments);
                    }),
                Action::make('registrarInforme')
                    ->label('Registrar actuados realizados')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->modalHeading('Registrar actuados realizados')
                    ->modalWidth(Width::SevenExtraLarge)
                    ->schema(fn () => SeguimientoProceso::formularioInforme($this->caso()))
                    ->fillForm(fn () => SeguimientoProceso::datosInforme($this->caso()))
                    ->modalSubmitActionLabel('Guardar')
                    ->modalCancelActionLabel('Cancelar')
                    ->action(function (array $data, array $arguments): void {
                        SeguimientoProceso::guardarInforme($this->caso(), $data);
                        Notification::make()->title('Actuados realizados registrados')->success()->send();
                        $this->dispatch('netley-actuados-actualizados');
                        $this->volver($arguments);
                    }),
            ]);
    }

    /** Datos del encabezado: etapas, fichas y bloques por instancia. */
    protected function datosVista(): array
    {
        $caso = $this->caso();

        $solicitados = $caso->actuados()->solicitados()
            ->with(['personal', 'informes.personal'])
            ->orderByDesc('fecha')->orderByDesc('hora')->orderByDesc('id')
            ->get();

        $pendientes = $solicitados->where('concluido', false)
            ->sortBy(fn (ActuadoCaso $a) => [$a->fecha === null ? 1 : 0, $a->fecha?->timestamp ?? 0, $a->hora ?? '', $a->id])
            ->values();

        $alarmas = $caso->actuados()->alarmasActivas()->with('origen')
            ->orderByRaw('fecha is null')->orderBy('fecha')->orderBy('hora')->orderBy('id')
            ->get();

        return [
            // Sin el botón "Registrar actuados realizados" en la ficha (a pedido): la
            // acción sigue registrada para abrirse desde Seguimiento › Registrar
            // actuados realizados (?seguimiento=informe).
            'acciones' => array_filter($this->getTable()->getHeaderActions(), fn ($a) => $a->isVisible() && $a->getName() !== 'registrarInforme'),
            'etapas' => EtapasProceso::de($caso),
            'ultimo' => SeguimientoProceso::ultimo($caso),
            'pendientes' => $pendientes,
            'alarmas' => $alarmas,
            'bloques' => collect(ActuadoCaso::INSTANCIAS)->map(fn ($etiqueta, $tipo) => $solicitados->where('instancia_tipo', $tipo)->values()),
            'esPenal' => $caso->especialidad === Especialidad::Penal,
            'fsJuzgado' => DocumentoCliente::ultimoDeFojas($caso->id, 'juzgado'),
            'fsFiscalia' => DocumentoCliente::ultimoDeFojas($caso->id, 'ministerio_publico'),
            'puedeEliminar' => (bool) auth()->user()?->puede('eliminar'),
        ];
    }

    /** Ficha "Requerimientos pendientes": la lista con su último informe. */
    public function verPendientesAction(): Action
    {
        return Action::make('verPendientes')
            ->modalHeading('Requerimientos pendientes')
            ->modalWidth(Width::FourExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cerrar')
            ->modalContent(fn (): View => view('filament.admin.casos.lista-actuados', [
                'actuados' => $this->datosVista()['pendientes'],
                'vacio' => 'No hay requerimientos pendientes.',
            ]));
    }

    /** Ficha "Alarma": los actuados con alarma activa. */
    public function verAlarmasAction(): Action
    {
        return Action::make('verAlarmas')
            ->modalHeading('Alarmas')
            ->modalWidth(Width::FourExtraLarge)
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Cerrar')
            ->modalContent(fn (): View => view('filament.admin.casos.lista-actuados', [
                'actuados' => $this->datosVista()['alarmas'],
                'vacio' => 'No hay alarmas activas.',
            ]));
    }

    /** Elimina un actuado solicitado con sus informes. */
    public function eliminarActuadoAction(): Action
    {
        return Action::make('eliminarActuado')
            ->requiresConfirmation()
            ->modalHeading('¿Eliminar este actuado?')
            ->modalDescription('Se borra el actuado solicitado junto con sus informes.')
            ->modalSubmitActionLabel('Eliminar')
            ->modalCancelActionLabel('Cancelar')
            ->modalFooterActionsAlignment(Alignment::Start)
            ->color('danger')
            ->visible(fn () => auth()->user()?->puede('eliminar'))
            ->action(function (array $arguments): void {
                $this->caso()->actuados()->solicitados()->whereKey($arguments['actuado'] ?? 0)->first()?->delete();
                Notification::make()->title('Actuado eliminado')->success()->send();
            });
    }
}
