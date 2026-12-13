#!/usr/bin/env bash
set -Eeuo pipefail

raiz="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
temporal="$(mktemp -d)"
origen="$temporal/origen"
destino="$temporal/destino"
cleanup() {
    rm -rf -- "$temporal"
}
trap cleanup EXIT

mkdir -p "$origen/config" "$origen/backups" "$origen/logs" "$origen/hijo" "$destino"
printf 'aplicacion' > "$origen/app.php"
printf 'ejemplo' > "$origen/config/local.example.php"
printf 'privado' > "$origen/config/local.php"
printf 'privado' > "$origen/.env.local"
printf 'privado' > "$origen/tienda_nuvi.backup.sql"
printf 'privado' > "$origen/backups/copia.sql"
printf 'privado' > "$origen/logs/error.log"

bash "$raiz/tools/copiar_archivos_instalacion.sh" "$origen" "$destino"
[[ "$(cat "$destino/app.php")" == aplicacion ]]
[[ "$(cat "$destino/config/local.example.php")" == ejemplo ]]
for excluido in config/local.php .env.local tienda_nuvi.backup.sql backups logs; do
    [[ ! -e "$destino/$excluido" ]]
done

if bash "$raiz/tools/copiar_archivos_instalacion.sh" "$origen" "$origen/hijo" 2>"$temporal/error"; then
    printf 'Se aceptó un destino dentro del origen.\n' >&2
    exit 1
fi
if bash "$raiz/tools/copiar_archivos_instalacion.sh" "$origen" "$destino" 2>"$temporal/error"; then
    printf 'Se aceptó un destino que ya contenía archivos.\n' >&2
    exit 1
fi

# Probar actualizar.sh --solo-archivos preservando config, logs e identidad
mkdir -p "$destino/config" "$destino/logs" "$destino/assets/identidad" "$origen/assets/identidad"
printf 'config_real' > "$destino/config/local.php"
printf 'ticket_real' > "$destino/config/ticket.local.php"
printf 'log_real' > "$destino/logs/error.log"
printf 'logo_real' > "$destino/assets/identidad/logo.png"
printf 'logo_nuevo' > "$origen/assets/identidad/logo.png"
printf 'aplicacion_v2' > "$origen/app.php"
cp "$raiz/actualizar.sh" "$origen/actualizar.sh"
NUVI_BACKUP_DIR="$temporal/respaldo_act" bash "$origen/actualizar.sh" "$destino" --solo-archivos >/dev/null
[[ "$(cat "$destino/app.php")" == aplicacion_v2 ]]
[[ "$(cat "$destino/config/local.php")" == config_real ]]
[[ "$(cat "$destino/config/ticket.local.php")" == ticket_real ]]
[[ "$(cat "$destino/logs/error.log")" == log_real ]]
[[ "$(cat "$destino/assets/identidad/logo.png")" == logo_real ]]
printf 'OK: copia de instalación, exclusiones y actualizar.sh\n'
