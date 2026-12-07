<?php

namespace App\Filament\Admin\Support;

use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Livewire\Livewire;

/**
 * Botón "X" arriba a la derecha de cada pantalla (render hook de la
 * cabecera, ver AdminPanelProvider): funciona como una escalera de la ruta
 * de navegación, no como "atrás" del navegador. Cada clic baja un escalón:
 * Proceso N° 94 → ficha del cliente (sus procesos) → Clientes ejecutivos →
 * Escritorio. Va al último escalón con enlace antes de la pantalla actual;
 * si no hay (pantalla principal del menú), al Escritorio. No se muestra en
 * el Escritorio.
 */
class BotonCerrar
{
    public static function render(): string
    {
        $pagina = Livewire::current();

        if (! $pagina || ! method_exists($pagina, 'getBreadcrumbs') || $pagina instanceof Dashboard) {
            return '';
        }

        return view('filament.admin.boton-cerrar', [
            'destino' => self::destino($pagina->getBreadcrumbs(), self::urlActual($pagina)),
            'escritorio' => Filament::getUrl(),
        ])->render();
    }

    /** Estado de tablas de Filament en la dirección: no cambia de "pantalla". */
    private const IGNORAR = ['search', 'sort', 'filters', 'grouping', 'reordering', 'page'];

    /**
     * Dirección completa de la pantalla tal como está ahora (con ?cliente=…,
     * ?caso=…, ?relation=…: el nivel anterior puede ser la misma página con
     * otros datos). En una actualización de Livewire (elegir un cliente,
     * cambiar de pestaña) Livewire::originalUrl() da solo la ruta, sin esos
     * parámetros: se completan con los de la página (Referer) y con los
     * valores actuales de sus propiedades #[Url].
     */
    private static function urlActual(object $pagina): string
    {
        if (! Livewire::isLivewireRequest()) {
            return request()->fullUrl();
        }

        $ruta = Livewire::originalUrl();
        $parametros = [];

        $referer = (string) request()->header('Referer');
        if ($referer !== '' && rtrim((string) parse_url($referer, PHP_URL_PATH), '/') === rtrim((string) parse_url($ruta, PHP_URL_PATH), '/')) {
            parse_str((string) parse_url($referer, PHP_URL_QUERY), $parametros);
        }

        foreach ((new \ReflectionObject($pagina))->getProperties(\ReflectionProperty::IS_PUBLIC) as $propiedad) {
            $url = $propiedad->getAttributes(\Livewire\Attributes\Url::class)[0] ?? null;

            if (! $url || $propiedad->isStatic()) {
                continue;
            }

            $clave = $url->newInstance()->as ?? $propiedad->getName();
            $valor = $propiedad->isInitialized($pagina) ? $propiedad->getValue($pagina) : null;

            if (blank($valor) || ($propiedad->hasDefaultValue() && $valor === $propiedad->getDefaultValue())) {
                unset($parametros[$clave]);
            } elseif (is_scalar($valor)) {
                $parametros[$clave] = (string) $valor;
            }
        }

        return $ruta.($parametros ? '?'.http_build_query($parametros) : '');
    }

    /** Último escalón con enlace que no sea la pantalla actual. */
    private static function destino(array $migas, string $urlActual): ?string
    {
        $actual = self::normalizar($urlActual);

        $destino = null;

        foreach ($migas as $url => $texto) {
            if (is_string($url) && $url !== '' && self::normalizar($url) !== $actual) {
                $destino = $url;
            }
        }

        return $destino;
    }

    /** Ruta + parámetros ordenados, para comparar direcciones. */
    private static function normalizar(string $url): string
    {
        $partes = parse_url(html_entity_decode($url));
        parse_str($partes['query'] ?? '', $parametros);
        $parametros = array_diff_key($parametros, array_flip(self::IGNORAR));
        ksort($parametros);

        return rtrim($partes['path'] ?? '', '/').($parametros ? '?'.http_build_query($parametros) : '');
    }
}
