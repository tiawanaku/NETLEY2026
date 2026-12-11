<?php

namespace App\Filament\Admin\Resources\Casos\RelationManagers;

use App\Filament\Admin\Resources\Casos\Actions\CasoActions;
use App\Filament\Admin\Support\AgendaPreview;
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

/**
 * Pestaña "Citas" de la ficha del caso, en dos tablas (a pedido): esta,
 * "Citas pendientes" (de hoy en adelante y no anuladas, con el botón para
 * agendar una nueva), y CitasCerradasRelationManager (pasadas o anuladas).
 * Incluye las citas agendadas para el caso y las de su consulta de origen
 * (antes de ser cliente ejecutivo).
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
                ->where(fn (Builder $q) => $q->where('caso_id', $caso->getKey())->orWhereIn('consulta_id', $consultas))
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
                    ->listWithLineBreaks()
                    ->placeholder('—'),
                TextColumn::make('detalle')->label('Nota')->wrap()->limit(80)->placeholder('—'),
                // Cerradas: el motivo con que se canceló o anuló, o la observación de la realizada (última anotación).
                TextColumn::make('motivo')
                    ->label('Motivo')
                    ->wrap()
                    ->placeholder('—')
                    ->visible(static::cerradas())
                    ->state(fn (Cita $record) => ($record->anulada || $record->realizada) && preg_match('/— (?:Cancelada|Anulada|Realizada): (.*)$/u', (string) collect(explode("\n", (string) $record->observaciones))->filter()->last(), $m) ? $m[1] : null),
                TextColumn::make('origen_cita')
                    ->label('Origen')
                    ->state(fn (Cita $record) => $record->caso_id ? 'Caso' : 'Consulta')
                    ->badge()
                    ->color(fn (string $state) => $state === 'Caso' ? 'info' : 'gray'),
                TextColumn::make('estado_cita')
                    ->label('Estado')
                    ->state(fn (Cita $record) => match (true) {
                        $record->anulada && self::fueCancelada($record) => 'Cancelada',
                        $record->anulada => 'Anulada',
                        $record->realizada,
                        $record->fecha?->isPast() && ! $record->fecha->isToday() => 'Realizada',
                        $record->confirmada => 'Confirmada',
                        default => 'Programada',
                    })
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Anulada' => 'danger',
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
            // Pendientes: imprimir su formulario y "Acción" (reprogramar,
            // cancelar o anular, cada una con su motivo en observaciones).
            ->recordActions(static::cerradas() ? [] : [
                $this->imprimirFormulario(),
                ActionGroup::make([
                    $this->marcarRealizada(),
                    $this->reprogramar(),
                    $this->cerrarCita('cancelar', 'Cancelar cita', 'Cancelada', 'heroicon-o-no-symbol', 'warning'),
                    $this->cerrarCita('anular', 'Anular cita', 'Anulada', 'heroicon-o-x-circle', 'danger'),
                ])
                    ->label('Acción')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->button()
                    ->size('sm')
                    ->color('gray'),
            ])
            ->emptyStateHeading(static::cerradas() ? 'No hay citas cerradas' : 'No hay citas pendientes')
            ->emptyStateDescription(static::cerradas() ? null : 'Agenda una con "Agendar nueva cita".');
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
                // Citas del cliente ejecutivo: horario desde–hasta.
                \Filament\Schemas\Components\Grid::make(2)->schema([
                    CampoHora::make('hora')->label($record->caso_id ? 'Nueva hora desde' : 'Nueva hora')->required(),
                    CampoHora::make('hora_hasta')->label('Nueva hora hasta')
                        ->required()
                        ->visible((bool) $record->caso_id)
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
                    'hora_hasta' => $record->caso_id ? ($data['hora_hasta'] ?? null) : $record->hora_hasta,
                    'observaciones' => $record->observacionesCon('Reprogramada', $data['motivo']),
                ]);

                Notification::make()->title('Cita reprogramada')->success()->send();
            });
    }

    /** Cancelar / Anular: la cita deja de estar vigente (pasa a "Citas cerradas") con su motivo. */
    protected function cerrarCita(string $nombre, string $titulo, string $estado, string $icono, string $color): Action
    {
        return Action::make($nombre.'Cita')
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
