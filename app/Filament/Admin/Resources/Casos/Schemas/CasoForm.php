<?php

namespace App\Filament\Admin\Resources\Casos\Schemas;

use App\Enums\EstadoCaso;
use App\Filament\Admin\Forms\Components\CampoCiudad;
use App\Filament\Admin\Forms\Components\DelitoSelect;
use App\Filament\Admin\Support\CamposDenuncia;
use App\Filament\Admin\Support\CamposServicios;
use App\Filament\Admin\Support\ClienteCasoWizard;
use App\Filament\Admin\Support\DatosInstancia;
use App\Models\Caso;
use App\Support\Telefono;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class CasoForm
{
    /** Opciones de "Caso" en Detalles del proceso; "Otro" se escribe a mano. */
    public const TIPOS_CASO = [
        'nurej' => 'NUREJ',
        'cud' => 'CUD',
        'otro' => 'Otro',
    ];

    /** "Datos del demandante" / "Datos de los demandantes" / "Datos de la contraparte". */
    public static function tituloContraparte(?string $apersonamiento, int $cantidad): string
    {
        $rol = mb_strtolower(Caso::rolContraparte($apersonamiento, $cantidad));

        return match (true) {
            str_starts_with($rol, 'contraparte') => $cantidad > 1 ? 'Datos de las contrapartes' : 'Datos de la contraparte',
            $cantidad > 1 => 'Datos de los '.$rol,
            default => 'Datos del '.$rol,
        };
    }

    /** "Datos financieros del denunciado" / "… de los demandantes" / "… de la contraparte". */
    public static function tituloFinancierosContraparte(?string $apersonamiento, int $cantidad): string
    {
        return 'Datos financieros '.mb_substr(self::tituloContraparte($apersonamiento, $cantidad), mb_strlen('Datos '));
    }

    /**
     * Apersonamiento del cliente. Un valor fuera de la lista (casos
     * antiguos, u "Otros" especificado a mano) se agrega para que se vea.
     * Es live: cambia el encabezado de la contraparte.
     */
    protected static function apersonamiento(\Closure $isEditing): Select
    {
        return Select::make('apersonamiento')
            ->options(fn (?string $state) => collect(ClienteCasoWizard::APERSONAMIENTOS)
                ->when(filled($state), fn ($opciones) => $opciones->push($state))
                ->unique()
                ->mapWithKeys(fn ($v) => [$v => $v])
                ->all())
            ->native(false)
            ->live()
            ->disabled($isEditing);
    }

    public static function configure(Schema $schema): Schema
    {
        // Igual que en Consultas/Clientes: la ficha del caso queda de solo
        // lectura una vez creada — los cambios de estado se hacen con las
        // acciones dedicadas (Cerrar/Reactivar caso, ver CasoActions), no
        // editando estos campos directamente. Las pestañas de seguimiento,
        // documentación, pagos, fiscalías y juzgados siguen funcionando
        // normal, son RelationManagers aparte.
        // Con "Editar" en la ficha (EditCaso::$editando) se habilitan.
        $isEditing = fn (string $operation, $livewire): bool => $operation === 'edit' && ! ($livewire->editando ?? false);

        return $schema
            ->inlineLabel()
            ->components([
                Section::make('Datos del cliente')
                    ->schema([
                        TextInput::make('cliente_nombre')
                            ->label('Nombre completo')
                            ->dehydrated(false)
                            ->formatStateUsing(fn (?Caso $record) => $record?->cliente?->nombre_completo)
                            ->disabled(),
                        TextInput::make('cliente_ci')
                            ->label('Carnet de identidad')
                            ->dehydrated(false)
                            ->formatStateUsing(fn (?Caso $record) => $record?->cliente
                                ? trim($record->cliente->ci.($record->cliente->extension ? " ({$record->cliente->extension})" : ''))
                                : null)
                            ->disabled(),
                        TextInput::make('cliente_telefono')
                            ->label('Teléfono')
                            ->dehydrated(false)
                            ->formatStateUsing(fn (?Caso $record) => Telefono::formatear($record?->cliente?->telefono))
                            ->disabled(),
                        TextInput::make('cliente_whatsapp')
                            ->label('WhatsApp')
                            ->dehydrated(false)
                            ->formatStateUsing(fn (?Caso $record) => Telefono::formatear($record?->cliente?->whatsapp))
                            ->disabled(),
                        // En lugar de correo y dirección (a pedido): el
                        // apersonamiento del cliente en el caso.
                        // Editable con "Editar", como el resto de la ficha (a pedido).
                        self::apersonamiento($isEditing)->visibleOn('edit'),
                        // Colitigante cargado en el paso 2 (codemandado,
                        // codemandante…): solo lectura, solo si existe.
                        // Al final: colitigantes (codenunciados, codemandados…),
                        // misma disposición que en el paso 2. Con "Editar" se
                        // añaden o quitan; sin cargar, solo aparecen al editar.
                        Repeater::make('colitigantes')
                            ->label(fn (?Caso $record) => Caso::rolColitigante($record?->apersonamiento, 2))
                            ->inlineLabel(false)
                            ->schema([
                                TextInput::make('nombre')
                                    ->label('Nombre completo')
                                    ->inlineLabel(false)
                                    ->maxLength(255)
                                    ->nombrePropio(),
                                \App\Filament\Admin\Support\CamposCi::make(bloqueado: $isEditing, requerido: false)->inlineLabel(false),
                            ])
                            ->columns(['default' => 1, 'md' => 2])
                            ->reorderable(false)
                            ->addActionLabel(fn (?Caso $record) => 'Añadir otro '.mb_strtolower(Caso::rolColitigante($record?->apersonamiento)))
                            // Filas sin nombre no se guardan.
                            ->mutateDehydratedStateUsing(fn (?array $state) => array_values(array_map(
                                fn (array $p) => ['nombre' => $p['nombre'] ?? null, 'ci' => $p['ci'] ?? null, 'extension' => $p['extension'] ?? null],
                                array_filter($state ?? [], fn ($p) => filled($p['nombre'] ?? null)),
                            )) ?: null)
                            ->disabled($isEditing)
                            ->visible(fn (?Caso $record, $livewire) => ($livewire->editando ?? false) || ($record?->colitigantesCargados() ?? []) !== [])
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->columnSpanFull()
                    ->visible(fn (?Caso $record) => $record?->cliente !== null),

                // Contraparte: el encabezado es el rol opuesto al
                // apersonamiento del cliente (cliente Demandado → "Datos del
                // demandante"), en plural si son dos o más. Al editar se
                // pueden añadir más personas.
                Section::make(fn (Get $get) => self::tituloContraparte($get('apersonamiento'), count($get('contraparte') ?? [])))
                    ->icon('heroicon-o-users')
                    ->inlineLabel(false)
                    ->schema([
                        Repeater::make('contraparte')
                            ->hiddenLabel()
                            ->schema([
                                TextInput::make('nombre')->label('Nombre completo')->maxLength(255)->nombrePropio(),
                                TextInput::make('ci')->label('CI')->maxLength(30),
                                TextInput::make('abogado')->label('Abogado')->maxLength(255)->nombrePropio(),
                                TextInput::make('telefono')->label('Teléfono')->tel()->maxLength(30),
                            ])
                            ->columns(['default' => 1, 'md' => 2, 'xl' => 4])
                            ->defaultItems(1)
                            ->minItems(1)
                            ->reorderable(false)
                            ->live()
                            ->addActionLabel(fn (Get $get) => 'Añadir otro '.mb_strtolower(Caso::rolContraparte($get('apersonamiento'))))
                            // Filas vacías no se guardan.
                            ->mutateDehydratedStateUsing(fn (?array $state) => array_values(array_filter(
                                $state ?? [],
                                fn ($p) => collect($p)->filter(fn ($v) => filled($v))->isNotEmpty(),
                            )) ?: null)
                            ->disabled($isEditing),
                    ])
                    ->columnSpanFull()
                    // Caso eliminado: solo si tenía contraparte cargada.
                    ->visible(fn (?Caso $record) => ! $record?->trashed() || filled($record?->contraparte)),

                // Datos financieros de la contraparte: el título sigue al de
                // arriba (cliente Denunciante → "Datos financieros del
                // denunciado"). Tabla en filas (vista financieros-contraparte):
                // procesos judiciales, propiedades y vehículos con su cantidad
                // de documentos y "Ver" (con "Agregar" al editar); cuentas
                // bancarias y trabajo con contrato, solo Sí / No.
                Section::make(fn (Get $get) => self::tituloFinancierosContraparte($get('apersonamiento'), count($get('contraparte') ?? [])))
                    ->icon('heroicon-o-banknotes')
                    ->inlineLabel(false)
                    ->schema([
                        // Sí / No: los botones de la vista escriben aquí y se guardan con "Guardar".
                        Group::make([
                            \Filament\Forms\Components\Hidden::make('cuentas_bancarias'),
                            \Filament\Forms\Components\Hidden::make('trabajo_contrato'),
                        ])->statePath('financieros_contraparte'),
                        \Filament\Schemas\Components\View::make('filament.admin.casos.financieros-contraparte'),
                    ])
                    ->columnSpanFull()
                    ->visible(fn (string $operation, ?Caso $record) => $operation === 'edit'
                        && (! $record?->trashed() || filled($record?->financieros_contraparte) || filled($record?->bienes_contraparte))),

                // Caso eliminado: fecha y justificación, resaltadas (como
                // "Personal retirado").
                Section::make('Caso eliminado')
                    ->icon('heroicon-o-trash')
                    ->iconColor('danger')
                    ->visible(fn (?Caso $record) => (bool) $record?->trashed())
                    ->extraAttributes(['style' => 'border:2px solid rgb(220 38 38);background:rgba(220,38,38,.07);'])
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'lg' => 2])
                    ->schema([
                        Placeholder::make('eliminacionFecha')
                            ->label('Fecha')
                            ->content(fn (?Caso $record) => new HtmlString('<strong>'.e(($record?->fecha_eliminacion ?? $record?->deleted_at)?->format('d/m/Y') ?? '—').'</strong>')),
                        Placeholder::make('eliminacionMotivo')
                            ->label('Motivo')
                            ->content(fn (?Caso $record) => new HtmlString('<strong>'.e($record?->motivo_eliminacion ?: '—').'</strong>')),
                        Placeholder::make('eliminacionDocumento')
                            ->label('Documento')
                            ->content(fn (?Caso $record) => \App\Filament\Admin\Support\Eliminacion::enlaceDocumento($record?->documento_eliminacion)),
                    ]),

                // Mismos campos, orden y disposición que el paso 2
                // ("Proceso") del formulario de Cliente ejecutivo
                // (ClienteCasoWizard::camposProceso()).
                Section::make('Datos del proceso')
                    ->schema([
                        // Solo al crear un caso suelto; en la ficha el cliente
                        // ya se ve arriba, en "Datos del cliente".
                        Select::make('cliente_id')
                            ->label('Cliente')
                            ->relationship('cliente', 'nombres')
                            ->getOptionLabelFromRecordUsing(fn ($record) => $record->nombre_completo.' — CI '.$record->ci)
                            ->searchable(['nombres', 'ap_paterno', 'ci'])
                            ->preload()
                            ->required()
                            ->visibleOn('create')
                            ->columnSpanFull(),
                        // Primero lo que ya se llenó al dar de alta el caso
                        // (asistente de Cliente ejecutivo): materia legal, tipo
                        // de proceso, abogados, duración, fechas y nota.
                        ...array_map(fn ($field) => $field->disabled($isEditing), DelitoSelect::make(delitoLabel: 'Tipo de proceso')),
                        // Casos creados con materia / delito "Otros" (escritos a mano).
                        TextInput::make('materia_texto')
                            ->label('Materia legal (especificar)')
                            ->disabled()
                            ->dehydrated(false)
                            ->visible(fn (?string $state) => filled($state)),
                        TextInput::make('delito_texto')
                            ->label('Tipo de proceso (especificar)')
                            ->disabled()
                            ->dehydrated(false)
                            ->visible(fn (?string $state) => filled($state)),
                        Select::make('personal')
                            ->label('Abogado(s) asignado(s)')
                            ->relationship(
                                'personal',
                                'nombres',
                                modifyQueryUsing: fn ($query) => $query->where('profesion', 'Abogado'),
                            )
                            ->getOptionLabelFromRecordUsing(fn ($record) => $record->nombre_completo)
                            ->multiple()
                            ->searchable()
                            ->preload()
                            ->disabled($isEditing),
                        TextInput::make('duracion_meses')
                            ->label('Duración del proceso (meses)')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->disabled($isEditing),
                        DatePicker::make('fecha_inicio')->required()->default(now())->disabled($isEditing),
                        DatePicker::make('fecha_fin')->label('Fecha estimada de fin (aprox.)')->disabled($isEditing),
                        Textarea::make('descripcion')->label('Nota')->columnSpanFull()->inlineLabel(false)->disabled($isEditing),

                        // Después, los datos para complementar.
                        // Código que identifica al proceso (NUREJ, CUD u otro
                        // escrito a mano) y su detalle. En su propia grilla
                        // para que "Especificar" no corra los campos de abajo.
                        Grid::make(['default' => 1, 'lg' => 2])
                            ->schema([
                            Select::make('caso_tipo')
                                ->label('Caso')
                                ->options(self::TIPOS_CASO)
                                ->native(false)
                                ->placeholder('Seleccionar')
                                ->live()
                                ->afterStateUpdated(fn ($state, $set) => $state === 'otro' ? null : $set('caso_tipo_otro', null))
                                ->disabled($isEditing),
                            TextInput::make('caso_tipo_otro')
                                ->label('Especificar')
                                ->maxLength(100)
                                ->required(fn ($get) => $get('caso_tipo') === 'otro')
                                ->visible(fn ($get) => $get('caso_tipo') === 'otro')
                                ->disabled($isEditing),
                            TextInput::make('caso_detalle')
                                ->label('Detalle')
                                ->maxLength(255)
                                ->disabled($isEditing),
                            ])
                            ->columnSpanFull(),
                        // Fiscalía / juzgado que lleva el caso, según la
                        // materia (ver Support\DatosInstancia).
                        DatosInstancia::campos($isEditing),
                        // Apersonamiento a la izquierda (solo al crear un caso
                        // suelto; en la ficha va en "Datos del cliente") y
                        // "Servicios requeridos" al lado, como en el paso 2.
                        Grid::make(['default' => 1, 'md' => 2])
                            ->schema([
                                Group::make([
                                    self::apersonamiento($isEditing)->visibleOn('create'),
                                ]),
                                // Al editar la ficha (Editar) no se muestra (a pedido); en lectura sí.
                                CamposServicios::campo(disabled: $isEditing)->hidden(fn ($livewire) => (bool) ($livewire->editando ?? false)),
                            ])
                            ->columnSpanFull(),
                    ])
                    ->columns(['default' => 1, 'lg' => 2])
                    ->columnSpanFull(),

                // Lo que no está en el paso 2: solo al crear un caso suelto
                // (en la ficha se quitó a pedido). El estado se cambia con
                // Cerrar / Reactivar caso.
                Section::make('Otros datos del caso')
                    ->visible(fn (string $operation): bool => $operation === 'create')
                    ->schema([
                        Select::make('estado')
                            // "Eliminado" no se elige a mano: lo pone eliminar el caso.
                            ->options([EstadoCaso::Activo->value => EstadoCaso::Activo->getLabel(), EstadoCaso::Cerrado->value => EstadoCaso::Cerrado->getLabel()])
                            ->default(EstadoCaso::Activo)
                            ->required()
                            ->disabled($isEditing),
                        CampoCiudad::make('ciudad')->disabled($isEditing),
                        CamposDenuncia::denunciado()->disabled($isEditing),
                        CamposDenuncia::denuncias(conRelacion: true)->disabled($isEditing),
                    ])
                    ->columns(['default' => 1, 'lg' => 2])
                    ->columnSpanFull(),

                // Solo al crear un caso suelto: en la ficha no se muestra (a
                // pedido) — los montos se ven en la pestaña Pagos.
                Section::make('Finanzas')
                    ->visible(fn (string $operation): bool => $operation === 'create')
                    ->schema([
                        TextInput::make('iguala')->numeric()->integer()->prefix('Bs.')->default(0)->required()->disabled($isEditing),
                        TextInput::make('saldo')->numeric()->integer()->prefix('Bs.')->default(0)->required()->disabled($isEditing),
                        TextInput::make('pagado')->numeric()->integer()->prefix('Bs.')->default(0)->required()->disabled($isEditing),
                    ]),
            ]);
    }
}
