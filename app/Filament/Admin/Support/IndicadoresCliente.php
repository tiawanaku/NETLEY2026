<?php

namespace App\Filament\Admin\Support;

use App\Enums\EstadoCaso;
use App\Enums\EstadoCuota;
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
 *
 * Requiere `casos.planesPago` precargado (ver ClientesTable::modifyQueryUsing)
 * para no disparar una consulta por fila.
 */
class IndicadoresCliente
{
    public static function render(Cliente $cliente): HtmlString
    {
        return self::renderCasos($cliente->casos->filter(fn ($caso) => ! $caso->estado?->esCerrado()));
    }

    /**
     * Columna "Alerta" de la lista de casos en la ficha del cliente: los
     * mismos símbolos para un solo caso (sin alertas si está cerrado).
     */
    public static function renderCaso(Caso $caso): ?HtmlString
    {
        return $caso->estado?->esCerrado() || $caso->trashed() ? null : self::renderCasos(collect([$caso]));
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
    protected static function renderCasos($casosAbiertos): HtmlString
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

    protected static function icono(string $heroicon, string $color, string $titulo, ?string $url = null): string
    {
        $svg = svg($heroicon, '', ['style' => "width:1.25rem;height:1.25rem;color:{$color};"])->toHtml();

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
