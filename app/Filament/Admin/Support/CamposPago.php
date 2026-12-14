<?php

namespace App\Filament\Admin\Support;

use App\Models\Pago;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * Campos compartidos de un pago (tipo, formas de pago, cheque y banco) que
 * aparecen en todos los formularios donde se registra un pago.
 *
 * Cada forma de pago (efectivo, QR, cheque, transferencia) tiene su casilla;
 * al marcarla aparece al lado el monto pagado de esa forma (sin decimales).
 * Se pueden combinar varias: la suma debe dar el monto total del pago.
 */
class CamposPago
{
    /** Formas de pago (la clave "banco" es la transferencia bancaria). */
    public const FORMAS = [
        'efectivo' => 'Efectivo',
        'qr' => 'QR',
        'cheque' => 'Cheque',
        'banco' => 'Transferencia',
    ];

    /**
     * @param  (Closure(Get): mixed)|null  $total  monto total del pago (por defecto, el campo "monto" del formulario)
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    public static function components(bool $conTipo = true, ?Closure $total = null): array
    {
        $total ??= fn (Get $get) => $get('monto');
        $campos = [];

        if ($conTipo) {
            $campos[] = Select::make('tipo_pago')
                ->label('Tipo de pago')
                ->options([
                    'iguala' => 'Iguala profesional',
                    'anticipo' => 'Anticipo cliente',
                    'delegado' => 'Pago delegado (HIH)',
                    'a_cuenta' => 'A cuenta',
                ])
                ->default('a_cuenta')
                ->required()
                ->extraInputAttributes(['data-enter-nav' => 'true']);
        }

        $filas = [];

        foreach (self::FORMAS as $forma => $etiqueta) {
            $filas[] = Grid::make(2)->schema([
                Checkbox::make('fp_'.$forma)
                    ->label($etiqueta)
                    ->default($forma === 'efectivo')
                    ->live()
                    ->rule(fn (Get $get) => function (string $attribute, $value, Closure $fail) use ($get, $forma): void {
                        if ($forma === 'efectivo' && ! collect(array_keys(self::FORMAS))->contains(fn ($f) => (bool) $get('fp_'.$f))) {
                            $fail('Marca al menos una forma de pago.');
                        }
                    })
                    // Al marcarla se propone lo que falta para completar el total.
                    ->afterStateUpdated(function ($state, Get $get, Set $set) use ($forma, $total): void {
                        if (! $state || filled($get('monto_'.$forma))) {
                            return;
                        }

                        $falta = (int) round((float) $total($get)) - self::sumaMarcadas($get, except: $forma);
                        $set('monto_'.$forma, $falta > 0 ? $falta : null);
                    }),
                TextInput::make('monto_'.$forma)
                    ->hiddenLabel()
                    ->placeholder('Monto')
                    // Efectivo viene marcado: arranca con el total del pago.
                    ->default(fn (Get $get) => $forma === 'efectivo' && (int) round((float) $total($get)) > 0 ? (int) round((float) $total($get)) : null)
                    ->numeric()->integer()
                    ->prefix('Bs.')
                    ->minValue(1)
                    ->live(onBlur: true)
                    ->visible(fn (Get $get) => (bool) $get('fp_'.$forma))
                    // Con una sola forma marcada, si se deja vacío vale el total.
                    ->required(fn (Get $get) => (bool) $get('fp_'.$forma) && count(self::marcadas($get)) > 1)
                    ->validationAttribute('monto en '.mb_strtolower($etiqueta))
                    ->rule(fn (Get $get) => self::reglaSuma($get, $forma, $total))
                    ->extraInputAttributes(['data-enter-nav' => 'true']),
            ]);
        }

        return [
            ...$campos,
            Fieldset::make('Formas de pago')
                ->schema($filas)
                ->columns(1)
                ->columnSpanFull(),
            TextInput::make('nro_cheque')
                ->label('Cheque N°')
                ->maxLength(50)
                ->visible(fn (Get $get) => (bool) $get('fp_cheque'))
                ->extraInputAttributes(['data-enter-nav' => 'true']),
            TextInput::make('banco')
                ->label('Banco')
                ->maxLength(100)
                ->visible(fn (Get $get) => $get('fp_cheque') || $get('fp_banco'))
                ->extraInputAttributes(['data-enter-nav' => 'true']),
        ];
    }

    /**
     * Valores para llenar el formulario con un pago ya registrado ("Editar pago").
     *
     * @return array<string, mixed>
     */
    public static function llenar(Pago $pago): array
    {
        $datos = ['nro_cheque' => $pago->nro_cheque, 'banco' => $pago->banco];

        foreach (array_keys(self::FORMAS) as $forma) {
            $datos['fp_'.$forma] = false;
            $datos['monto_'.$forma] = null;
        }

        foreach ($pago->desgloseFormas() as $f) {
            $datos['fp_'.$f['forma']] = true;
            $datos['monto_'.$f['forma']] = (int) round($f['monto']);
        }

        return $datos;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function datos(array $data, ?string $tipoFijo = null, ?float $total = null): array
    {
        $total ??= (float) ($data['monto'] ?? 0);
        $formas = [];
        $marcadas = array_values(array_filter(array_keys(self::FORMAS), fn ($f) => ! empty($data['fp_'.$f])));

        // Una sola forma con el monto vacío: es por el total.
        if (count($marcadas) === 1 && (int) ($data['monto_'.$marcadas[0]] ?? 0) <= 0) {
            $data['monto_'.$marcadas[0]] = (int) round($total);
        }

        foreach (array_keys(self::FORMAS) as $forma) {
            if (! empty($data['fp_'.$forma]) && (int) ($data['monto_'.$forma] ?? 0) > 0) {
                $formas[] = ['forma' => $forma, 'monto' => (int) $data['monto_'.$forma]];
            }
        }

        // Compatibilidad con datos que traen una sola forma_pago.
        if ($formas === [] && filled($data['forma_pago'] ?? null)) {
            $formas[] = ['forma' => $data['forma_pago'], 'monto' => (int) round($total)];
        }

        $usa = fn (string $forma) => collect($formas)->contains('forma', $forma);

        return [
            'tipo_pago' => $tipoFijo ?? ($data['tipo_pago'] ?? 'a_cuenta'),
            'forma_pago' => count($formas) === 1 ? $formas[0]['forma'] : (count($formas) > 1 ? 'mixto' : 'efectivo'),
            'formas_pago' => $formas ?: null,
            'nro_cheque' => $usa('cheque') ? ($data['nro_cheque'] ?? null) : null,
            'banco' => $usa('cheque') || $usa('banco') ? ($data['banco'] ?? null) : null,
        ];
    }

    /**
     * Al cambiar el monto total del pago: si hay una sola forma marcada, su
     * monto pasa a ser el total (usar en el afterStateUpdated del monto).
     */
    public static function sincronizar(Get $get, Set $set, mixed $total): void
    {
        $marcadas = self::marcadas($get);

        if (count($marcadas) === 1) {
            $set('monto_'.$marcadas[0], (int) round((float) $total) ?: null);
        }
    }

    /** @return array<int, string> */
    private static function marcadas(Get $get): array
    {
        return array_values(array_filter(array_keys(self::FORMAS), fn ($f) => (bool) $get('fp_'.$f)));
    }

    private static function sumaMarcadas(Get $get, ?string $except = null): int
    {
        $suma = 0;

        foreach (array_keys(self::FORMAS) as $forma) {
            if ($forma !== $except && $get('fp_'.$forma)) {
                $suma += (int) $get('monto_'.$forma);
            }
        }

        return $suma;
    }

    /**
     * Al menos una forma marcada y la suma igual al total. El error se
     * muestra una sola vez, en el monto de la última forma marcada.
     */
    private static function reglaSuma(Get $get, string $forma, Closure $total): Closure
    {
        return function (string $attribute, $value, Closure $fail) use ($get, $forma, $total): void {
            $marcadas = self::marcadas($get);

            // Con una sola forma, si quedó vacía vale el total (ver datos()).
            if (end($marcadas) !== $forma || (count($marcadas) === 1 && blank($value))) {
                return;
            }

            $esperado = (int) round((float) $total($get));
            $suma = self::sumaMarcadas($get);

            if ($esperado > 0 && $suma !== $esperado) {
                $fail('La suma de las formas de pago (Bs. '.number_format($suma, 0).') debe ser igual al monto del pago (Bs. '.number_format($esperado, 0).').');
            }
        };
    }
}
