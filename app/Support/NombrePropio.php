<?php

namespace App\Support;

use Filament\Forms\Components\TextInput;

/**
 * Datos personales con la primera letra de cada palabra en mayúscula y el
 * resto en minúscula ("MARÍA DE LOS ÁNGELES quispe" → "María de los
 * Ángeles Quispe"). Notas, detalles, descripciones, correos, etc. quedan
 * libres. Se aplica en el navegador al salir del campo
 * (resources/js/filament/nombre-propio.js, mismas reglas) y otra vez al
 * guardar, por si el texto se pegó o llegó sin pasar por el navegador.
 */
class NombrePropio
{
    /**
     * Campos que se corrigen solos en todo el panel (por nombre del campo;
     * en campos anidados, el último tramo: "datos_instancia.fiscalia.nombre_fiscal").
     * "nombre" a secas no está porque en algunos formularios es el nombre de
     * un documento: esos campos usan ->nombrePropio() a mano.
     */
    public const CAMPOS = [
        'nombres', 'ap_paterno', 'ap_materno', 'apellido',
        'nombre_fiscal', 'nombre_juez', 'secretaria', 'investigador',
        'otro_funcionario', 'auxiliar', 'oficial', 'nombre_contacto',
        'denunciado', 'nacionalidad', 'ciudad_residencia',
        'pais', 'provincia', 'zona', 'calles', 'direccion',
    ];

    /** Palabras que van en minúscula salvo al inicio. */
    public const PARTICULAS = ['de', 'del', 'la', 'las', 'los', 'el', 'y', 'e', 'da', 'das', 'do', 'dos', 'van', 'von'];

    public static function aplicar(mixed $texto): mixed
    {
        if (! is_string($texto) || trim($texto) === '') {
            return $texto;
        }

        $palabras = preg_split('/\s+/u', trim($texto));

        foreach ($palabras as $i => $palabra) {
            $minus = mb_strtolower($palabra, 'UTF-8');

            $palabras[$i] = $i > 0 && in_array($minus, self::PARTICULAS, true)
                ? $minus
                // También después de guion o apóstrofo: "Pérez-Gómez", "D'Angelo".
                : preg_replace_callback(
                    "/(^|[-'’(])(\p{Ll})/u",
                    fn ($m) => $m[1].mb_strtoupper($m[2], 'UTF-8'),
                    $minus,
                );
        }

        return implode(' ', $palabras);
    }

    public static function esCampo(?string $nombre): bool
    {
        return $nombre !== null && in_array(last(explode('.', $nombre)), self::CAMPOS, true);
    }

    /** Marca el campo para el navegador y lo corrige al guardar. */
    public static function configurar(TextInput $campo): TextInput
    {
        // La marca va en los atributos "Alpine" (también llegan al <input>)
        // porque muchos campos definen después sus propios
        // extraInputAttributes() y la borrarían.
        return $campo
            ->extraAlpineAttributes(['data-nombre-propio' => 'true'], merge: true)
            ->autocapitalize('words')
            ->mutateDehydratedStateUsing(fn ($state) => self::aplicar($state));
    }
}
