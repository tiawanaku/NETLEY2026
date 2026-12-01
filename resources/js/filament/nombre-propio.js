// Datos personales: al salir del campo, primera letra de cada palabra en
// mayúscula y el resto en minúscula (mismas reglas que App\Support\NombrePropio).
(function () {
    const PARTICULAS = ['de', 'del', 'la', 'las', 'los', 'el', 'y', 'e', 'da', 'das', 'do', 'dos', 'van', 'von'];

    function aplicar(texto) {
        const limpio = texto.trim();
        if (limpio === '') return texto;

        return limpio.split(/\s+/).map((palabra, i) => {
            const minus = palabra.toLocaleLowerCase('es');
            if (i > 0 && PARTICULAS.includes(minus)) return minus;
            return minus.replace(/(^|[-'’(])(\p{Ll})/gu, (_, antes, letra) => antes + letra.toLocaleUpperCase('es'));
        }).join(' ');
    }

    document.addEventListener('focusout', (e) => {
        const campo = e.target;
        if (!(campo instanceof HTMLInputElement) || !campo.matches('[data-nombre-propio]')) return;

        const nuevo = aplicar(campo.value);
        if (nuevo !== campo.value) {
            campo.value = nuevo;
            // Para que Livewire / Alpine tomen el valor corregido.
            campo.dispatchEvent(new Event('input', { bubbles: true }));
            campo.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }, true);
})();
