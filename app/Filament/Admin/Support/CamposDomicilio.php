<?php

namespace App\Filament\Admin\Support;

use Afsakar\LeafletMapPicker\LeafletMapPicker;
use App\Filament\Admin\Forms\Components\CampoCiudad;
use App\Support\PaisesCiudades;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Campos de domicilio compartidos por Consulta, el wizard "Cliente
 * Ejecutivo"/"Crear cliente" y la ficha del cliente, para que la consulta
 * capture lo mismo que luego se pasa al cliente.
 *
 * $bloqueado acepta lo mismo que ->disabled() de cada formulario (bool o
 * closure con $operation/$livewire).
 */
class CamposDomicilio
{
    /** Centro inicial del mapa cuando aún no hay punto: La Paz. */
    public const CENTRO_MAPA = ['lat' => -16.4955, 'lng' => -68.1336];

    /** Columnas que la consulta pasa tal cual al cliente. */
    public const COLUMNAS = [
        'pais',
        'provincia',
        'ciudad',
        'direccion',
        'zona',
        'calles',
        'numero_domicilio',
        'tipo_inmueble',
        'indicaciones_domicilio',
        'ubicacion',
    ];

    /**
     * País/Provincia/Ciudad usan la API pública countriesnow.space como
     * sugerencias (datalist), en cascada; siguen siendo texto libre porque
     * esa API no cubre poblaciones pequeñas de Bolivia.
     *
     * @return array<int, TextInput>
     */
    public static function region(bool|Closure $bloqueado = false): array
    {
        return [
            TextInput::make('pais')
                ->label('País')
                ->default('Bolivia')
                ->live(onBlur: true)
                ->datalist(fn () => PaisesCiudades::paises())
                ->regex('/^[^0-9]*$/')
                ->disabled($bloqueado)
                ->extraInputAttributes(self::atributosSoloLetras()),
            TextInput::make('provincia')
                ->live(onBlur: true)
                ->datalist(fn (Get $get) => PaisesCiudades::provincias($get('pais')))
                ->regex('/^[^0-9]*$/')
                ->disabled($bloqueado)
                ->extraInputAttributes(self::atributosSoloLetras()),
            // Departamentos de Bolivia + ciudades de la provincia; o a mano.
            CampoCiudad::make('ciudad')
                ->conDepartamentos(fn (Get $get) => blank($get('pais')) || mb_strtolower(trim((string) $get('pais'))) === 'bolivia')
                ->sugerencias(fn (Get $get) => PaisesCiudades::ciudades($get('pais'), $get('provincia')))
                ->regex('/^[^0-9]*$/')
                ->disabled($bloqueado)
                ->extraInputAttributes(self::atributosSoloLetras()),
        ];
    }

    /** Tipo de inmueble (casillas al lado de "N° casa / depto."; se pueden marcar varias). */
    public const TIPOS_INMUEBLE = [
        'departamento' => 'Departamento',
        'casa' => 'Casa',
        'terreno' => 'Terreno',
    ];

    /**
     * Orden pedido: N° casa / depto. con el tipo de inmueble al lado, y
     * debajo Zona / barrio y Calle(s).
     *
     * @return array<int, TextInput|Textarea|CheckboxList>
     */
    public static function detalle(bool|Closure $bloqueado = false): array
    {
        return [
            TextInput::make('numero_domicilio')->label('N° casa / depto.')->maxLength(50)->placeholder('Ej. 1234, Edif. Sol, Piso 3, Dpto. B')->disabled($bloqueado)->extraInputAttributes(['data-enter-nav' => 'true']),
            CheckboxList::make('tipo_inmueble')
                ->label('Tipo de inmueble')
                ->options(self::TIPOS_INMUEBLE)
                // Las tres en una fila, sin cortar "Departamento" (ver
                // .netley-checks-en-linea en admin-theme.css).
                ->extraAttributes(['class' => 'netley-checks-en-linea'])
                ->disabled($bloqueado),
            TextInput::make('zona')->label('Zona / barrio')->maxLength(100)->disabled($bloqueado)->extraInputAttributes(['data-enter-nav' => 'true']),
            TextInput::make('calles')->label('Calle(s)')->maxLength(200)->placeholder('Ej. Av. Arce esq. Calle 2')->disabled($bloqueado)->extraInputAttributes(['data-enter-nav' => 'true']),
            Textarea::make('indicaciones_domicilio')
                ->label('Indicaciones')
                ->placeholder('Referencias para llegar: color de la fachada, a lado de…, portón negro, etc.')
                ->maxLength(500)
                ->rows(2)
                ->disabled($bloqueado)
                ->columnSpanFull()
                // Ver .netley-campo-ancho-alineado en admin-theme.css.
                ->extraFieldWrapperAttributes(['class' => 'netley-campo-ancho-alineado']),
        ];
    }

    /**
     * El plugin solo mira readOnly()/disabled() como valor fijo (no evalúa
     * closures), así que el bloqueo dinámico se aplica apagando el clic y el
     * arrastre del marcador.
     */
    public static function mapa(bool|Closure $bloqueado = false): LeafletMapPicker
    {
        $editable = $bloqueado instanceof Closure
            ? fn (LeafletMapPicker $component) => ! $component->evaluate($bloqueado)
            : ! $bloqueado;

        $mapa = LeafletMapPicker::make('ubicacion');

        // El plugin arma su config una sola vez (wire:ignore): al pasar de
        // lectura a edición (botón "Editar" de la consulta) seguía sin
        // permitir clic. Una clave distinta por modo hace que Livewire lo
        // vuelva a dibujar con la config nueva.
        if ($bloqueado instanceof Closure) {
            $mapa->key(fn (LeafletMapPicker $component) => 'ubicacion-'.($component->evaluate($bloqueado) ? 'lectura' : 'edicion'));
        }

        return $mapa
            ->label('Ubicación del domicilio')
            ->helperText('Haz clic en el mapa (o arrastra el marcador) para marcar el domicilio.')
            ->defaultLocation(self::CENTRO_MAPA)
            ->defaultZoom(13)
            ->height('320px')
            ->draggable($editable)
            ->clickable($editable)
            ->myLocationButtonLabel('Mi ubicación')
            ->customMarker(self::marcadorMapa())
            ->columnSpanFull()
            ->inlineLabel(false);
    }

    /**
     * Marcador del mapa: el ícono heroicon-s-map-pin de Filament como imagen
     * SVG (Leaflet necesita una URL de imagen).
     *
     * @return array<string, mixed>
     */
    public static function marcadorMapa(): array
    {
        $svg = str_replace(
            'fill="currentColor"',
            'fill="#dc2626" stroke="#ffffff" stroke-width="1" width="40" height="40"',
            svg('heroicon-s-map-pin')->toHtml(),
        );

        return [
            'iconUrl' => 'data:image/svg+xml;base64,'.base64_encode($svg),
            'iconSize' => [40, 40],
            'iconAnchor' => [20, 38],
            'popupAnchor' => [0, -38],
        ];
    }

    /**
     * Solo se guarda un punto marcado de verdad; si no se tocó el mapa (o
     * llega algo inválido) queda sin ubicación.
     *
     * @return array{lat: float, lng: float}|null
     */
    public static function ubicacionValida(mixed $ubicacion): ?array
    {
        $lat = $ubicacion['lat'] ?? null;
        $lng = $ubicacion['lng'] ?? null;

        if (! is_numeric($lat) || ! is_numeric($lng)
            || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return null;
        }

        return ['lat' => (float) $lat, 'lng' => (float) $lng];
    }

    /**
     * @return array<string, string>
     */
    protected static function atributosSoloLetras(): array
    {
        return [
            'data-enter-nav' => 'true',
            'oninput' => 'this.value=this.value.replace(/[0-9]/g,\'\')',
            // Evita que Chrome ofrezca direcciones guardadas encima de las
            // sugerencias del <datalist> (detecta "pais"/"ciudad" como
            // campos de dirección).
            'autocomplete' => 'off',
        ];
    }
}
