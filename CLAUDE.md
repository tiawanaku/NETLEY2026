# NETLEY2026

Laravel 12 + Filament con la interfaz en español. Repositorio: tiawanaku/NETLEY2026, rama `main`.

## Producción: push a main = despliegue

Un cron del servidor (cPanel de BanaHost) ejecuta `deploy-cron.sh` cada 5 minutos y despliega en **dos fases** el mismo código en dos sitios de producción:

1. **agenda.netley.site, automático:** todo commit nuevo en `origin/main` queda en agenda en 5 minutos o menos. Agenda funciona como sitio de prueba.
2. **netley.bo, con aprobación:** después de revisar agenda, el usuario aprueba desde la Terminal de cPanel con `git -C ~/agenda_app rev-parse HEAD > ~/deploy_tmp/aprobar_netley`. En el siguiente ciclo netley.bo pasa a ese mismo commit. Cada aprobación sirve una sola vez.

El workflow `.github/workflows/deploy.yml` (por SSH) está desactivado: solo se ejecuta a mano y usa el mismo `deploy-cron.sh`.

| Sitio | Carpeta de la app | Se sirve desde | Base de datos |
|---|---|---|---|
| agenda.netley.site | `~/agenda_app` | `~/agenda_app/public` | `hkionxir_agenda2026` |
| netley.bo | `~/netley_app` | `~/public_html` (assets copiados por deploy.sh) | `hkionxir_netleyfil` |

Antes de migrar, cada base se respalda en `~/backups/<sitio>-<fecha>.sql` (se conservan los últimos 10). El log queda en `~/logs/deploy.log` y el estado en `~/deploy_tmp/` (`agenda_ok`, `netley_ok`). Si un commit falla en agenda, se anota en `fallo_agenda`, netley.bo no se toca y no se reintenta hasta que llegue un commit nuevo (un arreglo o un revert). Si falla en netley.bo, se anota en `fallo_netley` y se reintenta volviendo a aprobar. En el servidor PHP es `/opt/cpanel/ea-php84/root/usr/bin/php` y composer es `~/bin/composer.phar`.

## Reglas

1. **Push a main es producción:** llega solo a agenda.netley.site, y a netley.bo cuando el usuario lo aprueba. Solo pushear cuando el usuario lo pida.
2. **Migraciones:** antes de pushear un commit con migraciones nuevas, avisar al usuario y mostrar qué cambian (tablas, columnas, índices, datos) en **ambas bases** (`hkionxir_agenda2026` y `hkionxir_netleyfil`). Esperar su confirmación.
3. **Nunca borrar tablas, datos ni archivos en producción** sin confirmación explícita del usuario. Esto incluye migraciones con `drop`, `truncate` o `delete`, y comandos en el servidor.
4. **Los `.env` nunca van al repositorio** y no se suben las bases de datos. Las contraseñas no van en archivos ni en el chat; solo se usan llaves SSH y GitHub Secrets.
5. **Para revertir un despliegue:** `git revert <commit>` y push a main. No reescribir el historial de `main` (nada de `reset` ni `push --force`).
6. En `public_html` no tocar `index.php`, `.htaccess` ni el symlink `storage`, y no borrar las otras carpetas que hay ahí.
