#!/usr/bin/env bash
set -Eeuo pipefail

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="${NUVI_INSTALL_DIR:-/var/www/html/tienda-nuvi}"
DB_NAME="${NUVI_DB_NAME:-tienda_nuvi}"
DISTRO=''
HTTPD_SERVICE=''
WEB_GROUP=''
TOTAL_PASOS=8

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
    C_RESET=''
    C_BOLD=''
    C_DIM=''
    C_CYAN=''
    C_VERDE=''
    C_AMARILLO=''
    C_ROJO=''
    C_BLANCO=''
fi

INSTALL_LOG="$(mktemp /tmp/nuvi-install-log.XXXXXX)"
limpiar_log() {
    rm -f -- "${INSTALL_LOG:-}"
}
trap limpiar_log EXIT

mostrar_banner() {
    if [[ -t 1 ]]; then
        clear || true
    fi
    printf '\n'
    printf '   %s/\\_____/\\%s       %s╔══════════════════════════════════════════╗%s\n' "$C_CYAN" "$C_RESET" "$C_BOLD$C_CYAN" "$C_RESET"
    printf '  %s/  o   o  \\%s      %s║%s         TIENDA NUVI POS · v1.5.1         %s║%s\n' "$C_CYAN" "$C_RESET" "$C_BOLD$C_CYAN" "$C_BOLD$C_BLANCO" "$C_BOLD$C_CYAN" "$C_RESET"
    printf ' %s( ==  ^  == )%s     %s║%s  Instalador automático · Punto de Venta  %s║%s\n' "$C_CYAN" "$C_RESET" "$C_BOLD$C_CYAN" "$C_BLANCO" "$C_BOLD$C_CYAN" "$C_RESET"
    printf '  %s)         (%s      %s╚══════════════════════════════════════════╝%s\n' "$C_CYAN" "$C_RESET" "$C_BOLD$C_CYAN" "$C_RESET"
    printf ' %s(           )%s        %sRápido · Seguro · Listo para mostrador%s\n' "$C_CYAN" "$C_RESET" "$C_DIM" "$C_RESET"
    printf '%s( (  )   (  ) )%s\n' "$C_CYAN" "$C_RESET"
    printf '%s(__(__)___(__)__)%s\n\n' "$C_CYAN" "$C_RESET"
}

mostrar_progreso() {
    local paso="$1"
    local total="$2"
    local titulo="$3"
    local ancho=24
    local lleno=$(( paso * ancho / total ))
    local vacio=$(( ancho - lleno ))
    local pct=$(( paso * 100 / total ))
    local barra_llena=''
    local barra_vacia=''
    local i

    for (( i = 0; i < lleno; i++ )); do
        barra_llena+='█'
    done
    for (( i = 0; i < vacio; i++ )); do
        barra_vacia+='░'
    done

    printf '\n%s[%s%s%s%s]%s %s%3d%%%s  %sPaso %d/%d · %s%s\n' \
        "$C_DIM" "$C_VERDE" "$barra_llena" "$C_DIM" "$barra_vacia" "$C_RESET" \
        "$C_BOLD" "$pct" "$C_RESET" "$C_BOLD$C_CYAN" "$paso" "$total" "$titulo" "$C_RESET"
}

ejecutar_con_spinner() {
    local etiqueta="$1"
    shift
    local frames=('⠋' '⠙' '⠹' '⠸' '⠼' '⠴' '⠦' '⠧' '⠇' '⠏')
    local inicio
    inicio="$(date +%s)"
    local pid rc=0 idx=0

    if [[ -t 1 ]]; then
        "$@" >"$INSTALL_LOG" 2>&1 &
        pid=$!
        while kill -0 "$pid" 2>/dev/null; do
            local transcurrido=$(( $(date +%s) - inicio ))
            printf '\r  %s%s%s %s %s(%ds)%s' \
                "$C_CYAN" "${frames[$idx]}" "$C_RESET" "$etiqueta" "$C_DIM" "$transcurrido" "$C_RESET"
            idx=$(( (idx + 1) % ${#frames[@]} ))
            sleep 0.1
        done
        wait "$pid" || rc=$?
        printf '\r\033[K'
    else
        printf '  ... %s\n' "$etiqueta"
        "$@" >"$INSTALL_LOG" 2>&1 || rc=$?
    fi

    local duracion=$(( $(date +%s) - inicio ))
    if (( rc == 0 )); then
        printf '  %s✓%s %s %s(%ds)%s\n' "$C_VERDE" "$C_RESET" "$etiqueta" "$C_DIM" "$duracion" "$C_RESET"
        return 0
    fi

    printf '  %s✗ Error en:%s %s (código %d)\n' "$C_ROJO$C_BOLD" "$C_RESET" "$etiqueta" "$rc" >&2
    printf '%s--- Últimas líneas de detalle ---%s\n' "$C_DIM" "$C_RESET" >&2
    tail -n 25 -- "$INSTALL_LOG" >&2 || true
    printf '%s---------------------------------%s\n' "$C_DIM" "$C_RESET" >&2
    if grep -qiE 'not valid yet|no es v[aá]lido todav[ií]a|InRelease' "$INSTALL_LOG" 2>/dev/null; then
        printf '\n  %s⚠ Parece que la fecha u hora del equipo está atrasada (frecuente al restaurar una instantánea de VM).%s\n' "$C_AMARILLO" "$C_RESET" >&2
        printf '  %sAjusta la hora con:%s sudo timedatectl set-ntp false && sudo date -s "%s"\n' "$C_AMARILLO" "$C_RESET" "$(date '+%Y-%m-%d %H:%M:%S')" >&2
    fi
    return "$rc"
}

if [[ "$EUID" -ne 0 ]]; then
    printf '%sEjecuta el instalador como administrador:%s sudo bash %s\n' "$C_ROJO" "$C_RESET" "$0" >&2
    exit 1
fi

if [[ ! -f "$SCRIPT_DIR/database/schema.sql" || ! "$DB_NAME" =~ ^[A-Za-z0-9_]+$ || ! "$APP_DIR" =~ ^/[A-Za-z0-9/_-]+$ ]]; then
    printf '%sLa ruta de instalación, el nombre de base o el paquete no son válidos.%s\n' "$C_ROJO" "$C_RESET" >&2
    exit 1
fi

APP_DIR_RESUELTO="$(realpath -m -- "$APP_DIR")"
if [[ "$APP_DIR_RESUELTO" == "$SCRIPT_DIR" || "$APP_DIR_RESUELTO" == "$SCRIPT_DIR/"* ]]; then
    printf '%sLa carpeta destino no puede estar dentro del paquete de instalación.%s\n' "$C_ROJO" "$C_RESET" >&2
    exit 1
fi
if [[ -e "$APP_DIR" && ! -d "$APP_DIR" ]]; then
    printf '%sLa ruta de destino no es una carpeta:%s %s\n' "$C_ROJO" "$C_RESET" "$APP_DIR" >&2
    exit 1
fi
if [[ -e "$APP_DIR" ]] && find "$APP_DIR" -mindepth 1 -maxdepth 1 -print -quit | grep -q .; then
    printf '%sLa carpeta destino ya existe y no está vacía:%s %s\n' "$C_ROJO" "$C_RESET" "$APP_DIR" >&2
    exit 1
fi

mostrar_banner

mostrar_progreso 1 "$TOTAL_PASOS" 'Instalando servidor web, PHP y MariaDB'
if command -v apt-get >/dev/null 2>&1; then
    DISTRO='debian'
    HTTPD_SERVICE='apache2'
    WEB_GROUP='www-data'
    ejecutar_con_spinner 'Actualizando lista de paquetes (apt)' apt-get update
    ejecutar_con_spinner 'Instalando Apache, MariaDB y PHP' env DEBIAN_FRONTEND=noninteractive apt-get install -y apache2 mariadb-server php-cli php-mysql php-mbstring php-xml libapache2-mod-php openssl
elif command -v dnf >/dev/null 2>&1; then
    DISTRO='fedora'
    HTTPD_SERVICE='httpd'
    WEB_GROUP='apache'
    ejecutar_con_spinner 'Instalando Apache, MariaDB y PHP (dnf)' dnf install -y httpd mariadb-server php-cli php-fpm php-mysqlnd php-mbstring php-xml openssl policycoreutils
else
    printf '%sEste instalador requiere Debian/Ubuntu (apt) o Fedora (dnf).%s\n' "$C_ROJO" "$C_RESET" >&2
    exit 1
fi

mostrar_progreso 2 "$TOTAL_PASOS" 'Activando servicios del sistema'
SERVICIOS=(mariadb "$HTTPD_SERVICE")
if [[ "$DISTRO" == 'fedora' ]]; then
    SERVICIOS+=(php-fpm)
fi
ejecutar_con_spinner 'Iniciando servicios Apache y MariaDB' systemctl enable --now "${SERVICIOS[@]}"

mostrar_progreso 3 "$TOTAL_PASOS" 'Configuración de tu cuenta administradora'
while true; do
    if ! IFS= read -r -p '  Nombre del administrador [Administrador]: ' ADMIN_NOMBRE; then
        printf '\nEntrada cancelada.\n' >&2
        exit 1
    fi
    ADMIN_NOMBRE="${ADMIN_NOMBRE%$'\r'}"
    ADMIN_NOMBRE="${ADMIN_NOMBRE:-Administrador}"
    if [[ ${#ADMIN_NOMBRE} -ge 1 && ${#ADMIN_NOMBRE} -le 50 ]]; then
        break
    fi
    printf '  %s⚠ El nombre debe tener entre 1 y 50 caracteres. Inténtalo de nuevo.%s\n' "$C_AMARILLO" "$C_RESET" >&2
done

while true; do
    if ! IFS= read -r -p '  Apellidos [Nuvi]: ' ADMIN_APELLIDOS; then
        printf '\nEntrada cancelada.\n' >&2
        exit 1
    fi
    ADMIN_APELLIDOS="${ADMIN_APELLIDOS%$'\r'}"
    ADMIN_APELLIDOS="${ADMIN_APELLIDOS:-Nuvi}"
    if [[ ${#ADMIN_APELLIDOS} -ge 1 && ${#ADMIN_APELLIDOS} -le 50 ]]; then
        break
    fi
    printf '  %s⚠ Los apellidos deben tener entre 1 y 50 caracteres. Inténtalo de nuevo.%s\n' "$C_AMARILLO" "$C_RESET" >&2
done

while true; do
    if ! IFS= read -r -p '  Usuario administrador [admin]: ' ADMIN_USUARIO; then
        printf '\nEntrada cancelada.\n' >&2
        exit 1
    fi
    ADMIN_USUARIO="${ADMIN_USUARIO%$'\r'}"
    ADMIN_USUARIO="${ADMIN_USUARIO:-admin}"
    if [[ "$ADMIN_USUARIO" =~ ^[A-Za-z0-9._-]{3,30}$ ]]; then
        break
    fi
    printf '  %s⚠ Usa de 3 a 30 caracteres (letras, números, ".", "_" o "-"). Inténtalo de nuevo.%s\n' "$C_AMARILLO" "$C_RESET" >&2
done

while true; do
    if ! IFS= read -r -s -p '  Contraseña (mínimo 12 caracteres, no se muestra al escribir): ' ADMIN_PASSWORD; then
        printf '\nEntrada cancelada.\n' >&2
        exit 1
    fi
    printf '\n'
    ADMIN_PASSWORD="${ADMIN_PASSWORD%$'\r'}"
    PASSWORD_LEN=${#ADMIN_PASSWORD}
    PASSWORD_BYTES="$(LC_ALL=C printf '%s' "$ADMIN_PASSWORD" | wc -c)"
    if (( PASSWORD_LEN < 12 || PASSWORD_BYTES < 12 )); then
        printf '  %s⚠ Solo se recibieron %s caracteres (el mínimo son 12). Inténtalo de nuevo.%s\n' "$C_AMARILLO" "$PASSWORD_LEN" "$C_RESET" >&2
        continue
    fi
    if (( PASSWORD_BYTES > 72 )); then
        printf '  %s⚠ La contraseña supera 72 bytes. Usa una más corta e inténtalo de nuevo.%s\n' "$C_AMARILLO" "$C_RESET" >&2
        continue
    fi
    printf '  %s✓ Recibidos %s caracteres.%s\n' "$C_VERDE" "$PASSWORD_LEN" "$C_RESET"
    if ! IFS= read -r -s -p '  Confirma la contraseña: ' ADMIN_PASSWORD_CONFIRM; then
        printf '\nEntrada cancelada.\n' >&2
        exit 1
    fi
    printf '\n'
    ADMIN_PASSWORD_CONFIRM="${ADMIN_PASSWORD_CONFIRM%$'\r'}"
    if [[ "$ADMIN_PASSWORD" != "$ADMIN_PASSWORD_CONFIRM" ]]; then
        printf '  %s⚠ Las contraseñas no coinciden (primera: %s caracteres, confirmación: %s caracteres). Inténtalo de nuevo.%s\n' \
            "$C_AMARILLO" "$PASSWORD_LEN" "${#ADMIN_PASSWORD_CONFIRM}" "$C_RESET" >&2
        continue
    fi
    printf '  %s✓ Contraseña confirmada.%s\n' "$C_VERDE" "$C_RESET"
    break
done

mostrar_progreso 4 "$TOTAL_PASOS" 'Preparando base de datos y usuario SQL'
if [[ "$EUID" -eq 0 ]]; then
    mariadb_root() { mariadb --protocol=socket "$@"; }
else
    mariadb_root() { sudo mariadb --protocol=socket "$@"; }
fi

if [[ "$(mariadb_root --batch --skip-column-names -e "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = '${DB_NAME}'")" != '0' ]]; then
    printf '  %s✗ La base %s ya existe; por seguridad no se modificó. Elige otro nombre o revisa esa instalación.%s\n' "$C_ROJO" "$DB_NAME" "$C_RESET" >&2
    exit 1
fi

DB_SUFFIX="$(od -An -N4 -tx1 /dev/urandom | tr -d ' \n')"
DB_USER="nuvi_${DB_SUFFIX}"
DB_PASSWORD="$(openssl rand -hex 24)"
mariadb_root <<SQL
CREATE DATABASE \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER '${DB_USER}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`${DB_NAME}\`.* TO '${DB_USER}'@'localhost';
SQL
printf '  %s✓%s Base %s%s%s y usuario exclusivo listos\n' "$C_VERDE" "$C_RESET" "$C_BOLD" "$DB_NAME" "$C_RESET"

mostrar_progreso 5 "$TOTAL_PASOS" 'Copiando archivos de Tienda Nuvi POS'
mkdir -p "$APP_DIR"
ejecutar_con_spinner "Copiando aplicación en $APP_DIR" bash "$SCRIPT_DIR/tools/copiar_archivos_instalacion.sh" "$SCRIPT_DIR" "$APP_DIR"

mostrar_progreso 6 "$TOTAL_PASOS" 'Creando configuración, tablas y administrador'
export NUVI_SETUP_DB_HOST=localhost
export NUVI_SETUP_DB_USER="$DB_USER"
export NUVI_SETUP_DB_PASSWORD="$DB_PASSWORD"
export NUVI_SETUP_DB_NAME="$DB_NAME"
ejecutar_con_spinner 'Guardando config/local.php' php "$APP_DIR/tools/crear_config_inicial.php"
ejecutar_con_spinner 'Importando esquema inicial de tablas' php "$APP_DIR/tools/importar_esquema_inicial.php"

export NUVI_ADMIN_NOMBRE="$ADMIN_NOMBRE"
export NUVI_ADMIN_APELLIDOS="$ADMIN_APELLIDOS"
export NUVI_ADMIN_USUARIO="$ADMIN_USUARIO"
export NUVI_ADMIN_PASSWORD="$ADMIN_PASSWORD"
ejecutar_con_spinner 'Registrando administrador inicial' php "$APP_DIR/tools/crear_admin_inicial.php"
unset ADMIN_PASSWORD ADMIN_PASSWORD_CONFIRM NUVI_ADMIN_PASSWORD NUVI_SETUP_DB_PASSWORD DB_PASSWORD

mostrar_progreso 7 "$TOTAL_PASOS" 'Aplicando migraciones e índices de rendimiento'
ejecutar_con_spinner 'Actualizando módulos e índices de BD' php "$APP_DIR/tools/ejecutar_migraciones_instalacion.php"

mostrar_progreso 8 "$TOTAL_PASOS" 'Configurando Apache, compresión gzip y permisos'
OWNER_USER="${SUDO_USER:-root}"
if ! id "$OWNER_USER" >/dev/null 2>&1; then
    OWNER_USER='root'
fi
mkdir -p "$APP_DIR/logs"
chown -R "$OWNER_USER:$WEB_GROUP" "$APP_DIR"
find "$APP_DIR" -type d -exec chmod 0750 {} +
find "$APP_DIR" -type f -exec chmod 0640 {} +
chmod 0770 "$APP_DIR/logs"
chmod 0640 "$APP_DIR/config/local.php"
if [[ "$DISTRO" == 'fedora' ]]; then
    APACHE_CONFIG='/etc/httpd/conf.d/tienda-nuvi.conf'
else
    APACHE_CONFIG='/etc/apache2/conf-available/tienda-nuvi.conf'
fi
cat > "$APACHE_CONFIG" <<APACHE
<Directory "$APP_DIR">
    Options -Indexes
    Require all granted
</Directory>
<Directory "$APP_DIR/config">
    Require all denied
</Directory>
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE text/html text/plain text/xml text/css
    AddOutputFilterByType DEFLATE application/javascript text/javascript application/x-javascript
    AddOutputFilterByType DEFLATE application/json application/manifest+json image/svg+xml
</IfModule>
APACHE
if [[ "$DISTRO" == 'fedora' ]]; then
    cat >> "$APACHE_CONFIG" <<'APACHE'
<FilesMatch \.php$>
    SetHandler "proxy:unix:/run/php-fpm/www.sock|fcgi://localhost"
</FilesMatch>
APACHE
    ejecutar_con_spinner 'Aplicando contexto SELinux y políticas' bash -c 'restorecon -R "$1" "$2" && setsebool -P httpd_can_network_connect_db on' _ "$APP_DIR" "$APACHE_CONFIG"
else
    a2enmod deflate headers >/dev/null 2>&1 || true
    a2enconf tienda-nuvi >/dev/null
fi
if [[ "$HTTPD_SERVICE" == 'httpd' ]]; then
    ejecutar_con_spinner 'Verificando sintaxis de Apache (httpd -t)' httpd -t
else
    ejecutar_con_spinner 'Verificando sintaxis de Apache (configtest)' apache2ctl configtest
fi
ejecutar_con_spinner 'Recargando servidor web' systemctl reload "$HTTPD_SERVICE"

IP_LOCAL="$(hostname -I 2>/dev/null | awk '{print $1}' || true)"
printf '\n%s╔══════════════════════════════════════════════════════════════╗%s\n' "$C_VERDE$C_BOLD" "$C_RESET"
printf '%s║%s   ✓  Instalación de Tienda Nuvi POS completada al 100%%       %s║%s\n' "$C_VERDE$C_BOLD" "$C_BLANCO$C_BOLD" "$C_VERDE$C_BOLD" "$C_RESET"
printf '%s╚══════════════════════════════════════════════════════════════╝%s\n' "$C_VERDE$C_BOLD" "$C_RESET"
printf '  %sAcceso local   :%s http://localhost/tienda-nuvi/login.php\n' "$C_BOLD" "$C_RESET"
if [[ -n "$IP_LOCAL" ]]; then
    printf '  %sRed local WiFi :%s http://%s/tienda-nuvi/login.php\n' "$C_BOLD" "$C_RESET" "$IP_LOCAL"
fi
printf '  %sUsuario admin  :%s %s\n' "$C_BOLD" "$C_RESET" "$ADMIN_USUARIO"
printf '  %sCarpeta web    :%s %s\n' "$C_BOLD" "$C_RESET" "$APP_DIR"
printf '  %sBase de datos  :%s %s\n' "$C_BOLD" "$C_RESET" "$DB_NAME"
printf '  %s────────────────────────────────────────────────────────────%s\n' "$C_DIM" "$C_RESET"
printf '  %sRecomendado después de entrar:%s\n' "$C_AMARILLO$C_BOLD" "$C_RESET"
printf '   1) Activar HTTPS local (PWA/cámara en tablets):\n'
printf '      %ssudo bash %s/tools/instalar_https_local_nuvi.sh%s\n' "$C_CYAN" "$APP_DIR" "$C_RESET"
printf '   2) Activar respaldo automático diario:\n'
printf '      %ssudo bash %s/tools/instalar_respaldo_local.sh%s\n\n' "$C_CYAN" "$APP_DIR" "$C_RESET"
