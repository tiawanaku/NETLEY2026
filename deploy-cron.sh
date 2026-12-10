#!/usr/bin/env bash
#
# Despliegue automático por cron (el servidor se actualiza solo desde GitHub).
#
# Cada 5 minutos:
#   1. Toma un lock (flock) para no correr dos despliegues a la vez.
#   2. git fetch en ~/agenda_app.
#   3. Si origin/main tiene un commit nuevo, ejecuta deploy.sh (de ese
#      commit) para ~/agenda_app y, solo si salió bien, para ~/netley_app
#      copiando los assets a ~/public_html.
#
# Estado en ~/deploy_tmp:
#   ultimo_ok  último commit desplegado con éxito en ambos sitios.
#   fallo      commit cuyo despliegue falló. No se reintenta ese mismo commit
#              (para no repetir respaldos y migraciones cada 5 minutos); se
#              despliega solo cuando llega un commit nuevo (arreglo o revert).
#              Para reintentar el mismo commit: rm ~/deploy_tmp/fallo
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

# --- ¿Hay un commit nuevo? --------------------------------------------------
cd "$APP_AGENDA" || { log "ERROR: no existe $APP_AGENDA"; exit 1; }
git fetch --quiet origin "$RAMA" || { log "ERROR: git fetch falló en $APP_AGENDA"; exit 1; }

OBJETIVO="$(git rev-parse "origin/$RAMA")"
ULTIMO_OK="$(cat "$ESTADO/ultimo_ok" 2>/dev/null || git rev-parse HEAD)"

[[ "$OBJETIVO" == "$ULTIMO_OK" ]] && exit 0

if [[ -f "$ESTADO/fallo" && "$(cat "$ESTADO/fallo")" == "$OBJETIVO" ]]; then
    exit 0  # ya falló este commit; se espera un commit nuevo
fi

CORTO="${OBJETIVO:0:7}"
log "################ Nuevo commit $CORTO: $(git log -1 --format='%s (%an)' "$OBJETIVO")"

# deploy.sh del commit que se va a desplegar, no la copia vieja del servidor.
SCRIPT="$(mktemp "$ESTADO/deploy.XXXXXX.sh")"
trap 'rm -f "$SCRIPT"' EXIT
git show "$OBJETIVO:deploy.sh" > "$SCRIPT" || { log "ERROR: $CORTO no tiene deploy.sh"; echo "$OBJETIVO" > "$ESTADO/fallo"; exit 1; }

# --- Despliegue: agenda primero; netley.bo solo si agenda salió bien --------
if DEPLOY_COMMIT="$OBJETIVO" bash "$SCRIPT" "$APP_AGENDA"; then
    if DEPLOY_COMMIT="$OBJETIVO" bash "$SCRIPT" "$APP_NETLEY" "$PUBLICO_NETLEY"; then
        echo "$OBJETIVO" > "$ESTADO/ultimo_ok"
        rm -f "$ESTADO/fallo"
        log "################ OK: $CORTO desplegado en agenda.netley.site y netley.bo"
        exit 0
    fi
    log "################ FALLÓ netley.bo con $CORTO (agenda.netley.site sí quedó actualizado)"
else
    log "################ FALLÓ agenda.netley.site con $CORTO (netley.bo NO se tocó)"
fi

echo "$OBJETIVO" > "$ESTADO/fallo"
log "No se reintentará $CORTO. Corregir y pushear un commit nuevo, o: rm ~/deploy_tmp/fallo"
exit 1
