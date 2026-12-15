#!/bin/sh
# Para la Pi de Nai: si megazord tiene peticiones de precio pendientes, lanza un trabajo largo de Claude que las atiende.
# Si no hay ninguna, no gasta nada. Cron: */15 * * * * /var/www/gunpla.knight64.es/bin/ia-cron.sh
set -u
token=$(cat /home/knight64/.config/gundam-iabase/token) || exit 1
n=$(curl -sf --max-time 20 -H "Authorization: Bearer $token" https://gunpla.knight64.es/api/yo | python3 -c 'import json,sys; print(json.load(sys.stdin)["peticiones_pendientes"])') || exit 1
[ "$n" -gt 0 ] || exit 0
# Una sola a la vez: si ya hay un trabajo de precios en marcha, espera al siguiente cuarto de hora.
systemctl is-active --quiet largo-gunpla-precios && exit 0
exec /var/www/knight64.es/claudenaibot/largo.sh gunpla-precios "$(cat /var/www/knight64.es/gunpla/instrucciones.md)"
