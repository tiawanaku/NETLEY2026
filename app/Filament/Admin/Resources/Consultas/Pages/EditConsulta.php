<?php

namespace App\Filament\Admin\Resources\Consultas\Pages;

use App\Enums\EstadoConsulta;
use App\Filament\Admin\Resources\Consultas\Actions\AgendarCitaAction;
use App\Filament\Admin\Resources\Consultas\Actions\CerrarConsultaAction;
use App\Filament\Admin\Resources\Consultas\Actions\ReactivarConsultaAction;
use App\Filament\Admin\Resources\Consultas\ConsultaResource;
use App\Filament\Admin\Resources\Consultas\Schemas\ConsultaForm;
use App\Models\Consulta;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EditConsulta extends EditRecord
{
    // Ruta de navegación por secciones, sin el título repetido (ver Support\Migas).
    use \App\Filament\Admin\Concerns\MigasDeNavegacion;

    protected function migas(): array
    {
        return \App\Filament\Admin\Support\Migas::consultas(\App\Filament\Admin\Support\Migas::pestanaConsulta($this->getRecord()), $this->getRecord());
    }

    protected static string $resource = ConsultaResource::class;

    public bool $editando = false;

    /**
     * Al venir de "Crear Consulta" (ver CreateConsulta::getRedirectUrl()),
     * abre de una vez la ventana de "Agendar" de esta misma ficha.
     *
     * mountAction() no sirve llamado directo acá: en la carga inicial de la
     * página los header actions todavía no están cacheados, así que no
     * encuentra la acción y no pasa nada. $this->js() en cambio deja la
     * llamada para el navegador, que la ejecuta ya con Livewire/Alpine
     * listos — el mismo camino que sigue un clic real en "Agendar".
     */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->editando = request()->boolean('editar') && auth()->user()?->puede('editar');

        if (request()->boolean('agendar')) {
            $this->js('$wire.mountAction(\'agendarCita\')');
        }
    }

    public function getTitle(): string
    {
        return 'N° '.$this->getRecord()->getKey();
    }

    /**
     * Consulta cerrada: en lugar de "Seguimiento" se muestra la sección
     * "Cerrar consulta" (la misma de Agendados) con lo que se registró al
     * cerrarla — motivo y nota —, solo de lectura.
     */
    public function form(Schema $schema): Schema
    {
        if (in_array($this->getRecord()->estado, EstadoConsulta::abiertos(), true)) {
            return parent::form($schema);
        }

        return ConsultaForm::configure($schema, after: [$this->cierreConsultaSection()], conSeguimiento: false);
    }

    protected function cierreConsultaSection(): Section
    {
        $record = $this->getRecord();
        $estado = $record->estado;
        $opciones = VerAgendado::opcionesMotivoCierre();

        if ($estado && ! array_key_exists($estado->value, $opciones)) {
            $opciones[$estado->value] = $estado->getLabel();
        }

        // La nota de cierre vive en la cita (citas.observacion_cierre): la
        // más reciente que la tenga, esté anulada o no.
        $nota = $record->citas()->whereNotNull('observacion_cierre')->where('observacion_cierre', '!=', '')
            ->orderByDesc('fecha')->orderByDesc('hora')->value('observacion_cierre');

        return Section::make('Cerrar consulta')
            ->columns(1)
            ->schema([
                Select::make('cierre_motivo')
                    ->label('Motivo')
                    ->options($opciones)
                    ->native(false)
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (Select $component) => $component->state($estado?->value))
                    ->disabled(),
                Textarea::make('cierre_nota')
                    ->label('Nota')
                    ->placeholder('Sin nota')
                    ->rows(3)
                    ->dehydrated(false)
                    ->afterStateHydrated(fn (Textarea $component) => $component->state($nota))
                    ->disabled(),
            ]);
    }

    /** Si se eligió "Agendar" al editar, ver mutateFormDataBeforeSave(). */
    protected bool $quiereAgendar = false;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data = ConsultaForm::resolverOrigen($data);

        // "Agendar" no se guarda directo: el estado Agendado solo lo deja
        // ConfirmarAgendarCitaAction, cuando la cita ya quedó realmente
        // creada. Si se eligió esta opción pero todavía no hay una cita
        // vigente, se deja el estado que ya tenía (se abre el modal de
        // Agendar en save(), ver abajo) — así, si el modal se cierra sin
        // guardar ninguna cita, la consulta simplemente queda como estaba,
        // sin quedar "Agendado" a medias.
        if ($data['estado'] === EstadoConsulta::Agendado->value
            && ! $this->getRecord()->citas()->where('anulada', false)->exists()) {
            $this->quiereAgendar = true;
            $data['estado'] = $this->getRecord()->estado->value;
        }

        return $data;
    }

    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        abort_unless(auth()->user()?->puede('editar'), 403);

        $this->quiereAgendar = false;

        parent::save($shouldRedirect, $shouldSendSavedNotification);

        $this->editando = false;

        if ($this->quiereAgendar) {
            $this->redirect($this->urlFicha().'?agendar=1');

            return;
        }

        // Recarga la ficha en vista normal (los botones del pie no se
        // actualizan solos, ver getFormActions()).
        $this->redirect($this->urlFicha());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('editarConsulta')
                ->label('Editar')
                ->icon('heroicon-o-pencil-square')
                ->color('warning')
                ->visible(fn () => ! $this->editando && auth()->user()?->puede('editar'))
                ->action(fn () => $this->redirect($this->urlFicha(editar: true))),
            // Insignia informativa (no clicable): señala de un vistazo si
            // esta consulta ya se convirtió en cliente ejecutivo (caso_id).
            Action::make('esClienteEjecutivo')
                ->label('Cliente Ejecutivo')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->disabled()
                ->visible(fn (Consulta $record) => $record->caso_id !== null),
            // Consulta abierta: formulario impreso con los datos de esta ficha
            // y las firmas del cliente y del abogado que inició sesión
            // (pdf.formulario-consulta). Cerrada: en su lugar, el informe de cierre.
            Action::make('imprimirFormularioConsulta')
                ->label('Imprimir formulario')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->visible(fn (Consulta $record) => ! $this->editando && $this->estaAbierta($record))
                ->action(fn (Consulta $record) => response()->streamDownload(
                    fn () => print (Pdf::loadView('pdf.formulario-consulta', [
                        'consulta' => $record->load(['caso.cliente', 'delito', 'atendidoPor']),
                        'abogado' => auth()->user()?->personal?->nombre_completo ?: auth()->user()?->name,
                    ])->output()),
                    "formulario-consulta-{$record->id}.pdf"
                )),
            Action::make('informeCierrePdf')
                ->label('Informe de cierre')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->visible(fn (Consulta $record) => ! $this->editando && ! $this->estaAbierta($record))
                ->action(fn (Consulta $record) => response()->streamDownload(
                    fn () => print (Pdf::loadView('pdf.informe-cierre-consulta', [
                        'consulta' => $record->load(['respuestas.personal', 'respuestas.delito', 'cerradoPor']),
                    ])->output()),
                    "informe-cierre-consulta-{$record->id}.pdf"
                )),
            AgendarCitaAction::make(),
            CerrarConsultaAction::make(),
            ReactivarConsultaAction::make(),
        ];
    }

    /**
     * En la vista normal todos los campos están deshabilitados (ver
     * ConsultaForm), así que no hay botones abajo (el informe de cierre está
     * arriba, en getHeaderActions()). En modo edición (ver
     * urlFicha()) se ofrecen "Guardar" y "Cancelar".
     *
     * Filament arma estos botones antes de ejecutar la acción del clic, así
     * que cambiar $this->editando en un clic no los actualiza: por eso
     * "Editar", "Cancelar" y "Guardar" recargan la ficha.
     */
    protected function getFormActions(): array
    {
        if ($this->editando) {
            return [
                $this->getSaveFormAction()->label('Guardar'),
                Action::make('cancelarEdicion')
                    ->label('Cancelar')
                    ->color('gray')
                    ->action(fn () => $this->redirect($this->urlFicha())),
            ];
        }

        return [];
    }

    protected function estaAbierta(Consulta $record): bool
    {
        return in_array($record->estado, EstadoConsulta::abiertos(), true);
    }

    /** Ficha de esta consulta; con $editar abre directo en modo edición. */
    protected function urlFicha(bool $editar = false): string
    {
        $url = $this->getResourceUrl('edit', ['record' => $this->getRecord()]);

        return $editar ? $url.'?editar=1' : $url;
    }
}
