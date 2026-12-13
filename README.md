<div align="center">

<img src="assets/nuvi-pwa-192.png" alt="Logo Tienda Nuvi POS" width="88" height="88">

# 🛒 Tienda Nuvi POS

**Punto de venta e inventario pensado para tiendas de barrio y abarrotes.**  
Cobra en mostrador, controla precios y existencias, lleva libreta de fiados y sigue vendiendo incluso si se cae el servidor local.

[![Última versión](https://img.shields.io/github/v/release/CRYXZ369/tienda-nuvi-pos?label=Versi%C3%B3n&color=0f766e&style=for-the-badge)](https://github.com/CRYXZ369/tienda-nuvi-pos/releases/latest)
[![Instaladores](https://img.shields.io/github/actions/workflow/status/CRYXZ369/tienda-nuvi-pos/build-windows-installer.yml?branch=main&label=Build%20%26%20Tests&style=for-the-badge)](https://github.com/CRYXZ369/tienda-nuvi-pos/actions/workflows/build-windows-installer.yml)
[![PHP 8+](https://img.shields.io/badge/PHP-8%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](#-requisitos-y-arquitectura)
[![MySQL / MariaDB](https://img.shields.io/badge/MariaDB%20%2F%20MySQL-InnoDB-003545?style=for-the-badge&logo=mariadb&logoColor=white)](#-requisitos-y-arquitectura)
[![Licencia MIT](https://img.shields.io/github/license/CRYXZ369/tienda-nuvi-pos?color=2563eb&style=for-the-badge)](LICENSE)

<br>

[![Descargar para Windows](https://img.shields.io/badge/Descargar%20para%20Windows-setup__POS__nuvi.exe-0078D6?style=for-the-badge&logo=windows11&logoColor=white)](https://github.com/CRYXZ369/tienda-nuvi-pos/releases/latest/download/setup_POS_nuvi.exe)
&nbsp;
[![Descargar para Linux](https://img.shields.io/badge/Descargar%20para%20Linux-tienda--nuvi--linux.tar.gz-FCC624?style=for-the-badge&logo=linux&logoColor=black)](https://github.com/CRYXZ369/tienda-nuvi-pos/releases/latest/download/tienda-nuvi-linux.tar.gz)
&nbsp;
[![Instalar en Tablet o Celular](https://img.shields.io/badge/Tablets%20y%20Celulares-PWA%20Android%20%2F%20iPad-059669?style=for-the-badge&logo=googlechrome&logoColor=white)](#-tablets-y-celulares-pwa)

<p>
  <a href="documentacion/INSTALACION_RAPIDA.md">Guía paso a paso</a> ·
  <a href="documentacion/HARDWARE_DE_CAJA.md">Hardware e impresoras</a> ·
  <a href="documentacion/OPERACION_ABASTECIMIENTO.md">Operación y caja de emergencia</a>
</p>

<img src="assets/demo-punto-venta.png" alt="Pantalla principal de Punto de Venta Nuvi con accesos rápidos a granel y cobro táctil" width="900">

*Captura de una instalación de prueba con datos ficticios. La instalación inicial crea una base vacía y una cuenta de administrador segura.*

</div>

---

## ⚡ Descarga e instalación en segundos

Elige el instalador según el equipo donde vayas a correr el servidor de tu tienda:

| Dispositivo | Archivo / Método | Tiempo estimado | Requisito previo |
| :--- | :--- | :--- | :--- |
| **🪟 Windows (PC o laptop)** | [**`setup_POS_nuvi.exe`**](https://github.com/CRYXZ369/tienda-nuvi-pos/releases/latest/download/setup_POS_nuvi.exe) | ~2 minutos | [XAMPP](https://www.apachefriends.org/es/index.html) instalado en `C:\xampp` con Apache y MySQL activos |
| **🐧 Linux (Ubuntu / Debian / Fedora)** | [**`tienda-nuvi-linux.tar.gz`**](https://github.com/CRYXZ369/tienda-nuvi-pos/releases/latest/download/tienda-nuvi-linux.tar.gz) | ~1 minuto | Servidor o PC con terminal `sudo` (instala Apache, PHP y MariaDB solo) |
| **📱 Tablets y celulares (Android / iPad)** | **PWA desde navegador** | ~15 segundos | Estar en el mismo Wi-Fi que tu PC/servidor Nuvi |

---

### 🪟 Windows (3 pasos)

1. Instala **[XAMPP](https://www.apachefriends.org/es/index.html)** en la ruta por defecto (`C:\xampp`) y pulsa **Start** en **Apache** y **MySQL**.
2. Descarga y ejecuta como administrador [**`setup_POS_nuvi.exe`**](https://github.com/CRYXZ369/tienda-nuvi-pos/releases/latest/download/setup_POS_nuvi.exe).  
   El asistente copia el sistema, crea la base `tienda_nuvi` con usuario SQL propio, aplica todas las migraciones y te pide tu usuario administrador.
3. Abre tu navegador en **`http://localhost/tienda-nuvi/login.php`** y empieza a registrar productos o vender.

> [!NOTE]
> El instalador **nunca sobrescribe** una carpeta existente ni una base de datos ya creada. Consulta soluciones rápidas en [Guía de instalación rápida](documentacion/INSTALACION_RAPIDA.md#-instalación-en-windows-con-xampp).

---

### 🐧 Linux (Ubuntu, Debian o Fedora en 1 comando)

Descarga la última versión publicada y ejecuta el instalador automático:

```bash
curl -fsSL https://github.com/CRYXZ369/tienda-nuvi-pos/releases/latest/download/tienda-nuvi-linux.tar.gz -o /tmp/nuvi.tar.gz && tar -xzf /tmp/nuvi.tar.gz -C /tmp && sudo bash /tmp/tienda-nuvi-linux/install.sh
```

<details>
<summary>¿Prefieres descargar el archivo manual o clonar el repositorio?</summary>

- **Desde el paquete comprimido:** descarga [`tienda-nuvi-linux.tar.gz`](https://github.com/CRYXZ369/tienda-nuvi-pos/releases/latest/download/tienda-nuvi-linux.tar.gz), descomprímelo y ejecuta:
  ```bash
  tar -xzf tienda-nuvi-linux.tar.gz && cd tienda-nuvi-linux
  sudo bash install.sh
  ```
- **Desde Git:**
  ```bash
  git clone https://github.com/CRYXZ369/tienda-nuvi-pos.git
  cd tienda-nuvi-pos
  sudo bash install.sh
  ```

`install.sh` instala Apache (con compresión gzip `mod_deflate`), PHP 8+, MariaDB, crea una base y usuario SQL aleatorios, solicita tu cuenta de administrador (mínimo 12 caracteres) y ejecuta todas las migraciones.

</details>

---

### 📱 Tablets y celulares (PWA)

No necesitas instalar nada de tiendas de aplicaciones:

1. Desde el navegador de tu tablet o celular (Chrome / Safari) entra a la dirección de tu servidor en la red local (por ejemplo `https://192.168.x.x/tienda-nuvi/login.php`).
2. Pulsa el botón **📲 Instalar** en la barra superior (o *Agregar a pantalla de inicio* en Safari).
3. Abre **Punto de Venta** al menos una vez con conexión para que quede preparada automáticamente la **Caja de emergencia** y la librería local de cámara.

---

## ✨ ¿Qué incluye Tienda Nuvi POS?

| Área | Funciones principales |
| :--- | :--- |
| **🛒 Cobro en mostrador** | Lector USB/Bluetooth HID y escáner por cámara **100% local sin internet** (`html5-qrcode` integrado). **🏷️ Venta libre** para cobrar y dar de alta artículos nuevos sin frenar la fila. Venta a granel por importe o peso, teclado táctil y botones rápidos (`Efectivo`, `Tarjeta` con cálculo de comisión por terminal, `Transferencia`, `Mixto`, `Pago exacto`, `$50`, `$100`, `$200`, `$500`). |
| **📦 Inventario inteligente** | Edición inline de nombres, marcas, precios y stock; **importación y exportación masiva por CSV/Excel** con plantilla y vista previa; paginación de 100 en 100 para catálogos grandes; filtro rápido **🏷️ Por completar (Venta libre)**; semáforo de **Productos Críticos** con cálculo de surtido y envío a impresora térmica ESC/POS; existencias negativas visibles y alertas de contraste alto. |
| **📊 Cortes, estadísticas y libreta** | Día operativo configurable (06:00 a 06:00), gráficas locales en SVG (sin dependencias CDN), libreta digital de fiados con historial y límites de crédito, gestión de entradas/compras/mermas y agenda semanal de pedidos a proveedor. |
| **🛡️ Resiliencia y seguridad** | **Caja de emergencia** offline con cola de ventas y sincronización al volver el servidor; protección **CSRF** unificada en endpoints y formularios; **tema claro y oscuro** de alto contraste; bitácora de auditoría, perfiles rápidos en dispositivos HTTPS de confianza y scripts de respaldo automático verificado (`SHA-256` + `systemd`). |

---

## 🔧 Requisitos, arquitectura y documentación técnica

<details>
<summary><strong>📐 Requisitos y mapa de módulos principales</strong></summary>

### Requisitos del servidor
- **PHP 8.0 o posterior** con extensiones `mysqli`, `mbstring` y `json`.
- **MySQL 8+ o MariaDB 10.4+**.
- **Apache** (recomendado con `mod_deflate` y `mod_headers`) o **Nginx + PHP-FPM**.

### Módulos principales
- `punto_de_venta.php`, `assets/pos.css`, `assets/pos-oscuro.css`, `js/pos-app.js`: caja principal modular y cacheable, lector, granel, Venta libre y cola offline.
- `registrar_producto_venta_libre.php` y `venta_libre_utils.php`: alta provisional al vuelo desde caja.
- `consultar_productos.php`, `api/buscar_productos.php`, `js/buscar_productos.js`, `obtener_productos_criticos.php`: inventario paginado, búsqueda multipalabra, filtro *Por completar* y surtido.
- `corte_caja.php`, `consultar_cortes.php`, `pagos_venta_utils.php`, `fecha_corte_utils.php`: cortes de caja e historial con gráficas SVG locales.
- `reportes.php` y `exportar_reporte.php`: reportes operativos y exportación CSV.
- `abastecimiento.php`, `pedidos_proveedor.php`, `configurar_terminal.php`, `bitacora.php`, `gestion_usuarios.php`: administración, **identidad del negocio**, impresoras térmicas (**red LAN 9100**, **USB Linux** o **cola Windows**), terminales y respaldos.
- `actualizar.sh` e `installer/windows/actualizar_windows.ps1`: actualizador automático de código y migraciones con respaldo previo (sin sobrescribir `config/local.php`, logos ni bitácoras).

</details>

<details>
<summary><strong>🧯 Caja de emergencia, política de stock y HTTPS local</strong></summary>

- **Caja de emergencia**: requiere abrir previamente `punto_de_venta.php` por HTTPS en la misma tablet y confirmar el indicador «Caja de emergencia preparada». Permite registrar ventas en efectivo, tarjeta o transferencia (incluyendo granel) mientras vuelve el servidor y sincronizarlas al reconectar. Consulta todos los detalles en [Operación y abastecimiento](documentacion/OPERACION_ABASTECIMIENTO.md).
- **HTTPS local en Ubuntu/Debian**: para habilitar PWA instalable, cámara escáner en tablets y dispositivos de confianza de 30 días en tu red local, ejecuta `sudo bash tools/instalar_https_local_nuvi.sh`.
- **Política de stock**: las ventas normales permiten stock negativo para no detener el mostrador y lo resaltan en Inventario; las ventas fiadas siempre requieren existencias suficientes. La columna `stock` usa tipo numérico con signo.
- **Dispositivos de confianza**: recuerda perfiles por 30 días solo en equipos HTTPS protegidos; pueden revocarse desde **Admin Usuarios**.

</details>

<details>
<summary><strong>🛠️ Instalación manual, compilación de instaladores y pruebas</strong></summary>

### Instalación manual
1. Crea una base vacía en MySQL/MariaDB e importa `database/schema.sql`.
2. Copia `config/local.example.php` como `config/local.php` y completa tus credenciales. **Nunca subas `config/local.php`, `config/ticket.local.php` ni `config/backup.local.env` a Git.**
3. Ejecuta los scripts iniciales en `tools/` (`crear_admin_inicial.php` y `ejecutar_migraciones_instalacion.php`).

### Compilar el instalador de Windows localmente
Requiere **Inno Setup 6**:
```powershell
.\installer\windows\build.ps1
```
El ejecutable se genera en `dist\setup_POS_nuvi.exe`. Al publicar una etiqueta `v*` en GitHub, el workflow [.github/workflows/build-windows-installer.yml](.github/workflows/build-windows-installer.yml) compila y adjunta automáticamente tanto `setup_POS_nuvi.exe` como `tienda-nuvi-linux.tar.gz` en Releases.

### Pruebas automáticas
```bash
# Pruebas unitarias CLI (sin base de datos)
php tests/csrf_y_inventario_test.php
php tests/venta_libre_test.php
node tests/lector_pos_test.js
node tests/sw_navegacion_test.js
node tests/pos_comodidades_test.js
bash tests/instalacion_archivos_test.sh
```
Para pruebas que modifican datos en BD (deben terminar en `_test`), configura `NUVI_DB_*` y ejecuta por ejemplo `php tests/ventas_stock_test.php`.

</details>

<details>
<summary><strong>💾 Respaldos automáticos y recomendaciones de seguridad</strong></summary>

- Usa `sudo bash tools/instalar_respaldo_local.sh` (o `tools/optimizar_servidor_ubuntu.sh` en servidores Ubuntu existentes) para activar respaldo diario verificado con `mysqldump`, archivo web `.tar.gz`, checksums `SHA-256` y semáforo en **Bitácora**.
- No expongas tu servidor POS directamente a Internet; úsalo dentro de tu red local (o VPN privada) con HTTPS local.

</details>

---

## 📄 Licencia

Este proyecto se distribuye bajo la **licencia MIT**. Consulta el archivo [LICENSE](LICENSE).
