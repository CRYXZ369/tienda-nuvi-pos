param(
    [string]$AppRoot = 'C:\xampp\htdocs\tienda-nuvi',
    [string]$SourceRoot = ''
)

$ErrorActionPreference = 'Stop'
if (!$SourceRoot) {
    $SourceRoot = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
}
$xamppRoot = if ($env:NUVI_XAMPP_ROOT) { $env:NUVI_XAMPP_ROOT } else { 'C:\xampp' }
$php = Join-Path $xamppRoot 'php\php.exe'
$mysqldump = Join-Path $xamppRoot 'mysql\bin\mysqldump.exe'

function Show-NuviUpdateBanner {
    $banner = @'
    /\_____/\       ╔══════════════════════════════════════════╗
   /  o   o  \      ║   TIENDA NUVI POS · Actualizador v1.5.1  ║
  ( ==  ^  == )     ║  Conserva BD, config, logs e identidad   ║
   )         (      ╚══════════════════════════════════════════╝
  (           )
 ( (  )   (  ) )
(__(__)___(__)__)
'@
    Write-Host ''
    Write-Host $banner -ForegroundColor Cyan
}

function Show-UpdateProgress {
    param([int]$Step, [int]$Total, [string]$Title)
    $width = 24
    $filled = [int][Math]::Floor(($Step * $width) / $Total)
    $bar = ('█' * $filled) + ('░' * ($width - $filled))
    $pct = [int][Math]::Floor(($Step * 100) / $Total)
    Write-Host ("`n[{0}] {1,3}%  Paso {2}/{3} · {4}" -f $bar, $pct, $Step, $Total, $Title) -ForegroundColor Cyan
}

$optionFile = Join-Path $env:TEMP ("nuvi-dump-" + [guid]::NewGuid().ToString('N') + '.ini')

try {
    Show-NuviUpdateBanner
    Show-UpdateProgress -Step 1 -Total 5 -Title 'Verificando XAMPP e instalación previa'
    if (!(Test-Path $php)) {
        throw "No se encontró PHP en $php."
    }
    $localPhp = Join-Path $AppRoot 'config\local.php'
    if (!(Test-Path $localPhp)) {
        throw "No se encontró $localPhp. Para instalación nueva usa setup_POS_nuvi.exe."
    }
    Write-Host "  ✓ Carpeta detectada: $AppRoot" -ForegroundColor Green

    Show-UpdateProgress -Step 2 -Total 5 -Title 'Creando respaldo previo antes de actualizar'
    $stamp = Get-Date -Format 'yyyyMMdd_HHmmss'
    $backupDir = Join-Path $env:USERPROFILE "nuvi-backups-actualizacion\backup_$stamp"
    New-Item -ItemType Directory -Force -Path $backupDir | Out-Null
    $zipPath = Join-Path $backupDir 'web_previo.zip'
    Compress-Archive -Path (Join-Path $AppRoot '*') -DestinationPath $zipPath -Force
    Write-Host "  ✓ Respaldo web guardado en $zipPath" -ForegroundColor Green

    if (Test-Path $mysqldump) {
        $dbName = & $php -r '$c = @require $argv[1]; if (!is_array($c) || empty($c["db_name"])) { exit(1); } $ini = "[client]`nuser=" . ($c["db_user"] ?? "") . "`npassword=" . ($c["db_password"] ?? "") . "`nhost=" . ($c["db_host"] ?? "127.0.0.1") . "`n"; file_put_contents($argv[2], $ini); echo $c["db_name"];' $localPhp $optionFile
        if ($LASTEXITCODE -eq 0 -and $dbName) {
            $sqlPath = Join-Path $backupDir 'db_previa.sql'
            & $mysqldump "--defaults-extra-file=$optionFile" --single-transaction --routines --triggers $dbName | Set-Content -Path $sqlPath -Encoding UTF8
            Write-Host "  ✓ Respaldo SQL guardado en $sqlPath" -ForegroundColor Green
        }
    }

    Show-UpdateProgress -Step 3 -Total 5 -Title 'Copiando archivos nuevos (sin tocar configuración ni identidad)'
    $excludeDirs = @('.git', '.github', 'dist', 'backups', 'logs', 'releases', 'recursos', 'RESPALDO UBUNTU')
    $excludeFiles = @('local.php', 'ticket.local.php', 'backup.local.env', 'tienda_nuvi.backup.sql')
    $rcArgs = @(
        $SourceRoot,
        $AppRoot,
        '/E',
        '/NFL', '/NDL', '/NJH', '/NJS', '/NC', '/NS',
        '/XD'
    ) + $excludeDirs + @(
        (Join-Path $SourceRoot 'assets\identidad'),
        (Join-Path $SourceRoot 'documentacion\historico\backup_innecesarios_2026-04-22'),
        '/XF'
    ) + $excludeFiles + @('.env*')

    & robocopy @rcArgs | Out-Null
    if ($LASTEXITCODE -ge 8) {
        throw "Error copiando archivos (robocopy código $LASTEXITCODE)."
    }
    Write-Host '  ✓ Archivos actualizados correctamente.' -ForegroundColor Green

    Show-UpdateProgress -Step 4 -Total 5 -Title 'Aplicando migraciones de base de datos'
    & $php (Join-Path $AppRoot 'tools\ejecutar_migraciones_instalacion.php')
    if ($LASTEXITCODE -ne 0) {
        throw 'Falló la migración de base de datos. Tu respaldo previo sigue intacto.'
    }
    Write-Host '  ✓ Migraciones aplicadas sin errores.' -ForegroundColor Green

    Show-UpdateProgress -Step 5 -Total 5 -Title 'Actualización completada'
    Write-Host ''
    Write-Host '✓ Tienda Nuvi POS actualizado a v1.5.1.' -ForegroundColor Green
    Write-Host "  Respaldo previo: $backupDir"
} finally {
    Remove-Item $optionFile -Force -ErrorAction SilentlyContinue
}
