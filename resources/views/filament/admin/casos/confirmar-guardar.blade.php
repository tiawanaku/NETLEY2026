{{--
    Confirmaciones dentro de un formulario de modal (ver
    SeguimientosRelationManager › registrarSeguimiento). "Sí" a la izquierda
    (con el foco: un Enter confirma) y "No" a la derecha.
    - Guardar: el botón Guardar del pie dispara "netley-confirmar-guardar";
      "Sí" envía el formulario.
    - Cancelar ($mensajeCancelar): la X, el botón Cancelar, un clic fuera del
      formulario o Escape preguntan antes de cerrar; "Sí" cierra sin
      guardar. El modal se configura sin cerrar solo (closeModalByClickingAway
      / closeModalByEscaping en false).
    $mensaje, $mensajeCancelar (opcional).
--}}
<div
    x-data="{
        abierto: false,
        modo: 'guardar',
        abrir(modo) {
            this.modo = modo;
            this.abierto = true;
            this.$nextTick(() => this.$refs.si?.focus());
        },
        confirmar() {
            this.abierto = false;
            if (this.modo === 'guardar') {
                $wire.callMountedAction();
            } else {
                $wire.unmountAction();
            }
        },
    }"
    x-on:netley-confirmar-guardar.window="abrir('guardar')"
    @if (filled($mensajeCancelar ?? null))
        x-init="
            const ventana = $el.closest('.fi-modal-window');
            const modal = $el.closest('.fi-modal');
            if (! ventana || ! modal) return;
            const visible = () => ventana.isConnected && ventana.offsetParent !== null;
            const alCerrar = (e) => {
                if (! visible()) return;
                const boton = e.target.closest('.fi-modal-close-btn, [data-confirmar-cancelar]');
                const afuera = e.type === 'mousedown' && modal.contains(e.target) && ! ventana.contains(e.target);
                if ((boton && ventana.contains(boton)) || afuera) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    if (! abierto) abrir('cancelar');
                }
            };
            const alEscape = (e) => {
                if (e.key !== 'Escape' || ! visible()) return;
                e.preventDefault();
                e.stopImmediatePropagation();
                if (abierto) { abierto = false; } else { abrir('cancelar'); }
            };
            document.addEventListener('click', alCerrar, true);
            document.addEventListener('mousedown', alCerrar, true);
            document.addEventListener('keydown', alEscape, true);
            const limpiar = new MutationObserver(() => {
                if (! ventana.isConnected) {
                    document.removeEventListener('click', alCerrar, true);
                    document.removeEventListener('mousedown', alCerrar, true);
                    document.removeEventListener('keydown', alEscape, true);
                    limpiar.disconnect();
                }
            });
            limpiar.observe(document.body, { childList: true, subtree: true });
        "
    @endif
    x-on:keydown.escape.stop.prevent="abierto = false"
>
    <template x-if="abierto">
        <div class="netley-confirmar" role="alertdialog" aria-modal="true" aria-labelledby="netley-confirmar-texto">
            <div class="netley-confirmar-caja">
                <x-filament::icon icon="heroicon-o-question-mark-circle" class="netley-confirmar-icono" />
                <p id="netley-confirmar-texto" class="netley-confirmar-texto"
                    x-text="modo === 'guardar' ? @js($mensaje) : @js($mensajeCancelar ?? '')"></p>
                <div class="netley-confirmar-botones">
                    <x-filament::button x-ref="si" type="button" x-on:click="confirmar()">Sí</x-filament::button>
                    <x-filament::button type="button" color="gray" x-on:click="abierto = false">No</x-filament::button>
                </div>
            </div>
        </div>
    </template>
</div>
