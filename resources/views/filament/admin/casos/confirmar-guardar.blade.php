{{--
    Confirmación antes de guardar un formulario de modal (ver
    SeguimientosRelationManager › registrarSeguimiento): el botón Guardar
    del pie dispara "netley-confirmar-guardar"; "Sí" (a la izquierda, con el
    foco, así un Enter confirma) envía el formulario y "No" vuelve a él.
    $mensaje: la pregunta.
--}}
<div
    x-data="{ abierto: false }"
    x-on:netley-confirmar-guardar.window="abierto = true; $nextTick(() => $refs.si.focus())"
    x-on:keydown.escape.stop.prevent="abierto = false"
>
    <template x-if="abierto">
        <div class="netley-confirmar" role="alertdialog" aria-modal="true" aria-labelledby="netley-confirmar-texto">
            <div class="netley-confirmar-caja">
                <x-filament::icon icon="heroicon-o-question-mark-circle" class="netley-confirmar-icono" />
                <p id="netley-confirmar-texto" class="netley-confirmar-texto">{{ $mensaje }}</p>
                <div class="netley-confirmar-botones">
                    <x-filament::button
                        x-ref="si"
                        type="button"
                        x-on:click="abierto = false; $wire.callMountedAction()"
                    >Sí</x-filament::button>
                    <x-filament::button
                        type="button"
                        color="gray"
                        x-on:click="abierto = false"
                    >No</x-filament::button>
                </div>
            </div>
        </div>
    </template>
</div>
