<?php

namespace App\Filament\Admin\Support;

use App\Enums\EstadoCaso;
use App\Filament\Admin\Forms\Components\DelitoSelect;
use App\Filament\Admin\Support\CamposPago;
use App\Filament\Admin\Support\CamposServicios;
use App\Models\Caso;
use App\Models\Cliente;
use App\Models\DocumentoCliente;
use App\Models\Pago;
use App\Support\PersonalEspecialidades;
use Barryvdh\DomPDF\Facade\Pdf;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * Los 3 pasos "Validación de datos" / "Proceso" / "Pago y plan de cuotas" y
 * la lógica de creación de cliente + caso + pago + plan de cuotas,
 * compartidos entre AscenderCasoAction (convertir una consulta en cliente
 * ejecutivo) y CreateCliente (dar de alta un cliente directamente con el
 * mismo flujo completo).
 */
class ClienteCasoWizard
{
    /** Opciones de "Apersonamiento"; "Otros" habilita "apersonamiento_otro". */
    public const APERSONAMIENTOS = ['Demandado', 'Demandante', 'Denunciante', 'Denunciado', 'Testigo', self::APERSONAMIENTO_OTROS];

    public const APERSONAMIENTO_OTROS = 'Otros';

    /** Tipos de proceso de un proceso de costas y costos (en el catálogo de cada materia). */
    public const TIPO_COSTAS_REGULARIZAR = 'Regularizar costas y costos';

    public const TIPO_COSTAS_RESARCIMIENTO = 'Resarcimiento de cobro costas y costos';

    public const TIPOS_COSTAS = [self::TIPO_COSTAS_REGULARIZAR, self::TIPO_COSTAS_RESARCIMIENTO];

    /** Total del proceso de costas y costos: Costos (proceso anterior) + Costas + Iguala profesional. */
    public static function totalCostas(mixed $costos, mixed $costas, mixed $igualaProfesional): int
    {
        return max((int) $costos, 0) + max((int) $costas, 0) + max((int) $igualaProfesional, 0);
    }

    /** Penal = resarcimiento de cobro; las demás materias = regularizar. */
    public static function tipoCostas(?string $area): string
    {
        return $area === \App\Enums\Especialidad::Penal->value ? self::TIPO_COSTAS_RESARCIMIENTO : self::TIPO_COSTAS_REGULARIZAR;
    }

    /** Opciones de "Género" del cliente (las mismas que en Personal). */
    public const GENEROS = ['Masculino' => 'Masculino', 'Femenino' => 'Femenino', 'Otro' => 'Otro'];

    /** Caso ya guardado con "Imprimir recibo" del paso 3 (ver botonImprimirRecibo()). */
    public const GUARDADO = 'guardado_caso_id';

    /**
     * Con $guardarPasos (fn (array $data): Caso), el paso 3 suma el botón
     * "Imprimir recibo": confirma, guarda los pasos 1 a 3 con esa función,
     * descarga el recibo del anticipo y pasa al paso 4. Desde ahí los pasos
     * 1 a 3 quedan bloqueados y "Guardar" solo adjunta los documentos (ver
     * casoYaGuardado() / adjuntarDocumentos()). No se ofrece en un proceso
     * de costas y costos.
     *
     * @return array<int, Step>
     */
    /**
     * Asistente dentro de un modal (Cliente ejecutivo desde Consultas /
     * Agendados, Nuevo proceso): Enter avanza con "Siguiente" y, si el
     * modal se vuelve a dibujar después de "Imprimir recibo", sigue en el
     * paso 4 (con los pasos 1 a 3 ya guardados) en vez de volver al 1.
     */
    public static function configurarWizardModal(Wizard $wizard): Wizard
    {
        return $wizard
            ->startOnStep(fn (Get $get): int => filled($get(self::GUARDADO)) ? 4 : 1)
            ->nextAction(fn (Action $action): Action => $action->extraAttributes(['data-enter-submit' => 'true']));
    }

    public static function steps(?Closure $guardarPasos = null): array
    {
        $bloqueado = fn (Get $get): bool => filled($get(self::GUARDADO));

        return [
            Step::make('Validación de datos')
                ->disabled($bloqueado)
                ->schema([
                    // Solo con un cliente ya registrado ("Nuevo proceso" desde
                    // su ficha): su ID, en la primera línea y sin poder cambiarse.
                    TextInput::make('id_cliente')
                        ->label('ID cliente')
                        ->disabled()
                        ->dehydrated(false)
                        ->visible(fn (?string $state): bool => filled($state)),
                    // Hueco a su derecha: el resto de los campos sigue en el
                    // mismo lugar que siempre (Nombres abajo a la izquierda).
                    Placeholder::make('id_cliente_hueco')
                        ->hiddenLabel()
                        ->content('')
                        ->visible(fn ($get): bool => filled($get('id_cliente'))),
                    TextInput::make('nombres')
                        ->required()
                        ->regex('/^[\pL\s\'-]+$/u')
                        ->validationMessages(['regex' => 'Solo se permiten letras.'])
                        ->extraInputAttributes(self::atributosSoloLetras()),
                    TextInput::make('ap_paterno')
                        ->label('Apellido paterno')
                        ->required()
                        ->regex('/^[\pL\s\'-]+$/u')
                        ->validationMessages(['regex' => 'Solo se permiten letras.'])
                        ->extraInputAttributes(self::atributosSoloLetras()),
                    TextInput::make('ap_materno')
                        ->label('Apellido materno')
                        ->regex('/^[\pL\s\'-]+$/u')
                        ->validationMessages(['regex' => 'Solo se permiten letras.'])
                        ->extraInputAttributes(self::atributosSoloLetras()),
                    // Teléfono, WhatsApp y correo no se pueden repetir con
                    // OTRO cliente: se valida en este paso, antes de avanzar.
                    // El cliente con la misma CI no cuenta (crear() lo
                    // actualiza en vez de duplicarlo).
                    CamposTelefono::make('telefono', unicoEn: Cliente::class, entidadUnica: 'otro cliente', alcanceUnico: ReglasContacto::excluirMismaCi()),
                    CamposTelefono::make('whatsapp', unicoEn: Cliente::class, entidadUnica: 'otro cliente', alcanceUnico: ReglasContacto::excluirMismaCi()),
                    TextInput::make('correo')
                        ->email()
                        ->rules([ReglasContacto::correo(Cliente::class, 'otro cliente', ReglasContacto::excluirMismaCi())])
                        // Valida apenas se completa el campo (al perder el foco), no
                        // recién al guardar.
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (TextInput $component) => $component->getLivewire()->validateOnly($component->getStatePath()))
                        ->extraInputAttributes(['data-enter-nav' => 'true']),
                    CamposCi::make(),
                    DatePicker::make('fecha_nacimiento')->label('Fecha de nacimiento')->maxDate(now())->extraInputAttributes(['data-enter-nav' => 'true']),
                    Select::make('genero')
                        ->label('Género')
                        ->options(self::GENEROS)
                        ->native(false)
                        ->placeholder('Seleccionar'),
                    // Hueco a la derecha de Género: País empieza en la línea de abajo.
                    Placeholder::make('genero_hueco')->hiddenLabel()->content(''),
                    ...CamposDomicilio::region(),
                    // Ver .netley-campo-ancho-alineado en admin-theme.css: sin
                    // esto, la etiqueta en línea queda tan ancha como el
                    // cuadro de arriba, desalineando el cuadro para rellenar.
                    TextInput::make('direccion')
                        ->label('Dirección')
                        ->columnSpanFull()
                        ->extraInputAttributes(['data-enter-nav' => 'true'])
                        ->extraFieldWrapperAttributes(['class' => 'netley-campo-ancho-alineado']),
                    ...CamposDomicilio::detalle(),
                    CamposDomicilio::mapa(),
                ])
                ->columns(2)
                ->inlineLabel(),

            Step::make('Proceso')
                ->disabled($bloqueado)
                ->schema(self::camposProceso())
                ->columns(2)
                ->inlineLabel(),

            Step::make('Pago y plan de cuotas')
                ->label(fn (Get $get): string => filled($get('monto_origen_costas')) ? 'Monto costas y costos' : 'Pago y plan de cuotas')
                ->schema([
                    ...array_map(fn ($c) => $c->disabled($bloqueado), self::camposPago()),
                    // Se guarda aunque el paso esté bloqueado: indica que el
                    // caso ya existe y "Guardar" solo adjunta documentos.
                    Hidden::make(self::GUARDADO)->dehydrated(),
                    ...($guardarPasos ? [self::botonImprimirRecibo($guardarPasos)] : []),
                ])
                ->columns(1)
                ->inlineLabel(),

            Step::make('Adjuntar documentos')
                ->schema([
                    // Totalmente opcional: sin ->required() en "Archivo" a
                    // propósito, para que una fila sin archivo (agregada sin
                    // querer, o dejada a medias) nunca bloquee "Guardar" —
                    // guardarDocumentos() descarta sola cualquier fila sin
                    // archivo al guardar, así que no hace falta.
                    Repeater::make('documentos')
                        ->hiddenLabel()
                        ->extraAttributes(['class' => 'netley-fila-documento'])
                        ->schema([
                            // El archivo ya llega adjunto desde el clip (ver
                            // AdjuntarDocumentosClip): este campo solo sigue
                            // existiendo para que Filament lo guarde, pero
                            // no se muestra (ver .netley-documento-oculto) —
                            // el nombre del archivo se identifica con el
                            // Placeholder de al lado.
                            FileUpload::make('ruta')
                                ->hiddenLabel()
                                ->directory('documentos-clientes')
                                ->extraAttributes(['class' => 'netley-documento-oculto']),
                            Placeholder::make('nombreArchivo')
                                ->label('Archivo')
                                ->content(fn (Get $get) => AdjuntarDocumentosClip::nombreArchivo($get('ruta')) ?? '—'),
                            TextInput::make('descripcion')
                                ->label('Descripción')
                                ->maxLength(100),
                        ])
                        ->columns(2)
                        // Sin botón de agregar propio: lo reemplaza el campo
                        // "clip" de abajo (ver AdjuntarDocumentosClip), que
                        // sí puede abrir el explorador en un solo clic
                        // porque ya existe en el formulario desde el
                        // principio.
                        ->addable(false)
                        ->reorderable(false)
                        ->defaultItems(0)
                        ->columnSpanFull(),
                    AdjuntarDocumentosClip::make('documentos', 'documentos-clientes'),
                ])
                ->columns(1),
        ];
    }

    /**
     * "Imprimir recibo" (paso 3): abre una ventana flotante encima del
     * asistente (sin cerrarlo). Primero pregunta Sí / No; con "Sí" guarda
     * cliente + proceso + pago del anticipo (pasos 1 a 3, validados), pasa
     * el asistente al paso 4 y, en la misma ventana, muestra el recibo con
     * su N° definitivo y el botón "Imprimir". Al cerrarla se sigue en el
     * paso 4 (todo opcional). Después, el botón queda como "Ver recibo".
     * Solo con anticipo y fuera de costas y costos.
     */
    protected static function botonImprimirRecibo(Closure $guardarPasos): Actions
    {
        $guardado = fn (Get $get): bool => filled($get(self::GUARDADO));

        return Actions::make([
            Action::make('imprimirReciboAnticipo')
                ->label(fn (Get $get): string => $guardado($get) ? 'Ver recibo' : 'Imprimir recibo')
                ->icon('heroicon-o-printer')
                ->color('success')
                ->modalIcon(fn (Get $get): ?string => $guardado($get) ? null : 'heroicon-o-printer')
                ->modalHeading(fn (Get $get): string => $guardado($get) ? 'Recibo del anticipo' : '¿Guardar e imprimir el recibo?')
                ->modalWidth(fn (Get $get): Width => $guardado($get) ? Width::FourExtraLarge : Width::Medium)
                ->modalContent(fn (Get $get) => $guardado($get)
                    ? view('filament.admin.clientes.recibo-flotante', ['url' => self::urlReciboAnticipo((int) $get(self::GUARDADO))])
                    : null)
                ->modalSubmitAction(fn (Action $action, Get $get) => $guardado($get) ? false : $action->label('Sí'))
                ->modalCancelActionLabel(fn (Get $get): string => $guardado($get) ? 'Cerrar' : 'No')
                ->extraModalFooterActions(fn (Get $get): array => $guardado($get) ? [
                    Action::make('imprimirReciboPdf')
                        ->label('Imprimir')
                        ->icon('heroicon-o-printer')
                        ->color('success')
                        ->alpineClickHandler("document.getElementById('netley-recibo-frame')?.contentWindow?.print()"),
                ] : [])
                // "Sí" primero (a la izquierda).
                ->modalFooterActionsAlignment(Alignment::Start)
                // Valida antes de preguntar: si falta algo (ej. forma de
                // pago), la ventana no se abre y el error queda a la vista
                // en el paso 3.
                ->mountUsing(function (Component $component, Get $get) use ($guardado): void {
                    if (! $guardado($get)) {
                        $component->getRootContainer()->validate();
                    }
                })
                ->action(function (Component $component, Set $set, Get $get, Action $action) use ($guardarPasos, $guardado): void {
                    if ($guardado($get)) {
                        return;
                    }

                    $wizard = $component;

                    while ($wizard && ! $wizard instanceof Wizard) {
                        $wizard = $wizard->getContainer()->getParentComponent();
                    }

                    // Valida y toma todo lo cargado (pasos 1 a 3; el 4 aún vacío).
                    $data = $component->getRootContainer()->getState();
                    $data['documentos'] = [];

                    /** @var Caso $caso */
                    $caso = $guardarPasos($data);

                    $set(self::GUARDADO, $caso->id);
                    Notification::make()->title('Datos guardados')->body('Imprime el recibo; luego puedes adjuntar documentos (opcional) y presionar Guardar.')->success()->send();

                    // Al paso 4 ("Adjuntar documentos"), detrás de esta ventana.
                    $wizard?->nextStep(2);

                    // La ventana sigue abierta, ahora con el recibo.
                    $action->halt();
                }),
        ])
            ->key('imprimir-recibo-paso-3')
            ->alignEnd()
            ->visible(fn (Get $get): bool => blank($get('monto_origen_costas'))
                && (int) $get('anticipo') > 0);
    }

    /** URL para ver el PDF del recibo del anticipo de un caso (en la ventana flotante). */
    public static function urlReciboAnticipo(int $casoId): ?string
    {
        $pago = Pago::where('caso_id', $casoId)->orderBy('id')->first();

        return $pago ? route('admin.recibo-pago.ver', $pago) : null;
    }

    /** PDF del recibo del anticipo de un caso recién creado. */
    public static function descargarReciboAnticipo(Caso $caso): ?\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $pago = Pago::where('caso_id', $caso->id)->orderBy('id')->first();

        if (! $pago) {
            return null;
        }

        return response()->streamDownload(
            fn () => print (Pdf::loadView('pdf.recibo-pago', ['pago' => $pago->load(['cliente', 'caso'])])->output()),
            "recibo-{$pago->nro_recibo}.pdf"
        );
    }

    /** El caso que ya se guardó con "Imprimir recibo" (o null si aún no). */
    public static function casoYaGuardado(array $data): ?Caso
    {
        return filled($data[self::GUARDADO] ?? null) ? Caso::find($data[self::GUARDADO]) : null;
    }

    /** "Guardar" del paso 4 cuando el caso ya existía: solo los documentos. */
    public static function adjuntarDocumentos(Caso $caso, array $documentos): void
    {
        self::guardarDocumentos($caso->cliente, $caso, $documentos);
    }

    /**
     * Campos del paso "Proceso" (materia/delito, apersonamiento, descripción,
     * abogados asignados, fechas) — compartidos entre el wizard y el
     * formulario rápido de "Nuevo proceso" en la ficha del cliente
     * (CasosRelationManager), que crea un caso para un cliente ya existente.
     *
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    /** Apersonamiento elegido (con "Otros", lo especificado a mano). */
    public static function apersonamientoElegido(Get $get): ?string
    {
        $ap = $get('apersonamiento');

        return $ap === self::APERSONAMIENTO_OTROS ? (filled($get('apersonamiento_otro')) ? $get('apersonamiento_otro') : null) : $ap;
    }

    public static function camposProceso(): array
    {
        return [
            // Materia legal y delito, por separado: primero se elige la
            // materia legal (área), que filtra las opciones de delito.
            // En un proceso de costas y costos (monto_origen_costas, ver
            // EditCliente::anadirCasoAction()) solo los dos tipos de costas,
            // y al cambiar la materia se elige el que corresponde.
            ...DelitoSelect::make(
                delitoLabel: 'Tipo de proceso',
                conOtros: true,
                soloDelitos: fn (Get $get): ?array => filled($get('monto_origen_costas')) ? self::TIPOS_COSTAS : null,
                delitoPorDefecto: fn (Get $get, ?string $area): ?string => filled($get('monto_origen_costas')) ? self::tipoCostas($area) : null,
                // En un proceso normal no se ofrecen los dos tipos de costas.
                sinDelitos: fn (Get $get): array => filled($get('monto_origen_costas')) ? [] : self::TIPOS_COSTAS,
            ),
            // Fila propia: Apersonamiento (y su "especificar") a la
            // izquierda y "Servicios requeridos" al lado, sin importar
            // cuántos campos de materia/delito haya visibles arriba. En
            // Cliente ejecutivo los servicios llegan precargados desde la
            // cita de la consulta (AscenderCasoAction).
            Grid::make(['default' => 1, 'md' => 2])
                ->schema([
                    Group::make([
                        Select::make('apersonamiento')
                            ->options(array_combine(self::APERSONAMIENTOS, self::APERSONAMIENTOS))
                            ->native(false)
                            ->live()
                            ->extraAttributes(['data-enter-nav-field' => 'true', 'data-enter-nav-live' => 'true']),
                        TextInput::make('apersonamiento_otro')
                            ->label('Apersonamiento (especificar)')
                            ->maxLength(60)
                            ->required(fn (Get $get) => $get('apersonamiento') === self::APERSONAMIENTO_OTROS)
                            ->visible(fn (Get $get) => $get('apersonamiento') === self::APERSONAMIENTO_OTROS)
                            ->live(onBlur: true)
                            ->extraInputAttributes(['data-enter-nav' => 'true']),
                        // Colitigante: el interruptor se llama según el
                        // apersonamiento (Codemandado, Codemandante,
                        // Codenunciante…); activado pide nombre y carnet.
                        Toggle::make('con_colitigante')
                            ->label(fn (Get $get) => Caso::rolColitigante(self::apersonamientoElegido($get)))
                            ->visible(fn (Get $get) => filled(self::apersonamientoElegido($get)))
                            ->dehydrated(false)
                            ->live(),
                    ]),
                    CamposServicios::campo(),
                ])
                ->columnSpanFull(),
            // Colitigantes, a lo ancho como "Nota" (etiquetas arriba): en
            // cada fila Nombre completo y Carnet en la misma línea; el
            // carnet es opcional. "Añadir otro codemandado" agrega filas.
            Repeater::make('colitigantes')
                ->label(fn (Get $get) => Caso::rolColitigante(self::apersonamientoElegido($get), 2))
                ->inlineLabel(false)
                ->schema([
                    TextInput::make('nombre')
                        ->label('Nombre completo')
                        ->inlineLabel(false)
                        ->maxLength(255)
                        ->required()
                        ->nombrePropio()
                        ->extraInputAttributes(['data-enter-nav' => 'true']),
                    CamposCi::make(requerido: false)->inlineLabel(false),
                ])
                ->columns(['default' => 1, 'md' => 2])
                ->default([['nombre' => null, 'ci' => null, 'extension' => 'LP']])
                ->minItems(1)
                ->reorderable(false)
                ->addActionLabel(fn (Get $get) => 'Añadir otro '.mb_strtolower(Caso::rolColitigante(self::apersonamientoElegido($get))))
                ->visible(fn (Get $get) => (bool) $get('con_colitigante') && filled(self::apersonamientoElegido($get)))
                ->columnSpanFull(),
            Textarea::make('descripcion')->label('Nota')->columnSpanFull()->inlineLabel(false)->extraInputAttributes(['data-enter-nav' => 'true']),
            Select::make('personal')
                ->label('Abogado(s) asignado(s)')
                // Con materia "Otros" no hay especialidad que filtrar:
                // se listan todos los abogados.
                ->options(fn (Get $get) => PersonalEspecialidades::personalOptionsPlain(
                    DelitoSelect::especialidadDe($get),
                    (array) ($get('personal') ?? []),
                    'Abogado'
                ))
                ->multiple()
                ->required()
                ->searchable()
                ->helperText('Puede asignar uno o varios abogados.')
                ->extraAttributes(['data-enter-nav-field' => 'true']),
            DatePicker::make('fecha_inicio')->default(now())->required()->live()->extraInputAttributes(['data-enter-nav' => 'true']),
            TextInput::make('duracion_meses')
                ->label('Duración del proceso (meses)')
                ->numeric()
                ->integer()
                ->minValue(1)
                ->required()
                // El N° de cuotas del paso 3 arranca en el máximo que permite
                // esta duración (ver numeroCuotas()).
                ->live(onBlur: true)
                ->afterStateUpdated(fn ($set, $state) => $set('numero_cuotas', filled($state) ? self::numeroCuotas($state) : null))
                ->extraInputAttributes(['data-enter-nav' => 'true']),
            Placeholder::make('fecha_fin_preview')
                ->label('Fecha estimada de fin (aprox.)')
                ->content(function (Get $get): string {
                    $fin = self::fechaFinEstimada($get('duracion_meses'), $get('fecha_inicio'));

                    return $fin ? $fin->translatedFormat('d/m/Y') : '—';
                }),
        ];
    }

    /**
     * Campos del paso "Pago y plan de cuotas" — ver camposProceso().
     *
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    public static function camposPago(): array
    {
        // Proceso de costas y costos ("Iniciar costas y costos" de un caso
        // ganado, ver EditCliente::anadirCasoAction()): Costos (el total del
        // proceso anterior, ya cargado) + Costas + Iguala profesional (los
        // dos se llenan) = Total, que es la iguala del proceso.
        $esCostas = fn (Get $get): bool => filled($get('monto_origen_costas'));
        $sumar = fn (Get $get, $set) => $set('iguala', self::totalCostas($get('monto_origen_costas'), $get('monto_costas'), $get('monto_iguala_costas')));

        // Reactivar un caso pendiente (EditCliente::reactivarCasoAction()):
        // el monto del proceso anterior (Iguala Netley) se suma al nuevo.
        $esReactivar = fn (Get $get): bool => filled($get('monto_origen_reactivar'));

        return [
            Hidden::make('monto_origen_costas')->dehydrated(false),
            Hidden::make('monto_origen_reactivar')->dehydrated(false),
            Hidden::make('primer_numero_cuota')->dehydrated(false),
            Placeholder::make('monto_origen_reactivar_preview')
                ->label('Monto del proceso anterior')
                ->content(fn (Get $get) => self::bs((int) $get('monto_origen_reactivar')).' (Iguala Netley, ya registrada)')
                ->visible($esReactivar),
            Placeholder::make('monto_origen_costas_preview')
                ->label('Costos')
                ->content(fn (Get $get) => self::bs((int) $get('monto_origen_costas')))
                ->visible($esCostas),
            // Caso de origen reactivado: de dónde salen los Costos (original
            // + cada reactivación, ver desgloseHtml()).
            Hidden::make('caso_origen_costas_id')->dehydrated(false),
            Placeholder::make('desglose_origen_costas')
                ->label('Detalle de los costos')
                ->content(fn (Get $get) => ($caso = Caso::find($get('caso_origen_costas_id'))) ? self::desgloseHtml($caso) : null)
                ->visible(fn (Get $get): bool => $esCostas($get) && ($caso = Caso::find($get('caso_origen_costas_id'))) && $caso->desgloseMontos() !== []),
            TextInput::make('monto_costas')
                ->label('Costas')
                ->numeric()->integer()->minValue(0)->prefix('Bs.')
                ->required($esCostas)
                ->live(onBlur: true)
                ->afterStateUpdated($sumar)
                ->visible($esCostas)
                ->extraInputAttributes(self::atributosEnterPago()),
            TextInput::make('monto_iguala_costas')
                ->label('Iguala profesional')
                ->numeric()->integer()->minValue(0)->prefix('Bs.')
                ->required($esCostas)
                ->live(onBlur: true)
                ->afterStateUpdated($sumar)
                ->visible($esCostas)
                ->extraInputAttributes(self::atributosEnterPago()),
            // Todos los montos en bolivianos enteros, sin centavos (->integer()).
            // En costas y costos: Total = Costos + Costas + Iguala profesional, no se escribe.
            TextInput::make('iguala')
                ->label(fn (Get $get): string => $esCostas($get) ? 'Total' : ($esReactivar($get) ? 'Nueva iguala profesional' : 'Iguala profesional'))
                ->readOnly($esCostas)
                ->numeric()->integer()->minValue(0)->prefix('Bs.')->required()->live(onBlur: true)
                ->extraInputAttributes(self::atributosEnterPago()),

            // Todo lo demás del paso (patrocinio, anticipo, comisión, cuotas,
            // resumen y servicios extra) no va en un proceso de costas y
            // costos: ahí el paso termina en el Total.
            Group::make([
            Toggle::make('patrocinio_hih')
                ->label('Patrocinio HiH')
                ->default(false)
                ->live(),
            // El monto se carga en bolivianos (como el resto del paso) y el
            // porcentaje que representa de la iguala profesional se calcula
            // solo, en la misma línea (sufijo del cuadro). Fila completa (no
            // en dos columnas) para que el cuadro empiece a la misma altura
            // que el de la iguala.
            TextInput::make('monto_patrocinio_hih')
                ->label('Patrocinio HiH')
                ->numeric()
                ->integer()
                ->minValue(0)
                ->prefix('Bs.')
                ->maxValue(fn (Get $get) => (float) ($get('iguala') ?? 0))
                ->required(fn (Get $get) => (bool) $get('patrocinio_hih'))
                ->suffix(function (Get $get): ?string {
                    $iguala = (float) ($get('iguala') ?? 0);
                    $monto = (float) ($get('monto_patrocinio_hih') ?? 0);

                    return $iguala > 0
                        ? rtrim(rtrim(number_format(min($monto / $iguala * 100, 100), 2), '0'), '.').'% de la iguala'
                        : null;
                })
                ->visible(fn (Get $get) => (bool) $get('patrocinio_hih'))
                ->live(onBlur: true)
                ->extraInputAttributes(self::atributosEnterPago()),

            // Iguala Netley = iguala profesional menos el descuento que
            // cubre HIH: es el monto real que el cliente le debe a
            // Netley, y la base de todo lo que sigue (anticipo, saldo,
            // cuotas) — por eso también es lo que se guarda como
            // Caso.iguala/saldo, no la iguala profesional completa.
            Placeholder::make('iguala_netley_preview')
                ->label('Iguala Netley')
                ->content(fn (Get $get) => self::bs(self::plan(self::datosPlan($get))['monto_cliente'])),

            // Reactivar: total del proceso = monto anterior + nueva Iguala Netley.
            Placeholder::make('total_reactivar_preview')
                ->label('Total del proceso')
                ->content(fn (Get $get) => self::bs((int) $get('monto_origen_reactivar') + self::plan(self::datosPlan($get))['monto_cliente']))
                ->visible($esReactivar),

            // Primera cuota del plan de pagos (ver plan()): empieza vacío
            // (no en 0) y, si se carga, nunca puede ser 0 — un anticipo de
            // 0 no es un anticipo.
            TextInput::make('anticipo')
                ->label('Anticipo')
                ->numeric()
                ->integer()
                ->prefix('Bs.')
                ->minValue(1)
                ->maxValue(fn (Get $get) => self::plan(self::datosPlan($get))['monto_cliente'])
                ->validationMessages(['min' => 'El anticipo no puede ser 0; déjalo vacío si no hay anticipo.'])
                ->live(onBlur: true)
                ->rule(fn (Get $get) => self::reglaSaldoSinCuotas($get))
                ->extraInputAttributes(self::atributosEnterPago()),

            // Comisión por un pago extra ocasional (ej. referido): dos
            // campos sueltos, sin relación entre sí ni con el resto —
            // solo se guardan tal cual se cargan.
            TextInput::make('comision_porcentaje')
                ->label('Comisión (%)')
                ->numeric()
                ->minValue(0)
                ->maxValue(100)
                ->prefix('%')
                ->extraInputAttributes(self::atributosEnterPago()),
            TextInput::make('comision_monto')
                ->label('Comisión (Bs.)')
                ->numeric()
                ->integer()
                ->minValue(0)
                ->prefix('Bs.')
                ->extraInputAttributes(self::atributosEnterPago()),

            // Saldo Netley = Iguala Netley menos el anticipo; es lo que
            // se reparte en las cuotas de abajo (plan de pagos).
            Placeholder::make('saldo_netley_preview')
                ->label('Saldo Netley')
                ->content(fn (Get $get) => self::bs(self::plan(self::datosPlan($get))['saldo_cliente'])),

            // Arranca en el máximo (meses del proceso menos 1, ver
            // numeroCuotas()) y se puede bajar, nunca subir de ahí.
            TextInput::make('numero_cuotas')
                ->label('N° de cuotas mensuales')
                ->numeric()
                ->integer()
                ->minValue(1)
                ->maxValue(fn (Get $get) => self::numeroCuotas($get('duracion_meses')))
                ->validationMessages(['max' => 'No puede haber más cuotas que la duración del proceso (máximo :max).'])
                ->required(fn (Get $get) => self::plan(self::datosPlan($get))['saldo_cliente'] > 0)
                ->visible(fn (Get $get) => self::plan(self::datosPlan($get))['saldo_cliente'] > 0)
                ->live(onBlur: true)
                ->rule(fn (Get $get) => self::reglaUltimoPagoAntesDeFin($get))
                ->extraInputAttributes(self::atributosEnterPago()),
            DatePicker::make('fecha_primera_cuota')
                ->label('Fecha de la primera cuota')
                ->default(now()->addMonth())
                ->required(fn (Get $get) => self::plan(self::datosPlan($get))['saldo_cliente'] > 0)
                ->visible(fn (Get $get) => self::plan(self::datosPlan($get))['saldo_cliente'] > 0)
                ->live()
                ->rule(fn (Get $get) => self::reglaUltimoPagoAntesDeFin($get))
                ->extraInputAttributes(self::atributosEnterPago()),

            // Datos del cobro de hoy (si hay anticipo).
            Group::make(CamposPago::components(conTipo: false, total: fn (Get $get) => self::plan(self::datosPlan($get))['pago_hoy']))
                ->visible(fn (Get $get) => self::plan(self::datosPlan($get))['pago_hoy'] > 0)
                ->columns(2)
                ->columnSpanFull(),

            // Resumen a la izquierda y, al lado, "Pago de servicios extra"
            // con un monto por cada servicio requerido del paso 2. Esos
            // montos solo se guardan en el caso: no entran en la iguala, el
            // saldo ni las cuotas (no los lee plan()).
            Grid::make(['default' => 1, 'lg' => 2])
                ->schema([
                    Placeholder::make('plan_preview')
                        ->label('Resumen')
                        ->content(fn (Get $get) => self::resumenPlanHtml(self::plan(self::datosPlan($get))))
                        ->inlineLabel(false),
                    Fieldset::make('Pago de servicios extra')
                        ->schema([
                            Placeholder::make('sin_servicios_extra')
                                ->hiddenLabel()
                                ->content('No se solicitaron servicios extra (ver "Servicios requeridos" en el paso 2).')
                                ->visible(fn (Get $get): bool => ! $get('servicio_psicologia') && ! $get('servicio_trabajo_social') && ! $get('servicio_otro')),
                            TextInput::make('monto_servicio_psicologia')
                                ->label('Psicología')
                                ->numeric()->integer()->minValue(0)->prefix('Bs.')
                                ->visible(fn (Get $get): bool => (bool) $get('servicio_psicologia'))
                                ->extraInputAttributes(self::atributosEnterPago()),
                            TextInput::make('monto_servicio_trabajo_social')
                                ->label('Trabajo social')
                                ->numeric()->integer()->minValue(0)->prefix('Bs.')
                                ->visible(fn (Get $get): bool => (bool) $get('servicio_trabajo_social'))
                                ->extraInputAttributes(self::atributosEnterPago()),
                            TextInput::make('monto_servicio_otro')
                                ->label(fn (Get $get): string => filled($get('servicio_otro_detalle')) ? 'Otro: '.$get('servicio_otro_detalle') : 'Otro')
                                ->numeric()->integer()->minValue(0)->prefix('Bs.')
                                ->visible(fn (Get $get): bool => (bool) $get('servicio_otro'))
                                ->extraInputAttributes(self::atributosEnterPago()),
                        ])
                        ->columns(1),
                ])
                ->columnSpanFull(),
            ])
                ->visible(fn (Get $get): bool => ! $esCostas($get))
                ->columnSpanFull(),
        ];
    }

    /**
     * Crea (o actualiza, si ya existe un cliente con esa CI) el cliente, su
     * caso, el pago del anticipo (si hay) y el plan de cuotas — incluida la
     * cuota 0 = anticipo ya pagado.
     *
     * @param  array<string, mixed>  $data
     * @return array{cliente: Cliente, caso: Caso}
     */
    public static function crear(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            // Si ya existe un cliente con esa CI (consulta recurrente), se
            // actualizan sus datos en vez de crear un duplicado.
            // withTrashed(): si esa CI era de un cliente eliminado, se
            // reutiliza ese registro (la CI es única) y vuelve a la lista.
            $cliente = Cliente::withTrashed()->updateOrCreate(
                ['ci' => $data['ci']],
                self::datosCliente($data)
            );

            $caso = self::crearCaso($cliente, $data);

            self::guardarDocumentos($cliente, $caso, $data['documentos'] ?? []);

            return ['cliente' => $cliente, 'caso' => $caso];
        });
    }

    /**
     * "Nuevo proceso" desde la ficha de un cliente que ya existe (los 4
     * pasos, ver EditCliente::anadirCasoAction()): actualiza los datos
     * personales de ESE cliente con lo del paso 1 (aunque cambie la CI, no
     * crea otro cliente) y le agrega el caso nuevo con su pago, plan y
     * documentos.
     *
     * @param  array<string, mixed>  $data
     * @return array{cliente: Cliente, caso: Caso}
     */
    public static function crearParaCliente(Cliente $cliente, array $data): array
    {
        return DB::transaction(function () use ($cliente, $data): array {
            $cliente->update([...self::datosCliente($data), 'ci' => $data['ci']]);

            $caso = self::crearCaso($cliente, $data);

            self::guardarDocumentos($cliente, $caso, $data['documentos'] ?? []);

            return ['cliente' => $cliente->fresh(), 'caso' => $caso];
        });
    }

    /**
     * Datos personales del paso 1 tal como se guardan en el cliente.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function datosCliente(array $data): array
    {
        return [
            'nombres' => $data['nombres'],
            'ap_paterno' => $data['ap_paterno'],
            'ap_materno' => $data['ap_materno'] ?? null,
            'telefono' => $data['telefono'] ?? null,
            'whatsapp' => $data['whatsapp'] ?? null,
            'correo' => $data['correo'] ?? null,
            'fecha_nacimiento' => $data['fecha_nacimiento'] ?? null,
            'genero' => $data['genero'] ?? null,
            'direccion' => $data['direccion'] ?? null,
            'pais' => $data['pais'] ?? null,
            'provincia' => $data['provincia'] ?? null,
            'ciudad' => $data['ciudad'] ?? null,
            'zona' => $data['zona'] ?? null,
            'calles' => $data['calles'] ?? null,
            'numero_domicilio' => $data['numero_domicilio'] ?? null,
            'tipo_inmueble' => $data['tipo_inmueble'] ?? null ?: null,
            'indicaciones_domicilio' => $data['indicaciones_domicilio'] ?? null,
            'ubicacion' => CamposDomicilio::ubicacionValida($data['ubicacion'] ?? null),
            'extension' => $data['extension'] ?? null,
        ];
    }

    /**
     * Documentos subidos en el paso "Adjuntar documentos" del wizard: quedan
     * en la misma tabla que el resto de los documentos del cliente (ver
     * App\Filament\Admin\Resources\Clientes\RelationManagers\DocumentosRelationManager),
     * ligados también a este caso recién creado. Subir documentos acá es
     * opcional; si no se sube ninguno, el caso queda marcado con
     * "documentos_pendientes" (ver CasosTable y Clientes\RelationManagers\CasosRelationManager)
     * hasta que se suba alguno más adelante desde la ficha del cliente —
     * eso ya apaga la marca sola (ver DocumentosRelationManager).
     *
     * @param  array<int, array{ruta?: string, descripcion?: ?string}>  $documentos
     */
    protected static function guardarDocumentos(Cliente $cliente, Caso $caso, array $documentos): void
    {
        $huboDocumento = false;

        foreach ($documentos as $documento) {
            if (blank($documento['ruta'] ?? null)) {
                continue;
            }

            DocumentoCliente::create([
                'cliente_id' => $cliente->id,
                'caso_id' => $caso->id,
                'ruta' => $documento['ruta'],
                'descripcion' => $documento['descripcion'] ?? null,
                'fecha_origen' => now(),
            ]);

            $huboDocumento = true;
        }

        $caso->update(['documentos_pendientes' => ! $huboDocumento]);
    }

    /**
     * Crea un caso (+ pago del anticipo y plan de cuotas, si corresponde)
     * para un cliente ya existente, a partir de los datos de los pasos
     * "Proceso" y "Pago y plan de cuotas" (camposProceso()/camposPago()).
     * Lo usa crear() (cliente nuevo) y CasosRelationManager (cliente ya
     * existente, acción "Nuevo proceso" en su ficha).
     *
     * @param  array<string, mixed>  $data
     */
    public static function crearCaso(Cliente $cliente, array $data): Caso
    {
        return DB::transaction(function () use ($cliente, $data): Caso {
            $plan = self::plan($data);
            // Caso.iguala/saldo son la Iguala Netley (lo que el cliente
            // realmente le debe a Netley), no la iguala profesional completa
            // — la iguala profesional siempre se puede reconstruir sumando
            // monto_patrocinio.
            $iguala = $plan['monto_cliente'];
            // Materia legal = área del delito elegido en "Delitos" (o la
            // escrita a mano con "Otro"), ver DelitoSelect::datosParaGuardar().
            $delito = DelitoSelect::datosParaGuardar($data);

            $duracionMeses = filled($data['duracion_meses'] ?? null) ? (int) $data['duracion_meses'] : null;
            $fechaFin = self::fechaFinEstimada($duracionMeses, $data['fecha_inicio'] ?? null)?->toDateString();

            // saldo/pagado arrancan en el monto total; el pago del anticipo (si existe)
            // los ajusta automáticamente vía PagoObserver al crearse más abajo.
            $caso = Caso::create([
                'cliente_id' => $cliente->id,
                ...$delito,
                'descripcion' => $data['descripcion'] ?? null,
                'apersonamiento' => ($data['apersonamiento'] ?? null) === self::APERSONAMIENTO_OTROS
                    ? ($data['apersonamiento_otro'] ?? null)
                    : ($data['apersonamiento'] ?? null),
                ...CamposServicios::datos($data),
                // Montos de "Pago de servicios extra" (solo el de los
                // servicios marcados; aparte de la iguala y las cuotas).
                'monto_servicio_psicologia' => ($data['servicio_psicologia'] ?? false) && filled($data['monto_servicio_psicologia'] ?? null) ? (float) $data['monto_servicio_psicologia'] : null,
                'monto_servicio_trabajo_social' => ($data['servicio_trabajo_social'] ?? false) && filled($data['monto_servicio_trabajo_social'] ?? null) ? (float) $data['monto_servicio_trabajo_social'] : null,
                'monto_servicio_otro' => ($data['servicio_otro'] ?? false) && filled($data['monto_servicio_otro'] ?? null) ? (float) $data['monto_servicio_otro'] : null,
                'denunciado' => filled($data['denunciado'] ?? null) ? $data['denunciado'] : null,
                // Colitigantes (codemandados, codemandantes…): solo si se
                // activó el interruptor (apagado, la lista va oculta y no llega).
                'colitigantes' => array_values(array_map(
                    fn (array $p) => ['nombre' => $p['nombre'] ?? null, 'ci' => $p['ci'] ?? null, 'extension' => $p['extension'] ?? null],
                    array_filter($data['colitigantes'] ?? [], fn ($p) => filled($p['nombre'] ?? null)),
                )) ?: null,
                'iguala' => $iguala,
                'saldo' => $iguala,
                'pagado' => 0,
                'patrocinio_hih' => $plan['patrocinio'],
                'porcentaje_patrocinio' => $plan['patrocinio'] ? $plan['porcentaje'] : null,
                'monto_patrocinio' => $plan['monto_patrocinio'],
                'comision_porcentaje' => filled($data['comision_porcentaje'] ?? null) ? (float) $data['comision_porcentaje'] : null,
                'comision_monto' => filled($data['comision_monto'] ?? null) ? (float) $data['comision_monto'] : null,
                'fecha_inicio' => $data['fecha_inicio'],
                'duracion_meses' => $duracionMeses,
                'fecha_fin' => $fechaFin,
                'estado' => EstadoCaso::Activo,
            ]);

            $cliente->increment('nro_casos');

            if (filled($data['personal'] ?? null)) {
                $caso->personal()->sync($data['personal']);
            }

            CamposDenuncia::sincronizar($caso, $data['denuncias'] ?? []);

            // Cobro de hoy: el anticipo (puede ser el total de la Iguala
            // Netley si así se cargó) — es la cuota 1 del plan (ver plan()),
            // no una cuota 0 aparte.
            if ($plan['pago_hoy'] > 0) {
                $siguienteRecibo = Pago::siguienteRecibo();

                Pago::create([
                    'caso_id' => $caso->id,
                    'cliente_id' => $cliente->id,
                    'monto' => $plan['pago_hoy'],
                    ...CamposPago::datos($data, tipoFijo: 'anticipo', total: $plan['pago_hoy']),
                    'fecha_pago' => now()->toDateString(),
                    'nro_cuota' => 1,
                    'nro_recibo' => $siguienteRecibo,
                    'registrado_por' => auth()->user()?->username,
                ]);
            }

            foreach ($plan['cuotas'] as $cuota) {
                $caso->planesPago()->create([
                    'numero' => $cuota['numero'],
                    'fecha' => $cuota['fecha']->toDateString(),
                    'monto' => $cuota['monto'],
                    'nuevo_saldo' => $cuota['nuevo_saldo'],
                    'estado' => $cuota['pagada_hoy'] ? 'pagado' : 'pendiente',
                    'creado_por' => auth()->user()?->username,
                ]);
            }

            return $caso;
        });
    }

    /**
     * Valores con que se abre "Reactivar" (caso pendiente, ver
     * EditCliente::reactivarCasoAction()): pasos 2 y 3 con lo que ya tiene
     * el caso. El proceso reactivado empieza hoy; en el paso 3 se carga el
     * monto nuevo, que se suma al anterior.
     *
     * @return array<string, mixed>
     */
    public static function datosReactivar(Caso $caso): array
    {
        $area = $caso->especialidad?->value;
        $apersonamiento = $caso->apersonamiento;
        $enLista = blank($apersonamiento) || in_array($apersonamiento, self::APERSONAMIENTOS, true);
        $colitigantes = $caso->colitigantesCargados();

        return [
            // Paso 2: materia y tipo de proceso (del catálogo o escritos a mano).
            'especialidad' => $area ?? ($caso->materia_texto ? DelitoSelect::OTROS : null),
            'materia_texto' => $area ? null : $caso->materia_texto,
            'delito_id' => $caso->delito_id ? (string) $caso->delito_id : (filled($caso->delito_texto) ? DelitoSelect::OTROS : null),
            'delito_texto' => $caso->delito_id ? null : $caso->delito_texto,
            'apersonamiento' => $enLista ? $apersonamiento : self::APERSONAMIENTO_OTROS,
            'apersonamiento_otro' => $enLista ? null : $apersonamiento,
            'con_colitigante' => $colitigantes !== [],
            'colitigantes' => $colitigantes ?: [['nombre' => null, 'ci' => null, 'extension' => 'LP']],
            ...CamposServicios::desde($caso),
            'descripcion' => $caso->descripcion,
            'personal' => $caso->personal()->pluck('personal.id')->map(fn ($id) => (string) $id)->all(),
            'fecha_inicio' => now()->toDateString(),
            'duracion_meses' => $caso->duracion_meses,
            'numero_cuotas' => filled($caso->duracion_meses) ? self::numeroCuotas($caso->duracion_meses) : null,
            // Paso 3: monto anterior (Iguala Netley) y el plan nuevo a
            // continuación de la última cuota del anterior.
            'monto_origen_reactivar' => (int) round((float) $caso->iguala),
            'primer_numero_cuota' => ((int) $caso->planesPago()->max('numero')) + 1,
            'iguala' => null,
            'patrocinio_hih' => false,
            'comision_porcentaje' => $caso->comision_porcentaje,
            'comision_monto' => $caso->comision_monto !== null ? (int) round((float) $caso->comision_monto) : null,
            'monto_servicio_psicologia' => $caso->monto_servicio_psicologia !== null ? (int) round((float) $caso->monto_servicio_psicologia) : null,
            'monto_servicio_trabajo_social' => $caso->monto_servicio_trabajo_social !== null ? (int) round((float) $caso->monto_servicio_trabajo_social) : null,
            'monto_servicio_otro' => $caso->monto_servicio_otro !== null ? (int) round((float) $caso->monto_servicio_otro) : null,
            'fecha_primera_cuota' => now()->addMonth()->toDateString(),
        ];
    }

    /**
     * Reactiva un caso pendiente con los 4 pasos revisados: es el MISMO
     * caso (conserva pagos, cuotas, documentos e historial). La Iguala
     * Netley nueva se suma a la anterior (y al saldo), y se agrega un plan
     * de pagos nuevo (plan N° siguiente) a continuación de las cuotas del
     * anterior, que siguen a la vista.
     *
     * @param  array<string, mixed>  $data
     */
    public static function reactivarCaso(Caso $caso, array $data): Caso
    {
        return DB::transaction(function () use ($caso, $data): Caso {
            $caso = Caso::query()->lockForUpdate()->findOrFail($caso->getKey());
            $cliente = $caso->cliente;

            $cliente->update([...self::datosCliente($data), 'ci' => $data['ci']]);

            $primerNumero = ((int) $caso->planesPago()->max('numero')) + 1;
            $numeroPlan = ((int) $caso->planesPago()->max('plan')) + 1;
            $plan = self::plan([...$data, 'primer_numero' => $primerNumero, 'es_costas' => $caso->esCostas()]);

            $montoAnterior = (float) $caso->iguala;
            $montoNuevo = (float) $plan['monto_cliente'];
            $patrocinio = (float) ($caso->patrocinio_hih ? $caso->monto_patrocinio : 0) + $plan['monto_patrocinio'];
            $profesional = $montoAnterior + $montoNuevo + ($caso->esCostas() ? 0 : $patrocinio);

            $duracionMeses = filled($data['duracion_meses'] ?? null) ? (int) $data['duracion_meses'] : null;
            $monto = fn (string $servicio, string $campo) => ($data[$servicio] ?? false) && filled($data[$campo] ?? null) ? (float) $data[$campo] : null;

            // Constancia en la nota del proceso.
            $nota = 'Reactivado el '.now()->format('d/m/Y').': proceso anterior '.self::bs($montoAnterior)
                .' + nuevo '.self::bs($montoNuevo).' = '.self::bs($montoAnterior + $montoNuevo).' (plan de pagos '.$numeroPlan.').';

            $caso->update([
                ...DelitoSelect::datosParaGuardar($data),
                'descripcion' => trim(($data['descripcion'] ?? '')."\n".$nota),
                'apersonamiento' => ($data['apersonamiento'] ?? null) === self::APERSONAMIENTO_OTROS
                    ? ($data['apersonamiento_otro'] ?? null)
                    : ($data['apersonamiento'] ?? null),
                ...CamposServicios::datos($data),
                'monto_servicio_psicologia' => $monto('servicio_psicologia', 'monto_servicio_psicologia'),
                'monto_servicio_trabajo_social' => $monto('servicio_trabajo_social', 'monto_servicio_trabajo_social'),
                'monto_servicio_otro' => $monto('servicio_otro', 'monto_servicio_otro'),
                'colitigantes' => array_values(array_map(
                    fn (array $p) => ['nombre' => $p['nombre'] ?? null, 'ci' => $p['ci'] ?? null, 'extension' => $p['extension'] ?? null],
                    array_filter($data['colitigantes'] ?? [], fn ($p) => filled($p['nombre'] ?? null)),
                )) ?: null,
                'iguala' => $montoAnterior + $montoNuevo,
                'saldo' => (float) $caso->saldo + $montoNuevo,
                // Para el desglose del total (Caso::desgloseMontos()):
                // monto = iguala profesional nueva, con su patrocinio HiH.
                'reactivaciones' => [...($caso->reactivaciones ?? []), [
                    'fecha' => now()->toDateString(),
                    'plan' => $numeroPlan,
                    'monto' => (float) $plan['iguala'],
                    'patrocinio' => (float) $plan['monto_patrocinio'],
                ]],
                'patrocinio_hih' => $patrocinio > 0,
                'monto_patrocinio' => $patrocinio,
                'porcentaje_patrocinio' => $patrocinio > 0 && $profesional > 0 ? round($patrocinio / $profesional * 100, 2) : null,
                'comision_porcentaje' => filled($data['comision_porcentaje'] ?? null) ? (float) $data['comision_porcentaje'] : null,
                'comision_monto' => filled($data['comision_monto'] ?? null) ? (float) $data['comision_monto'] : null,
                'fecha_inicio' => $data['fecha_inicio'],
                'duracion_meses' => $duracionMeses,
                'fecha_fin' => self::fechaFinEstimada($duracionMeses, $data['fecha_inicio'] ?? null)?->toDateString(),
                'estado' => EstadoCaso::Activo,
            ]);

            if (filled($data['personal'] ?? null)) {
                $caso->personal()->sync($data['personal']);
            }

            // Anticipo del plan nuevo (PagoObserver descuenta el saldo).
            if ($plan['pago_hoy'] > 0) {
                Pago::create([
                    'caso_id' => $caso->id,
                    'cliente_id' => $cliente->id,
                    'monto' => $plan['pago_hoy'],
                    ...CamposPago::datos($data, tipoFijo: 'anticipo', total: $plan['pago_hoy']),
                    'fecha_pago' => now()->toDateString(),
                    'nro_cuota' => $primerNumero,
                    'nro_recibo' => Pago::siguienteRecibo(),
                    'registrado_por' => auth()->user()?->username,
                ]);
            }

            foreach ($plan['cuotas'] as $cuota) {
                $caso->planesPago()->create([
                    'plan' => $numeroPlan,
                    'numero' => $cuota['numero'],
                    'fecha' => $cuota['fecha']->toDateString(),
                    'monto' => $cuota['monto'],
                    'nuevo_saldo' => $cuota['nuevo_saldo'],
                    'estado' => $cuota['pagada_hoy'] ? 'pagado' : 'pendiente',
                    'creado_por' => auth()->user()?->username,
                ]);
            }

            // "Saldo restante" de todas las cuotas (las del plan anterior y
            // las nuevas), en orden, a partir del total del proceso.
            $corriente = (float) $caso->iguala;

            foreach ($caso->planesPago()->orderBy('numero')->get() as $fila) {
                $corriente = round($corriente - (float) $fila->monto);
                $fila->update(['nuevo_saldo' => max($corriente, 0)]);
            }

            // Documentos nuevos (opcionales): no cambia la marca de
            // "documento pendiente" si no se adjunta ninguno.
            if (collect($data['documentos'] ?? [])->contains(fn ($d) => filled($d['ruta'] ?? null))) {
                self::guardarDocumentos($cliente, $caso, $data['documentos']);
            }

            return $caso->fresh();
        });
    }

    /**
     * Reparto y plan de pagos a partir de los datos del paso 3. Lo usan la
     * vista previa y crear(), así lo que se ve es exactamente lo que se
     * guarda.
     *
     * - Iguala profesional, con un descuento opcional de Hand i Hand (HIH)
     *   cargado en bolivianos (el porcentaje que representa se calcula
     *   solo), da la Iguala Netley (lo que el cliente le debe a Netley).
     * - El anticipo es la cuota 1 del plan de pagos (no una "cuota 0"
     *   aparte): se resta de la Iguala Netley y da el Saldo, que se reparte
     *   en las cuotas mensuales siguientes (las elegidas, como máximo los
     *   meses del proceso menos 1, ver numeroCuotas()), numeradas a partir de la 2 si hubo anticipo,
     *   o desde la 1 si no lo hubo; la última cuota absorbe el redondeo
     *   para que la suma cuadre. Sin anticipo ni cuotas, el saldo queda
     *   pendiente sin más.
     *
     * @param  array<string, mixed>  $datos
     * @return array{iguala: int, patrocinio: bool, porcentaje: float, monto_patrocinio: int, monto_cliente: int, pago_hoy: int, saldo_cliente: int, cuotas: array<int, array{numero: int, fecha: Carbon, monto: int, nuevo_saldo: int, pagada_hoy: bool}>}
     */
    public static function plan(array $datos): array
    {
        // Bolivianos enteros: ningún monto lleva centavos.
        $iguala = max((int) round((float) ($datos['iguala'] ?? 0)), 0);
        $patrocinio = (bool) ($datos['patrocinio_hih'] ?? false);
        $montoPatrocinio = $patrocinio
            ? min(max((int) round((float) ($datos['monto_patrocinio_hih'] ?? 0)), 0), $iguala)
            : 0;
        $porcentaje = ($patrocinio && $iguala > 0) ? round(min($montoPatrocinio / $iguala * 100, 100), 2) : 0.0;

        // Iguala Netley = iguala profesional menos el patrocinio HiH. En un
        // proceso de costas y costos el patrocinio también se cobra: lo que
        // se cobra (saldo, cuotas) es Iguala Netley + patrocinio.
        $igualaNetley = $iguala - $montoPatrocinio;
        $montoCliente = ($datos['es_costas'] ?? false) ? $iguala : $igualaNetley;

        $pagoHoy = min(max((int) round((float) ($datos['anticipo'] ?? 0)), 0), $montoCliente);

        $saldoCliente = $montoCliente - $pagoHoy;
        // El N° elegido, sin pasarse del máximo de la duración; si no se
        // eligió, el máximo.
        $maximoCuotas = self::numeroCuotas($datos['duracion_meses'] ?? null);
        $numeroCuotas = filled($datos['numero_cuotas'] ?? null)
            ? min(max((int) $datos['numero_cuotas'], 0), $maximoCuotas)
            : $maximoCuotas;

        $cuotas = [];
        // Reactivar: el plan nuevo sigue la numeración del anterior.
        $siguienteNumero = max((int) ($datos['primer_numero'] ?? 1), 1);

        if ($pagoHoy > 0) {
            $cuotas[] = [
                'numero' => $siguienteNumero,
                'fecha' => now()->startOfDay(),
                'monto' => $pagoHoy,
                'nuevo_saldo' => $saldoCliente,
                'pagada_hoy' => true,
            ];
            $siguienteNumero++;
        }

        if ($numeroCuotas > 0 && $saldoCliente > 0) {
            // Cuotas enteras; la última absorbe lo que sobre de la división.
            $montoCuota = intdiv($saldoCliente, $numeroCuotas);
            $primera = filled($datos['fecha_primera_cuota'] ?? null)
                ? Carbon::parse($datos['fecha_primera_cuota'])
                : now()->addMonth();
            $restante = $saldoCliente;

            for ($i = 0; $i < $numeroCuotas; $i++) {
                $monto = $i === $numeroCuotas - 1 ? $restante : $montoCuota;
                $restante -= $monto;

                $cuotas[] = [
                    'numero' => $siguienteNumero + $i,
                    'fecha' => $primera->copy()->addMonthsNoOverflow($i),
                    'monto' => $monto,
                    'nuevo_saldo' => max($restante, 0),
                    'pagada_hoy' => false,
                ];
            }
        }

        return [
            'iguala' => $iguala,
            'patrocinio' => $patrocinio,
            'porcentaje' => $porcentaje,
            'monto_patrocinio' => $montoPatrocinio,
            'es_costas' => (bool) ($datos['es_costas'] ?? false),
            'iguala_netley' => $igualaNetley,
            'monto_cliente' => $montoCliente,
            'pago_hoy' => $pagoHoy,
            'saldo_cliente' => $saldoCliente,
            'comision_porcentaje' => (float) ($datos['comision_porcentaje'] ?? 0),
            'comision_monto' => (float) ($datos['comision_monto'] ?? 0),
            'cuotas' => $cuotas,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected static function datosPlan(Get $get): array
    {
        return collect(['iguala', 'patrocinio_hih', 'monto_patrocinio_hih', 'anticipo', 'duracion_meses', 'numero_cuotas', 'fecha_primera_cuota', 'comision_porcentaje', 'comision_monto'])
            ->mapWithKeys(fn (string $campo) => [$campo => $get($campo)])
            // Proceso de costas y costos: el patrocinio también se cobra (ver plan()).
            ->put('es_costas', filled($get('monto_origen_costas')))
            ->put('primer_numero', $get('primer_numero_cuota'))
            ->all();
    }

    /** Cuotas mensuales del plan = meses que dura el proceso menos 1 (el primer mes es el anticipo). */
    public static function numeroCuotas(mixed $duracionMeses): int
    {
        return max((int) $duracionMeses - 1, 0);
    }

    protected static function bs(int | float $monto): string
    {
        // Sin separador de miles (Bs. 15000, no Bs. 15,000).
        return 'Bs. '.number_format($monto, 0, '', '');
    }

    /**
     * Proceso de 1 mes = 0 cuotas: no queda dónde repartir saldo, así que el
     * anticipo tiene que cubrir toda la Iguala Netley.
     */
    protected static function reglaSaldoSinCuotas(Get $get): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
            if (filled($get('duracion_meses'))
                && self::numeroCuotas($get('duracion_meses')) === 0
                && self::plan(self::datosPlan($get))['saldo_cliente'] > 0) {
                $fail('Con un proceso de 1 mes no hay cuotas: el anticipo debe cubrir toda la Iguala Netley.');
            }
        };
    }

    /**
     * El último pago del plan (la última cuota mensual, o el anticipo si no
     * hay cuotas) tiene que caer antes de la fecha estimada de fin del
     * proceso (paso "Proceso", ver fechaFinEstimada()) — si no, el cliente
     * terminaría de pagar después de que el caso debería estar cerrado.
     */
    protected static function reglaUltimoPagoAntesDeFin(Get $get): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
            $fechaFin = self::fechaFinEstimada($get('duracion_meses'), $get('fecha_inicio'));

            if (! $fechaFin) {
                return;
            }

            $ultimaCuota = collect(self::plan(self::datosPlan($get))['cuotas'])->last();

            if (! $ultimaCuota) {
                return;
            }

            if ($ultimaCuota['fecha']->greaterThanOrEqualTo($fechaFin)) {
                $fail('El último pago ('.$ultimaCuota['fecha']->format('d/m/Y').') debe ser antes de la fecha estimada de fin del proceso ('.$fechaFin->format('d/m/Y').').');
            }
        };
    }

    /**
     * El mismo $plan que arma plan() en el paso 3, pero desde lo que quedó
     * guardado en un caso ya creado (iguala, patrocinio, anticipo pagado y,
     * con $conCuotas, su plan de pagos). Para resumenPlanHtml() en la pestaña
     * Pagos y en el formulario de cierre.
     *
     * @return array<string, mixed>
     */
    public static function planDeCaso(Caso $caso, bool $conCuotas = false): array
    {
        $hih = $caso->patrocinio_hih ? (float) $caso->monto_patrocinio : 0.0;
        $anticipo = (float) $caso->pagos()->where('tipo_pago', 'anticipo')->sum('monto');
        $cuotaAnticipo = $caso->pagos()->where('tipo_pago', 'anticipo')->value('nro_cuota');
        // Caso.iguala es lo que se cobra: la Iguala Netley o, en costas y
        // costos, Iguala Netley + patrocinio (ver plan()).
        $esCostas = $caso->esCostas();

        return [
            'iguala' => $esCostas ? (float) $caso->iguala : (float) $caso->iguala + $hih,
            'patrocinio' => (bool) $caso->patrocinio_hih,
            'porcentaje' => (float) $caso->porcentaje_patrocinio,
            'monto_patrocinio' => $hih,
            'es_costas' => $esCostas,
            'iguala_netley' => $esCostas ? (float) $caso->iguala - $hih : (float) $caso->iguala,
            'monto_cliente' => (float) $caso->iguala,
            'pago_hoy' => $anticipo,
            // Saldo actual del caso (baja con cada cuota pagada), no solo
            // Iguala menos anticipo; "Pagado" es el total de pagos vigentes.
            'saldo_cliente' => (float) $caso->saldo,
            'pagado' => (float) $caso->pagos()->sum('monto'),
            'comision_porcentaje' => (float) $caso->comision_porcentaje,
            'comision_monto' => (float) $caso->comision_monto,
            'cuotas' => $conCuotas
                ? $caso->planesPago()->orderBy('numero')->get()->map(fn ($cuota) => [
                    'numero' => $cuota->numero,
                    'fecha' => $cuota->fecha,
                    'monto' => (float) $cuota->monto,
                    'nuevo_saldo' => (float) $cuota->nuevo_saldo,
                    'pagada_hoy' => $cuotaAnticipo !== null && (int) $cuotaAnticipo === (int) $cuota->numero,
                ])->all()
                : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    public static function resumenPlanHtml(array $plan, string $marcaAnticipo = ' (anticipo, hoy)'): HtmlString
    {
        $bs = fn (int | float $monto): string => self::bs($monto);

        // Una sola tabla de 4 columnas, todo alineado a la izquierda: las
        // filas del resumen usan las 2 primeras (las otras 2 quedan vacías)
        // y las cuotas las 4 — así resumen y cuotas comparten columnas y
        // quedan parejos.
        // nowrap: un monto ("Bs. 200") o una fecha nunca se parten en dos
        // líneas, aunque la etiqueta de la cuota 1 sea larga; si no entra,
        // la tabla se desplaza de lado (overflow-x en el contenedor).
        $celda = 'padding:4px 8px;text-align:left;white-space:nowrap;';
        $fila = fn (array $valores, string $estilo = ''): string => '<tr>'
            .implode('', array_map(fn (string $valor) => '<td style="'.$celda.$estilo.'">'.e($valor).'</td>', array_pad($valores, 4, '')))
            .'</tr>';
        $filaResumen = fn (string $etiqueta, string $valor, bool $fuerte = false): string => '<tr>'
            .'<td style="'.$celda.'color:#666;">'.e($etiqueta).'</td>'
            .'<td style="'.$celda.($fuerte ? 'font-weight:bold;' : '').'">'.e($valor).'</td>'
            .'<td style="'.$celda.'"></td><td style="'.$celda.'"></td></tr>';

        $html = '<div style="overflow-x:auto;"><table style="border-collapse:collapse;font-size:.875rem;"><tbody>';
        $porcentaje = rtrim(rtrim(number_format($plan['porcentaje'], 2), '0'), '.');

        // Mismos nombres siempre (también en costas y costos, donde el
        // saldo es Iguala Netley + patrocinio, ver plan()).
        $html .= $filaResumen('Iguala profesional', $bs($plan['iguala']));

        if ($plan['patrocinio']) {
            $html .= $filaResumen('Patrocinio HiH ('.$porcentaje.'%)', $bs($plan['monto_patrocinio']));
        }

        $html .= $filaResumen('Iguala Netley', $bs($plan['iguala_netley'] ?? $plan['monto_cliente']), fuerte: true);

        // Caso ya creado (planDeCaso: pestaña Pagos, cierre): solo el total
        // pagado hasta hoy, sin "Anticipo" (a pedido). En los pasos del
        // registro del caso (aún sin pagos) se muestra el anticipo.
        if (isset($plan['pagado'])) {
            $html .= $filaResumen('Total pagado', $bs($plan['pagado']));
        } else {
            $html .= $filaResumen('Anticipo', $bs($plan['pago_hoy']));
        }

        $html .= $filaResumen('Saldo', $bs($plan['saldo_cliente']), fuerte: true);

        // Comisión (los dos campos del paso 3, tal cual se cargaron), una
        // línea cada uno y solo si no es 0.
        $comisionPorcentaje = (float) ($plan['comision_porcentaje'] ?? 0);
        $comisionMonto = (float) ($plan['comision_monto'] ?? 0);

        if ($comisionPorcentaje > 0) {
            $html .= $filaResumen('Comisión (%)', rtrim(rtrim(number_format($comisionPorcentaje, 2), '0'), '.').'%');
        }

        if ($comisionMonto > 0) {
            $html .= $filaResumen('Comisión (Bs.)', $bs($comisionMonto));
        }

        if ($plan['cuotas'] !== []) {
            $html .= '<tr><td colspan="4" style="padding:6px 0;"></td></tr>';
            $html .= '<tr style="border-bottom:1px solid rgb(128 128 128 / .3);">'
                .implode('', array_map(fn (string $titulo) => '<th style="'.$celda.'">'.$titulo.'</th>', ['Cuota', 'Fecha', 'Monto', 'Saldo']))
                .'</tr>';

            foreach ($plan['cuotas'] as $cuota) {
                // La cuota 1 es el anticipo pagado hoy (ver plan()): se
                // marca acá para distinguirla, no es una fila aparte.
                $numero = $cuota['numero'].($cuota['pagada_hoy'] ? $marcaAnticipo : '');
                $html .= $fila([$numero, $cuota['fecha']->format('d/m/Y'), $bs($cuota['monto']), $bs($cuota['nuevo_saldo'])]);
            }
        }

        return new HtmlString($html.'</tbody></table></div>');
    }

    /**
     * Desglose del total de un caso reactivado (ver Caso::desgloseMontos()):
     * una línea por el proceso original y por cada reactivación, con el
     * patrocinio HiH y su porcentaje solo cuando no es 0. Null si el caso
     * nunca se reactivó.
     */
    public static function desgloseHtml(Caso $caso): ?HtmlString
    {
        $filas = $caso->desgloseMontos();

        if ($filas === []) {
            return null;
        }

        $celda = 'padding:3px 8px;text-align:left;white-space:nowrap;';
        $html = '<table style="border-collapse:collapse;font-size:.875rem;"><tbody>';
        $total = 0.0;

        foreach ($filas as $f) {
            $total += $f['monto'];
            $hih = $f['patrocinio'] > 0
                ? 'Patrocinio HiH '.rtrim(rtrim(number_format($f['porcentaje'], 2), '0'), '.').'%: '.self::bs($f['patrocinio'])
                : '';
            $html .= '<tr><td style="'.$celda.'color:#666;">'.e($f['etiqueta']).'</td>'
                .'<td style="'.$celda.'">'.e(self::bs($f['monto'])).'</td>'
                .'<td style="'.$celda.'color:#666;">'.e($hih).'</td></tr>';
        }

        $html .= '<tr style="border-top:1px solid rgb(128 128 128 / .3);"><td style="'.$celda.'font-weight:bold;">Total</td>'
            .'<td style="'.$celda.'font-weight:bold;">'.e(self::bs($total)).'</td><td></td></tr>';

        return new HtmlString($html.'</tbody></table>');
    }

    /**
     * Fecha estimada de fin del proceso: fecha de inicio + duración en
     * meses (sin fecha de inicio, desde hoy).
     */
    public static function fechaFinEstimada(mixed $meses, mixed $inicio = null): ?Carbon
    {
        if (! filled($meses) || (int) $meses <= 0) {
            return null;
        }

        $desde = filled($inicio) ? Carbon::parse($inicio)->startOfDay() : now()->startOfDay();

        return $desde->addMonthsNoOverflow((int) $meses);
    }

    /**
     * @return array<string, string>
     */
    protected static function atributosSoloLetras(): array
    {
        return [
            'data-enter-nav' => 'true',
            'oninput' => 'this.value=this.value.replace(/[0-9]/g,\'\')',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected static function atributosSoloNumeros(): array
    {
        return [
            'data-enter-nav' => 'true',
            'inputmode' => 'numeric',
            'oninput' => 'this.value=this.value.replace(/[^0-9]/g,\'\')',
        ];
    }

    /**
     * Campos del paso "Pago y plan de cuotas". Ya no es el último paso del
     * asistente (ver steps(), ahora sigue "Adjuntar documentos"), así que al
     * llegar al final de la cadena con Enter corresponde pasar al siguiente
     * paso con "Siguiente" — no hace falta bloquear el autoavance como
     * cuando este era el paso final (ver resources/js/filament/enter-navigation.js:
     * "Siguiente" ya está marcado con data-enter-submit en el propio Wizard,
     * igual que el botón real de guardar).
     *
     * @return array<string, string>
     */
    protected static function atributosEnterPago(): array
    {
        return [
            'data-enter-nav' => 'true',
        ];
    }
}
