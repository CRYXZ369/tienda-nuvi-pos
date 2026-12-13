<?php
require_once('auth.php');
tienePermiso(['admin']);
require_once('csrf_utils.php');
nuviTokenCsrf();
require_once('conexion.php');
require_once('app_header.php');
require_once('comisiones_terminal.php');
require_once('auditoria_utils.php');
require_once('impresion_ticket_utils.php');
require_once('ventas_utils.php');
require_once('identidad_negocio_utils.php');

function nuviConfigTienePrecisionDecimal(mysqli $conexion, string $tabla, string $columna, int $escalaMinima): bool
{
    $res = mysqli_query($conexion, "SHOW COLUMNS FROM `$tabla` LIKE '$columna'");
    $definicion = $res ? mysqli_fetch_assoc($res) : null;
    $tipo = strtolower((string) ($definicion['Type'] ?? ''));
    return preg_match('/decimal\(\d+,\s*(\d+)\)/', $tipo, $coincidencia) === 1
        && (int) $coincidencia[1] >= $escalaMinima;
}

function nuviConfigTieneInteresSimple(mysqli $conexion): bool
{
    foreach (['fecha_inicio_interes', 'saldo_base_interes', 'semanas_interes_aplicadas'] as $columna) {
        $res = mysqli_query($conexion, "SHOW COLUMNS FROM clientes LIKE '$columna'");
        if (!$res || mysqli_num_rows($res) === 0) {
            return false;
        }
    }
    return true;
}

$esquemaListo = isset($conexion) && $conexion instanceof mysqli && nuviEsquemaComisionesListo($conexion);
$idempotenciaLista = isset($conexion) && $conexion instanceof mysqli && nuviVentasSoportanIdempotencia($conexion);
$bitacoraLista = isset($conexion) && $conexion instanceof mysqli && nuviAuditoriaDisponible($conexion);
$granelListo = isset($conexion) && $conexion instanceof mysqli
    && nuviConfigTienePrecisionDecimal($conexion, 'productos', 'stock', 3)
    && nuviConfigTienePrecisionDecimal($conexion, 'detalle_ventas', 'cantidad', 3)
    && nuviConfigTienePrecisionDecimal($conexion, 'productos', 'precio_venta', 4)
    && nuviConfigTienePrecisionDecimal($conexion, 'detalle_ventas', 'precio_unitario', 4);
$interesSimpleListo = isset($conexion) && $conexion instanceof mysqli && nuviConfigTieneInteresSimple($conexion);
$terminales = $esquemaListo ? nuviObtenerTerminalesPago($conexion, false) : [];
$configImpresora = isset($conexion) && $conexion instanceof mysqli
    ? nuviObtenerConfigImpresora($conexion)
    : nuviImpresionConfigPredeterminada();
$identidadNegocio = nuviObtenerIdentidadNegocio(isset($conexion) && $conexion instanceof mysqli ? $conexion : null);
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mi Negocio y Configuración | <?php echo htmlspecialchars($identidadNegocio['nombre'], ENT_QUOTES, 'UTF-8'); ?></title>
    <?php renderAppHeaderStyles(); ?>
    <style>
        body { margin:0; padding:16px; background:#f4f6f8; color:#172033; font-family:Segoe UI,system-ui,sans-serif; }
        main { max-width:1000px; margin:0 auto; }
        .panel { background:#fff; border:1px solid #e2e8f0; border-radius:16px; padding:24px; box-shadow:0 10px 24px rgba(15,23,42,.06); margin-bottom:18px; }
        h1,h2 { margin:0 0 8px; } h1 { font-size:1.55rem; } h2 { font-size:1.1rem; }
        .intro,.muted { color:#526176; line-height:1.5; } .intro { margin:0; }
        .notice { padding:14px; border-radius:10px; margin-top:16px; line-height:1.45; }
        .warning { color:#92400e; background:#fffbeb; border:1px solid #fcd34d; } .success { color:#166534; background:#ecfdf5; border:1px solid #86efac; }
        .grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:14px; }
        label { display:block; font-weight:700; color:#334155; margin-bottom:6px; }
        input, select { width:100%; box-sizing:border-box; padding:10px; border:1px solid #cbd5e1; border-radius:8px; font:inherit; background:#fff; color:#172033; }
        input:focus, select:focus { outline:3px solid #bfdbfe; border-color:#2563eb; }
        .check { display:flex; gap:8px; align-items:center; margin-top:10px; font-weight:600; } .check input { width:auto; }
        .actions { display:flex; flex-wrap:wrap; gap:10px; margin-top:16px; }
        button { border:0; border-radius:8px; padding:10px 14px; color:white; background:#2563eb; font:inherit; font-weight:700; cursor:pointer; }
        button:hover { background:#1d4ed8; } button.secondary { background:#64748b; } button.warn { background:#b45309; } button.danger { background:#b91c1c; }
        button:disabled { opacity:.6; cursor:wait; }
        table { width:100%; border-collapse:collapse; } th,td { padding:12px 10px; border-bottom:1px solid #e2e8f0; text-align:left; vertical-align:top; } th { color:#64748b; font-size:.8rem; text-transform:uppercase; }
        .pill { display:inline-block; border-radius:999px; padding:4px 8px; font-size:.78rem; font-weight:700; background:#dbeafe; color:#1d4ed8; } .pill.off { background:#e2e8f0; color:#475569; }
        .table-wrap { overflow:auto; } #mensaje { min-height:1.3rem; margin-top:10px; font-weight:700; } #mensaje.error { color:#b91c1c; } #mensaje.ok { color:#15803d; }
        .ejemplo { margin-top:15px; padding:13px; border-radius:10px; background:#eff6ff; border:1px solid #bfdbfe; color:#1e3a8a; }
        @media(max-width:620px) { body { padding:10px; } .panel { padding:17px; } .grid { grid-template-columns:1fr; } table { min-width:670px; } }

        /* Esta pantalla tiene estilos propios, por eso el tema global no
           alcanza sus tarjetas. Se definen contrastes explícitos para que el
           ejemplo y los importes no queden blancos sobre fondo claro. */
        html.nuvi-tema-oscuro body { background:#0f172a; color:#e2e8f0; }
        html.nuvi-tema-oscuro .panel { background:#172033; border-color:#334155; box-shadow:0 10px 24px rgba(0,0,0,.28); }
        html.nuvi-tema-oscuro h1,
        html.nuvi-tema-oscuro h2,
        html.nuvi-tema-oscuro label { color:#f8fafc; }
        html.nuvi-tema-oscuro .intro,
        html.nuvi-tema-oscuro .muted,
        html.nuvi-tema-oscuro th { color:#cbd5e1; }
        html.nuvi-tema-oscuro input, html.nuvi-tema-oscuro select { background:#0f172a; color:#f8fafc; border-color:#475569; }
        html.nuvi-tema-oscuro input:focus, html.nuvi-tema-oscuro select:focus { outline-color:#2563eb; border-color:#60a5fa; }
        .identidad-layout { display:grid; grid-template-columns:1.35fr 1fr; gap:18px; align-items:start; margin-top:14px; }
        .iconos-rapidos { display:flex; flex-wrap:wrap; gap:6px; margin-top:6px; }
        .icono-chip { background:#f1f5f9; color:#0f172a; border:1px solid #cbd5e1; border-radius:8px; padding:6px 10px; font-size:1.1rem; cursor:pointer; }
        .icono-chip.activo { background:#dbeafe; border-color:#2563eb; box-shadow:0 0 0 2px rgba(37,99,235,.22); }
        .preview-box { border:1px solid #cbd5e1; border-radius:12px; padding:14px; background:#f8fafc; }
        .preview-header { display:flex; align-items:center; gap:10px; padding:10px 12px; border-radius:10px; background:#fff; border:1px solid #e2e8f0; margin-bottom:12px; }
        .preview-mark { width:40px; height:40px; border-radius:11px; display:inline-flex; align-items:center; justify-content:center; background:linear-gradient(135deg,#2563eb,#0f766e); color:#fff; font-weight:800; font-size:1.2rem; overflow:hidden; flex-shrink:0; }
        .preview-mark img { width:100%; height:100%; object-fit:cover; display:block; }
        .ticket-mini { width:100%; max-width:270px; margin:0 auto; background:#fff; color:#111827; padding:12px; border-radius:8px; border:1px dashed #94a3b8; font:12px/1.35 Arial,sans-serif; text-align:center; }
        .ticket-mini.estilo-moderno h4 { text-transform:uppercase; letter-spacing:.5px; border-top:2px solid #111827; border-bottom:2px solid #111827; padding:4px 0; }
        .ticket-mini.estilo-minimalista h4 { font-size:13px; font-weight:700; }
        .ticket-mini h4 { margin:4px 0 2px; font-size:14px; color:#111827 !important; }
        .ticket-mini .ticket-sep { border-top:1px dashed #334155; margin:8px 0; }
        .ticket-mini.estilo-moderno .ticket-sep { border-top:2px double #111827; }
        .ticket-mini.estilo-moderno .ticket-total-prev { background:#e2e8f0; color:#0f172a; padding:4px 6px; border-radius:4px; }
        .ticket-mini.estilo-minimalista .ticket-sep { border-top:1px dotted #64748b; margin:6px 0; }
        .ticket-mini .ticket-logo img { max-width:64px; max-height:48px; object-fit:contain; filter:grayscale(100%) contrast(120%); }
        .msg-estado { min-height:1.3rem; margin-top:10px; font-weight:700; }
        .msg-estado.ok { color:#15803d; } .msg-estado.error { color:#b91c1c; }
        html.nuvi-tema-oscuro .icono-chip { background:#1e293b; color:#f8fafc; border-color:#475569; }
        html.nuvi-tema-oscuro .icono-chip.activo { background:#1d4ed8; border-color:#93c5fd; }
        html.nuvi-tema-oscuro .preview-box { background:#0f172a; border-color:#334155; }
        html.nuvi-tema-oscuro .preview-header { background:#172033; border-color:#334155; }
        @media(max-width:860px) { .identidad-layout { grid-template-columns:1fr; } }
        html.nuvi-tema-oscuro th,
        html.nuvi-tema-oscuro td { border-color:#334155; }
        html.nuvi-tema-oscuro .pill { background:#1d3557; color:#bfdbfe; }
        html.nuvi-tema-oscuro .pill.off { background:#334155; color:#e2e8f0; }
        html.nuvi-tema-oscuro .ejemplo { background:#1d3557; border-color:#3b82f6; color:#dbeafe; }
        html.nuvi-tema-oscuro .ejemplo strong { color:#ffffff; }
        html.nuvi-tema-oscuro .warning { background:#3b2b12; border-color:#b7791f; color:#fde68a; }
        html.nuvi-tema-oscuro .success { background:#12332b; border-color:#248567; color:#d1fae5; }
    </style>
</head>
<body>
    <?php renderAppHeader('configuracion', true); ?>
    <main>
        <section class="panel" id="panel-identidad">
            <h1>🏪 Identidad del negocio</h1>
            <p class="intro">Personaliza el nombre, ubicación, teléfono, logo y estilo de ticket de tu tienda. Se refleja automáticamente en la barra superior, el inicio de sesión y los tickets.</p>
            <form id="form-identidad">
                <div class="identidad-layout">
                    <div>
                        <div class="grid">
                            <div><label for="id-nombre">Nombre del negocio *</label><input id="id-nombre" maxlength="80" required placeholder="Ej. Abarrotes La Esquina"></div>
                            <div><label for="id-eslogan">Eslogan o giro (opcional)</label><input id="id-eslogan" maxlength="100" placeholder="Ej. Abarrotes, cremería y más"></div>
                            <div><label for="id-ubicacion">Ubicación / dirección (opcional)</label><input id="id-ubicacion" maxlength="180" placeholder="Ej. Calle Hidalgo #42, Centro"></div>
                            <div><label for="id-telefono">Teléfono / WhatsApp (opcional)</label><input id="id-telefono" maxlength="40" placeholder="Ej. 55 1234 5678"></div>
                            <div><label for="id-rfc">RFC / NIT / ID fiscal (opcional)</label><input id="id-rfc" maxlength="30" placeholder="Opcional en ticket"></div>
                            <div><label for="id-horario">Horario de atención (opcional)</label><input id="id-horario" maxlength="80" placeholder="Ej. Lun-Dom 8:00 a 21:00"></div>
                            <div><label for="id-leyenda">Leyenda al pie del ticket</label><input id="id-leyenda" maxlength="160" placeholder="¡Gracias por su compra!"></div>
                            <div>
                                <label for="id-estilo">Diseño del ticket</label>
                                <select id="id-estilo">
                                    <option value="clasico">Clásico (líneas --- y título grande)</option>
                                    <option value="moderno">Moderno (barras ===, mayúsculas y total destacado)</option>
                                    <option value="minimalista">Minimalista (puntos . . . y compacto)</option>
                                </select>
                            </div>
                        </div>
                        <div style="margin-top:12px;">
                            <label for="id-icono">Icono del negocio (opcional, si no subes foto)</label>
                            <input id="id-icono" maxlength="16" placeholder="Ej. 🏪 (dejar vacío usa la inicial)" style="max-width:260px;">
                            <div class="iconos-rapidos" id="iconos-rapidos">
                                <?php foreach (['🏪', '🛒', '🍎', '🥖', '☕', '💊', '🧰', '🐾', '🛍️', '🦋'] as $emoji): ?>
                                    <button type="button" class="icono-chip" data-icono="<?php echo $emoji; ?>"><?php echo $emoji; ?></button>
                                <?php endforeach; ?>
                                <button type="button" class="icono-chip secondary" data-icono="">Sin icono</button>
                            </div>
                        </div>
                        <div style="margin-top:12px;">
                            <label for="id-foto">Foto o logotipo (PNG, JPG o WEBP)</label>
                            <div class="actions" style="margin-top:6px;">
                                <input id="id-foto" type="file" accept="image/png,image/jpeg,image/webp" style="max-width:320px;">
                                <button id="btn-quitar-foto" type="button" class="secondary">Quitar foto</button>
                            </div>
                            <small class="muted">Se optimiza automáticamente (máx. 256×256 px) para cargar instantáneo en tablets y tickets.</small>
                        </div>
                        <label class="check" for="id-icono-termico"><input id="id-icono-termico" type="checkbox"> Mostrar icono decorativo en impresora térmica (ESC/POS)</label>
                        <small class="muted" style="display:block; margin-top:4px;">Imprime en blanco y negro el icono que elegiste arriba (🏪 🛒 🍎 🥖 ☕ 💊 🧰 🐾 🛍️ 🦋) en el ticket térmico. Desactívalo para encabezado sólo de texto.</small>
                        <div class="actions"><button id="guardar-identidad" type="submit">Guardar identidad</button></div>
                        <div id="mensaje-identidad" class="msg-estado" role="status"></div>
                    </div>
                    <div class="preview-box">
                        <strong style="display:block; margin-bottom:8px;">Vista previa en barra superior</strong>
                        <div class="preview-header">
                            <div class="preview-mark" id="prev-mark">T</div>
                            <div>
                                <div id="prev-header-nombre" style="font-weight:800;">Tienda Nuvi</div>
                                <div id="prev-header-sub" class="muted" style="font-size:.82rem;">Punto de venta e inventario</div>
                            </div>
                        </div>
                        <strong style="display:block; margin-bottom:8px;">Vista previa del ticket</strong>
                        <div class="ticket-mini" id="prev-ticket">
                            <div id="prev-ticket-marca" class="ticket-logo"></div>
                            <h4 id="prev-ticket-nombre">Tienda Nuvi</h4>
                            <div id="prev-ticket-eslogan" style="font-size:11px; color:#475569;"></div>
                            <div id="prev-ticket-datos" style="font-size:11px; color:#334155;"></div>
                            <div class="ticket-sep"></div>
                            <div style="text-align:left; font-size:11px;">1 x Producto demo ......... $25.00</div>
                            <div class="ticket-sep"></div>
                            <div style="text-align:right; font-weight:800;" class="ticket-total-prev">TOTAL: $25.00</div>
                            <div class="ticket-sep"></div>
                            <div id="prev-ticket-leyenda" style="font-size:11px;">¡Gracias por su compra!</div>
                        </div>
                    </div>
                </div>
            </form>
        </section>

        <section class="panel">
            <h2>💳 Terminales de tarjeta</h2>
            <p class="intro">Configura cada terminal una sola vez. En el punto de venta el cajero sólo elige cuál usará y Nuvi calcula el cargo que debe cubrir el cliente.</p>
            <?php if (!$esquemaListo || !$idempotenciaLista): ?>
                <div class="notice warning"><strong>Falta preparar la base de datos.</strong> La migración conserva la configuración anterior como una terminal inicial y habilita la protección contra reintentos duplicados; no altera ventas ni inventario existentes.
                    <div class="actions"><button id="migrar" class="warn" type="button">Preparar terminales e interés simple</button></div>
                </div>
            <?php elseif (!$bitacoraLista || !$granelListo || !$interesSimpleListo): ?>
                <div class="notice warning"><strong>Hay una actualización pendiente.</strong> Prepara la bitácora, los ajustes seguros, la precisión para ventas a granel y el interés simple de libreta. No modifica ventas ni inventario existentes; sólo agrega la estructura necesaria y toma los saldos actuales como punto de inicio.
                    <div class="actions"><button id="migrar" class="warn" type="button">Activar interés simple y actualizar estructura</button></div>
                </div>
            <?php else: ?>
                <div class="notice success"><strong>Listo.</strong> La terminal marcada como predeterminada aparece seleccionada al cobrar.</div>
            <?php endif; ?>
        </section>

        <section class="panel" id="panel-formulario" <?php echo $esquemaListo ? '' : 'hidden'; ?>>
            <h2 id="titulo-form">Agregar terminal</h2>
            <form id="form-terminal">
                <input type="hidden" id="terminal-id" value="">
                <div class="grid">
                    <div><label for="nombre">Nombre visible</label><input id="nombre" maxlength="80" required placeholder="Ej. Clip mostrador"></div>
                    <div><label for="tiempo">Tiempo de acreditación</label><input id="tiempo" maxlength="100" value="Al día siguiente hábil"></div>
                    <div><label for="comision">Comisión antes de IVA (%)</label><input id="comision" type="number" min="0" max="99" step="0.01" required value="3.50"></div>
                    <div><label for="iva">IVA sobre comisión (%)</label><input id="iva" type="number" min="0" max="99" step="0.01" required value="16.00"></div>
                    <div><label for="fijo">Cargo fijo por operación ($)</label><input id="fijo" type="number" min="0" step="0.01" required value="0.00"></div>
                </div>
                <label class="check"><input id="predeterminada" type="checkbox"> Usar como terminal predeterminada</label>
                <div class="ejemplo">Venta de $100: cobrar <strong id="ejemplo-cobro">$104.24</strong>; el negocio recibe al menos <strong id="ejemplo-neto">$100.00</strong>.</div>
                <div class="actions"><button id="guardar" type="submit">Guardar terminal</button><button id="cancelar" class="secondary" type="button" hidden>Cancelar edición</button></div>
                <div id="mensaje" role="status"></div>
            </form>
        </section>

        <section class="panel" id="panel-lista" <?php echo $esquemaListo ? '' : 'hidden'; ?>>
            <h2>Terminales registradas</h2>
            <div class="table-wrap"><table><thead><tr><th>Terminal</th><th>Comisión</th><th>Acreditación</th><th>Estado</th><th>Acciones</th></tr></thead><tbody id="lista-terminales"></tbody></table></div>
        </section>

        <section class="panel" id="panel-impresora">
            <h2>🖨 Impresora térmica (LAN o USB)</h2>
            <p class="intro">Conecta tu impresora térmica ESC/POS por red LAN al router, o directamente por cable USB al servidor (Linux o cola compartida en Windows). Las tablets imprimirán a través de Nuvi sin apps adicionales.</p>
            <form id="form-impresora">
                <div class="grid">
                    <div><label for="impresora-nombre">Nombre visible</label><input id="impresora-nombre" maxlength="80" required placeholder="Ej. Térmica mostrador"></div>
                    <div>
                        <label for="impresora-tipo">Tipo de conexión</label>
                        <select id="impresora-tipo">
                            <option value="red">Red LAN (IP privada · puerto 9100)</option>
                            <option value="usb_linux">Cable USB en servidor Linux (/dev/usb/lp0)</option>
                            <option value="cola_windows">Impresora USB compartida en Windows</option>
                        </select>
                    </div>
                    <div id="grupo-impresora-host"><label for="impresora-host">IP asignada por la red</label><input id="impresora-host" inputmode="decimal" maxlength="45" placeholder="Ej. 192.168.1.210"></div>
                    <div id="grupo-impresora-puerto"><label for="impresora-puerto">Puerto de impresión</label><input id="impresora-puerto" value="9100" readonly aria-describedby="ayuda-puerto"></div>
                    <div id="grupo-impresora-usb" hidden><label for="impresora-ruta-usb" id="label-impresora-usb">Dispositivo USB / cola</label><input id="impresora-ruta-usb" maxlength="120" placeholder="/dev/usb/lp0"></div>
                    <div><label class="check" for="impresora-activa"><input id="impresora-activa" type="checkbox"> Activar impresión directa de tickets</label><small id="ayuda-puerto" class="muted">Usa protocolo RAW ESC/POS.</small></div>
                </div>
                <div class="ejemplo" id="ayuda-impresora-modo"><strong>Antes de activar:</strong> imprime la hoja de autoprueba de la térmica, localiza su dirección IPv4 y confirma que está conectada al switch/router de la sucursal, no al puerto WAN.</div>
                <div class="actions"><button id="guardar-impresora" type="submit">Guardar impresora</button><button id="probar-impresora" class="secondary" type="button">Imprimir prueba</button></div>
                <div id="mensaje-impresora" role="status"></div>
            </form>
        </section>
    </main>
    <script>
        let terminales = <?php echo json_encode($terminales, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        const $ = id => document.getElementById(id);
        const money = value => '$' + Number(value || 0).toLocaleString('es-MX', {minimumFractionDigits:2, maximumFractionDigits:2});
        function ejemplo() {
            const porcentaje = Number($('comision').value) || 0, iva = Number($('iva').value) || 0, fijo = Number($('fijo').value) || 0;
            const tasa = (porcentaje / 100) * (1 + iva / 100);
            if (tasa >= 1) return;
            const cobro = Math.ceil((((100 + fijo) / (1 - tasa)) * 100) - .000001) / 100;
            const neto = Math.round((cobro - ((cobro * tasa) + fijo)) * 100) / 100;
            $('ejemplo-cobro').textContent = money(cobro); $('ejemplo-neto').textContent = money(neto);
        }
        function mensaje(texto, error = false) { const el = $('mensaje'); el.textContent = texto; el.className = error ? 'error' : 'ok'; }
        function resetear() {
            $('form-terminal').reset(); $('terminal-id').value = ''; $('tiempo').value = 'Al día siguiente hábil'; $('comision').value = '3.50'; $('iva').value = '16.00'; $('fijo').value = '0.00';
            $('titulo-form').textContent = 'Agregar terminal'; $('guardar').textContent = 'Guardar terminal'; $('cancelar').hidden = true; mensaje(''); ejemplo();
        }
        function editar(id) {
            const t = terminales.find(item => Number(item.id) === Number(id)); if (!t) return;
            $('terminal-id').value = t.id; $('nombre').value = t.nombre; $('tiempo').value = t.tiempo_acreditacion; $('comision').value = t.comision_porcentaje; $('iva').value = t.iva_porcentaje; $('fijo').value = t.cargo_fijo; $('predeterminada').checked = Number(t.es_predeterminada) === 1;
            $('titulo-form').textContent = 'Editar ' + t.nombre; $('guardar').textContent = 'Guardar cambios'; $('cancelar').hidden = false; ejemplo(); window.scrollTo({top: $('panel-formulario').offsetTop - 16, behavior:'smooth'});
        }
        async function cambiarEstado(id) {
            const t = terminales.find(item => Number(item.id) === Number(id)); if (!t) return;
            if (!confirm((Number(t.activo) ? '¿Desactivar ' : '¿Reactivar ') + t.nombre + '? Su historial de ventas se conserva.')) return;
            const NUVI_CSRF_TOKEN = <?php echo json_encode(nuviTokenCsrf()); ?>;
            try {
                const r = await fetch('guardar_terminal_pago.php', {method:'POST', headers:{'Content-Type':'application/json', 'X-Nuvi-CSRF': NUVI_CSRF_TOKEN}, body:JSON.stringify({accion:'desactivar', id})});
                const d = await r.json(); if (!r.ok || !d.success) throw new Error(d.message || 'No se pudo actualizar.'); location.reload();
            } catch (e) { mensaje(e.message, true); }
        }
        function render() {
            $('lista-terminales').innerHTML = '';
            terminales.forEach(t => {
                const tr = document.createElement('tr'); const tasa = (Number(t.comision_porcentaje) * (1 + Number(t.iva_porcentaje) / 100)).toFixed(2);
                tr.innerHTML = `<td><strong></strong><div class="muted"></div></td><td>${Number(t.comision_porcentaje).toFixed(2)}% + IVA<br><span class="muted">Efectiva: ${tasa}%${Number(t.cargo_fijo) ? ' + ' + money(t.cargo_fijo) : ''}</span></td><td></td><td></td><td></td>`;
                tr.children[0].querySelector('strong').textContent = t.nombre; tr.children[0].querySelector('.muted').textContent = 'ID ' + t.id; tr.children[2].textContent = t.tiempo_acreditacion;
                const estado = document.createElement('span'); estado.className = 'pill' + (Number(t.activo) ? '' : ' off'); estado.textContent = Number(t.activo) ? (Number(t.es_predeterminada) ? 'Predeterminada' : 'Activa') : 'Inactiva'; tr.children[3].appendChild(estado);
                const bEditar = document.createElement('button'); bEditar.textContent = 'Editar'; bEditar.className = 'secondary'; bEditar.onclick = () => editar(t.id); tr.children[4].appendChild(bEditar);
                const bEstado = document.createElement('button'); bEstado.textContent = Number(t.activo) ? 'Desactivar' : 'Reactivar'; bEstado.className = Number(t.activo) ? 'danger' : ''; bEstado.style.marginLeft = '6px'; bEstado.onclick = () => cambiarEstado(t.id); tr.children[4].appendChild(bEstado); $('lista-terminales').appendChild(tr);
            });
        }
        $('form-terminal').addEventListener('submit', async event => {
            event.preventDefault(); const porcentaje = Number($('comision').value) || 0, iva = Number($('iva').value) || 0;
            if ((porcentaje / 100) * (1 + iva / 100) >= 1) return mensaje('La comisión total debe ser menor a 100%.', true);
            const boton = $('guardar'); boton.disabled = true;
            try {
                const body = {accion:'guardar', id:$('terminal-id').value, nombre:$('nombre').value.trim(), tiempo_acreditacion:$('tiempo').value.trim(), comision_porcentaje:porcentaje, iva_porcentaje:iva, cargo_fijo:Number($('fijo').value) || 0, es_predeterminada:$('predeterminada').checked};
                const r = await fetch('guardar_terminal_pago.php', {method:'POST', headers:{'Content-Type':'application/json', 'X-Nuvi-CSRF': <?php echo json_encode(nuviTokenCsrf()); ?>}, body:JSON.stringify(body)}); const d = await r.json(); if (!r.ok || !d.success) throw new Error(d.message || 'No se pudo guardar.'); location.reload();
            } catch (e) { mensaje(e.message, true); } finally { boton.disabled = false; }
        });
        ['comision','iva','fijo'].forEach(id => $(id).addEventListener('input', ejemplo)); $('cancelar').onclick = resetear;
        async function ejecutarActualizacion(boton) {
            boton.disabled = true;
            try {
                const r = await fetch('migrate_comisiones_tarjeta.php');
                const d = await r.json();
                if (!r.ok || !d.success) throw new Error(d.error || 'No se pudo preparar.');
                location.reload();
            } catch (e) {
                alert(e.message);
                boton.disabled = false;
            }
        }
        const migrar = $('migrar'); if (migrar) migrar.onclick = () => ejecutarActualizacion(migrar);

        let configImpresora = <?php echo json_encode($configImpresora, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        const mensajeImpresora = (texto, error = false) => {
            const el = $('mensaje-impresora');
            el.textContent = texto;
            el.className = error ? 'error' : 'ok';
        };
        const actualizarModoImpresora = () => {
            const tipo = $('impresora-tipo').value || 'red';
            const esRed = tipo === 'red';
            $('grupo-impresora-host').hidden = !esRed;
            $('grupo-impresora-puerto').hidden = !esRed;
            $('grupo-impresora-usb').hidden = esRed;
            if (tipo === 'usb_linux') {
                $('label-impresora-usb').textContent = 'Ruta de dispositivo USB en Linux';
                $('impresora-ruta-usb').placeholder = '/dev/usb/lp0';
                $('ayuda-puerto').textContent = 'Envía ESC/POS directo al puerto USB del servidor Ubuntu/Debian.';
                $('ayuda-impresora-modo').innerHTML = '<strong>En Linux/Ubuntu:</strong> conecta la térmica por USB, verifica la ruta con <code>ls /dev/usb/lp*</code> y asegúrate de dar permiso al usuario web (<code>sudo usermod -aG lp www-data</code>).';
            } else if (tipo === 'cola_windows') {
                $('label-impresora-usb').textContent = 'Nombre compartido en Windows';
                $('impresora-ruta-usb').placeholder = 'Ej. POS-80';
                $('ayuda-puerto').textContent = 'Envía RAW ESC/POS a \\\\localhost\\NOMBRE_COMPARTIDO en XAMPP/Windows.';
                $('ayuda-impresora-modo').innerHTML = '<strong>En Windows/XAMPP:</strong> comparte tu impresora térmica en Panel de Control → Dispositivos e Impresoras (ej. nombre compartido <code>POS-80</code>) y escríbelo aquí.';
            } else {
                $('ayuda-puerto').textContent = 'Usa protocolo RAW ESC/POS en el puerto 9100. Reserva esta IP en tu router para que no cambie.';
                $('ayuda-impresora-modo').innerHTML = '<strong>Antes de activar:</strong> imprime la hoja de autoprueba de la térmica, localiza su dirección IPv4 y confirma que está conectada al switch/router de la sucursal, no al puerto WAN.';
            }
        };
        const aplicarConfigImpresora = () => {
            $('impresora-nombre').value = configImpresora.nombre || 'Impresora de tickets';
            $('impresora-tipo').value = configImpresora.tipo_conexion || 'red';
            $('impresora-host').value = configImpresora.host || '';
            $('impresora-puerto').value = configImpresora.puerto || 9100;
            $('impresora-ruta-usb').value = configImpresora.ruta_usb || '';
            $('impresora-activa').checked = Boolean(configImpresora.activa);
            $('probar-impresora').disabled = !configImpresora.activa;
            actualizarModoImpresora();
        };
        $('impresora-tipo').addEventListener('change', actualizarModoImpresora);
        $('form-impresora').addEventListener('submit', async event => {
            event.preventDefault();
            const boton = $('guardar-impresora');
            boton.disabled = true;
            try {
                const respuesta = await fetch('guardar_config_impresora.php', {
                    method: 'POST', headers: {'Content-Type': 'application/json', 'X-Nuvi-CSRF': <?php echo json_encode(nuviTokenCsrf()); ?>},
                    body: JSON.stringify({
                        nombre: $('impresora-nombre').value.trim(),
                        tipo_conexion: $('impresora-tipo').value,
                        host: $('impresora-host').value.trim(),
                        puerto: 9100,
                        ruta_usb: $('impresora-ruta-usb').value.trim(),
                        activa: $('impresora-activa').checked
                    })
                });
                const datos = await respuesta.json();
                if (!respuesta.ok || !datos.success) throw new Error(datos.message || 'No se pudo guardar la impresora.');
                configImpresora = datos.config;
                aplicarConfigImpresora();
                mensajeImpresora(configImpresora.activa ? 'Impresora guardada. Ya puedes imprimir una prueba.' : 'Impresora guardada como desactivada.');
            } catch (error) {
                mensajeImpresora(error.message, true);
            } finally {
                boton.disabled = false;
            }
        });
        $('probar-impresora').addEventListener('click', async () => {
            if (!confirm('¿Enviar una hoja corta de prueba? La impresora cortará un ticket.')) return;
            const boton = $('probar-impresora');
            boton.disabled = true;
            try {
                const respuesta = await fetch('probar_impresora_ticket.php', {method: 'POST', headers: {'Accept': 'application/json', 'X-Nuvi-CSRF': <?php echo json_encode(nuviTokenCsrf()); ?>}});
                const datos = await respuesta.json();
                if (!respuesta.ok || !datos.success) throw new Error(datos.message || 'No se pudo enviar la prueba.');
                mensajeImpresora(datos.message);
            } catch (error) {
                mensajeImpresora(error.message, true);
            } finally {
                boton.disabled = !configImpresora.activa;
            }
        });
        aplicarConfigImpresora();
        render(); ejemplo();

        let identidadActual = <?php echo json_encode($identidadNegocio, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        const mensajeIdentidad = (texto, error = false) => {
            const el = $('mensaje-identidad');
            el.textContent = texto;
            el.className = 'msg-estado ' + (error ? 'error' : 'ok');
        };
        const actualizarVistasIdentidad = (datos) => {
            const nombre = (datos.nombre || 'Tienda Nuvi').trim() || 'Tienda Nuvi';
            const eslogan = (datos.eslogan || '').trim();
            const ubicacion = (datos.ubicacion || '').trim();
            const sub = eslogan || ubicacion || 'Navegación rápida del sistema';
            const icono = (datos.icono_emoji || '').trim();
            const logo = (datos.logo_data_uri || '').trim();

            $('prev-header-nombre').textContent = nombre;
            $('prev-header-sub').textContent = sub;
            const prevMark = $('prev-mark');
            prevMark.innerHTML = '';
            if (logo) {
                const img = document.createElement('img');
                img.src = logo;
                img.alt = nombre;
                prevMark.appendChild(img);
            } else {
                prevMark.textContent = icono || nombre.charAt(0).toUpperCase();
            }

            const ticket = $('prev-ticket');
            ticket.className = 'ticket-mini estilo-' + (datos.estilo_ticket || 'clasico');
            const estilo = datos.estilo_ticket || 'clasico';
            const iconoTermicoActivo = Boolean(datos.mostrar_icono_termico ?? datos.mostrar_mariposa_termica);
            const marca = $('prev-ticket-marca');
            marca.innerHTML = '';
            marca.style.fontSize = '';
            if (logo) {
                const img = document.createElement('img');
                img.src = logo;
                img.alt = '';
                marca.appendChild(img);
            } else if (icono && !(iconoTermicoActivo && estilo === 'clasico')) {
                marca.style.fontSize = '20px';
                marca.textContent = icono;
            }
            $('prev-ticket-nombre').textContent = (iconoTermicoActivo && icono && estilo === 'clasico')
                ? `${icono} ${nombre} ${icono}`
                : nombre;
            $('prev-ticket-eslogan').textContent = eslogan;
            const lineasDatos = [
                ubicacion,
                datos.telefono ? 'Tel: ' + datos.telefono : '',
                datos.rfc ? 'RFC/ID: ' + datos.rfc : '',
                datos.horario ? 'Horario: ' + datos.horario : ''
            ].filter(Boolean);
            const datosEl = $('prev-ticket-datos');
            datosEl.innerHTML = '';
            lineasDatos.forEach(linea => {
                const div = document.createElement('div');
                div.textContent = linea;
                datosEl.appendChild(div);
            });
            $('prev-ticket-leyenda').textContent = (datos.leyenda_ticket || '¡Gracias por su compra!').trim();
        };
        const leerFormularioIdentidad = () => ({
            nombre: $('id-nombre').value.trim(),
            eslogan: $('id-eslogan').value.trim(),
            ubicacion: $('id-ubicacion').value.trim(),
            telefono: $('id-telefono').value.trim(),
            rfc: $('id-rfc').value.trim(),
            horario: $('id-horario').value.trim(),
            leyenda_ticket: $('id-leyenda').value.trim(),
            estilo_ticket: $('id-estilo').value,
            icono_emoji: $('id-icono').value.trim(),
            logo_data_uri: identidadActual.logo_data_uri || '',
            mostrar_icono_termico: $('id-icono-termico').checked
        });
        const aplicarFormularioIdentidad = (datos) => {
            identidadActual = { ...datos };
            $('id-nombre').value = datos.nombre || '';
            $('id-eslogan').value = datos.eslogan || '';
            $('id-ubicacion').value = datos.ubicacion || '';
            $('id-telefono').value = datos.telefono || '';
            $('id-rfc').value = datos.rfc || '';
            $('id-horario').value = datos.horario || '';
            $('id-leyenda').value = datos.leyenda_ticket || '';
            $('id-estilo').value = datos.estilo_ticket || 'clasico';
            $('id-icono').value = datos.icono_emoji || '';
            $('id-icono-termico').checked = Boolean(datos.mostrar_icono_termico ?? datos.mostrar_mariposa_termica);
            document.querySelectorAll('#iconos-rapidos .icono-chip').forEach(btn => {
                btn.classList.toggle('activo', btn.dataset.icono === $('id-icono').value);
            });
            actualizarVistasIdentidad(identidadActual);
        };
        const actualizarHeaderEnVivo = (datos) => {
            const titleEl = $('nuvi-header-brand-title');
            const subEl = $('nuvi-header-brand-subtitle');
            const markEl = $('nuvi-header-brand-mark');
            if (titleEl) titleEl.textContent = datos.nombre;
            if (subEl) subEl.textContent = datos.eslogan || datos.ubicacion || 'Navegación rápida del sistema';
            if (markEl) {
                markEl.innerHTML = '';
                if (datos.logo_data_uri) {
                    const img = document.createElement('img');
                    img.className = 'app-brand-logo';
                    img.src = datos.logo_data_uri;
                    img.alt = datos.nombre;
                    markEl.appendChild(img);
                } else {
                    markEl.textContent = datos.icono_emoji || datos.nombre.charAt(0).toUpperCase();
                }
            }
        };
        ['id-nombre', 'id-eslogan', 'id-ubicacion', 'id-telefono', 'id-rfc', 'id-horario', 'id-leyenda', 'id-estilo', 'id-icono', 'id-icono-termico']
            .forEach(id => {
                $(id).addEventListener('input', () => actualizarVistasIdentidad(leerFormularioIdentidad()));
                $(id).addEventListener('change', () => actualizarVistasIdentidad(leerFormularioIdentidad()));
            });
        document.querySelectorAll('#iconos-rapidos .icono-chip').forEach(btn => {
            btn.addEventListener('click', () => {
                $('id-icono').value = btn.dataset.icono || '';
                document.querySelectorAll('#iconos-rapidos .icono-chip').forEach(b => b.classList.toggle('activo', b === btn));
                actualizarVistasIdentidad(leerFormularioIdentidad());
            });
        });
        $('id-foto').addEventListener('change', event => {
            const archivo = event.target.files && event.target.files[0];
            if (!archivo) return;
            if (!/^image\/(png|jpeg|webp)$/i.test(archivo.type)) {
                mensajeIdentidad('Elige una imagen PNG, JPG o WEBP.', true);
                event.target.value = '';
                return;
            }
            const lector = new FileReader();
            lector.onload = () => {
                const img = new Image();
                img.onload = () => {
                    const max = 256;
                    const escala = Math.min(1, max / Math.max(img.width || 1, img.height || 1));
                    const w = Math.max(1, Math.round(img.width * escala));
                    const h = Math.max(1, Math.round(img.height * escala));
                    const canvas = document.createElement('canvas');
                    canvas.width = w;
                    canvas.height = h;
                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(img, 0, 0, w, h);
                    const salida = archivo.type === 'image/png' ? canvas.toDataURL('image/png') : canvas.toDataURL('image/jpeg', 0.86);
                    identidadActual.logo_data_uri = salida;
                    actualizarVistasIdentidad(leerFormularioIdentidad());
                    mensajeIdentidad('Foto preparada. Pulsa "Guardar identidad" para aplicarla.');
                };
                img.src = lector.result;
            };
            lector.readAsDataURL(archivo);
        });
        $('btn-quitar-foto').addEventListener('click', () => {
            identidadActual.logo_data_uri = '';
            $('id-foto').value = '';
            actualizarVistasIdentidad(leerFormularioIdentidad());
        });
        $('form-identidad').addEventListener('submit', async event => {
            event.preventDefault();
            const boton = $('guardar-identidad');
            boton.disabled = true;
            try {
                const payload = leerFormularioIdentidad();
                const respuesta = await fetch('guardar_identidad_negocio.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Nuvi-CSRF': <?php echo json_encode(nuviTokenCsrf()); ?> },
                    body: JSON.stringify(payload)
                });
                const datos = await respuesta.json();
                if (!respuesta.ok || !datos.success) throw new Error(datos.message || 'No se pudo guardar la identidad.');
                aplicarFormularioIdentidad(datos.identidad);
                actualizarHeaderEnVivo(datos.identidad);
                mensajeIdentidad('Identidad guardada. Ya se aplica en el encabezado, login y tickets.');
            } catch (error) {
                mensajeIdentidad(error.message, true);
            } finally {
                boton.disabled = false;
            }
        });
        aplicarFormularioIdentidad(identidadActual);
    </script>
</body>
</html>
