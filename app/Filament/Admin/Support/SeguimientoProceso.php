<?php

namespace App\Filament\Admin\Support;

use App\Enums\Rol;
use App\Models\ActuadoCaso;
use App\Models\Caso;
use App\Models\Personal;
use App\Models\SeguimientoCaso;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * "Seguimiento del proceso" (Datos judiciales del caso), en dos momentos:
 *
 * 1. Registrar actuados: fecha de registro (automática), etapa e instancia
 *    (automáticas, se pueden cambiar) y la lista de actuados a realizar
 *    (actuado, detalle, fecha, hora, alarma y responsable).
 * 2. Registrar actuados realizados: por cada actuado pendiente, lo que se
 *    hizo (fecha, hora, actuado, detalle, responsable) con "Pendiente" (el
 *    requerimiento sigue abierto) y "Alarma". Un actuado no informado sigue
 *    pendiente al día siguiente.
 *
 * La etapa del proceso no la puede cambiar una procuradora salvo que tenga
 * el privilegio "Cambiar la etapa del proceso" (ver Privilegios).
 */
class SeguimientoProceso
{
    public const ACTUADOS = [
        'Seguimiento', 'Notificación', 'Informe', 'Memorial', 'Fotocopias',
        'Audiencia', 'Resolución / decreto', 'Revisión de expediente', 'Reunión con el cliente',
        'Diligencia / trámite', 'Declaración', 'Pericia', 'Otro',
    ];

    public static function puedeCambiarEtapa(): bool
    {
        $user = auth()->user();

        return $user && (! $user->hasRole(Rol::Procurador) || $user->puede('cambiar_etapa'));
    }

    /** Responsable por defecto: el usuario actual (si es personal) o el primero del caso. */
    public static function personalPorDefecto(Caso $caso): ?int
    {
        return auth()->user()?->personal_id ?? $caso->personal()->value('personal.id');
    }

    /** @return array<int, string> Personal del caso primero, luego abogados y procuradoras. */
    public static function opcionesPersonal(Caso $caso): array
    {
        $nombre = fn (Personal $p) => [$p->id => $p->nombre_completo];

        return $caso->personal()->get()->mapWithKeys($nombre)
            ->union(Personal::query()->whereIn('profesion', ['Abogado', 'Procurador', 'Procuradora'])->orderBy('nombres')->get()->mapWithKeys($nombre))
            ->union(($propio = auth()->user()?->personal) ? [$propio->id => $propio->nombre_completo] : [])
            ->all();
    }

    public static function ultimo(Caso $caso): ?SeguimientoCaso
    {
        return $caso->seguimientos()->orderByDesc('fecha_seguimiento')->orderByDesc('id')->first();
    }

    /** Instancias del caso (Juzgado…, Fiscalía…, otras) más "Otros". */
    public static function opcionesInstancia(Caso $caso): array
    {
        return EtapasProceso::instancias($caso) + ['Otros' => 'Otros'];
    }

    public static function instanciaPorDefecto(Caso $caso): ?string
    {
        $opciones = self::opcionesInstancia($caso);
        $ultima = self::ultimo($caso)?->instancia;

        return $ultima && isset($opciones[$ultima]) ? $ultima : array_key_first($opciones);
    }

    /** Fecha de registro (automática), etapa e instancia. */
    public static function camposCabecera(Caso $caso, bool $conInstancia = true): Grid
    {
        $ultimo = self::ultimo($caso);

        return Grid::make(['default' => 1, 'md' => $conInstancia ? 3 : 2])->schema(array_values(array_filter([
            DatePicker::make('fecha_seguimiento')
                ->label('Fecha de registro')
                ->default(now()->toDateString())
                ->disabled()
                ->dehydrated()
                ->required(),
            Select::make('etapa_proceso')
                ->label('Etapa del proceso')
                ->options(fn () => EtapasProceso::opciones($caso))
                ->default($ultimo?->etapa_proceso)
                ->searchable()
                ->disabled(! self::puedeCambiarEtapa())
                ->helperText(self::puedeCambiarEtapa() ? null : 'Para cambiar la etapa pide permiso a administración.'),
            $conInstancia ? Select::make('instancia')
                ->label('Instancia')
                ->options(fn () => self::opcionesInstancia($caso))
                ->default(fn () => self::instanciaPorDefecto($caso))
                ->required()
                ->searchable() : null,
        ])));
    }

    protected static function selectActuado(string $nombre = 'tipo'): Select
    {
        return Select::make($nombre)->options(array_combine(self::ACTUADOS, self::ACTUADOS))->required()->native(false);
    }

    protected static function selectResponsable(Caso $caso): Select
    {
        return Select::make('personal_id')
            ->options(fn () => self::opcionesPersonal($caso))
            ->default(fn () => self::personalPorDefecto($caso))
            ->searchable()
            ->required();
    }

    /** Formulario "Registrar actuados" (actuados a realizar). */
    public static function formularioSeguimiento(Caso $caso): array
    {
        return [
            self::camposCabecera($caso),
            Placeholder::make('actuados_titulo')
                ->hiddenLabel()
                ->content(new HtmlString('<strong>Actuados a realizar</strong>')),
            Repeater::make('actuados')
                ->hiddenLabel()
                ->table([
                    TableColumn::make('Actuado')->markAsRequired()->width('11rem'),
                    TableColumn::make('Detalle'),
                    TableColumn::make('Fecha')->width('10rem'),
                    TableColumn::make('Hora')->width('7rem'),
                    TableColumn::make('Alarma')->width('5rem'),
                    TableColumn::make('Responsable')->markAsRequired()->width('13rem'),
                ])
                ->schema([
                    self::selectActuado(),
                    TextInput::make('detalle')->maxLength(500),
                    DatePicker::make('fecha'),
                    TimePicker::make('hora')->seconds(false),
                    Toggle::make('alarma')->onColor('danger'),
                    self::selectResponsable($caso),
                ])
                ->default(fn () => [['tipo' => 'Seguimiento', 'detalle' => null, 'alarma' => false, 'personal_id' => self::personalPorDefecto($caso)]])
                ->minItems(1)
                ->itemNumbers()
                ->reorderable(false)
                ->addActionLabel('Agregar otro actuado +')
                ->columnSpanFull(),
        ];
    }

    /** Formulario "Registrar actuados realizados" (informe). */
    public static function formularioInforme(Caso $caso): array
    {
        return [
            self::camposCabecera($caso, conInstancia: false),
            Placeholder::make('actuados_titulo')
                ->hiddenLabel()
                ->content(new HtmlString('<strong>Actuados realizados</strong> <span style="color:rgb(107 114 128);font-size:.85em;">· cada fila es un actuado pendiente: anota qué se hizo. Marca "Pendiente" si hay que volver a hacerlo (pasa a Requerimientos pendientes) y "Alarma" para recordarlo. Quitar una fila solo la deja sin informar hoy.</span>')),
            Repeater::make('actuados')
                ->hiddenLabel()
                ->table([
                    TableColumn::make('Solicitado')->width('13rem'),
                    TableColumn::make('Fecha')->markAsRequired()->width('9.5rem'),
                    TableColumn::make('Hora')->width('6.5rem'),
                    TableColumn::make('Actuado')->markAsRequired()->width('10rem'),
                    TableColumn::make('Detalle')->markAsRequired(),
                    TableColumn::make('Responsable')->markAsRequired()->width('11rem'),
                    TableColumn::make('Pendiente')->width('5.5rem'),
                    TableColumn::make('Alarma')->width('5rem'),
                ])
                ->schema([
                    Hidden::make('origen_id'),
                    Textarea::make('solicitado')->rows(2)->disabled()->dehydrated(false)->placeholder('Nuevo (no estaba solicitado)'),
                    DatePicker::make('fecha')->default(now()->toDateString())->required(),
                    TimePicker::make('hora')->seconds(false),
                    self::selectActuado(),
                    TextInput::make('detalle')->required()->maxLength(500),
                    self::selectResponsable($caso),
                    Toggle::make('pendiente')->onColor('warning'),
                    Toggle::make('alarma')->onColor('danger'),
                ])
                ->default([])
                ->itemNumbers()
                ->reorderable(false)
                ->addActionLabel('Agregar actuado realizado no solicitado +')
                ->columnSpanFull(),
        ];
    }

    /**
     * Precarga del informe: fecha, etapa automáticas (fillForm() reemplaza
     * los default() de los campos) y una fila por actuado pendiente.
     */
    public static function datosInforme(Caso $caso): array
    {
        return [
            'fecha_seguimiento' => now()->toDateString(),
            'etapa_proceso' => self::ultimo($caso)?->etapa_proceso,
            'actuados' => self::pendientesParaInforme($caso),
        ];
    }

    /** Una fila de informe por actuado pendiente (con su solicitado como referencia). */
    public static function pendientesParaInforme(Caso $caso): array
    {
        return $caso->actuados()->pendientes()->with(['personal', 'informes'])
            ->orderByRaw('fecha is null')->orderBy('fecha')->orderBy('hora')->orderBy('id')->get()
            ->map(fn (ActuadoCaso $a) => [
                'origen_id' => $a->id,
                'solicitado' => collect([
                    trim(($a->cuando ? $a->cuando.' · ' : '').$a->tipo.($a->instancia ? ' ('.$a->instancia.')' : '')),
                    $a->detalle,
                    $a->informes->last()?->pendiente ? 'Último informe: '.$a->informes->last()->detalle : null,
                ])->filter()->join("\n"),
                'fecha' => now()->toDateString(),
                'hora' => null,
                'tipo' => $a->tipo,
                'detalle' => null,
                'personal_id' => $a->personal_id ?? self::personalPorDefecto($caso),
                'pendiente' => false,
                'alarma' => false,
            ])->values()->all();
    }

    /** Datos comunes del registro (la etapa bloqueada conserva la anterior). */
    protected static function datosRegistro(Caso $caso, array $data, string $tipo): array
    {
        $personal = auth()->user()?->personal;

        return [
            'tipo_registro' => $tipo,
            'fecha_seguimiento' => $data['fecha_seguimiento'] ?? now(),
            'personal_id' => $personal?->id,
            'responsable' => $personal ? mb_substr($personal->nombre_completo, 0, 100) : mb_substr((string) auth()->user()?->name, 0, 100),
            'etapa_proceso' => array_key_exists('etapa_proceso', $data) ? $data['etapa_proceso'] : self::ultimo($caso)?->etapa_proceso,
            'instancia' => $data['instancia'] ?? null,
            'tipo_actuacion' => $tipo === 'informe' ? 'Informe' : 'Seguimiento',
        ];
    }

    protected static function datosActuado(array $fila): array
    {
        return [
            'tipo' => $fila['tipo'],
            'detalle' => filled($fila['detalle'] ?? null) ? trim($fila['detalle']) : null,
            'fecha' => ($fila['fecha'] ?? null) ?: null,
            'hora' => ($fila['hora'] ?? null) ?: null,
            'alarma' => (bool) ($fila['alarma'] ?? false),
            'personal_id' => filled($fila['personal_id'] ?? null) ? (int) $fila['personal_id'] : null,
        ];
    }

    /** Texto para la cronología y el portal del cliente (observaciones). */
    protected static function resumen(string $titulo, iterable $actuados): string
    {
        $lineas = collect($actuados)->map(fn ($a) => '• '.$a['tipo'].(filled($a['detalle'] ?? null) ? ': '.$a['detalle'] : '')
            .(! empty($a['pendiente']) ? ' (pendiente)' : ''));

        return $lineas->isEmpty() ? $titulo : $titulo."\n".$lineas->join("\n");
    }

    public static function guardarSeguimiento(Caso $caso, array $data): SeguimientoCaso
    {
        return DB::transaction(function () use ($caso, $data) {
            $filas = array_values(array_filter($data['actuados'] ?? [], fn ($f) => filled($f['tipo'] ?? null)));

            $registro = $caso->seguimientos()->create([
                ...self::datosRegistro($caso, $data, 'seguimiento'),
                'observaciones' => self::resumen('Actuados a realizar:', $filas),
            ]);

            foreach ($filas as $fila) {
                $registro->actuados()->create([
                    'caso_id' => $caso->id,
                    'instancia' => $data['instancia'] ?? null,
                    ...self::datosActuado($fila),
                ]);
            }

            return $registro;
        });
    }

    public static function guardarInforme(Caso $caso, array $data): SeguimientoCaso
    {
        return DB::transaction(function () use ($caso, $data) {
            $filas = array_values(array_filter($data['actuados'] ?? [], fn ($f) => filled($f['tipo'] ?? null)));

            $informe = $caso->seguimientos()->create([
                ...self::datosRegistro($caso, $data, 'informe'),
                'instancia' => null,
            ]);

            foreach ($filas as $fila) {
                $pendiente = (bool) ($fila['pendiente'] ?? false);
                $origen = filled($fila['origen_id'] ?? null) ? $caso->actuados()->solicitados()->find($fila['origen_id']) : null;

                // Realizado sin haber estado solicitado: se crea también su solicitado.
                $origen ??= $caso->actuados()->create([
                    'seguimiento_id' => $informe->id,
                    'instancia' => EtapasProceso::instanciaVigente($caso) ?? 'Otros',
                    ...self::datosActuado($fila),
                    'alarma' => false,
                ]);

                $caso->actuados()->create([
                    ...self::datosActuado($fila),
                    'seguimiento_id' => $informe->id,
                    'origen_id' => $origen->id,
                    'instancia' => $origen->instancia,
                    'pendiente' => $pendiente,
                    'concluido' => ! $pendiente,
                    'concluido_at' => $pendiente ? null : now(),
                ]);

                $origen->update([
                    'concluido' => ! $pendiente,
                    'concluido_at' => $pendiente ? null : now(),
                    'informe_id' => $pendiente ? null : $informe->id,
                ]);
            }

            $informe->update(['observaciones' => self::resumen('Actuados realizados:', $filas)]);

            return $informe;
        });
    }

    /**
     * Requerimiento pendiente con su último informe, para la ficha
     * "Requerimientos pendientes" y la lista "Ver actuados a realizar".
     */
    public static function textoUltimoInforme(ActuadoCaso $solicitado): ?string
    {
        $ultimo = $solicitado->relationLoaded('informes') ? $solicitado->informes->last() : $solicitado->informes()->get()->last();

        return $ultimo ? ($ultimo->fecha?->format('d/m/Y') ?? '').' · '.$ultimo->detalle : null;
    }
}
