#!/usr/bin/env bash
# Endurecimiento y optimización idempotente del servidor Ubuntu de Tienda Nuvi:
# 1) Saca "RESPALDO UBUNTU/" de /var/www/html/Tienda hacia /home/<usuario>/
# 2) Habilita compresión gzip (mod_deflate) para JSON y estáticos en Apache
# 3) Inspecciona y repara el esquema de pos_scores si tiene columnas antiguas
# 4) Prepara config/backup.local.env desde config/local.php y activa nuvi-backup.timer
# 5) Ajusta permisos y recarga Apache
#
# Uso en el servidor:
#   sudo bash tools/optimizar_servidor_ubuntu.sh [/ruta/a/Tienda]
set -Eeuo pipefail

if (( EUID != 0 )); then
    echo 'Ejecuta este script con sudo.' >&2
    exit 1
fi

if [[ -n "${1:-}" ]]; then
    WEB_DIR="$1"
elif [[ -d /var/www/html/Tienda ]]; then
    WEB_DIR="/var/www/html/Tienda"
else
    WEB_DIR="/var/www/html/tienda-nuvi"
fi

OWNER_USER="${NUVI_OWNER_USER:-${SUDO_USER:-}}"
if [[ -z "$OWNER_USER" || "$OWNER_USER" == "root" ]] && [[ -d "$WEB_DIR" ]]; then
    OWNER_USER="$(stat -c '%U' "$WEB_DIR" 2>/dev/null || echo root)"
fi
OWNER_USER="${OWNER_USER:-root}"
OWNER_HOME="$(getent passwd "$OWNER_USER" | cut -d: -f6 || echo /root)"
WEB_GROUP="www-data"
if ! getent group "$WEB_GROUP" >/dev/null 2>&1; then
    WEB_GROUP="apache"
fi
BACKUP_DIR="${NUVI_BACKUP_DIR:-/var/backups/tienda_nuvi}"

echo "=== 1. Revisando carpeta RESPALDO UBUNTU fuera de Apache ==="
if [[ -e "$WEB_DIR/RESPALDO UBUNTU" ]]; then
    DESTINO_RESPALDO="$OWNER_HOME/RESPALDO_UBUNTU_MOVIDO"
    if [[ -e "$DESTINO_RESPALDO" ]]; then
        DESTINO_RESPALDO="${DESTINO_RESPALDO}_$(date +%Y%m%d_%H%M%S)"
    fi
    mv -- "$WEB_DIR/RESPALDO UBUNTU" "$DESTINO_RESPALDO"
    chown -R "$OWNER_USER:$OWNER_USER" -- "$DESTINO_RESPALDO"
    echo "✓ Movida fuera de Apache a: $DESTINO_RESPALDO"
else
    echo "✓ No existe RESPALDO UBUNTU dentro de $WEB_DIR."
fi

echo "=== 2. Configurando compresión gzip (mod_deflate) en Apache ==="
if command -v a2enmod >/dev/null 2>&1; then
    a2enmod deflate headers >/dev/null
    cat > /etc/apache2/conf-available/nuvi-gzip.conf <<'EOF'
<IfModule mod_deflate.c>
    AddOutputFilterByType DEFLATE text/html text/plain text/xml text/css
    AddOutputFilterByType DEFLATE application/javascript text/javascript application/x-javascript
    AddOutputFilterByType DEFLATE application/json application/manifest+json image/svg+xml
    <IfModule mod_headers.c>
        Header append Vary Accept-Encoding
    </IfModule>
</IfModule>
EOF
    a2enconf nuvi-gzip >/dev/null
    apache2ctl configtest
    systemctl reload apache2
    echo "✓ mod_deflate habilitado para JSON, JS, CSS y HTML."
else
    echo "⚠ Apache a2enmod no encontrado; se omite configuración gzip."
fi

echo "=== 3. Revisando tabla pos_scores ==="
if [[ -f "$WEB_DIR/tools/reparar_pos_scores.php" ]]; then
    php "$WEB_DIR/tools/reparar_pos_scores.php"
else
    echo "⚠ No se encontró tools/reparar_pos_scores.php."
fi

echo "=== 4. Activando respaldo automático verificado ==="
BACKUP_ENV="$WEB_DIR/config/backup.local.env"
LOCAL_PHP="$WEB_DIR/config/local.php"
if [[ ! -f "$BACKUP_ENV" ]]; then
    if [[ -f "$LOCAL_PHP" ]]; then
        umask 077
        NUVI_LOCAL_PHP="$LOCAL_PHP" NUVI_WEB_DIR="$WEB_DIR" NUVI_BACKUP_DIR="$BACKUP_DIR" php <<'PHP' > "$BACKUP_ENV"
<?php
$cfg = require getenv('NUVI_LOCAL_PHP');
if (!is_array($cfg) || empty($cfg['db_user'])) {
    exit(2);
}
$escapar = static function ($v): string {
    return "'" . str_replace("'", "'\"'\"'", (string) $v) . "'";
};
echo 'DB_NAME=' . $escapar($cfg['db_name'] ?? 'tienda_nuvi') . "\n";
echo 'DB_USER=' . $escapar($cfg['db_user']) . "\n";
echo 'DB_PASSWORD=' . $escapar($cfg['db_password'] ?? '') . "\n";
echo 'WEB_DIR=' . $escapar(getenv('NUVI_WEB_DIR')) . "\n";
echo 'BACKUP_DIR=' . $escapar(getenv('NUVI_BACKUP_DIR')) . "\n";
echo "LAPTOP_HOST=\n";
echo "LAPTOP_USER=usuario_respaldo\n";
echo "LAPTOP_DESTINATION=~/backups/nuvi_actual.tar.gz\n";
echo "BACKUP_ALERT_WEBHOOK_URL=\n";
echo "RESTORE_TEST_DB=tienda_nuvi_restore_test\n";
PHP
        chmod 600 -- "$BACKUP_ENV"
        chown root:root -- "$BACKUP_ENV"
        echo "✓ Archivo config/backup.local.env generado desde config/local.php."
    else
        echo "⚠ Falta $LOCAL_PHP; no se pudo generar $BACKUP_ENV." >&2
    fi
fi

if [[ -f "$BACKUP_ENV" ]]; then
    if systemctl is-enabled --quiet nuvi-backup.timer 2>/dev/null && systemctl is-active --quiet nuvi-backup.timer 2>/dev/null; then
        echo "✓ nuvi-backup.timer ya está activo; ejecutando verificación puntual..."
        /bin/bash "$WEB_DIR/backup_diario.sh"
    else
        /bin/bash "$WEB_DIR/tools/instalar_respaldo_local.sh" "$BACKUP_DIR"
    fi
fi

echo "=== 5. Ajustando permisos del directorio web ==="
chown -R "$OWNER_USER:$WEB_GROUP" -- "$WEB_DIR"
if [[ -f "$BACKUP_ENV" ]]; then
    chown root:root -- "$BACKUP_ENV"
    chmod 600 -- "$BACKUP_ENV"
fi
if [[ -d "$WEB_DIR/logs" ]]; then
    chmod 775 -- "$WEB_DIR/logs"
fi
if [[ -f "$WEB_DIR/logs/estado_respaldo.json" ]]; then
    chmod 644 -- "$WEB_DIR/logs/estado_respaldo.json"
fi
echo "✓ Optimización y endurecimiento del servidor completados."
