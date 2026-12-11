<?php

namespace App\Filament\Admin\Resources\Casos\RelationManagers;

use App\Filament\Admin\Resources\Casos\Actions\CasoActions;
use App\Filament\Admin\Support\AgendaPreview;
use App\Filament\Admin\Support\BloquearHorario;
use App\Models\BloqueoAgenda;
use App\Filament\Admin\Support\CampoHora;
use App\Models\Caso;
use App\Models\Cita;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pestaña "Citas" de la ficha del caso, en dos tablas (a pedido): esta,
 * "Citas pendientes" (de hoy en adelante y no anuladas, con el botón para
 * agendar una nueva), y CitasCerradasRelationManager (pasadas o anuladas).
 * Incluye las citas agendadas para el caso y las de su consulta de origen
 * (antes de ser cliente ejecutivo), y los horarios bloqueados en la agenda
 * del personal para este caso o su cliente (filas "Bloqueo", con id negativo).
 */
class CitasRelationManager extends RelationManager
{
    protected static string $relationship = 'citas';

    protected static ?string $title = 'Citas pendientes';

    /** true: pasadas o anuladas (CitasCerradasRelationManager). */
    protected static function cerradas(): bool
    {
        return false;
    }

    protected static string|\BackedEnum|null $icon = 'heroicon-o-calendar-days';

    /** Cita a resaltar: la que se eligió en el calendario de la Agenda (?cita=ID). */
    public ?int $citaResaltada = null;

    public function mount(): void
    {
        parent::mount();

        // La tabla carga en diferido (petición de Livewire aparte), así que el
        // ?cita= de la página llega en el Referer, no en la propia petición.
        $cita = request()->query('cita');

        if (! is_numeric($cita)) {
            parse_str((string) parse_url((string) request()->header('Referer'), PHP_URL_QUERY), $query);
            $cita = $query['cita'] ?? null;
        }

        $this->citaResaltada = is_numeric($cita) ? (int) $cita : null;
    }

    public function table(Table $table): Table
    {
        /** @var Caso $caso */
        $caso = $this->getOwnerRecord();
        $consultas = $caso->consultas()->pluck('id');

        return $table
            ->recordTitleAttribute('fecha')
            // Las del caso y las de la consulta con la que empezó (agrupadas
            // entre paréntesis para que el filtro pendientes/cerradas aplique a ambas).
            ->query(fn () => Cita::query()
                ->fromSub(static::citasYBloqueos($caso, $consultas), 'citas')
                ->where(fn (Builder $q) => static::cerradas()
                    ? $q->where('anulada', true)->orWhere('realizada', true)->orWhereDate('fecha', '<', today())
                    : $q->where('anulada', false)->where('realizada', false)->where(fn (Builder $q2) => $q2->whereNull('fecha')->orWhereDate('fecha', '>=', today())))
                ->with('personal'))
            ->columns([
                TextColumn::make('fecha')->label('Fecha')->date('d/m/Y')->sortable(),
                TextColumn::make('hora')
                    ->label('Hora')
                    ->formatStateUsing(fn ($state, Cita $record) => $record->horario ?: '—'),
                TextColumn::make('personal.nombre_completo')
                    ->label('Con')
                    ->state(fn (Cita $record) => $record->es_bloqueo
                        ? array_filter([$this->bloqueo($record)?->personal?->nombre_completo])
                        : $record->personal->pluck('nombre_completo')->all())
                    ->listWithLineBreaks()
                    ->placeholder('—'),
                TextColumn::make('detalle')
                    ->label('Nota')
                    ->formatStateUsing(fn ($state, Cita $record) => $record->es_bloqueo ? 'Horario bloqueado: '.$state : $state)
                    ->wrap()
                    ->limit(80)
                    ->placeholder('—'),
                // Cerradas: el motivo con que se canceló o anuló, o la observación de la realizada (última anotación).
                TextColumn::make('motivo')
                    ->label('Motivo')
                    ->wrap()
                    ->placeholder('—')
                    ->visible(static::cerradas())
                    ->state(fn (Cita $record) => $record->es_bloqueo ? $record->observaciones : (($record->anulada || $record->realizada) && preg_match('/— (?:Cancelada|Anulada|Realizada): (.*)$/u', (string) collect(explode("\n", (string) $record->observaciones))->filter()->last(), $m) ? $m[1] : null)),
                TextColumn::make('origen_cita')
                    ->label('Origen')
                    ->state(fn (Cita $record) => $record->es_bloqueo ? 'Bloqueo' : ($record->caso_id ? 'Caso' : 'Consulta'))
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Caso' => 'info',
                        'Bloqueo' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('estado_cita')
                    ->label('Estado')
                    ->state(fn (Cita $record) => match (true) {
                        $record->es_bloqueo && $record->anulada => 'Quitado',
                        (bool) $record->es_bloqueo => 'Bloqueado',
                        $record->anulada && self::fueCancelada($record) => 'Cancelada',
                        $record->anulada => 'Anulada',
                        $record->realizada,
                        $record->fecha?->isPast() && ! $record->fecha->isToday() => 'Realizada',
                        $record->confirmada => 'Confirmada',
                        default => 'Programada',
                    })
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Anulada', 'Quitado', 'Bloqueado' => 'danger',
                        'Cancelada' => 'danger',
                        'Realizada' => 'gray',
                        'Confirmada' => 'success',
                        default => 'warning',
                    }),
            ])
            ->recordClasses(fn (Cita $record) => (int) $record->getKey() === $this->citaResaltada ? 'netley-cita-resaltada' : null)
            // Pendientes: la más próxima primero. Cerradas: la más reciente primero.
            ->defaultSort('fecha', static::cerradas() ? 'desc' : 'asc')
            ->headerActions(static::cerradas() ? [] : [
                CasoActions::agendarCita()->label('Agendar nueva cita'),
            ])
            // Pendientes: "Acción" (reprogramar, cancelar o anular, cada una
            // con su motivo en observaciones) y luego imprimir su formulario.
            ->recordActions(static::cerradas() ? [] : [
                ActionGroup::make([
                    $this->marcarRealizada(),
                    $this->reprogramar(),
                    $this->cerrarCita('cancelar', 'Cancelar cita', 'Cancelada', 'heroicon-o-no-symbol', 'warning'),
                    $this->cerrarCita('anular', 'Anular cita', 'Anulada', 'heroicon-o-x-circle', 'danger'),
                    $this->quitarBloqueo(),
                ])
                    ->label('Acción')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->button()
                    ->size('sm')
                    ->color('gray'),
                $this->imprimirFormulario(),
                $this->imprimirDeclaracion(),
            ])
            ->emptyStateHeading(static::cerradas() ? 'No hay citas cerradas' : 'No hay citas pendientes')
            ->emptyStateDescription(static::cerradas() ? null : 'Agenda una con "Agendar nueva cita".');
    }

    /**
     * Citas del caso y de su consulta de origen, más los horarios bloqueados
     * (también los quitados) para este caso o, sin caso, para su cliente. Los
     * bloqueos van con las columnas de una cita: id negativo, hora_desde como
     * hora, el motivo como detalle, el motivo de quitado como observaciones y
     * "quitado" como anulada.
     */
    protected static function citasYBloqueos(Caso $caso, $consultas): \Illuminate\Database\Query\Builder
    {
        $columnas = Schema::getColumnListing('citas');
        $bloqueo = [
            'id' => DB::raw('-bloqueos_agenda.id as id'),
            'caso_id' => 'bloqueos_agenda.caso_id',
            'fecha' => 'bloqueos_agenda.fecha',
            'hora' => 'bloqueos_agenda.hora_desde as hora',
            'hora_hasta' => 'bloqueos_agenda.hora_hasta',
            'detalle' => 'bloqueos_agenda.motivo as detalle',
            'observaciones' => 'bloqueos_agenda.motivo_quitado as observaciones',
            'anulada' => DB::raw('(bloqueos_agenda.deleted_at is not null) as anulada'),
            'realizada' => DB::raw('0 as realizada'),
            'confirmada' => DB::raw('0 as confirmada'),
            'created_at' => 'bloqueos_agenda.created_at',
            'updated_at' => 'bloqueos_agenda.updated_at',
        ];

        $citas = DB::table('citas')
            ->select(array_map(fn ($c) => 'citas.'.$c, $columnas))
            ->addSelect(DB::raw('0 as es_bloqueo'))
            ->where(fn ($q) => $q->where('caso_id', $caso->getKey())->orWhereIn('consulta_id', $consultas));

        $bloqueos = DB::table('bloqueos_agenda')
            ->select(array_map(fn ($c) => $bloqueo[$c] ?? DB::raw('null as '.$c), $columnas))
            ->addSelect(DB::raw('1 as es_bloqueo'))
            ->where(fn ($q) => $q->where('bloqueos_agenda.caso_id', $caso->getKey())
                ->orWhere(fn ($q2) => $q2->whereNull('bloqueos_agenda.caso_id')->where('bloqueos_agenda.cliente_id', $caso->cliente_id ?: 0)));

        return $citas->unionAll($bloqueos);
    }

    /** El bloqueo de una fila "Bloqueo" (también si ya se quitó). */
    protected function bloqueo(Cita $record): ?BloqueoAgenda
    {
        return $record->es_bloqueo
            ? BloqueoAgenda::withTrashed()->with('personal')->find(-$record->getKey())
            : null;
    }

    /** Fila "Bloqueo": declaración jurada del abogado (como en el Calendario). */
    protected function imprimirDeclaracion(): Action
    {
        return Action::make('imprimirDeclaracionBloqueo')
            ->label('Imprimir')
            ->icon('heroicon-o-printer')
            ->button()
            ->size('sm')
            ->color('gray')
            ->visible(fn (Cita $record): bool => (bool) $record->es_bloqueo)
            ->action(fn (Cita $record) => BloquearHorario::descargarDeclaracion($this->bloqueo($record)));
    }

    /** Fila "Bloqueo" pendiente: quitarlo con su motivo (como en el Calendario). */
    protected function quitarBloqueo(): Action
    {
        return Action::make('quitarBloqueoCaso')
            ->label('Quitar bloqueo')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->visible(fn (Cita $record): bool => $record->es_bloqueo && ! $record->anulada
                && (bool) $this->bloqueo($record)?->puedeQuitar(auth()->user()))
            ->modalHeading('Quitar horario bloqueado')
            ->modalDescription('Escribe el motivo por el que se quita. Se podrán volver a agendar citas en ese horario.')
            ->modalSubmitActionLabel('Quitar')
            ->schema([
                Textarea::make('motivo_quitado')->label('Detalle')->required()->rows(3)->maxLength(1000),
            ])
            ->action(fn (Cita $record, array $data) => BloquearHorario::quitarConMotivo($this->bloqueo($record), $data['motivo_quitado']));
    }

    /** ¿La última anotación del historial es "Cancelada"? (si no, la cita está anulada). */
    protected static function fueCancelada(Cita $cita): bool
    {
        $ultima = collect(explode("\n", (string) $cita->observaciones))->filter()->last();

        return str_contains((string) $ultima, '— Cancelada:');
    }

    /**
     * Imprimir formulario: la ficha de agendamiento si la cita viene de una
     * consulta; si es del caso, la ficha de la cita del cliente ejecutivo.
     */
    protected function imprimirFormulario(): Action
    {
        return Action::make('imprimirFormulario')
            ->visible(fn (Cita $record): bool => ! $record->es_bloqueo)
            ->label('Imprimir')
            ->icon('heroicon-o-printer')
            ->button()
            ->size('sm')
            ->color('gray')
            ->action(function (Cita $record) {
                $consulta = $record->caso_id ? null : $record->consulta;

                $pdf = $consulta
                    ? Pdf::loadView('pdf.ficha-agendamiento', [
                        'consulta' => $consulta,
                        'citas' => $consulta->citas()->with('personal')->orderBy('fecha')->orderBy('hora')->get(),
                    ])
                    : Pdf::loadView('pdf.cita-caso', [
                        'cita' => $record->load('personal'),
                        'caso' => $this->getOwnerRecord()->loadMissing(['cliente', 'delito']),
                    ]);

                return response()->streamDownload(
                    fn () => print ($pdf->output()),
                    'formulario-cita-'.$record->fecha?->format('Y-m-d').'.pdf'
                );
            });
    }

    /** Cita realizada: pasa a "Citas cerradas" como Realizada, con una observación opcional. */
    protected function marcarRealizada(): Action
    {
        return Action::make('realizadaCita')
            ->visible(fn (Cita $record): bool => ! $record->es_bloqueo)
            ->label('Cita realizada')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->modalHeading('Cita realizada')
            ->modalDescription(fn (Cita $record): string => 'Cita del '.$record->fecha?->format('d/m/Y').($record->hora ? ' a las '.$record->horario : '').'.')
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Guardar')
            ->schema([
                Textarea::make('observacion')->label('Observación')->rows(3),
            ])
            ->action(function (Cita $record, array $data): void {
                $record->update([
                    'realizada' => true,
                    'observaciones' => filled($data['observacion'] ?? null)
                        ? $record->observacionesCon('Realizada', $data['observacion'])
                        : $record->observaciones,
                ]);

                Notification::make()->title('Cita realizada')->success()->send();
            });
    }

    /** Reprogramar: nueva fecha y hora (sin cruzarse con otra cita de sus abogados) y el motivo. */
    protected function reprogramar(): Action
    {
        return Action::make('reprogramarCita')
            ->visible(fn (Cita $record): bool => ! $record->es_bloqueo)
            ->label('Reprogramar cita')
            ->icon('heroicon-o-arrow-path')
            ->color('info')
            ->modalHeading('Reprogramar cita')
            ->modalWidth('3xl')
            ->modalSubmitActionLabel('Guardar')
            ->fillForm(fn (Cita $record): array => [
                'fecha' => $record->fecha,
                'hora' => $record->hora ? substr((string) $record->hora, 0, 5) : null,
                'hora_hasta' => $record->hora_hasta ? substr((string) $record->hora_hasta, 0, 5) : null,
            ])
            ->schema(fn (Cita $record): array => [
                Placeholder::make('agenda_personal')
                    ->label('Agenda (próximos 14 días)')
                    ->content(fn () => AgendaPreview::render($record->personal()->pluck('personal.id')->all()))
                    ->columnSpanFull(),
                // El id fijo lo usa agenda-preview.blade.php al hacer clic en un día.
                DatePicker::make('fecha')->label('Nueva fecha')->required()->extraInputAttributes(['id' => 'agendar-cita-fecha']),
                // Horario desde–hasta (citas del caso y de consultas).
                \Filament\Schemas\Components\Grid::make(2)->schema([
                    CampoHora::make('hora')->label('Nueva hora desde')->required(),
                    CampoHora::make('hora_hasta')->label('Nueva hora hasta')
                        ->required()
                        ->rule(\App\Filament\Admin\Resources\Casos\Actions\CasoActions::reglaHoraHasta()),
                ]),
                Textarea::make('motivo')->label('Motivo')->required()->rows(3)->columnSpanFull(),
            ])
            ->action(function (Cita $record, array $data, Action $action): void {
                $personal = $record->personal()->pluck('personal.id')->all();

                if ($motivo = \App\Support\ChoqueCitas::conflicto($personal, $data['fecha'], $data['hora'], $record->getKey(), $data['hora_hasta'] ?? null)) {
                    Notification::make()->title('Horario no disponible')->body($motivo)->danger()->persistent()->send();
                    $action->halt();
                }

                $record->update([
                    'fecha' => $data['fecha'],
                    'hora' => $data['hora'],
                    'hora_hasta' => $data['hora_hasta'] ?? null,
                    'observaciones' => $record->observacionesCon('Reprogramada', $data['motivo']),
                ]);

                Notification::make()->title('Cita reprogramada')->success()->send();
            });
    }

    /** Cancelar / Anular: la cita deja de estar vigente (pasa a "Citas cerradas") con su motivo. */
    protected function cerrarCita(string $nombre, string $titulo, string $estado, string $icono, string $color): Action
    {
        return Action::make($nombre.'Cita')
            ->visible(fn (Cita $record): bool => ! $record->es_bloqueo)
            ->label($titulo)
            ->icon($icono)
            ->color($color)
            ->modalHeading($titulo)
            ->modalDescription(fn (Cita $record): string => 'Cita del '.$record->fecha?->format('d/m/Y').($record->hora ? ' a las '.$record->horario : '').'.')
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Guardar')
            ->schema([
                Textarea::make('motivo')->label('Motivo')->required()->rows(3),
            ])
            ->action(function (Cita $record, array $data) use ($estado): void {
                $record->update([
                    'anulada' => true,
                    'observaciones' => $record->observacionesCon($estado, $data['motivo']),
                ]);

                Notification::make()->title('Cita '.mb_strtolower($estado))->success()->send();
            });
    }
}
