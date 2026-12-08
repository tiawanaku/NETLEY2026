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
use Filament\Schemas\Components\Utilities\Get;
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
    /**
     * Marcas de la navegación con Enter (resources/js/filament/enter-navigation.js):
     * Enter salta al siguiente campo vacío y, al final, al botón Guardar.
     */
    protected const ENTER_CAMPO = ['data-enter-nav' => 'true'];

    protected const ENTER_SELECT = ['data-enter-nav-field' => 'true'];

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
                ->extraAttributes(self::ENTER_SELECT)
                ->disabled(! self::puedeCambiarEtapa())
                ->helperText(self::puedeCambiarEtapa() ? null : 'Para cambiar la etapa pide permiso a administración.'),
            $conInstancia ? Select::make('instancia')
                ->label('Instancia')
                ->options(fn () => self::opcionesInstancia($caso))
                ->default(fn () => self::instanciaPorDefecto($caso))
                ->required()
                ->extraAttributes(self::ENTER_SELECT)
                ->searchable() : null,
        ])));
    }

    protected static function selectActuado(string $nombre = 'tipo'): Select
    {
        return Select::make($nombre)->options(array_combine(self::ACTUADOS, self::ACTUADOS))->required()->native(false)
            ->extraAttributes(self::ENTER_SELECT);
    }

    protected static function selectResponsable(Caso $caso): Select
    {
        return Select::make('personal_id')
            ->options(fn () => self::opcionesPersonal($caso))
            ->default(fn () => self::personalPorDefecto($caso))
            ->searchable()
            ->extraAttributes(self::ENTER_SELECT)
            ->required();
    }

    /**
     * Ventana "Registrar actuados" completa: cliente al principio, el
     * formulario, Guardar con confirmación (Sí / No) y, al cerrar (X,
     * Cancelar, clic fuera o Escape), pregunta antes. La usan la ficha del
     * caso (SeguimientosRelationManager) y Seguimiento › Registrar actuados
     * (SeguimientoDiario), que la abre sobre la misma lista.
     *
     * @param  \Closure(array): ?Caso  $caso  el caso, a partir de los argumentos de la acción
     * @param  \Closure(array): void  $despues  después de guardar
     */
    public static function accionRegistrarActuados(\Filament\Actions\Action $accion, \Closure $caso, \Closure $despues): \Filament\Actions\Action
    {
        return $accion
            ->modalHeading('Registrar actuados')
            ->modalWidth(\Filament\Support\Enums\Width::SevenExtraLarge)
            // Enter pasa campo por campo aunque el campo ya esté lleno
            // (ver data-enter-todos en resources/js/filament/enter-navigation.js).
            ->extraModalWindowAttributes(['data-enter-todos' => 'true'])
            ->schema(function (array $arguments) use ($caso) {
                $c = $caso($arguments);

                if (! $c) {
                    return [];
                }

                return [
                    // Al principio: ID y nombre del cliente (y N° de caso).
                    self::cabeceraCliente($c),

                    ...self::formularioSeguimiento($c),
                    \Filament\Schemas\Components\View::make('filament.admin.casos.confirmar-guardar')
                        ->viewData([
                            'mensaje' => '¿Guardar los actuados registrados?',
                            'mensajeCancelar' => '¿Cancelar el registro de actuados? Lo que llenaste no se guardará.',
                        ]),
                ];
            })
            // Cerrar pregunta antes (ver casos/confirmar-guardar.blade.php).
            ->closeModalByClickingAway(false)
            ->closeModalByEscaping(false)
            // El parámetro debe llamarse $action (el botón Cancelar); con otro
            // nombre Filament inyecta la acción principal y en lugar de
            // "Cancelar" aparecía un segundo botón "Registrar actuados".
            ->modalCancelAction(fn (\Filament\Actions\Action $action) => $action->extraAttributes(['data-confirmar-cancelar' => 'true']))
            ->modalCancelActionLabel('Cancelar')
            // Guardar pide confirmación; "Sí" envía el formulario. Con Enter
            // los campos avanzan hasta Guardar y otro Enter confirma.
            ->modalSubmitAction(false)
            ->extraModalFooterActions([
                \Filament\Actions\Action::make('guardarConConfirmacion')
                    ->label('Guardar')
                    ->color('primary')
                    ->extraAttributes(['data-enter-submit' => 'true'])
                    ->alpineClickHandler("\$dispatch('netley-confirmar-guardar')"),
            ])
            ->action(function (array $data, array $arguments) use ($caso, $despues): void {
                $c = $caso($arguments);

                if (! $c) {
                    \Filament\Notifications\Notification::make()->title('No se encontró el caso')->danger()->send();

                    return;
                }

                self::guardarSeguimiento($c, $data);
                \Filament\Notifications\Notification::make()->title('Actuados registrados')->success()->send();
                $despues($arguments);
            });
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
                    TextInput::make('detalle')->maxLength(500)->extraInputAttributes(self::ENTER_CAMPO),
                    DatePicker::make('fecha')->default(fn () => today()->toDateString())->extraInputAttributes(self::ENTER_CAMPO),
                    // Hora escrita HH:MM (24 h): el selector del navegador cortaba los minutos en esta columna.
                    CampoHora::make('hora')->default(fn () => now()->format('H:i')),
                    Toggle::make('alarma')->onColor('danger'),
                    self::selectResponsable($caso),
                ])
                ->default(fn () => [['tipo' => 'Seguimiento', 'detalle' => null, 'fecha' => today()->toDateString(), 'hora' => now()->format('H:i'), 'alarma' => false, 'personal_id' => self::personalPorDefecto($caso)]])
                ->minItems(1)
                ->itemNumbers()
                ->reorderable(false)
                ->addActionLabel('Agregar otro actuado +')
                ->columnSpanFull(),
        ];
    }

    /** Formulario "Registrar actuados realizados" (informe). */
    /**
     * Cada actuado es una tarjeta: arriba la ficha del actuado SOLICITADO
     * (solo lectura) y debajo lo que se está llenando como INFORME.
     * $soloUno: el informe de un único actuado (desde "Ver actuados a
     * realizar"): sin agregar ni quitar tarjetas.
     */
    /** Franja con el ID cliente (oficial), nombre y N° de caso, al principio de una ventana. */
    public static function cabeceraCliente(Caso $c): Placeholder
    {
        return Placeholder::make('cliente_registro')
            ->hiddenLabel()
            ->content(new HtmlString(
                '<div class="netley-reg-cliente"><span>Cliente</span><strong>ID '.e($c->cliente?->numero ?? $c->cliente_id).' · '
                .e($c->cliente?->nombre_completo ?? 'Sin cliente').'</strong><span>Caso N° '.e($c->id).'</span></div>'
            ));
    }

    public static function formularioInforme(Caso $caso, bool $soloUno = false): array
    {
        // Un solo actuado ("Registrar informe del actuado"): tabla con la fila
        // del solicitado (solo lectura) y debajo la del informe, que es lo
        // único editable (vista casos/informe-tabla).
        if ($soloUno) {
            return [
                self::cabeceraCliente($caso),
                self::camposCabecera($caso, conInstancia: false),
                \Filament\Forms\Components\ViewField::make('actuados')
                    ->hiddenLabel()
                    ->view('filament.admin.casos.informe-tabla')
                    ->viewData([
                        'caso' => $caso,
                        'opcionesActuado' => array_combine(self::ACTUADOS, self::ACTUADOS),
                        'opcionesPersonal' => self::opcionesPersonal($caso),
                    ])
                    // Obligatorios del informe: Fecha, Actuado, Detalle y Responsable.
                    ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                        foreach ((array) $value as $fila) {
                            if (blank($fila['fecha'] ?? null) || blank($fila['tipo'] ?? null) || blank(trim((string) ($fila['detalle'] ?? ''))) || blank($fila['personal_id'] ?? null)) {
                                $fail('Completa Fecha, Responsable, Actuado y Detalle del informe.');

                                return;
                            }
                        }
                    })
                    ->columnSpanFull(),
            ];
        }

        return [
            self::camposCabecera($caso, conInstancia: false),
            Placeholder::make('actuados_titulo')
                ->hiddenLabel()
                ->content(new HtmlString('<strong>Actuados realizados</strong> <span style="color:rgb(107 114 128);font-size:.85em;">· arriba de cada tarjeta, el actuado solicitado; debajo, anota qué se hizo. Marca "Pendiente" si hay que volver a hacerlo (pasa a Requerimientos pendientes) y "Alarma" para recordarlo.'.($soloUno ? '' : ' Quitar una tarjeta solo la deja sin informar hoy.').'</span>')),
            Repeater::make('actuados')
                ->hiddenLabel()
                ->schema([
                    Hidden::make('origen_id'),
                    // Vista del actuado solicitado.
                    Placeholder::make('vista_solicitado')
                        ->hiddenLabel()
                        ->content(fn (Get $get) => view('filament.admin.casos.ficha-solicitado', [
                            'actuado' => filled($get('origen_id'))
                                ? $caso->actuados()->solicitados()->with(['personal', 'informes.personal'])->find($get('origen_id'))
                                : null,
                        ]))
                        ->columnSpanFull(),
                    // Lo que se está llenando como informe.
                    Placeholder::make('informe_titulo')
                        ->hiddenLabel()
                        ->content(new HtmlString('<span class="netley-inf-titulo">Informe</span>'))
                        ->columnSpanFull(),
                    // Una sola fila, misma disposición que la ficha del solicitado:
                    // Fecha | Hora | Responsable | Actuado | Detalle (12 columnas en
                    // pantalla ancha); Pendiente y Alarma en la línea de abajo.
                    // Fecha y hora del equipo (resources/js/filament/ahora-local.js), editables.
                    // Seis columnas iguales, alineadas con la ficha del solicitado
                    // (.netley-sol-fila): Fecha | Hora | Responsable | Instancia |
                    // Actuado | Detalle. Pendiente y Alarma en la línea de abajo.
                    DatePicker::make('fecha')->label('Fecha')->required()->extraInputAttributes([...self::ENTER_CAMPO, 'data-ahora' => 'fecha']),
                    TimePicker::make('hora')->label('Hora')->seconds(false)->extraInputAttributes([...self::ENTER_CAMPO, 'data-ahora' => 'hora']),
                    self::selectResponsable($caso)->label('Responsable'),
                    // La instancia es la del solicitado (solo lectura).
                    Placeholder::make('instancia_informe')
                        ->label('Instancia')
                        ->content(fn (Get $get) => (filled($get('origen_id'))
                            ? $caso->actuados()->whereKey($get('origen_id'))->value('instancia')
                            : EtapasProceso::instanciaVigente($caso)) ?: 'Otros'),
                    self::selectActuado()->label('Actuado'),
                    TextInput::make('detalle')->label('Detalle')->required()->maxLength(500)->extraInputAttributes(self::ENTER_CAMPO),
                    Toggle::make('pendiente')->label('Pendiente')->onColor('warning'),
                    Toggle::make('alarma')->label('Alarma')->onColor('danger'),
                ])
                ->columns(['default' => 1, 'md' => 3, 'xl' => 6])
                ->itemLabel(fn (array $state): string => filled($state['origen_id'] ?? null) ? 'Actuado solicitado' : 'Actuado realizado (no estaba solicitado)')
                ->default([])
                ->reorderable(false)
                ->addable(! $soloUno)
                ->deletable(! $soloUno)
                ->addActionLabel('Agregar actuado realizado no solicitado +')
                ->columnSpanFull(),
        ];
    }

    /**
     * Precarga del informe: fecha, etapa automáticas (fillForm() reemplaza
     * los default() de los campos) y una fila por actuado pendiente.
     */
    public static function datosInforme(Caso $caso, ?int $soloActuado = null): array
    {
        return [
            'fecha_seguimiento' => now()->toDateString(),
            'etapa_proceso' => self::ultimo($caso)?->etapa_proceso,
            'actuados' => self::pendientesParaInforme($caso, $soloActuado),
        ];
    }

    /** Una fila de informe por actuado pendiente (con su solicitado como referencia). */
    public static function pendientesParaInforme(Caso $caso, ?int $soloActuado = null): array
    {
        return $caso->actuados()->pendientes()->with(['personal', 'informes'])
            ->when($soloActuado, fn ($q) => $q->whereKey($soloActuado))
            ->orderByRaw('fecha is null')->orderBy('fecha')->orderBy('hora')->orderBy('id')->get()
            ->map(fn (ActuadoCaso $a) => [
                'origen_id' => $a->id,
                // Vacías: las llena el navegador con la fecha y hora del equipo.
                'fecha' => null,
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

    /**
     * "Actualizar etapa del proceso": un registro propio (tipo "etapa", sin
     * actuados) que pasa a ser el último y, por eso, la etapa actual.
     */
    public static function actualizarEtapa(Caso $caso, string $etapa): SeguimientoCaso
    {
        return $caso->seguimientos()->create([
            ...self::datosRegistro($caso, ['etapa_proceso' => $etapa, 'fecha_seguimiento' => now()->toDateString()], 'etapa'),
            'instancia' => self::ultimo($caso)?->instancia,
            'tipo_actuacion' => 'Etapa',
            'observaciones' => 'Etapa del proceso actualizada: '.$etapa,
        ]);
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
