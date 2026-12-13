param(
    [Parameter(Mandatory = $true)]
    [string]$AppRoot
)

$ErrorActionPreference = 'Stop'
$xamppRoot = if ($env:NUVI_XAMPP_ROOT) { $env:NUVI_XAMPP_ROOT } else { 'C:\xampp' }
$php = Join-Path $xamppRoot 'php\php.exe'
$mysql = Join-Path $xamppRoot 'mysql\bin\mysql.exe'
$optionFile = Join-Path $env:TEMP ("nuvi-mysql-" + [guid]::NewGuid().ToString('N') + '.ini')
$rootPassword = ''

function ConvertFrom-SecureStringPlain([Security.SecureString]$Value) {
    $pointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($Value)
    try {
        return [Runtime.InteropServices.Marshal]::PtrToStringBSTR($pointer)
    } finally {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($pointer)
    }
}

function Invoke-NuviPhp([string]$Script) {
    & $php (Join-Path $AppRoot "tools\$Script")
    if ($LASTEXITCODE -ne 0) {
        throw "Falló el paso $Script. Revisa el mensaje anterior."
    }
}

function Show-NuviBanner {
    $banner = @'
    /\_____/\       ╔══════════════════════════════════════════╗
   /  o   o  \      ║      TIENDA NUVI POS · Windows v1.5.1    ║
  ( ==  ^  == )     ║  Instalador automático · Punto de Venta  ║
   )         (      ╚══════════════════════════════════════════╝
  (           )        Rápido · Seguro · Listo para mostrador
 ( (  )   (  ) )
(__(__)___(__)__)
'@
    Write-Host ''
    Write-Host $banner -ForegroundColor Cyan
    Write-Host "  Carpeta destino: $AppRoot" -ForegroundColor DarkGray
    Write-Host ''
}

function Show-NuviProgress {
    param(
        [int]$Step,
        [int]$Total,
        [string]$Title
    )
    $width = 24
    $filled = [int][Math]::Floor(($Step * $width) / $Total)
    $empty = $width - $filled
    $pct = [int][Math]::Floor(($Step * 100) / $Total)
    $bar = ('█' * $filled) + ('░' * $empty)
    Write-Host ''
    Write-Host ("[{0}] {1,3}%  Paso {2}/{3} · {4}" -f $bar, $pct, $Step, $Total, $Title) -ForegroundColor Cyan
}

try {
    Show-NuviBanner
    Show-NuviProgress -Step 1 -Total 6 -Title 'Verificando XAMPP y carpeta destino'
    if (!(Test-Path $php) -or !(Test-Path $mysql)) {
        throw 'Instala XAMPP en C:\xampp (o define NUVI_XAMPP_ROOT) e inicia MySQL antes de continuar.'
    }
    if (Test-Path (Join-Path $AppRoot 'config\local.php')) {
        throw 'Ya existe config\local.php. No se modificó la instalación existente.'
    }
    Write-Host '  ✓ XAMPP y carpeta destino listos.' -ForegroundColor Green

    Show-NuviProgress -Step 2 -Total 6 -Title 'Configuración de tu cuenta administradora'

    while ($true) {
        $adminName = (Read-Host 'Nombre del administrador [Administrador]').Trim()
        if (!$adminName) { $adminName = 'Administrador' }
        if ($adminName.Length -le 50) { break }
        Write-Host 'El nombre debe tener hasta 50 caracteres. Inténtalo de nuevo.' -ForegroundColor Yellow
    }
    while ($true) {
        $adminLastName = (Read-Host 'Apellidos del administrador [Nuvi]').Trim()
        if (!$adminLastName) { $adminLastName = 'Nuvi' }
        if ($adminLastName.Length -le 50) { break }
        Write-Host 'Los apellidos deben tener hasta 50 caracteres. Inténtalo de nuevo.' -ForegroundColor Yellow
    }
    while ($true) {
        $adminUser = (Read-Host 'Usuario administrador [admin]').Trim()
        if (!$adminUser) { $adminUser = 'admin' }
        if ($adminUser -match '^[A-Za-z0-9._-]{3,30}$') { break }
        Write-Host 'Usa de 3 a 30 caracteres (letras, números, ".", "_" o "-"). Inténtalo de nuevo.' -ForegroundColor Yellow
    }
    while ($true) {
        $adminSecure = Read-Host 'Contraseña del administrador (mínimo 12 caracteres, no se muestra al escribir)' -AsSecureString
        $adminPassword = ConvertFrom-SecureStringPlain $adminSecure
        $adminPasswordBytes = [Text.Encoding]::UTF8.GetByteCount($adminPassword)
        if ($adminPassword.Length -lt 12 -or $adminPasswordBytes -lt 12) {
            Write-Host "Solo se recibieron $($adminPassword.Length) caracteres (el mínimo son 12). Inténtalo de nuevo." -ForegroundColor Yellow
            continue
        }
        if ($adminPasswordBytes -gt 72) {
            Write-Host 'La contraseña supera 72 bytes. Usa una más corta e inténtalo de nuevo.' -ForegroundColor Yellow
            continue
        }
        Write-Host "Recibidos $($adminPassword.Length) caracteres." -ForegroundColor Green
        $confirmSecure = Read-Host 'Confirma la contraseña' -AsSecureString
        $adminConfirm = ConvertFrom-SecureStringPlain $confirmSecure
        if ($adminPassword -ne $adminConfirm) {
            Write-Host "Las contraseñas no coinciden (primera: $($adminPassword.Length) caracteres, confirmación: $($adminConfirm.Length) caracteres). Inténtalo de nuevo." -ForegroundColor Yellow
            continue
        }
        Write-Host 'Contraseña confirmada.' -ForegroundColor Green
        break
    }

    Show-NuviProgress -Step 3 -Total 6 -Title 'Preparando base de datos y usuario SQL'
    $secureRoot = Read-Host '  Contraseña root de MySQL en XAMPP (Enter si sigue vacía)' -AsSecureString
    $rootPassword = ConvertFrom-SecureStringPlain $secureRoot
    $optionLines = @('[client]', 'user=root', 'host=127.0.0.1', 'protocol=tcp')
    if ($rootPassword) {
        $escapedRoot = $rootPassword.Replace('\', '\\').Replace('"', '\"')
        $optionLines += "password=`"$escapedRoot`""
    }
    Set-Content -Path $optionFile -Value $optionLines -Encoding ASCII

    $database = 'tienda_nuvi'
    $suffix = [guid]::NewGuid().ToString('N').Substring(0, 8)
    $dbUser = "nuvi_$suffix"
    $randomBytes = New-Object byte[] 24
    [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($randomBytes)
    $dbPassword = [BitConverter]::ToString($randomBytes).Replace('-', '').ToLowerInvariant()

    $existing = & $mysql "--defaults-extra-file=$optionFile" --batch --skip-column-names --execute "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='$database'"
    if ($LASTEXITCODE -ne 0) {
        throw 'No se pudo conectar a MariaDB. Confirma que MySQL esté iniciado en XAMPP y revisa la contraseña root.'
    }
    if (($existing | Out-String).Trim() -ne '0') {
        throw "La base $database ya existe; no se modificó."
    }

    $sql = @(
        "CREATE DATABASE ``$database`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
        "CREATE USER '$dbUser'@'127.0.0.1' IDENTIFIED BY '$dbPassword';"
        "GRANT ALL PRIVILEGES ON ``$database``.* TO '$dbUser'@'127.0.0.1';"
    ) -join "`n"
    $processInfo = New-Object System.Diagnostics.ProcessStartInfo
    $processInfo.FileName = $mysql
    $processInfo.Arguments = "--defaults-extra-file=`"$optionFile`""
    $processInfo.UseShellExecute = $false
    $processInfo.RedirectStandardInput = $true
    $processInfo.RedirectStandardOutput = $true
    $processInfo.RedirectStandardError = $true
    $process = [System.Diagnostics.Process]::Start($processInfo)
    $process.StandardInput.WriteLine($sql)
    $process.StandardInput.Close()
    $mysqlOutput = $process.StandardOutput.ReadToEnd()
    $mysqlError = $process.StandardError.ReadToEnd()
    $process.WaitForExit()
    if ($process.ExitCode -ne 0) {
        Write-Host $mysqlOutput
        Write-Host $mysqlError
        throw 'No se pudo preparar la base de datos de Nuvi.'
    }

    Write-Host "  ✓ Base $database y usuario exclusivo listos." -ForegroundColor Green

    Show-NuviProgress -Step 4 -Total 6 -Title 'Guardando configuración e importando tablas'
    $env:NUVI_SETUP_DB_HOST = '127.0.0.1'
    $env:NUVI_SETUP_DB_USER = $dbUser
    $env:NUVI_SETUP_DB_PASSWORD = $dbPassword
    $env:NUVI_SETUP_DB_NAME = $database
    Invoke-NuviPhp 'crear_config_inicial.php'
    Invoke-NuviPhp 'importar_esquema_inicial.php'
    Write-Host '  ✓ Configuración local y esquema importados.' -ForegroundColor Green

    Show-NuviProgress -Step 5 -Total 6 -Title 'Registrando administrador y migraciones'
    $env:NUVI_ADMIN_NOMBRE = $adminName
    $env:NUVI_ADMIN_APELLIDOS = $adminLastName
    $env:NUVI_ADMIN_USUARIO = $adminUser
    $env:NUVI_ADMIN_PASSWORD = $adminPassword
    Invoke-NuviPhp 'crear_admin_inicial.php'
    Invoke-NuviPhp 'ejecutar_migraciones_instalacion.php'
    Write-Host '  ✓ Administrador y módulos preparados.' -ForegroundColor Green

    Show-NuviProgress -Step 6 -Total 6 -Title 'Instalación finalizada'
    Write-Host ''
    Write-Host '╔══════════════════════════════════════════════════════════════╗' -ForegroundColor Green
    Write-Host '║   ✓  Instalación de Tienda Nuvi POS completada al 100%       ║' -ForegroundColor Green
    Write-Host '╚══════════════════════════════════════════════════════════════╝' -ForegroundColor Green
    Write-Host '  Acceso web     : http://localhost/tienda-nuvi/login.php'
    Write-Host "  Usuario admin  : $adminUser"
    Write-Host "  Base de datos  : $database"
    Write-Host '  Recuerda mantener Apache y MySQL iniciados en XAMPP.'
    Write-Host ''
    Start-Process 'http://localhost/tienda-nuvi/login.php'
} catch {
    Write-Error $_
    exit 1
} finally {
    foreach ($name in @('NUVI_SETUP_DB_HOST', 'NUVI_SETUP_DB_USER', 'NUVI_SETUP_DB_PASSWORD', 'NUVI_SETUP_DB_NAME', 'NUVI_ADMIN_NOMBRE', 'NUVI_ADMIN_APELLIDOS', 'NUVI_ADMIN_USUARIO', 'NUVI_ADMIN_PASSWORD')) {
        Remove-Item "Env:$name" -ErrorAction SilentlyContinue
    }
    Remove-Item $optionFile -Force -ErrorAction SilentlyContinue
    $rootPassword = $null
    $dbPassword = $null
    $adminPassword = $null
    $adminConfirm = $null
}