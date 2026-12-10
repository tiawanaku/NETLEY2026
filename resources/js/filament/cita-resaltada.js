// Ficha del caso abierta desde el calendario de la Agenda (?cita=ID): lleva
// la vista hasta la cita resaltada (fila .netley-cita-resaltada, ver
// CitasRelationManager). Solo la primera vez que aparece en la página.
(function () {
    if (!/[?&]cita=\d+/.test(window.location.search)) return;

    var hecho = false;

    function buscar() {
        if (hecho) return;
        var fila = document.querySelector('.netley-cita-resaltada');
        if (!fila) return;
        hecho = true;
        fila.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    document.addEventListener('DOMContentLoaded', buscar);
    document.addEventListener('livewire:navigated', buscar);
    var obs = new MutationObserver(buscar);
    obs.observe(document.documentElement, { childList: true, subtree: true });
    setTimeout(function () { obs.disconnect(); }, 15000);
})();
