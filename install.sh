#!/usr/bin/env bash
set -Eeuo pipefail

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="${NUVI_INSTALL_DIR:-/var/www/html/tienda-nuvi}"
DB_NAME="${NUVI_DB_NAME:-tienda_nuvi}"
DISTRO=''
HTTPD_SERVICE=''
WEB_GROUP=''

if [[ "$EUID" -ne 0 ]]; then
    printf 'Ejecuta el instalador como administrador: sudo bash %s\n' "$0" >&2
    exit 1
fi

if [[ ! -f "$SCRIPT_DIR/database/schema.sql" || ! "$DB_NAME" =~ ^[A-Za-z0-9_]+$ || ! "$APP_DIR" =~ ^/[A-Za-z0-9/_-]+$ ]]; then
    printf 'La ruta de instalación, el nombre de base o el paquete no son válidos.\n' >&2
    exit 1
fi

APP_DIR_RESUELTO="$(realpath -m -- "$APP_DIR")"
if [[ "$APP_DIR_RESUELTO" == "$SCRIPT_DIR" || "$APP_DIR_RESUELTO" == "$SCRIPT_DIR/"* ]]; then
    printf 'La carpeta destino no puede estar dentro del paquete de instalación.\n' >&2
    exit 1
fi
if [[ -e "$APP_DIR" && ! -d "$APP_DIR" ]]; then
    printf 'La ruta de destino no es una carpeta: %s\n' "$APP_DIR" >&2
    exit 1
fi
if [[ -e "$APP_DIR" ]] && find "$APP_DIR" -mindepth 1 -maxdepth 1 -print -quit | grep -q .; then
    printf 'La carpeta destino ya existe y no está vacía: %s\n' "$APP_DIR" >&2
    exit 1
fi

if command -v apt-get >/dev/null 2>&1; then
    DISTRO='debian'
    HTTPD_SERVICE='apache2'
    WEB_GROUP='www-data'
    apt-get update
    DEBIAN_FRONTEND=noninteractive apt-get install -y apache2 mariadb-server php-cli php-mysql php-mbstring php-xml libapache2-mod-php openssl
elif command -v dnf >/dev/null 2>&1; then
    DISTRO='fedora'
    HTTPD_SERVICE='httpd'
    WEB_GROUP='apache'
    dnf install -y httpd mariadb-server php-cli php-fpm php-mysqlnd php-mbstring php-xml openssl policycoreutils
else
    printf 'Este instalador requiere Debian/Ubuntu (apt) o Fedora (dnf).\n' >&2
    exit 1
fi

SERVICIOS=(mariadb "$HTTPD_SERVICE")
if [[ "$DISTRO" == 'fedora' ]]; then
    SERVICIOS+=(php-fpm)
fi
systemctl enable --now "${SERVICIOS[@]}"

while true; do
    if ! IFS= read -r -p 'Nombre del administrador [Administrador]: ' ADMIN_NOMBRE; then
        printf '\nEntrada cancelada.\n' >&2
        exit 1
    fi
    ADMIN_NOMBRE="${ADMIN_NOMBRE%$'\r'}"
    ADMIN_NOMBRE="${ADMIN_NOMBRE:-Administrador}"
    if [[ ${#ADMIN_NOMBRE} -ge 1 && ${#ADMIN_NOMBRE} -le 50 ]]; then
        break
    fi
    printf '⚠ El nombre debe tener entre 1 y 50 caracteres. Inténtalo de nuevo.\n' >&2
done

while true; do
    if ! IFS= read -r -p 'Apellidos [Nuvi]: ' ADMIN_APELLIDOS; then
        printf '\nEntrada cancelada.\n' >&2
        exit 1
    fi
    ADMIN_APELLIDOS="${ADMIN_APELLIDOS%$'\r'}"
    ADMIN_APELLIDOS="${ADMIN_APELLIDOS:-Nuvi}"
    if [[ ${#ADMIN_APELLIDOS} -ge 1 && ${#ADMIN_APELLIDOS} -le 50 ]]; then
        break
    fi
    printf '⚠ Los apellidos deben tener entre 1 y 50 caracteres. Inténtalo de nuevo.\n' >&2
done

while true; do
    if ! IFS= read -r -p 'Usuario administrador [admin]: ' ADMIN_USUARIO; then
        printf '\nEntrada cancelada.\n' >&2
        exit 1
    fi
    ADMIN_USUARIO="${ADMIN_USUARIO%$'\r'}"
    ADMIN_USUARIO="${ADMIN_USUARIO:-admin}"
    if [[ "$ADMIN_USUARIO" =~ ^[A-Za-z0-9._-]{3,30}$ ]]; then
        break
    fi
    printf '⚠ Usa de 3 a 30 caracteres (letras, números, ".", "_" o "-"). Inténtalo de nuevo.\n' >&2
done

while true; do
    if ! IFS= read -r -s -p 'Contraseña (mínimo 12 caracteres, no se muestra al escribir): ' ADMIN_PASSWORD; then
        printf '\nEntrada cancelada.\n' >&2
        exit 1
    fi
    printf '\n'
    ADMIN_PASSWORD="${ADMIN_PASSWORD%$'\r'}"
    PASSWORD_LEN=${#ADMIN_PASSWORD}
    PASSWORD_BYTES="$(LC_ALL=C printf '%s' "$ADMIN_PASSWORD" | wc -c)"
    if (( PASSWORD_LEN < 12 || PASSWORD_BYTES < 12 )); then
        printf '⚠ Solo se recibieron %s caracteres (el mínimo son 12). Inténtalo de nuevo.\n' "$PASSWORD_LEN" >&2
        continue
    fi
    if (( PASSWORD_BYTES > 72 )); then
        printf '⚠ La contraseña supera 72 bytes. Usa una más corta e inténtalo de nuevo.\n' >&2
        continue
    fi
    printf '✓ Recibidos %s caracteres.\n' "$PASSWORD_LEN"
    if ! IFS= read -r -s -p 'Confirma la contraseña: ' ADMIN_PASSWORD_CONFIRM; then
        printf '\nEntrada cancelada.\n' >&2
        exit 1
    fi
    printf '\n'
    ADMIN_PASSWORD_CONFIRM="${ADMIN_PASSWORD_CONFIRM%$'\r'}"
    if [[ "$ADMIN_PASSWORD" != "$ADMIN_PASSWORD_CONFIRM" ]]; then
        printf '⚠ Las contraseñas no coinciden (primera: %s caracteres, confirmación: %s caracteres). Inténtalo de nuevo.\n' "$PASSWORD_LEN" "${#ADMIN_PASSWORD_CONFIRM}" >&2
        continue
    fi
    printf '✓ Contraseña confirmada.\n'
    break
done

if [[ "$EUID" -eq 0 ]]; then
    mariadb_root() { mariadb --protocol=socket "$@"; }
else
    mariadb_root() { sudo mariadb --protocol=socket "$@"; }
fi

if [[ "$(mariadb_root --batch --skip-column-names -e "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = '${DB_NAME}'")" != '0' ]]; then
    printf 'La base %s ya existe; por seguridad no se modificó. Elige otro nombre o revisa esa instalación.\n' "$DB_NAME" >&2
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

mkdir -p "$APP_DIR"
bash "$SCRIPT_DIR/tools/copiar_archivos_instalacion.sh" "$SCRIPT_DIR" "$APP_DIR"

export NUVI_SETUP_DB_HOST=localhost
export NUVI_SETUP_DB_USER="$DB_USER"
export NUVI_SETUP_DB_PASSWORD="$DB_PASSWORD"
export NUVI_SETUP_DB_NAME="$DB_NAME"
php "$APP_DIR/tools/crear_config_inicial.php"
php "$APP_DIR/tools/importar_esquema_inicial.php"

export NUVI_ADMIN_NOMBRE="$ADMIN_NOMBRE"
export NUVI_ADMIN_APELLIDOS="$ADMIN_APELLIDOS"
export NUVI_ADMIN_USUARIO="$ADMIN_USUARIO"
export NUVI_ADMIN_PASSWORD="$ADMIN_PASSWORD"
php "$APP_DIR/tools/crear_admin_inicial.php"
unset ADMIN_PASSWORD ADMIN_PASSWORD_CONFIRM NUVI_ADMIN_PASSWORD

php "$APP_DIR/tools/ejecutar_migraciones_instalacion.php"

mkdir -p "$APP_DIR/logs"
chown -R "root:$WEB_GROUP" "$APP_DIR"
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
    restorecon -R "$APP_DIR" "$APACHE_CONFIG"
    setsebool -P httpd_can_network_connect_db on
else
    a2enmod deflate headers >/dev/null 2>&1 || true
    a2enconf tienda-nuvi >/dev/null
fi
if [[ "$HTTPD_SERVICE" == 'httpd' ]]; then
    httpd -t
else
    apache2ctl configtest
fi
systemctl reload "$HTTPD_SERVICE"

IP_LOCAL="$(hostname -I 2>/dev/null | awk '{print $1}' || true)"
printf '\n============================================================\n'
printf '  Instalación de Tienda Nuvi POS completada\n'
printf '============================================================\n'
printf '  Acceso local   : http://localhost/tienda-nuvi/login.php\n'
if [[ -n "$IP_LOCAL" ]]; then
    printf '  Red local (WiFi): http://%s/tienda-nuvi/login.php\n' "$IP_LOCAL"
fi
printf '  Usuario admin  : %s\n' "$ADMIN_USUARIO"
printf '  Carpeta web    : %s\n' "$APP_DIR"
printf '  Base de datos  : %s\n' "$DB_NAME"
printf '------------------------------------------------------------\n'
printf '  Recomendado después de entrar:\n'
printf '  1) Activar HTTPS local (PWA/cámara en tablets):\n'
printf '     sudo bash %s/tools/instalar_https_local_nuvi.sh\n' "$APP_DIR"
printf '  2) Activar respaldo automático diario:\n'
printf '     sudo bash %s/tools/instalar_respaldo_local.sh\n' "$APP_DIR"
printf '============================================================\n'
printf 'La contraseña no se guarda en texto claro; consérvala en un gestor seguro.\n'
unset DB_PASSWORD