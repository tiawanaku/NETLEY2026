<?php

namespace App\Filament\Admin\Resources\Casos\RelationManagers;

use App\Filament\Admin\Resources\Casos\Actions\CasoActions;
use App\Models\Caso;
use App\Models\Cita;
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
                    ? $q->where('anulada', true)->orWhereDate('fecha', '<', today())
                    : $q->where('anulada', false)->where(fn (Builder $q2) => $q2->whereNull('fecha')->orWhereDate('fecha', '>=', today())))
                ->with('personal'))
            ->columns([
                TextColumn::make('fecha')->label('Fecha')->date('d/m/Y')->sortable(),
                TextColumn::make('hora')
                    ->label('Hora')
                    ->formatStateUsing(fn ($state) => $state ? substr((string) $state, 0, 5) : '—'),
                TextColumn::make('personal.nombre_completo')
                    ->label('Con')
                    ->listWithLineBreaks()
                    ->placeholder('—'),
                TextColumn::make('detalle')->label('Nota')->wrap()->limit(80)->placeholder('—'),
                TextColumn::make('origen_cita')
                    ->label('Origen')
                    ->state(fn (Cita $record) => $record->caso_id ? 'Caso' : 'Consulta')
                    ->badge()
                    ->color(fn (string $state) => $state === 'Caso' ? 'info' : 'gray'),
                TextColumn::make('estado_cita')
                    ->label('Estado')
                    ->state(fn (Cita $record) => match (true) {
                        $record->anulada => 'Anulada',
                        $record->fecha?->isPast() && ! $record->fecha->isToday() => 'Realizada',
                        $record->confirmada => 'Confirmada',
                        default => 'Programada',
                    })
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'Anulada' => 'danger',
                        'Realizada' => 'gray',
                        'Confirmada' => 'success',
                        default => 'warning',
                    }),
            ])
            // Pendientes: la más próxima primero. Cerradas: la más reciente primero.
            ->defaultSort('fecha', static::cerradas() ? 'desc' : 'asc')
            ->headerActions(static::cerradas() ? [] : [
                CasoActions::agendarCita()->label('Agendar nueva cita'),
            ])
            ->emptyStateHeading(static::cerradas() ? 'No hay citas cerradas' : 'No hay citas pendientes')
            ->emptyStateDescription(static::cerradas() ? null : 'Agenda una con "Agendar nueva cita".');
    }
}
