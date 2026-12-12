    <?php

    require_once("auth.php"); // Asegúrate de que auth.php verifique la sesión
    require_once("csrf_utils.php");
    nuviTokenCsrf();
    session_write_close();
    require_once("app_header.php");
    $puedeAjustarSaldo = in_array($_SESSION['rol'] ?? '', ['admin', 'supervisor'], true);
    // La información visible en tickets se mantiene local al servidor. El
    // archivo local es opcional y no se publica en GitHub.
    $configTicket = [
        'nombre' => 'Miscelánea Nuvi',
        'direccion' => '',
        'telefono' => '',
        'leyenda' => 'Gracias por su compra',
    ];
    $archivoTicketLocal = __DIR__ . '/config/ticket.local.php';
    if (is_file($archivoTicketLocal)) {
        $ticketLocal = require $archivoTicketLocal;
        if (is_array($ticketLocal)) {
            foreach ($configTicket as $claveTicket => $valorPredeterminado) {
                if (isset($ticketLocal[$claveTicket]) && is_scalar($ticketLocal[$claveTicket])) {
                    $textoTicket = trim((string) $ticketLocal[$claveTicket]);
                    $configTicket[$claveTicket] = function_exists('mb_substr')
                        ? mb_substr($textoTicket, 0, 180)
                        : substr($textoTicket, 0, 180);
                }
            }
        }
    }
    ?>

    <!DOCTYPE html>
    <html lang="es">

    <head>

        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Punto de Venta - Tienda Nuvi</title>
        <link rel="stylesheet" href="assets/pos.css?v=<?php echo (int) @filemtime(__DIR__ . '/assets/pos.css'); ?>">
        <?php renderAppHeaderStyles(); ?>
        <link rel="stylesheet" href="assets/pos-oscuro.css?v=<?php echo (int) @filemtime(__DIR__ . '/assets/pos-oscuro.css'); ?>">
    </head>

    <body>
        <?php renderAppHeader('pos'); ?>

        <div class="contenedor">


            <h1>🏪 Punto de Venta - Nuvi</h1>

            <div style="display:flex; justify-content:flex-end; gap:10px; margin:-8px 0 18px 0; align-items:center; flex-wrap:wrap;">
                <button id="btn-venta-libre" onclick="abrirVentaLibre()" type="button" style="background:#0f766e; color:white; padding:10px 14px; border:none; border-radius:10px; font-weight:700; cursor:pointer;">
                    🏷️ Venta libre
                </button>
                <button onclick="abrirLibreta()" type="button" style="background:#0e5a77; color:white; padding:10px 14px; border:none; border-radius:10px; font-weight:700;">
                    📖 Libreta
                </button>
                <button onclick="abrirVentasRecientes()" type="button" style="background:#f59e0b; color:white; padding:10px 16px; border:none; border-radius:10px; font-weight:700;">
                    📋 Ver Ventas Recientes
                </button>
                <button id="btn-escaner" type="button" style="background:#475569; color:white; padding:10px 14px; border:none; border-radius:10px; font-weight:700; cursor:pointer;">
                    📷 Usar cámara
                </button>
                <button id="btn-imprimir-ultimo-ticket" type="button" style="display:none; background:#0f766e; color:white; padding:10px 14px; border:none; border-radius:10px; font-weight:700;">
                    🧾 Último ticket
                </button>
                <button id="btn-imprimir-copia-ticket" type="button" style="display:none; background:#475569; color:white; padding:10px 14px; border:none; border-radius:10px; font-weight:700;">
                    📄 Imprimir copia
                </button>
                <button onclick="recargarCatalogoPos()" type="button" style="background:transparent; color:#475569; padding:8px 12px; border:1px solid #cbd5e1; border-radius:10px; font-weight:600; opacity:0.75; font-size:0.95rem;">
                    🔁
                </button>
            </div>

            <div id="mensaje-error" class="error-msg"></div>

            <div id="reader" style="width: 100%; max-width: 500px; margin: auto; display: none; border: 2px solid #007bff; border-radius: 8px; overflow: hidden;"></div>
            <div id="controles-camara" style="display:none; width:100%; max-width:500px; margin:8px auto 14px; padding:10px; border:1px solid #bfdbfe; border-radius:10px; background:#eff6ff; color:#1e3a8a;">
                <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                    <button id="btn-modo-poca-luz" type="button" title="Mejora la lectura de la cámara con poca luz" aria-label="Activar modo poca luz" style="background:transparent; color:#1d4ed8; padding:5px 8px; border:1px solid #93c5fd; border-radius:7px; font-weight:600; font-size:.82rem; cursor:pointer;">💡 Poca luz</button>
                    <span id="estado-camara" style="font-size:.84rem; line-height:1.35;">Mejora enfoque e intenta encender la linterna de la cámara.</span>
                </div>
            </div>

            <div style="position: relative; margin-bottom: 20px;">
                <input type="text" id="inputUniversal"
                    inputmode="none"
                    placeholder="Escanear código o buscar por Nombre, Marca, Categoría..."
                    style="width: 100%; padding: 15px; border-radius: 10px; border: 2px solid #3b82f6; font-size: 1.1em;"
                    autocomplete="off">
                <div id="sugerenciasBusqueda"
                    style="display:none; position: absolute; width:100%; background:white; z-index:100; border:1px solid #ddd; border-radius:0 0 10px 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.1);">
                </div>
            </div>

            <div id="modalLibreta" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000;">
                <div style="background:white; width:90%; max-width:600px; margin:50px auto; padding:20px; border-radius:15px; max-height:80vh; overflow-y:auto;">
                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <h2>Libreta Digital - Cuentas</h2>
                        <button onclick="cerrarLibreta()" style="background:red; color:white; border:none; padding:5px 10px; border-radius:5px; cursor:pointer;">X</button>
                    </div>

                    <div style="display:flex; gap:8px; align-items:center; margin-top:10px;">
                        <input type="text" id="buscarClienteLibreta" placeholder="Buscar cliente por nombre o teléfono..."
                            style="flex:1; min-width:0; padding:10px; border:1px solid #ddd; border-radius:8px;">
                        <button id="btn-ver-clientes-archivados" type="button" aria-pressed="false" style="background:#64748b; color:white; border:none; padding:10px 12px; border-radius:8px; cursor:pointer; white-space:nowrap;">
                            🗃️ Archivados
                        </button>
                    </div>
                    <p id="estado-clientes-libreta" style="margin:8px 0 0; font-size:.84rem; color:#64748b;">Mostrando clientes activos.</p>

                    <div id="listaClientesLibreta" style="margin-top:20px;">
                    </div>

                    <hr>
                    <button onclick="mostrarFormNuevoCliente()" style="background:#10b981; color:white; border:none; padding:10px; width:100%; border-radius:8px; cursor:pointer;">
                        + Registrar Nuevo Cliente
                    </button>
                    <div id="detalleCliente" style="display:none; margin-top: 20px; padding: 15px; border: 1px solid #3b82f6; border-radius: 10px; background: #f8fafc;">
                        <h3 id="nombreDetalle" style="margin: 0 0 10px 0; color: #1e3a8a;"></h3>
                        <div id="tablaHistorial" style="max-height: 200px; overflow-y: auto; font-size: 0.85em;">
                        </div>
                        <button onclick="cerrarDetalle()" style="margin-top: 10px; width: 100%; padding: 5px; background: #94a3b8; color: white; border: none; border-radius: 5px;">Cerrar Historial</button>
                    </div>

                    <div id="formNuevoCliente" style="display:none; margin-top: 20px; padding: 15px; border: 1px solid #10b981; border-radius: 10px; background-color: #f0fdf4;">
                        <h3 id="titulo-form-cliente" style="color: #065f46; margin-top: 0;">Registrar Nuevo Cliente</h3>
                        <div style="display: grid; gap: 10px;">
                            <input type="text" id="nom_cliente" placeholder="Nombre completo" style="padding: 8px; border-radius: 5px; border: 1px solid #ccc;">
                            <input type="text" id="tel_cliente" placeholder="Teléfono (10 dígitos)" style="padding: 8px; border-radius: 5px; border: 1px solid #ccc;">
                            <input type="number" id="limite_cliente" min="0" max="999999.99" step="0.01" placeholder="Límite de crédito (Ej: 500)" style="padding: 8px; border-radius: 5px; border: 1px solid #ccc;">

                            <div style="display: flex; gap: 10px;">
                                <button id="btn-guardar-cliente" onclick="guardarCliente()" style="flex: 1; background: #10b981; color: white; border: none; padding: 10px; border-radius: 5px; cursor: pointer;">Guardar</button>
                                <button onclick="cancelarNuevoCliente()" style="flex: 1; background: #94a3b8; color: white; border: none; padding: 10px; border-radius: 5px; cursor: pointer;">Cancelar</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div id="modalVentasRecientes" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000;">
                <div style="background:white; width:90%; max-width:800px; margin:50px auto; padding:20px; border-radius:15px; max-height:80vh; overflow-y:auto;">
                    <div style="display:flex; justify-content:space-between; align-items:center;">
                        <h2>Ventas Recientes</h2>
                        <button onclick="cerrarVentasRecientes()" style="background:red; color:white; border:none; padding:5px 10px; border-radius:5px; cursor:pointer;">X</button>
                    </div>
                    <div id="listaVentasRecientes" style="margin-top:20px;">
                        <!-- Ventas se cargarán aquí -->
                    </div>
                </div>
            </div>

            <div id="modalEditarVenta" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:1000;" onclick="if(event.target.id==='modalEditarVenta') cerrarEditarVenta();">
                <div style="background:white; width:95%; max-width:1000px; margin:30px auto; padding:0; border-radius:15px; max-height:85vh; overflow:hidden; box-shadow: 0 20px 60px rgba(0,0,0,0.3); display:flex; flex-direction:column;">
                    <div style="display:flex; justify-content:space-between; align-items:center; padding: 20px 25px; background: linear-gradient(135deg, #2563eb 0%, #1e40af 100%); color: white;">
                        <h2 style="margin: 0; font-size: 1.5rem;">✏️ Editar Venta #<span id="idVentaEditar"></span></h2>
                        <button onclick="cerrarEditarVenta()" style="background: rgba(255,255,255,0.2); color: white; border: none; padding: 8px 12px; border-radius: 6px; cursor: pointer; font-size: 1.2rem; font-weight: bold; transition: all 0.2s;">✕</button>
                    </div>
                    <div id="contenidoEditarVenta" style="margin: 0; padding: 25px; overflow-y: auto; flex: 1;">
                        <!-- Contenido se cargará aquí -->
                    </div>
                </div>
            </div>

            <div id="modalVentaLibre" class="modal-venta-libre-backdrop" role="dialog" aria-modal="true" aria-labelledby="tituloVentaLibre" onclick="if(event.target.id==='modalVentaLibre') cerrarVentaLibre();">
                <div class="modal-venta-libre-card">
                    <h2 id="tituloVentaLibre">Venta Libre</h2>
                    <p class="modal-venta-libre-sub">Registra un producto nuevo o provisional en el inventario y agrégalo al instante a esta venta.</p>
                    <form id="formVentaLibre" novalidate>
                        <div class="modal-venta-libre-campo">
                            <label for="venta-libre-monto">Monto / Precio de venta ($)</label>
                            <input type="number" id="venta-libre-monto" class="monto-libre" min="0.01" max="999999.99" step="0.01" inputmode="decimal" placeholder="0.00" required>
                        </div>
                        <div class="modal-venta-libre-campo">
                            <label for="venta-libre-nombre">Nombre provisional del producto</label>
                            <input type="text" id="venta-libre-nombre" maxlength="100" autocomplete="off" placeholder="Ej. Galletas nuevas, Dulces, etc." required>
                        </div>
                        <div class="modal-venta-libre-campo">
                            <label for="venta-libre-codigo">Código de barras (opcional)</label>
                            <input type="text" id="venta-libre-codigo" maxlength="80" autocomplete="off" placeholder="Escanea o escribe el código">
                            <small class="modal-venta-libre-ayuda">Si lo dejas vacío se generará un código provisional (VL...). Luego podrás completar costo, marca y stock en Inventario.</small>
                        </div>
                        <div id="venta-libre-error" class="modal-venta-libre-error" role="alert"></div>
                        <button type="button" id="btn-venta-libre-usar-existente" class="btn-venta-libre-existente"></button>
                        <div class="modal-venta-libre-acciones">
                            <button type="submit" id="btn-guardar-venta-libre" class="btn-venta-libre-agregar">Agregar</button>
                            <button type="button" class="btn-venta-libre-cancelar" onclick="cerrarVentaLibre()">Cancelar</button>
                        </div>
                    </form>
                </div>
            </div>

            <button id="btn-abrir-granel" type="button" style="width: 100%; padding: 12px; margin-bottom: 10px; background-color: #f39c12; color: white; border: none; border-radius: 8px; font-weight: bold; cursor: pointer;">
                ⚖️ Venta a Granel (Jamón, Queso, etc.)
            </button>

            <div id="panel-granel" style="display: none; background: #fff3cd; padding: 15px; border: 2px solid #ffeeba; border-radius: 8px; margin-bottom: 20px;">
                <h3>⚖️ Registro de Granel</h3>

                <p>Selecciona un producto:</p>
                <div id="granel-accesos" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:8px;margin-bottom:12px;"></div>
                <label>Buscar Producto:</label>
                <input type="text" id="buscar-granel" placeholder="Escribe el nombre del producto..." style="width: 100%; padding: 8px; margin-bottom: 10px;">

                <div id="resultados-busqueda" style="background: white; border: 1px solid #ddd; display: none; max-height: 150px; overflow-y: auto; margin-bottom: 10px;">
                </div>

                <div id="seccion-calculo" style="display: none;">
                    <p><strong>Producto:</strong> <span id="nombre-prod-sel">-</span></p>
                    <p><strong>Precio x <span id="unidad-prod-sel">kg</span>:</strong> $<span id="precio-prod-sel">0.00</span></p>

                    <label>¿Cómo vas a cobrar?</label>
                    <select id="tipo-cobro" style="width: 100%; padding: 8px; margin-bottom: 10px;">
                        <option value="dinero">Por Monto (Dinero $)</option>
                        <option value="peso">Por Peso (Kilos/Gramos)</option>
                    </select>

                    <label id="label-cantidad">Monto a vender ($):</label>
                    <input type="number" id="cantidad-granel" step="0.01" placeholder="0.00" style="width: 100%; padding: 8px; margin-bottom: 10px;">

                    <div id="redondeo-granel-grupo" style="display:none; margin-bottom:10px;">
                        <label for="redondeo-granel">Importe a cobrar según báscula:</label>
                        <select id="redondeo-granel" style="width:100%; padding:8px; margin-top:4px;">
                            <option value="exacto">Cobrar importe exacto</option>
                            <option value="abajo">Redondear al peso hacia abajo</option>
                            <option value="arriba">Redondear al peso hacia arriba</option>
                        </select>
                    </div>

                    <button id="btn-agregar-granel" type="button" style="background-color: #28a745; color: white; padding: 10px; width: 100%; border: none; border-radius: 5px; font-weight: bold;">
                        ➕ Agregar a la lista
                    </button>
                </div>
            </div>



            <div class="table-wrapper">
                <table id="tabla-carrito">
                    <thead>
                        <tr>
                            <th>Código</th>
                            <th>Producto</th>
                            <th>Categoría</th>
                            <th>Precio</th>
                            <th>Cant.</th>
                            <th>SubT</th>
                            <th>Opcio.</th>
                        </tr>
                    </thead>
                    <tbody>
                    </tbody>
                </table>
            </div>

            <div class="total-container">
                Total: $<span id="gran-total">0.00</span>

            </div>
            <div class="panel-cobro" style="background: #e9ecef; padding: 15px; border-radius: 8px; margin-top: 20px;">
                <label><strong>Nota de la venta:</strong></label>
                <textarea id="nota-venta" rows="2" placeholder="Ej. Se quedan 3 envases retornables, pago parcial, pedido especial..." style="width: 100%; padding: 10px; font-size: 0.98rem; border: 2px solid #cbd5e1; border-radius: 8px; margin: 8px 0 14px 0; resize: vertical;"></textarea>

                <label><strong>Método de Pago:</strong></label>
                <div id="metodo-pago-botones" class="metodo-pago-botones" role="radiogroup" aria-label="Método de pago">
                    <button type="button" class="metodo-pago-btn activo" data-metodo="efectivo" role="radio" aria-checked="true">💵 Efectivo</button>
                    <button type="button" class="metodo-pago-btn" data-metodo="tarjeta" role="radio" aria-checked="false">💳 Tarjeta</button>
                    <button type="button" class="metodo-pago-btn" data-metodo="transferencia" role="radio" aria-checked="false">🏛️ Transferencia</button>
                    <button type="button" class="metodo-pago-btn" data-metodo="mixto" role="radio" aria-checked="false">🔀 Mixto</button>
                    <button type="button" class="metodo-pago-btn" data-metodo="otro" role="radio" aria-checked="false">Otro</button>
                </div>
                <select id="metodo-pago" hidden aria-hidden="true">
                    <option value="efectivo">Efectivo</option>
                    <option value="tarjeta">Tarjeta</option>
                    <option value="transferencia">Transferencia</option>
                    <option value="otro">Otro</option>
                    <option value="mixto">Efectivo + otro método</option>
                </select>

                <div id="pago-mixto-grupo" style="display:none; background:#f8fafc; border:1px solid #cbd5e1; border-radius:10px; padding:12px; margin:0 0 14px 0;">
                    <strong style="display:block; margin-bottom:8px; color:#1e3a8a;">Cobro mixto</strong>
                    <label for="mixto-efectivo-parte"><strong>Parte de la venta en efectivo ($):</strong></label>
                    <input type="text" id="mixto-efectivo-parte" inputmode="none" autocomplete="off" placeholder="0.00" style="width:100%; padding:9px; font-size:1.05rem; border:2px solid #28a745; border-radius:5px; margin:5px 0 10px 0;">
                    <label for="pago-mixto-efectivo"><strong>Efectivo entregado ($, opcional):</strong></label>
                    <input type="text" id="pago-mixto-efectivo" inputmode="none" autocomplete="off" placeholder="Igual a la parte en efectivo" style="width:100%; padding:9px; font-size:1.05rem; border:2px solid #28a745; border-radius:5px; margin:5px 0 10px 0;">
                    <label for="metodo-mixto-secundario"><strong>El resto se paga con:</strong></label>
                    <select id="metodo-mixto-secundario" style="width:100%; padding:9px; margin:5px 0 10px 0; border-radius:5px; border:1px solid #94a3b8;">
                        <option value="tarjeta">Tarjeta</option>
                        <option value="transferencia">Transferencia</option>
                        <option value="otro">Otro</option>
                    </select>
                    <label for="monto-mixto-secundario"><strong>Resto con el segundo método ($):</strong></label>
                    <input type="number" id="monto-mixto-secundario" min="0" step="0.01" value="0.00" readonly style="width:100%; padding:9px; font-size:1.05rem; border:2px solid #3b82f6; border-radius:5px; margin:5px 0 8px 0;">
                    <p style="margin:7px 0 0; font-size:.94rem; color:#334155;">Efectivo aplicado a productos: <strong id="mixto-efectivo-aplicado">$0.00</strong></p>
                    <p style="margin:4px 0 0; font-size:.94rem; color:#334155;">Cambio a dar: <strong id="mixto-cambio">$0.00</strong></p>
                </div>

                <div id="terminal-pago-grupo" style="display:none; margin: 0 0 14px 0;">
                    <label for="terminal-pago"><strong>Terminal a utilizar:</strong></label>
                    <select id="terminal-pago" style="width: 100%; padding: 10px; font-size: 1rem; border: 2px solid #2563eb; border-radius: 5px; margin-top: 8px;"></select>
                </div>
                <div id="terminal-pago-estado" role="status" aria-live="polite" style="display:none; margin: 0 0 14px 0; padding: 10px 12px; border-radius: 8px; font-size: 0.9rem;"></div>

                <div id="comision-tarjeta-info" style="display:none; background:#eff6ff; border:1px solid #93c5fd; border-radius:10px; padding:12px; margin-bottom:14px; color:#1e3a8a;">
                    <div style="display:flex; justify-content:space-between; gap:12px; font-size:0.9rem;"><span id="comisionEtiquetaBase">Total de productos:</span><strong id="comisionMontoProductos">$0.00</strong></div>
                    <div style="display:flex; justify-content:space-between; gap:12px; color:#9a3412; font-size:0.9rem; margin-top:5px;"><span>Comisión de terminal (la paga el cliente):</span><strong id="comisionMontoComision">+$0.00</strong></div>
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; margin-top:10px; padding:10px; border-radius:8px; background:#1d4ed8; color:#fff;"><span style="font-weight:700;">Cobrar en terminal</span><strong id="comisionMontoTerminal" style="font-size:1.35rem;">$0.00</strong></div>
                    <div style="display:flex; justify-content:space-between; gap:12px; margin-top:9px; font-size:0.88rem;"><span>El negocio recibe al menos:</span><strong id="comisionMontoNeto">$0.00</strong></div>
                    <div style="margin-top:8px; color:#475569; font-size:0.78rem;"><strong id="comisionTerminalNombre">Terminal</strong> · Tasa configurada: <span id="comisionTasaTexto">3.50%</span> + IVA</div>
                </div>

                <div id="efectivo-recibido-grupo">
                    <label for="pago-con"><strong>Efectivo Recibido ($):</strong></label>
                    <input type="text" id="pago-con" inputmode="none" autocomplete="off" placeholder="0.00" style="width: 100%; padding: 10px; font-size: 1.2rem; border: 2px solid #28a745; border-radius: 5px;">
                    <div id="efectivo-rapido" class="efectivo-rapido-botones" aria-label="Importes rápidos de efectivo">
                        <button type="button" class="efectivo-rapido-btn exacto" data-efectivo-rapido="exacto">Pago exacto</button>
                        <button type="button" class="efectivo-rapido-btn" data-efectivo-rapido="50">$50</button>
                        <button type="button" class="efectivo-rapido-btn" data-efectivo-rapido="100">$100</button>
                        <button type="button" class="efectivo-rapido-btn" data-efectivo-rapido="200">$200</button>
                        <button type="button" class="efectivo-rapido-btn" data-efectivo-rapido="500">$500</button>
                    </div>

                    <p style="font-size: 1.2rem; margin-top: 10px;">
                        <strong id="label-cambio">Pago exacto: </strong>
                        <span id="cambio-cliente" style="color: #6b7280; font-weight: bold;">$0.00</span>
                    </p>
                </div>
                <div id="teclado-cobro" class="teclado-cobro" aria-label="Teclado para introducir efectivo">
                    <p id="teclado-cobro-destino" aria-live="polite">Escribir: efectivo recibido</p>
                    <div class="teclado-cobro-grid">
                        <button type="button" data-tecla-cobro="1">1</button>
                        <button type="button" data-tecla-cobro="2">2</button>
                        <button type="button" data-tecla-cobro="3">3</button>
                        <button type="button" data-tecla-cobro="4">4</button>
                        <button type="button" data-tecla-cobro="5">5</button>
                        <button type="button" data-tecla-cobro="6">6</button>
                        <button type="button" data-tecla-cobro="7">7</button>
                        <button type="button" data-tecla-cobro="8">8</button>
                        <button type="button" data-tecla-cobro="9">9</button>
                        <button type="button" data-tecla-cobro="." aria-label="Punto decimal">.</button>
                        <button type="button" data-tecla-cobro="0">0</button>
                        <button type="button" data-tecla-cobro="borrar" aria-label="Borrar último dígito">⌫</button>
                        <button type="button" data-tecla-cobro="limpiar" style="grid-column:span 3; font-size:1rem;">Borrar cantidad</button>
                    </div>
                </div>
            </div>
            <button id="btn-finalizar-venta" style="width: 100%; padding: 15px; background-color: #28a745; color: white; border: none; border-radius: 8px; font-size: 1.2rem; font-weight: bold; cursor: pointer; margin-top: 20px;">
                💰 Finalizar Venta y Cobrar
            </button>
        </div>

        <script src="js/nuvi-emergencia.js?v=19"></script>
        <script>
            window.NUVI_POS_CONFIG = <?php echo json_encode([
                'puedeAjustarSaldo' => $puedeAjustarSaldo,
                'puedeGestionarClientes' => $puedeAjustarSaldo,
                'idUsuarioActual' => (int) ($_SESSION['id_usuario'] ?? 0),
                'nombreUsuario' => (string) ($_SESSION['nombre'] ?? ''),
                'csrfToken' => nuviTokenCsrf(),
                'configTicket' => $configTicket,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        </script>
        <script src="js/pos-app.js?v=<?php echo (int) @filemtime(__DIR__ . '/js/pos-app.js'); ?>"></script>

    </body>

    </html>
