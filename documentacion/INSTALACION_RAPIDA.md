# ⚡ Guía de instalación rápida — Tienda Nuvi POS

Esta guía explica paso a paso cómo instalar y poner en marcha **Tienda Nuvi POS** en menos de 5 minutos, sin configuraciones manuales de archivos ni conocimientos avanzados.

---

## 🪟 Instalación en Windows (con XAMPP)

### 1. Prepara XAMPP (una sola vez)
1. Descarga e instala **[XAMPP](https://www.apachefriends.org/es/index.html)** en la ruta recomendada: `C:\xampp`.
2. Abre el **Panel de Control de XAMPP** y pulsa **Start** en:
   - **Apache**
   - **MySQL**
3. Confirma que ambos muestren luz verde en XAMPP antes de abrir el instalador de Nuvi.

### 2. Ejecuta el instalador de Nuvi
1. Descarga **`setup_POS_nuvi.exe`** desde la [última versión publicada](https://github.com/CRYXZ369/tienda-nuvi-pos/releases/latest).
2. Haz clic derecho → **Ejecutar como administrador**.
3. Al finalizar la copia de archivos se abrirá la ventana de configuración inicial y te pedirá:
   - Nombre y apellidos del dueño o administrador.
   - Usuario administrador (por defecto `admin`).
   - Contraseña (mínimo **12 caracteres**).
   - Contraseña `root` de MySQL en XAMPP *(si nunca la cambiaste, deja vacío y pulsa `Enter`)*.
4. Al terminar, se abrirá automáticamente tu navegador en:  
   `http://localhost/tienda-nuvi/login.php`

### Solución rápida en Windows
- **«Falta XAMPP en C:\xampp»**: instala XAMPP en `C:\xampp` o define la variable de entorno `NUVI_XAMPP_ROOT` si lo instalaste en otro disco.
- **«La carpeta destino ya contiene archivos»**: el instalador protege instalaciones existentes para no borrar datos. Si quieres reinstalar desde cero, renombra o mueve `C:\xampp\htdocs\tienda-nuvi` y respalda antes la base `tienda_nuvi`.
- **«No se pudo conectar a MariaDB»**: abre XAMPP y revisa que **MySQL** esté en verde.

---

## 🐧 Instalación en Linux (Ubuntu, Debian o Fedora)

En una terminal con `sudo`, descarga la última versión e instala todo automáticamente (Apache, PHP, MariaDB, compresión gzip, base de datos, migraciones y cuenta inicial):

```bash
curl -fsSL https://github.com/CRYXZ369/tienda-nuvi-pos/releases/latest/download/tienda-nuvi-linux.tar.gz -o /tmp/nuvi.tar.gz && tar -xzf /tmp/nuvi.tar.gz -C /tmp && sudo bash /tmp/tienda-nuvi-linux/install.sh
```

Si vas a usar **tablets en Wi-Fi**, permite el tráfico local en el firewall (en Ubuntu con `ufw`):

```bash
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
```

---

## 📱 Conectar tablets y celulares (PWA + Caja de emergencia)

1. Conecta la tablet o celular al **mismo Wi-Fi** que la computadora/servidor donde instalaste Nuvi.
2. En Linux, activa **HTTPS local** una sola vez para habilitar la instalación PWA y el escáner con cámara desde la tablet:
   ```bash
   sudo bash /var/www/html/tienda-nuvi/tools/instalar_https_local_nuvi.sh
   ```
3. Abre la dirección del servidor en Chrome o Safari (por ejemplo `https://192.168.1.100/tienda-nuvi/login.php`), inicia sesión y pulsa **📲 Instalar** en la barra superior.
4. Entra una vez a **Punto de Venta** con conexión y confirma el aviso de **Caja de emergencia preparada**; a partir de ese momento la tablet podrá seguir vendiendo incluso si el servidor o el Wi-Fi fallan temporalmente.

---

## 💾 Activar respaldos diarios automáticos (Linux)

Para proteger tu base de datos y tus archivos contra fallos de disco:

```bash
cd /var/www/html/tienda-nuvi
sudo cp config/backup.example.env config/backup.local.env
sudo nano config/backup.local.env
sudo bash tools/instalar_respaldo_local.sh
```

El estado del último respaldo verificado aparecerá como semáforo en la pantalla **🧾 Bitácora** dentro de Nuvi.

---

## 🔄 Cómo actualizar de versión sin perder tus datos

- **En Linux:** descarga la nueva versión y ejecuta:
  ```bash
  sudo bash /tmp/tienda-nuvi-linux/actualizar.sh
  ```
- **En Windows (XAMPP):** descarga el código nuevo y ejecuta en PowerShell (como administrador):
  ```powershell
  .\installer\windows\actualizar_windows.ps1
  ```

Ambos actualizadores crean un respaldo previo automático, conservan `config/local.php`, tu identidad/logo y logs, y aplican las nuevas migraciones.
