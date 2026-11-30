<?php

namespace App\Filament\Admin\Resources\Clientes\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PagosRelationManager extends RelationManager
{
    protected static string $relationship = 'pagos';

    protected static ?string $title = 'Pagos';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('nro_recibo')
            // Un abogado solo ve los pagos de sus casos.
            ->modifyQueryUsing(fn ($query) => \App\Support\AlcancePersonal::delCasoDelAbogado($query))
            ->columns([
                TextColumn::make('nro_recibo')->label('Recibo #'),
                TextColumn::make('caso_id')->label('Caso #'),
                TextColumn::make('nro_cuota')->label('Cuota #'),
                TextColumn::make('monto')->money('BOB', decimalPlaces: 0),
                TextColumn::make('fecha_pago')->date(),
                TextColumn::make('registrado_por'),
            ])
            ->defaultSort('fecha_pago', 'desc');
    }
}
