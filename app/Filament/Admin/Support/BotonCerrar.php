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
            'destino' => self::destino($pagina->getBreadcrumbs()),
            'escritorio' => Filament::getUrl(),
        ])->render();
    }

    /** Último escalón con enlace que no sea la pantalla actual. */
    private static function destino(array $migas): ?string
    {
        // La dirección completa de la pantalla (con ?cliente=…, ?caso=…: el
        // nivel anterior puede ser la misma página con otros datos). En una
        // actualización de Livewire, la de la página original.
        $actual = self::normalizar(Livewire::isLivewireRequest() ? Livewire::originalUrl() : request()->fullUrl());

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
        ksort($parametros);

        return rtrim($partes['path'] ?? '', '/').($parametros ? '?'.http_build_query($parametros) : '');
    }
}
