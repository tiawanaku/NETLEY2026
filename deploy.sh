#!/usr/bin/env bash
#
# Despliegue de NETLEY en el hosting cPanel (BanaHost).
#
# Uso:
#   bash deploy.sh <carpeta_app> [carpeta_publica_extra]
#
#   bash deploy.sh ~/agenda_app
#   bash deploy.sh ~/netley_app ~/public_html
#
# Pasos (si cualquiera falla, el script termina con error y no sigue):
#   1. Respaldo de la base con mysqldump (credenciales del .env de la app)
#      en ~/backups/<sitio>-<fecha>.sql, conservando los últimos 10.
#   2. git pull origin main (solo fast-forward; o el commit DEPLOY_COMMIT).
#   3. composer install --no-dev si cambió composer.lock (o si falta vendor).
#   4. php artisan migrate --force
#   5. php artisan filament:assets (CSS/JS de Filament, no están en git).
#   6. php artisan optimize:clear && php artisan optimize
#   7. Si se indica carpeta_publica_extra (public_html de netley.bo), copia
#      los assets de <app>/public sin tocar index.php, .htaccess ni storage,
#      y sin borrar nada de esa carpeta.
#
# No contiene contraseñas: la de la base se lee del .env de cada app y se
# pasa a mysqldump en un archivo temporal con permisos 600 que se borra al
# terminar.

set -Eeuo pipefail

PHP_BIN="${PHP_BIN:-/opt/cpanel/ea-php84/root/usr/bin/php}"
COMPOSER_PHAR="${COMPOSER_PHAR:-$HOME/bin/composer.phar}"
BACKUP_DIR="${BACKUP_DIR:-$HOME/backups}"
BACKUPS_A_CONSERVAR=10
RAMA=main

# Assets de public/ que se copian a public_html (todos existen también en
# public_html). Nunca incluir index.php, .htaccess ni storage.

# Si DEPLOY_COMMIT trae un hash, se despliega exactamente ese commit de main
# (lo usa deploy-cron.sh para que ambos sitios queden en el mismo commit).
DEPLOY_COMMIT="${DEPLOY_COMMIT:-}"
ASSETS_PUBLICOS=(build css js fonts images favicon.ico robots.txt)

log()   { printf '\n[%s] %s\n' "$(date '+%H:%M:%S')" "$*"; }
fallo() { printf '\n[ERROR] %s\n' "$*" >&2; exit 1; }

trap 'printf "\n[ERROR] Falló la línea %s: %s\n" "$LINENO" "$BASH_COMMAND" >&2' ERR

[[ $# -ge 1 ]] || fallo "Uso: deploy.sh <carpeta_app> [carpeta_publica_extra]"

APP_DIR="$(cd "$1" && pwd)" || fallo "No existe la carpeta $1"
PUBLICO_EXTRA=""
if [[ -n "${2:-}" ]]; then
    # Se resuelve antes de cualquier cambio de carpeta, y se valida al inicio
    # para no descubrir el error recién al final del despliegue.
    PUBLICO_EXTRA="$(cd "$2" && pwd)" || fallo "No existe la carpeta $2"
fi
SITIO="$(basename "$APP_DIR")"
SITIO="${SITIO%_app}"

[[ -f "$APP_DIR/.env" ]]    || fallo "$APP_DIR no tiene .env"
[[ -d "$APP_DIR/.git" ]]    || fallo "$APP_DIR no es un repositorio git"
[[ -x "$PHP_BIN" ]]         || fallo "No se encuentra PHP en $PHP_BIN"

cd "$APP_DIR"
log "=== Desplegando $SITIO ($APP_DIR) con $("$PHP_BIN" -r 'echo PHP_VERSION;') ==="

# --- 1. Respaldo de la base -------------------------------------------------

leer_env() {
    # Lee una clave del .env sin ejecutarlo (quita comillas y \r de Windows).
    local valor
    valor="$(grep -E "^$1=" .env | tail -n 1 | cut -d '=' -f 2- | tr -d '\r')" || true
    valor="${valor%\"}"; valor="${valor#\"}"
    valor="${valor%\'}"; valor="${valor#\'}"
    printf '%s' "$valor"
}

DB_DATABASE="$(leer_env DB_DATABASE)"
DB_USERNAME="$(leer_env DB_USERNAME)"
DB_PASSWORD="$(leer_env DB_PASSWORD)"
DB_HOST="$(leer_env DB_HOST)"; DB_HOST="${DB_HOST:-localhost}"
DB_PORT="$(leer_env DB_PORT)"; DB_PORT="${DB_PORT:-3306}"

[[ -n "$DB_DATABASE" && -n "$DB_USERNAME" ]] || fallo "Faltan DB_DATABASE o DB_USERNAME en .env"

mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

CREDENCIALES="$(umask 077 && mktemp)"
trap 'rm -f "$CREDENCIALES"' EXIT
cat > "$CREDENCIALES" <<EOF
[client]
user=$DB_USERNAME
password="$DB_PASSWORD"
host=$DB_HOST
port=$DB_PORT
EOF

RESPALDO="$BACKUP_DIR/$SITIO-$(date '+%Y%m%d-%H%M%S').sql"
log "Respaldando $DB_DATABASE en $RESPALDO"
mysqldump --defaults-extra-file="$CREDENCIALES" \
    --single-transaction --quick --routines --triggers --no-tablespaces \
    "$DB_DATABASE" > "$RESPALDO.parcial"
mv "$RESPALDO.parcial" "$RESPALDO"
chmod 600 "$RESPALDO"
rm -f "$CREDENCIALES"

# Conservar solo los últimos respaldos de este sitio.
ls -1t "$BACKUP_DIR/$SITIO"-*.sql 2>/dev/null \
    | tail -n +"$((BACKUPS_A_CONSERVAR + 1))" \
    | xargs -r rm -f --
log "Respaldo listo ($(du -h "$RESPALDO" | cut -f1))"

# --- 2. git pull ------------------------------------------------------------

LOCK_ANTES="$(git rev-parse HEAD:composer.lock 2>/dev/null || echo ninguno)"
COMMIT_ANTES="$(git rev-parse --short HEAD)"

if [[ -n "$DEPLOY_COMMIT" ]]; then
    log "git fetch origin $RAMA + avance a ${DEPLOY_COMMIT:0:7}"
    git fetch --quiet origin "$RAMA"
    git merge-base --is-ancestor "$DEPLOY_COMMIT" "origin/$RAMA" \
        || fallo "$DEPLOY_COMMIT no pertenece a origin/$RAMA"
    git merge --ff-only "$DEPLOY_COMMIT"
else
    log "git pull origin $RAMA"
    git pull --ff-only origin "$RAMA"
fi

LOCK_DESPUES="$(git rev-parse HEAD:composer.lock 2>/dev/null || echo ninguno)"
log "Código: $COMMIT_ANTES -> $(git rev-parse --short HEAD)"

# --- 3. composer ------------------------------------------------------------

if [[ "$LOCK_ANTES" != "$LOCK_DESPUES" || ! -f vendor/autoload.php ]]; then
    [[ -f "$COMPOSER_PHAR" ]] || fallo "No se encuentra composer en $COMPOSER_PHAR"
    log "composer.lock cambió: composer install --no-dev"
    "$PHP_BIN" "$COMPOSER_PHAR" install --no-dev --optimize-autoloader \
        --no-interaction --no-progress
else
    log "composer.lock sin cambios: se omite composer install"
fi

# --- 4-6. artisan -----------------------------------------------------------

log "php artisan migrate --force"
"$PHP_BIN" artisan migrate --force --no-interaction

log "php artisan filament:assets"
"$PHP_BIN" artisan filament:assets --no-interaction

log "php artisan optimize:clear && php artisan optimize"
"$PHP_BIN" artisan optimize:clear --no-interaction
"$PHP_BIN" artisan optimize --no-interaction

# --- 7. Assets a la carpeta pública externa (netley.bo -> public_html) ------

if [[ -n "$PUBLICO_EXTRA" ]]; then
    DESTINO="$PUBLICO_EXTRA"
    log "Copiando assets de $APP_DIR/public a $DESTINO"
    for item in "${ASSETS_PUBLICOS[@]}"; do
        case "$item" in
            index.php|.htaccess|storage) fallo "No se permite sincronizar $item" ;;
        esac
        origen="$APP_DIR/public/$item"
        [[ -e "$origen" ]] || { log "  (no existe public/$item, se omite)"; continue; }
        if [[ -d "$origen" ]]; then
            mkdir -p "$DESTINO/$item"
            # Sin --delete: nunca se borra nada en public_html.
            cp -a "$origen/." "$DESTINO/$item/"
        else
            cp -a "$origen" "$DESTINO/$item"
        fi
        log "  public/$item"
    done
fi

log "=== $SITIO desplegado correctamente ==="
