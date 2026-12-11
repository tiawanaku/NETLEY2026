<?php

namespace App\Filament\Admin\Resources\Citas\Schemas;

use App\Filament\Admin\Support\CampoHora;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CitaForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->inlineLabel()
            ->columns(1)
            ->components([
                Select::make('consulta_id')
                    ->label('Consulta relacionada')
                    ->relationship('consulta', 'nombres')
                    ->searchable(),
                Select::make('caso_id')
                    ->label('Caso relacionado')
                    ->relationship('caso', 'id')
                    ->searchable(),
                Select::make('personal')
                    ->label('Abogado(s) asignado(s)')
                    ->relationship('personal', 'nombres')
                    ->multiple()
                    ->searchable(),
                DatePicker::make('fecha')->required()->default(now()),
                \Filament\Schemas\Components\Grid::make(2)->schema([
                    CampoHora::make('hora')->label('Hora desde')->required()
                        ->rule(\App\Support\ChoqueCitas::regla(fn ($record) => $record?->getKey())),
                    CampoHora::make('hora_hasta')->label('Hora hasta')->rule(\App\Filament\Admin\Resources\Casos\Actions\CasoActions::reglaHoraHasta()),
                ]),
                TextInput::make('tipo'),
                TextInput::make('origen'),
                Textarea::make('detalle'),
            ]);
    }
}
