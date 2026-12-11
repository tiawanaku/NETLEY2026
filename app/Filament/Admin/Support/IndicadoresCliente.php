<?php

namespace App\Filament\Admin\Support;

use App\Enums\EstadoCaso;
use App\Enums\EstadoCuota;
use App\Filament\Admin\Resources\Casos\Schemas\CierreCasoSchema;
use App\Models\Caso;
use App\Models\Cliente;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/**
 * Columna "Indicadores" de la tabla de Clientes: símbolos por fila,
 * calculados sobre los casos ABIERTOS del cliente (no Cerrado) — el peor
 * caso entre varios manda, para que la fila avise aunque sea uno solo de
 * sus procesos el atrasado.
 *
 * - $ (pagos): verde al día, amarillo con 1-5 días de atraso en alguna
 *   cuota, rojo con más de 5.
 * - Balanza (vencimiento del proceso): verde normal, amarillo a ~15 días o
 *   menos de la fecha de fin, rojo a 1 día o menos (incluye ya vencido).
 * - Documento (alerta, solo si corresponde): algún caso quedó con
 *   "documentos_pendientes" (ver ClienteCasoWizard) y todavía no se le
 *   subió ninguno.
 * - Apretón de manos (Hand i Hand, solo si corresponde): algún caso tiene
 *   patrocinio HiH; enlace a la ficha de ese caso. Solo en la lista de
 *   Clientes y en los casos de la ficha del cliente ($conPatrocinio), no en
 *   el Escritorio.
 *
 * Requiere `casos.planesPago` precargado (ver ClientesTable::modifyQueryUsing)
 * para no disparar una consulta por fila.
 */
class IndicadoresCliente
{
    public static function render(Cliente $cliente, bool $conPatrocinio = false): HtmlString
    {
        return self::renderCasos($cliente->casos->filter(fn ($caso) => ! $caso->estado?->esCerrado()), $conPatrocinio);
    }

    /**
     * Columna "Alerta" de la lista de casos en la ficha del cliente: los
     * mismos símbolos para un solo caso (sin alertas si está cerrado).
     */
    public static function renderCaso(Caso $caso, bool $conPatrocinio = false): ?HtmlString
    {
        return $caso->estado?->esCerrado() || $caso->trashed() ? null : self::renderCasos(collect([$caso]), $conPatrocinio);
    }

    /**
     * Cada ícono con alerta (amarillo / rojo, o el de documento) es un
     * enlace a donde se soluciona:
     * - $: Pagos › Registrar pagos con ese cliente ya elegido;
     * - balanza: la ficha del caso que vence (Datos del caso, fecha de fin);
     * - documento: la pestaña Documentos del caso que lo tiene pendiente.
     * En verde no hay nada que solucionar: sin enlace.
     *
     * @param  \Illuminate\Support\Collection<int, Caso>  $casosAbiertos
     */
    protected static function renderCasos($casosAbiertos, bool $conPatrocinio = false): HtmlString
    {
        [$colorPago, $tituloPago, $casoPago] = self::estadoPago($casosAbiertos);
        [$colorVencimiento, $tituloVencimiento, $casoVence] = self::estadoVencimiento($casosAbiertos);

        $html = self::icono('heroicon-o-currency-dollar', $colorPago, $tituloPago,
            $colorPago !== self::VERDE && $casoPago ? \App\Filament\Admin\Pages\NuevoPago::getUrl(['cliente' => $casoPago->cliente_id]) : null)
            .self::icono('heroicon-o-scale', $colorVencimiento, $tituloVencimiento,
                $colorVencimiento !== self::VERDE && $casoVence ? self::urlCaso($casoVence) : null);

        if ($casoDoc = $casosAbiertos->first(fn (Caso $caso) => (bool) $caso->documentos_pendientes)) {
            // Pestañas del caso: Pagos (0), Documentos (1), Datos judiciales (2), Citas (3).
            $html .= self::icono('heroicon-o-document-arrow-up', self::AMARILLO, 'Falta subir el documento de un caso', self::urlCaso($casoDoc).'?relation=1');
        }

        if ($conPatrocinio && $casoHih = $casosAbiertos->first(fn (Caso $caso) => CierreCasoSchema::tienePatrocinio($caso))) {
            $html .= self::icono(self::SVG_HAND_I_HAND, self::AZUL,
                'Patrocinio Hand i Hand: Bs. '.number_format((float) $casoHih->monto_patrocinio, 2, '.', ',').' — clic para ver el caso',
                self::urlCaso($casoHih));
        }

        return new HtmlString($html);
    }

    protected static function urlCaso(Caso $caso): string
    {
        return \App\Filament\Admin\Resources\Casos\CasoResource::getUrl('edit', ['record' => $caso->getKey()]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Caso>  $casos
     * @return array{0: string, 1: string, 2: ?Caso}
     */
    protected static function estadoPago($casos): array
    {
        $hoy = now()->startOfDay();

        $masAtrasada = $casos
            ->flatMap(fn (Caso $caso) => $caso->planesPago->map(fn ($cuota) => [$caso, $cuota]))
            ->filter(fn ($par) => $par[1]->estado === EstadoCuota::Pendiente && $par[1]->fecha->startOfDay()->lt($hoy))
            ->sortByDesc(fn ($par) => $par[1]->fecha->startOfDay()->diffInDays($hoy))
            ->first();

        $diasAtraso = $masAtrasada ? $masAtrasada[1]->fecha->startOfDay()->diffInDays($hoy) : 0;
        $caso = $masAtrasada[0] ?? null;

        if (! $diasAtraso) {
            return [self::VERDE, 'Pagos al día', null];
        }

        if ($diasAtraso <= 5) {
            return [self::AMARILLO, "Pago atrasado {$diasAtraso} día(s) — clic para registrar el pago", $caso];
        }

        return [self::ROJO, "Pago atrasado {$diasAtraso} día(s) — clic para registrar el pago", $caso];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Caso>  $casos
     * @return array{0: string, 1: string, 2: ?Caso}
     */
    protected static function estadoVencimiento($casos): array
    {
        $caso = $casos->filter(fn (Caso $c) => $c->fecha_fin !== null)->sortBy('fecha_fin')->first();
        /** @var Carbon|null $proximaFecha */
        $proximaFecha = $caso?->fecha_fin;

        if (! $proximaFecha) {
            return [self::VERDE, 'Sin fecha de vencimiento próxima', null];
        }

        $diasRestantes = (int) now()->startOfDay()->diffInDays($proximaFecha->copy()->startOfDay(), false);
        $clic = ' — clic para ver el proceso';

        if ($diasRestantes <= 1) {
            return $diasRestantes < 0
                ? [self::ROJO, 'Proceso vencido hace '.abs($diasRestantes).' día(s)'.$clic, $caso]
                : [self::ROJO, ($diasRestantes === 0 ? 'Vence hoy' : 'Vence mañana').$clic, $caso];
        }

        if ($diasRestantes <= 15) {
            return [self::AMARILLO, "Vence en {$diasRestantes} día(s)".$clic, $caso];
        }

        return [self::VERDE, "Vence en {$diasRestantes} día(s)", null];
    }

    protected const VERDE = '#16a34a';

    protected const AMARILLO = '#ca8a04';

    protected const ROJO = '#dc2626';

    protected const AZUL = '#2563eb';

    /** Apretón de manos (Hand i Hand); Heroicons no tiene uno. Trazo de Lucide "handshake" (licencia ISC). */
    protected const SVG_HAND_I_HAND = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" style="width:1.25rem;height:1.25rem;color:%s;"><path d="m11 17 2 2a1 1 0 1 0 3-3"/><path d="m14 14 2.5 2.5a1 1 0 1 0 3-3l-3.88-3.88a3 3 0 0 0-4.24 0l-.88.88a1 1 0 1 1-3-3l2.81-2.81a5.79 5.79 0 0 1 7.06-.87l.47.28a2 2 0 0 0 1.42.25L21 4"/><path d="m21 3 1 11h-2"/><path d="M3 3 2 14l6.5 6.5a1 1 0 1 0 3-3"/><path d="M3 4h8"/></svg>';

    protected static function icono(string $heroicon, string $color, string $titulo, ?string $url = null): string
    {
        // Un heroicon por nombre, o un <svg> propio con %s en el lugar del color.
        $svg = str_starts_with($heroicon, '<svg')
            ? sprintf($heroicon, $color)
            : svg($heroicon, '', ['style' => "width:1.25rem;height:1.25rem;color:{$color};"])->toHtml();

        if ($url) {
            // La celda ya está dentro del enlace de la fila (a la ficha del
            // cliente) y un <a> dentro de otro <a> no es válido: el ícono es
            // un <span> que navega por su cuenta y frena el clic de la fila.
            // Ctrl/Cmd o la rueda del mouse: en otra pestaña.
            $js = "event.preventDefault();event.stopPropagation();(event.ctrlKey||event.metaKey||event.button===1)?window.open(this.dataset.href,'_blank'):(window.location.href=this.dataset.href)";

            return '<span role="link" tabindex="0" data-href="'.e($url).'" title="'.e($titulo).'" class="netley-alerta-link"'
                .' onclick="'.e($js).'" onauxclick="'.e($js).'"'
                .' onkeydown="if(event.key===\'Enter\'){'.e($js).'}"'
                .' style="display:inline-flex;margin-right:.5rem;vertical-align:middle;cursor:pointer;">'.$svg.'</span>';
        }

        return '<span title="'.e($titulo).'" style="display:inline-flex;margin-right:.5rem;vertical-align:middle;">'.$svg.'</span>';
    }
}
