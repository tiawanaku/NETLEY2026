<?php

namespace App\Filament\Admin\Support;

use App\Models\DocumentoCliente;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Numeración de fojas de los documentos del caso (Documentos › Añadir
 * documentos): un documento puede pertenecer o no a las fojas; si
 * pertenece, se indica el cuaderno (Ministerio Público / Juzgado) y las
 * fojas que abarca (Fs. desde – hasta, una o varias páginas).
 *
 * No se puede registrar una foja si faltan las anteriores de ese cuaderno
 * (ej. Fs. 10 sin las Fs. 1 a 9), ni repetir fojas ya registradas.
 */
class FojasDocumento
{
    /** Campos del formulario (dentro de la fila de cada documento). */
    public static function campos(int $casoId): Grid
    {
        $conFojas = fn (Get $get): bool => (bool) $get('en_fojas');

        return Grid::make(['default' => 1, 'sm' => 4])
            ->schema([
                Toggle::make('en_fojas')
                    ->label('Pertenece a las fojas')
                    ->inline(false)
                    ->live()
                    ->dehydrated(false),
                Select::make('fojas_lista')
                    ->label('Lista')
                    ->options(DocumentoCliente::LISTAS_FOJAS)
                    ->native(false)
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set) use ($casoId): void {
                        if ($state) {
                            $set('fojas_desde', DocumentoCliente::ultimaFoja($casoId, $state) + 1);
                        }
                    })
                    ->visible($conFojas)
                    ->required($conFojas),
                TextInput::make('fojas_desde')
                    ->label('Fs. desde')
                    ->numeric()->integer()->minValue(1)
                    ->visible($conFojas)
                    ->required($conFojas),
                TextInput::make('fojas_hasta')
                    ->label('Fs. hasta')
                    ->helperText('Vacío: una sola foja')
                    ->numeric()->integer()->minValue(1)
                    ->visible($conFojas),
            ])
            ->columnSpanFull();
    }

    /**
     * Valida un lote de documentos nuevos (o uno editado, $exceptoId) de un
     * caso. Devuelve el mensaje de error o null si está bien.
     *
     * @param  array<int, array{fojas_lista: string, fojas_desde: int, fojas_hasta: int, nombre?: string}>  $nuevos
     */
    public static function validar(int $casoId, array $nuevos, ?int $exceptoId = null): ?string
    {
        foreach (collect($nuevos)->groupBy('fojas_lista') as $lista => $grupo) {
            $existentes = DocumentoCliente::query()
                ->where('caso_id', $casoId)->where('fojas_lista', $lista)
                ->when($exceptoId, fn ($q) => $q->whereKeyNot($exceptoId))
                ->whereNotNull('fojas_desde')
                ->get(['fojas_desde', 'fojas_hasta'])
                ->map(fn ($d) => [(int) $d->fojas_desde, (int) ($d->fojas_hasta ?: $d->fojas_desde)])
                ->all();

            $cuaderno = DocumentoCliente::LISTAS_FOJAS[$lista] ?? $lista;

            // En orden: cada uno debe empezar justo donde lo anterior está completo.
            foreach ($grupo->sortBy('fojas_desde') as $doc) {
                [$desde, $hasta] = [(int) $doc['fojas_desde'], (int) $doc['fojas_hasta']];
                $nombre = filled($doc['nombre'] ?? null) ? ' ('.$doc['nombre'].')' : '';

                if ($hasta < $desde) {
                    return "Fs. hasta no puede ser menor que Fs. desde{$nombre}.";
                }

                foreach ($existentes as [$d, $h]) {
                    if ($desde <= $h && $hasta >= $d) {
                        return "Las Fs. {$desde}".($hasta !== $desde ? " a {$hasta}" : '')." del cuaderno {$cuaderno} ya están registradas (Fs. {$d}".($h !== $d ? " a {$h}" : '')."){$nombre}.";
                    }
                }

                $faltan = self::faltantes($existentes, $desde - 1);

                if ($faltan !== null) {
                    return "No se puede registrar Fs. {$desde}{$nombre}: en el cuaderno {$cuaderno} faltan subir las Fs. {$faltan}.";
                }

                $existentes[] = [$desde, $hasta];
            }
        }

        return null;
    }

    /** Fojas que faltan entre 1 y $hasta ("3 a 9"), o null si están todas. */
    protected static function faltantes(array $rangos, int $hasta): ?string
    {
        if ($hasta < 1) {
            return null;
        }

        usort($rangos, fn ($a, $b) => $a[0] <=> $b[0]);
        $siguiente = 1;

        foreach ($rangos as [$d, $h]) {
            if ($d > $siguiente) {
                break;
            }

            $siguiente = max($siguiente, $h + 1);
        }

        if ($siguiente > $hasta) {
            return null;
        }

        return $siguiente === $hasta ? (string) $siguiente : $siguiente.' a '.$hasta;
    }

    /** Datos a guardar en el documento (null en todo si no pertenece a las fojas). */
    public static function datos(array $fila): array
    {
        if (blank($fila['fojas_lista'] ?? null) || blank($fila['fojas_desde'] ?? null)) {
            return ['fojas_lista' => null, 'fojas_desde' => null, 'fojas_hasta' => null];
        }

        $desde = (int) $fila['fojas_desde'];

        return [
            'fojas_lista' => $fila['fojas_lista'],
            'fojas_desde' => $desde,
            'fojas_hasta' => filled($fila['fojas_hasta'] ?? null) ? (int) $fila['fojas_hasta'] : $desde,
        ];
    }
}
