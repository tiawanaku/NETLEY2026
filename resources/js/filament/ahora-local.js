// Campos marcados con data-ahora="fecha" | "hora" (informe de actuados, ver
// SeguimientoProceso::formularioInforme): al aparecer vacíos se llenan con la
// fecha / hora del EQUIPO (reloj de esta computadora o celular). Se pueden
// cambiar; cada campo se llena una sola vez, así que si se borra a propósito
// no vuelve a llenarse.
(function () {
    // Se recuerda cada campo (el elemento mismo, no su id: los de la tabla del
    // informe no tienen id ni name). Al volver a abrir la ventana los campos
    // son nuevos y se llenan otra vez con la hora del momento.
    var llenados = new WeakSet();

    function dosDigitos(n) {
        return String(n).padStart(2, '0');
    }

    function valorAhora(tipo) {
        var d = new Date();

        if (tipo === 'fecha') {
            return d.getFullYear() + '-' + dosDigitos(d.getMonth() + 1) + '-' + dosDigitos(d.getDate());
        }

        return dosDigitos(d.getHours()) + ':' + dosDigitos(d.getMinutes());
    }

    function llenar() {
        document.querySelectorAll('input[data-ahora]').forEach(function (campo) {
            if (llenados.has(campo)) {
                return;
            }

            llenados.add(campo);

            if (campo.value) {
                return;
            }

            campo.value = valorAhora(campo.getAttribute('data-ahora'));
            // Para que Livewire tome el valor.
            campo.dispatchEvent(new Event('input', { bubbles: true }));
            campo.dispatchEvent(new Event('change', { bubbles: true }));
        });
    }

    var pendiente = null;

    new MutationObserver(function () {
        // Agrupa los cambios del DOM (modal abriéndose, tarjeta nueva) en uno.
        clearTimeout(pendiente);
        pendiente = setTimeout(llenar, 150);
    }).observe(document.documentElement, { childList: true, subtree: true });

    document.addEventListener('DOMContentLoaded', llenar);
})();
