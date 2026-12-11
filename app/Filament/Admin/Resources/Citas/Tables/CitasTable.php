<?php

namespace App\Filament\Admin\Resources\Citas\Tables;

use App\Filament\Admin\Pages\AgendaCalendario;
use App\Filament\Admin\Support\FiltrosContacto;
use App\Models\Cita;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Agenda › Lista: las mismas citas del calendario y, como en el calendario,
 * al pulsar una fila (o "Ver") se abre su ficha — la del caso en la
 * pestaña Citas, o la de la consulta (ver AgendaCalendario::urlCita()) —,
 * no el formulario de la cita.
 */
class CitasTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['personal', 'consulta', 'caso.cliente']))
            ->recordUrl(fn (Cita $record): string => AgendaCalendario::urlCita($record))
            ->columns([
                TextColumn::make('fecha')->label('Fecha')->date('d/m/Y')->sortable(),
                TextColumn::make('hora')
                    ->label('Hora')
                    ->formatStateUsing(fn ($state, Cita $record) => $record->horario ?: '—'),
                TextColumn::make('nombre')
                    ->label('Nombre')
                    ->state(fn (Cita $record) => $record->caso?->cliente?->nombre_completo ?? $record->consulta?->nombre_completo ?? '—'),
                TextColumn::make('origen')
                    ->label('Tipo')
                    ->badge()
                    ->state(fn (Cita $record) => $record->caso_id ? 'Cliente ejecutivo' : 'Consulta')
                    ->color(fn (string $state) => $state === 'Consulta' ? 'gray' : 'info'),
                TextColumn::make('caso_id')->label('Caso')->formatStateUsing(fn ($state) => $state ? 'N° '.$state : '—')->placeholder('—'),
                TextColumn::make('personal.nombre_completo')->label('Abogado(s)')->listWithLineBreaks()->limitList(2)->placeholder('—'),
                TextColumn::make('detalle')->label('Nota')->limit(40)->placeholder('—'),
                TextColumn::make('estado')
                    ->label('Estado')
                    ->badge()
                    ->state(fn (Cita $record) => match (true) {
                        $record->anulada => 'Anulada',
                        $record->realizada => 'Realizada',
                        $record->confirmada => 'Confirmada',
                        default => 'Programada',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'Anulada' => 'danger',
                        'Realizada' => 'gray',
                        'Confirmada' => 'success',
                        default => 'warning',
                    }),
            ])
            ->defaultSort('fecha', 'desc')
            ->filters([
                SelectFilter::make('personal')
                    ->label('Abogado')
                    ->relationship('personal', 'nombres')
                    ->searchable(),
                // Datos de contacto de la consulta o del cliente del caso.
                ...FiltrosContacto::make(relacion: ['consulta', 'caso.cliente']),
            ])
            ->modifyUngroupedRecordActionsUsing(fn ($action) => $action->button())
            // Sin "Editar" ni "Anular" (a pedido): igual que en el calendario.
            ->recordActions([
                Action::make('ver')
                    ->label('Ver')
                    ->icon('heroicon-o-eye')
                    ->url(fn (Cita $record): string => AgendaCalendario::urlCita($record)),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()->visible(fn () => auth()->user()?->puede('eliminar')),
                ]),
            ]);
    }
}
