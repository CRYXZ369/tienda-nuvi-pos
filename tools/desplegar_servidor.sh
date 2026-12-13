#!/usr/bin/env bash
# Despliegue limpio desde la laptop hacia el servidor Ubuntu de Tienda Nuvi.
# Ejecuta verificaciones locales, empaqueta sin tocar config/local.php ni logs,
# crea respaldo previo en el servidor y recarga Apache.
#
# Uso:
#   NUVI_SERVER=usuario@ip bash tools/desplegar_servidor.sh
set -Eeuo pipefail

SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd -- "$SCRIPT_DIR/.." && pwd)"
SERVER="${1:-${NUVI_SERVER:-}}"
if [[ -z "$SERVER" ]]; then
    echo "Uso: NUVI_SERVER=usuario@ip bash tools/desplegar_servidor.sh" >&2
    exit 1
fi
SSH_PORT="${NUVI_SSH_PORT:-9999}"
REMOTE_DIR="${NUVI_REMOTE_DIR:-/var/www/html/tienda-nuvi}"
REMOTE_USER="${NUVI_REMOTE_USER:-${SERVER%@*}}"
ARCHIVE="/tmp/nuvi_deploy_$(date +%Y%m%d_%H%M%S).tgz"

cleanup() {
    rm -f -- "$ARCHIVE"
}
trap cleanup EXIT

cd "$ROOT_DIR"

echo "=== 1. Verificando sintaxis PHP y JS ==="
while IFS= read -r -d '' archivo; do
    php -l "$archivo" >/dev/null
done < <(find . -maxdepth 3 -name '*.php' -not -path './.git/*' -not -path './RESPALDO UBUNTU/*' -print0)

node --check sw.js
for js in js/*.js; do
    node --check "$js"
done

echo "=== 2. Ejecutando pruebas rápidas ==="
for t in \
    tests/csrf_y_inventario_test.php \
    tests/identidad_negocio_test.php \
    tests/venta_libre_test.php \
    tests/fecha_corte_test.php \
    tests/auth_solicitud_test.php \
    tests/abastecimiento_token_test.php \
    tests/pedidos_proveedor_test.php \
    tests/reporte_emergencia_test.php \
    tests/consultar_cortes_resiliencia_test.php
do
    php "$t" >/dev/null
done
for t in tests/sw_navegacion_test.js tests/lector_pos_test.js tests/lector_abastecimiento_test.js tests/pos_comodidades_test.js; do
    node "$t" >/dev/null
done
bash tests/instalacion_archivos_test.sh >/dev/null
echo "✓ Pruebas y sintaxis correctas."

echo "=== 3. Empaquetando código limpio ==="
tar -czf "$ARCHIVE" \
    --exclude='.git' \
    --exclude='config/local.php' \
    --exclude='config/ticket.local.php' \
    --exclude='config/backup.local.env' \
    --exclude='logs' \
    --exclude='backups' \
    --exclude='releases' \
    --exclude='RESPALDO UBUNTU' \
    --exclude='.env*' \
    .

echo "=== 4. Subiendo a $SERVER:$REMOTE_DIR ==="
scp -P "$SSH_PORT" "$ARCHIVE" "$SERVER:~/nuvi_deploy.tgz"

echo "=== 5. Aplicando despliegue con respaldo previo en el servidor ==="
ssh -p "$SSH_PORT" -t "$SERVER" "set -e; \
    cd '$REMOTE_DIR'; \
    tar -czf ~/backup_tienda_previo.tgz --exclude='.git' --exclude='RESPALDO UBUNTU' --exclude='backups' .; \
    tar -xzf ~/nuvi_deploy.tgz -C '$REMOTE_DIR'; \
    rm -f ~/nuvi_deploy.tgz; \
    sudo chown -R '$REMOTE_USER':www-data '$REMOTE_DIR'; \
    sudo systemctl reload apache2; \
    echo '✓ Despliegue aplicado en $REMOTE_DIR.'"
