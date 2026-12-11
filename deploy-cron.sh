#!/usr/bin/env bash
#
# Despliegue automático por cron, en DOS FASES (el servidor se actualiza solo
# desde GitHub).
#
#   Fase 1 (automática): cada commit nuevo en main se despliega en
#           agenda.netley.site (~/agenda_app).
#   Fase 2 (con aprobación): netley.bo (~/netley_app + ~/public_html) se
#           actualiza solo cuando se aprueba desde la Terminal de cPanel,
#           después de revisar agenda:
#
#             git -C ~/agenda_app rev-parse HEAD > ~/deploy_tmp/aprobar_netley
#
#           Ese comando aprueba exactamente el commit que está en agenda. En la
#           siguiente ejecución del cron (máx. 5 minutos) netley.bo pasa a ese
#           commit. La aprobación se consume: cada despliegue de netley.bo
#           necesita una aprobación nueva.
#
# Cada ejecución toma un lock (flock) para no correr dos despliegues a la vez.
# La fase 2 se procesa antes que la fase 1, así una aprobación nunca se aplica
# a un commit de agenda que todavía no se revisó.
#
# Estado en ~/deploy_tmp:
#   agenda_ok       último commit desplegado con éxito en agenda.
#   netley_ok       último commit desplegado con éxito en netley.bo.
#   aprobar_netley  aprobación pendiente (commit a desplegar en netley.bo).
#   fallo_agenda    commit que falló en agenda. No se reintenta ese mismo
#                   commit (para no repetir respaldos y migraciones cada 5
#                   minutos); se sigue cuando llega un commit nuevo (arreglo o
#                   revert). Para reintentarlo: rm ~/deploy_tmp/fallo_agenda
#   fallo_netley    commit que falló en netley.bo. Para reintentarlo, volver a
#                   aprobar con el comando de arriba.
#
# Línea de cron (cPanel -> Cron Jobs), en una sola línea:
#   */5 * * * * mkdir -p $HOME/logs && { cd $HOME/agenda_app && git fetch -q origin main && /bin/bash -c "$(git show origin/main:deploy-cron.sh)"; } >> $HOME/logs/deploy.log 2>&1
#
# Así siempre corre la versión de este script que está en main.

set -Euo pipefail
export PATH="/usr/local/bin:/usr/bin:/bin:${PATH:-}"

APP_AGENDA="$HOME/agenda_app"
APP_NETLEY="$HOME/netley_app"
PUBLICO_NETLEY="$HOME/public_html"
ESTADO="$HOME/deploy_tmp"
LOG="$HOME/logs/deploy.log"
RAMA=main
COMANDO_APROBAR='git -C ~/agenda_app rev-parse HEAD > ~/deploy_tmp/aprobar_netley'

log() { printf '[%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*"; }

mkdir -p "$ESTADO" "$HOME/logs"

# --- Lock -------------------------------------------------------------------
command -v flock >/dev/null || { log "ERROR: no existe el comando flock en el servidor"; exit 1; }
exec 9>"$ESTADO/deploy.lock"
if ! flock -n 9; then
    log "Hay otro despliegue en curso; se omite esta ejecución."
    exit 0
fi

# Rotar el log si pasa de 5 MB (se guarda una copia anterior).
if [[ -f "$LOG" ]] && (( $(stat -c %s "$LOG") > 5242880 )); then
    mv -f "$LOG" "$LOG.1"
fi

cd "$APP_AGENDA" || { log "ERROR: no existe $APP_AGENDA"; exit 1; }
git fetch --quiet origin "$RAMA" || { log "ERROR: git fetch falló en $APP_AGENDA"; exit 1; }

# --- Estado (y migración desde la versión de una sola fase) -----------------
if [[ ! -f "$ESTADO/agenda_ok" ]]; then
    cat "$ESTADO/ultimo_ok" 2>/dev/null > "$ESTADO/agenda_ok" \
        || git -C "$APP_AGENDA" rev-parse HEAD > "$ESTADO/agenda_ok"
fi
if [[ ! -f "$ESTADO/netley_ok" ]]; then
    cat "$ESTADO/ultimo_ok" 2>/dev/null > "$ESTADO/netley_ok" \
        || git -C "$APP_NETLEY" rev-parse HEAD > "$ESTADO/netley_ok"
fi
[[ -f "$ESTADO/fallo" ]] && mv -f "$ESTADO/fallo" "$ESTADO/fallo_agenda"
rm -f "$ESTADO/ultimo_ok"

AGENDA_OK="$(cat "$ESTADO/agenda_ok")"
NETLEY_OK="$(cat "$ESTADO/netley_ok")"

# Copias temporales de deploy.sh (se crean dentro de $(...), por eso se
# limpian por patrón; el lock garantiza que no son de otra ejecución).
trap 'rm -f "$ESTADO"/deploy.??????.sh' EXIT

# Extrae el deploy.sh del commit indicado (no la copia vieja del servidor).
script_de() {
    local destino
    destino="$(mktemp "$ESTADO/deploy.XXXXXX.sh")"
    git show "$1:deploy.sh" > "$destino" || return 1
    printf '%s' "$destino"
}

resumen() { printf '%s: %s' "${1:0:7}" "$(git log -1 --format='%s (%an)' "$1")"; }

ESTADO_SALIDA=0

# --- Fase 2: netley.bo, solo con aprobación ---------------------------------
if [[ -f "$ESTADO/aprobar_netley" ]]; then
    APROBADO="$(tr -d '[:space:]' < "$ESTADO/aprobar_netley")"
    rm -f "$ESTADO/aprobar_netley"   # la aprobación se consume siempre
    [[ -n "$APROBADO" ]] || APROBADO="$AGENDA_OK"

    if ! APROBADO="$(git rev-parse --verify --quiet "$APROBADO^{commit}")"; then
        log "ERROR: la aprobación no es un commit válido. Aprobar con: $COMANDO_APROBAR"
        ESTADO_SALIDA=1
    elif [[ "$APROBADO" == "$NETLEY_OK" ]]; then
        log "netley.bo ya está en ${APROBADO:0:7}; no hay nada que desplegar."
    elif [[ "$APROBADO" != "$AGENDA_OK" ]]; then
        log "ERROR: se aprobó ${APROBADO:0:7}, pero agenda está en ${AGENDA_OK:0:7}. Solo se aprueba lo que ya está en agenda: $COMANDO_APROBAR"
        ESTADO_SALIDA=1
    else
        log "################ [netley.bo] Aprobado $(resumen "$APROBADO")"
        if SCRIPT="$(script_de "$APROBADO")" \
            && DEPLOY_COMMIT="$APROBADO" bash "$SCRIPT" "$APP_NETLEY" "$PUBLICO_NETLEY"; then
            echo "$APROBADO" > "$ESTADO/netley_ok"
            NETLEY_OK="$APROBADO"
            rm -f "$ESTADO/fallo_netley"
            log "################ [netley.bo] OK: ${APROBADO:0:7} desplegado"
        else
            echo "$APROBADO" > "$ESTADO/fallo_netley"
            log "################ [netley.bo] FALLÓ con ${APROBADO:0:7}. Corregir y volver a aprobar: $COMANDO_APROBAR"
            ESTADO_SALIDA=1
        fi
    fi
fi

# --- Fase 1: agenda.netley.site, automática ---------------------------------
OBJETIVO="$(git rev-parse "origin/$RAMA")"

if [[ "$OBJETIVO" != "$AGENDA_OK" ]] \
    && ! [[ -f "$ESTADO/fallo_agenda" && "$(cat "$ESTADO/fallo_agenda")" == "$OBJETIVO" ]]; then
    log "################ [agenda] Nuevo commit $(resumen "$OBJETIVO")"
    if SCRIPT="$(script_de "$OBJETIVO")" \
        && DEPLOY_COMMIT="$OBJETIVO" bash "$SCRIPT" "$APP_AGENDA"; then
        echo "$OBJETIVO" > "$ESTADO/agenda_ok"
        rm -f "$ESTADO/fallo_agenda"
        log "################ [agenda] OK: ${OBJETIVO:0:7} desplegado en agenda.netley.site"
        log "netley.bo sigue en ${NETLEY_OK:0:7}. Revisar agenda y, para pasarlo a netley.bo: $COMANDO_APROBAR"
    else
        echo "$OBJETIVO" > "$ESTADO/fallo_agenda"
        log "################ [agenda] FALLÓ con ${OBJETIVO:0:7} (netley.bo no se tocó)"
        log "No se reintentará ${OBJETIVO:0:7}. Corregir y pushear un commit nuevo, o: rm ~/deploy_tmp/fallo_agenda"
        ESTADO_SALIDA=1
    fi
fi

exit "$ESTADO_SALIDA"
