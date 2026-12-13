#!/usr/bin/env bash
set -Eeuo pipefail

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
SOLO_ARCHIVOS=0
ARG_DEST=''

for arg in "$@"; do
    case "$arg" in
        --solo-archivos)
            SOLO_ARCHIVOS=1
            ;;
        -h|--help)
            printf 'Uso: sudo bash actualizar.sh [CARPETA_INSTALADA] [--solo-archivos]\n'
            exit 0
            ;;
        *)
            ARG_DEST="$arg"
            ;;
    esac
done

DEST_DIR="${ARG_DEST:-${NUVI_DEST_DIR:-}}"
if [[ -z "$DEST_DIR" ]]; then
    for candidato in /var/www/html/tienda-nuvi /var/www/html/Tienda; do
        if [[ -f "$candidato/config/local.php" ]]; then
            DEST_DIR="$candidato"
            break
        fi
    done
fi

if [[ -t 1 && -z "${NO_COLOR:-}" ]]; then
    C_RESET=$'\033[0m'
    C_BOLD=$'\033[1m'
    C_DIM=$'\033[2m'
    C_CYAN=$'\033[38;5;44m'
    C_VERDE=$'\033[38;5;78m'
    C_AMARILLO=$'\033[38;5;221m'
    C_ROJO=$'\033[38;5;203m'
    C_BLANCO=$'\033[97m'
else
    C_RESET='' C_BOLD='' C_DIM='' C_CYAN='' C_VERDE='' C_AMARILLO='' C_ROJO='' C_BLANCO=''
fi

TOTAL_PASOS=6
mostrar_banner() {
    printf '\n'
    printf '   %s/\\_____/\\%s       %s╔══════════════════════════════════════════╗%s\n' "$C_CYAN" "$C_RESET" "$C_BOLD$C_CYAN" "$C_RESET"
    printf '  %s/  o   o  \\%s      %s║%s   TIENDA NUVI POS · Actualizador v1.5.1  %s║%s\n' "$C_CYAN" "$C_RESET" "$C_BOLD$C_CYAN" "$C_BOLD$C_BLANCO" "$C_BOLD$C_CYAN" "$C_RESET"
    printf ' %s( ==  ^  == )%s     %s║%s  Conserva BD, config, logs e identidad   %s║%s\n' "$C_CYAN" "$C_RESET" "$C_BOLD$C_CYAN" "$C_BLANCO" "$C_BOLD$C_CYAN" "$C_RESET"
    printf '  %s)         (%s      %s╚══════════════════════════════════════════╝%s\n' "$C_CYAN" "$C_RESET" "$C_BOLD$C_CYAN" "$C_RESET"
    printf ' %s(           )%s\n' "$C_CYAN" "$C_RESET"
    printf '%s( (  )   (  ) )%s\n' "$C_CYAN" "$C_RESET"
    printf '%s(__(__)___(__)__)%s\n\n' "$C_CYAN" "$C_RESET"
}

mostrar_progreso() {
    local paso="$1" total="$2" titulo="$3" ancho=24
    local lleno=$(( paso * ancho / total ))
    local vacio=$(( ancho - lleno ))
    local pct=$(( paso * 100 / total ))
    local barra_llena='' barra_vacia='' i
    for (( i = 0; i < lleno; i++ )); do barra_llena+='█'; done
    for (( i = 0; i < vacio; i++ )); do barra_vacia+='░'; done
    printf '\n%s[%s%s%s%s]%s %s%3d%%%s  %sPaso %d/%d · %s%s\n' \
        "$C_DIM" "$C_VERDE" "$barra_llena" "$C_DIM" "$barra_vacia" "$C_RESET" \
        "$C_BOLD" "$pct" "$C_RESET" "$C_BOLD$C_CYAN" "$paso" "$total" "$titulo" "$C_RESET"
}

if (( SOLO_ARCHIVOS == 0 )) && [[ "$EUID" -ne 0 ]]; then
    printf '%sEjecuta el actualizador como administrador:%s sudo bash %s\n' "$C_ROJO" "$C_RESET" "$0" >&2
    exit 1
fi

if [[ -z "$DEST_DIR" || ! -d "$DEST_DIR" || ! -f "$DEST_DIR/config/local.php" ]]; then
    printf '%sNo se encontró una instalación previa con config/local.php en "%s".%s\n' "$C_ROJO" "${DEST_DIR:-sin especificar}" "$C_RESET" >&2
    printf 'Para una instalación nueva usa: sudo bash install.sh\n' >&2
    exit 1
fi

DEST_RESUELTO="$(realpath -e -- "$DEST_DIR")"
if [[ "$DEST_RESUELTO" == "$SCRIPT_DIR" || "$DEST_RESUELTO" == "$SCRIPT_DIR/"* ]]; then
    printf '%sLa carpeta destino no puede estar dentro del paquete fuente.%s\n' "$C_ROJO" "$C_RESET" >&2
    exit 1
fi

mostrar_banner
mostrar_progreso 1 "$TOTAL_PASOS" 'Verificando instalación existente'
printf '  %s✓%s Carpeta destino: %s\n' "$C_VERDE" "$C_RESET" "$DEST_RESUELTO"

mostrar_progreso 2 "$TOTAL_PASOS" 'Creando respaldo previo antes de actualizar'
BACKUP_BASE="${NUVI_BACKUP_DIR:-$HOME/nuvi-backups-actualizacion}"
BACKUP_DIR="$BACKUP_BASE/backup_$(date +%Y%m%d_%H%M%S)"
mkdir -p "$BACKUP_DIR"
tar -czf "$BACKUP_DIR/web_previo.tar.gz" -C "$DEST_RESUELTO" \
    --exclude='./.git' \
    --exclude='./backups' \
    --exclude='./RESPALDO UBUNTU' \
    .

if (( SOLO_ARCHIVOS == 0 )); then
    DUMP_BIN="$(command -v mariadb-dump || command -v mysqldump || true)"
    if [[ -n "$DUMP_BIN" ]] && command -v php >/dev/null 2>&1; then
        TMP_CNF="$(mktemp /tmp/nuvi-dump-cnf.XXXXXX)"
        chmod 600 "$TMP_CNF"
        trap 'rm -f -- "${TMP_CNF:-}"' EXIT
        DB_NAME_DUMP="$(php -r '
            $c = @require $argv[1];
            if (!is_array($c) || empty($c["db_name"])) { exit(1); }
            $ini = "[client]\nuser=" . ($c["db_user"] ?? "") . "\npassword=" . ($c["db_password"] ?? "") . "\nhost=" . ($c["db_host"] ?? "127.0.0.1") . "\n";
            file_put_contents($argv[2], $ini);
            echo $c["db_name"];
        ' "$DEST_RESUELTO/config/local.php" "$TMP_CNF" || true)"
        if [[ -n "$DB_NAME_DUMP" ]]; then
            "$DUMP_BIN" --defaults-extra-file="$TMP_CNF" --single-transaction --routines --triggers "$DB_NAME_DUMP" | gzip -c > "$BACKUP_DIR/db_previa.sql.gz"
            printf '  %s✓%s Respaldo SQL guardado en %s\n' "$C_VERDE" "$C_RESET" "$BACKUP_DIR/db_previa.sql.gz"
        fi
        rm -f -- "$TMP_CNF"
    fi
fi
printf '  %s✓%s Respaldo de archivos guardado en %s\n' "$C_VERDE" "$C_RESET" "$BACKUP_DIR/web_previo.tar.gz"

mostrar_progreso 3 "$TOTAL_PASOS" 'Actualizando archivos del sistema (sin tocar config ni datos)'
tar -C "$SCRIPT_DIR" \
    --exclude='./.git' \
    --exclude='./.github' \
    --exclude='./dist' \
    --exclude='./backups' \
    --exclude='./logs' \
    --exclude='./releases' \
    --exclude='./recursos' \
    --exclude='./RESPALDO UBUNTU' \
    --exclude='./documentacion/historico/backup_innecesarios_2026-04-22' \
    --exclude='./config/local.php' \
    --exclude='./config/backup.local.env' \
    --exclude='./config/ticket.local.php' \
    --exclude='./assets/identidad' \
    --exclude='./.env*' \
    --exclude='./tienda_nuvi.backup.sql' \
    -cf - . | tar -C "$DEST_RESUELTO" -xf -
printf '  %s✓%s Código actualizado conservando configuración local, logos y bitácoras.\n' "$C_VERDE" "$C_RESET"

mostrar_progreso 4 "$TOTAL_PASOS" 'Ejecutando migraciones e índices de base de datos'
if (( SOLO_ARCHIVOS == 0 )); then
    php "$DEST_RESUELTO/tools/ejecutar_migraciones_instalacion.php"
    printf '  %s✓%s Migraciones aplicadas sin errores.\n' "$C_VERDE" "$C_RESET"
else
    printf '  %s•%s Modo --solo-archivos: migraciones omitidas.\n' "$C_DIM" "$C_RESET"
fi

mostrar_progreso 5 "$TOTAL_PASOS" 'Ajustando permisos de archivos'
if (( SOLO_ARCHIVOS == 0 )); then
    WEB_GROUP='www-data'
    if id -g apache >/dev/null 2>&1 && ! id -g www-data >/dev/null 2>&1; then
        WEB_GROUP='apache'
    fi
    OWNER_USER="${SUDO_USER:-root}"
    if ! id "$OWNER_USER" >/dev/null 2>&1; then
        OWNER_USER='root'
    fi
    mkdir -p "$DEST_RESUELTO/logs"
    chown -R "$OWNER_USER:$WEB_GROUP" "$DEST_RESUELTO"
    find "$DEST_RESUELTO" -type d -exec chmod 0750 {} +
    find "$DEST_RESUELTO" -type f -exec chmod 0640 {} +
    chmod 0770 "$DEST_RESUELTO/logs"
    chmod 0640 "$DEST_RESUELTO/config/local.php"
    printf '  %s✓%s Permisos ajustados (%s:%s).\n' "$C_VERDE" "$C_RESET" "$OWNER_USER" "$WEB_GROUP"
else
    printf '  %s•%s Modo --solo-archivos: permisos del sistema omitidos.\n' "$C_DIM" "$C_RESET"
fi

mostrar_progreso 6 "$TOTAL_PASOS" 'Recargando servidor web'
if (( SOLO_ARCHIVOS == 0 )); then
    if systemctl is-active --quiet apache2 2>/dev/null; then
        apache2ctl configtest
        systemctl reload apache2
    elif systemctl is-active --quiet httpd 2>/dev/null; then
        httpd -t
        systemctl reload httpd
    fi
fi

printf '\n%s✓ Actualización a Tienda Nuvi POS v1.5.1 completada.%s\n' "$C_VERDE$C_BOLD" "$C_RESET"
printf '  Respaldo previo: %s\n' "$BACKUP_DIR"
