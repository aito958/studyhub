<#
    instalar.ps1 - Instalador portable de StudyHub (Windows).

    Construye dist\StudyHub-win32-x64 a partir de:
      app\            app PHP (index.php, ...)  ->  resources\app
      desktop\        contenedor Electron        ->  resources\app\main.js + package.json
      tools\php\      runtime PHP (NTS x64)      ->  resources\php
      assets\icon.*   icono (opcional)

    Nunca usa GitHub: el Electron se toma de desktop\node_modules\electron\dist
    o del mirror https://npmmirror.com/mirrors/electron.

    Conserva la base de datos del usuario: antes de reconstruir copia
    resources\app\data (incluidos *.sqlite, *-wal y *-shm) a backups\ y la
    restaura después. Con -ResetDatos se instala sin restaurar (se empieza de cero),
    pero el respaldo se guarda igualmente.
#>
[CmdletBinding()]
param(
    [switch]$ResetDatos,
    [switch]$SinAccesoDirecto,
    [switch]$Force,
    [string]$AppDir = "",
    [string]$PhpDir = "",
    [string]$ElectronZip = ""
)

$ErrorActionPreference = 'Stop'

$Root        = Split-Path -Parent $MyInvocation.MyCommand.Path
$Dist        = Join-Path $Root 'dist\StudyHub-win32-x64'
$Resources   = Join-Path $Dist 'resources'
$AppTarget   = Join-Path $Resources 'app'
$DataTarget  = Join-Path $AppTarget 'data'
$PhpTarget   = Join-Path $Resources 'php'
$BackupRoot  = Join-Path $Root 'backups'
$DesktopDir  = Join-Path $Root 'desktop'
$AssetsDir   = Join-Path $Root 'assets'
$ElectronDist= Join-Path $DesktopDir 'node_modules\electron\dist'
$Mirror      = 'https://npmmirror.com/mirrors/electron/'

if (-not $AppDir) { $AppDir = Join-Path $Root 'app' }
if (-not $PhpDir) { $PhpDir = Join-Path $Root 'tools\php' }

function Write-Step([string]$Text) {
    Write-Host ""
    Write-Host "==> $Text" -ForegroundColor Cyan
}
function Write-Ok([string]$Text)   { Write-Host "    [ok] $Text"   -ForegroundColor Green }
function Write-Warn2([string]$Text){ Write-Host "    [!]  $Text"   -ForegroundColor Yellow }
function Fail([string]$Text) {
    Write-Host ""
    Write-Host "ERROR: $Text" -ForegroundColor Red
    exit 1
}

Write-Host "StudyHub - instalador portable" -ForegroundColor White
Write-Host "Carpeta del proyecto: $Root"

# ---------------------------------------------------------------- 1. comprobaciones
Write-Step "Comprobando el proyecto"

$missing = @()
if (-not (Test-Path (Join-Path $AppDir 'index.php')))       { $missing += "app\index.php   ($AppDir)" }
if (-not (Test-Path (Join-Path $DesktopDir 'main.js')))     { $missing += "desktop\main.js" }
if (-not (Test-Path (Join-Path $DesktopDir 'package.json'))){ $missing += "desktop\package.json" }
if (-not (Test-Path (Join-Path $PhpDir 'php.exe')))         { $missing += "tools\php\php.exe  ($PhpDir)" }

if ($missing.Count -gt 0) {
    Write-Host "Faltan piezas necesarias:" -ForegroundColor Red
    foreach ($m in $missing) { Write-Host "  - $m" }
    Fail "No se puede construir el paquete."
}
Write-Ok "app\ , desktop\ y PHP presentes"

$hasIconIco = Test-Path (Join-Path $AssetsDir 'icon.ico')
if (-not $hasIconIco) { Write-Warn2 "assets\icon.ico no encontrado: se usara el icono por defecto de Electron" }

# ---------------------------------------------------------------- 2. procesos en marcha
Write-Step "Cerrando instancias en ejecucion"

Get-Process -Name 'StudyHub' -ErrorAction SilentlyContinue | ForEach-Object {
    Write-Warn2 "cerrando StudyHub.exe (pid $($_.Id))"
    Stop-Process -Id $_.Id -Force -ErrorAction SilentlyContinue
}
Get-Process -Name 'php' -ErrorAction SilentlyContinue | Where-Object {
    $_.Path -and $_.Path.StartsWith($Dist, [StringComparison]::OrdinalIgnoreCase)
} | ForEach-Object {
    Write-Warn2 "cerrando php.exe del paquete (pid $($_.Id))"
    Stop-Process -Id $_.Id -Force -ErrorAction SilentlyContinue
}
Start-Sleep -Milliseconds 400

# ---------------------------------------------------------------- 3. respaldo de datos
Write-Step "Respaldo de la base de datos del usuario"

$restoreFrom = $null
if (Test-Path $DataTarget) {
    $stamp  = Get-Date -Format 'yyyyMMdd-HHmmss'
    $backup = Join-Path $BackupRoot "data-$stamp"
    New-Item -ItemType Directory -Path $backup -Force | Out-Null
    Copy-Item -Path (Join-Path $DataTarget '*') -Destination $backup -Recurse -Force
    $restoreFrom = $backup

    $files = Get-ChildItem -Path $backup -Recurse -File -ErrorAction SilentlyContinue
    Write-Ok ("respaldo en {0} ({1} archivos)" -f $backup, $files.Count)

    # Comprobacion explicita de lo que no se puede perder: sqlite + wal + shm.
    $critical = $files | Where-Object { $_.Name -match '\.sqlite($|-wal$|-shm$|-journal$)' }
    if ($critical) {
        foreach ($f in $critical) { Write-Host ("       - {0} ({1:N0} bytes)" -f $f.Name, $f.Length) }
    } else {
        Write-Warn2 "la carpeta data\ existia pero no habia ningun archivo .sqlite"
    }
} else {
    Write-Ok "no habia una instalacion previa con datos (nada que respaldar)"
}

if ($ResetDatos) {
    Write-Warn2 "-ResetDatos: se instalara sin restaurar la base de datos (empezar de cero)"
}

# ---------------------------------------------------------------- 4. runtime de Electron
Write-Step "Preparando Electron (sin GitHub, mirror npmmirror)"

function Test-ElectronDist {
    if (-not (Test-Path $ElectronDist)) { return $false }
    $needed = @('electron.exe', 'icudtl.dat', 'resources.pak', 'locales')
    foreach ($n in $needed) {
        if (-not (Test-Path (Join-Path $ElectronDist $n))) { return $false }
    }
    return $true
}

function Get-ElectronVersion {
    $pkg = Get-Content (Join-Path $DesktopDir 'package.json') -Raw | ConvertFrom-Json
    $v = $null
    if ($pkg.devDependencies -and $pkg.devDependencies.electron) { $v = $pkg.devDependencies.electron }
    elseif ($pkg.dependencies -and $pkg.dependencies.electron)    { $v = $pkg.dependencies.electron }
    if (-not $v) { return $null }
    return ($v -replace '[^0-9\.]', '')
}

function Install-ElectronFromMirror {
    param([string]$Version, [string]$ZipPath)

    $cacheDir = Join-Path $Root 'tools\cache'
    New-Item -ItemType Directory -Path $cacheDir -Force | Out-Null

    if (-not $ZipPath) {
        if (-not $Version) { Fail "No se pudo determinar la version de Electron (desktop\package.json)." }
        $ZipPath = Join-Path $cacheDir "electron-v$Version-win32-x64.zip"
    }

    if (-not (Test-Path $ZipPath)) {
        if (-not $Version) { Fail "Indica -ElectronZip <ruta al zip> o la version de Electron." }
        $url = "{0}{1}/electron-v{1}-win32-x64.zip" -f $Mirror, $Version
        Write-Host "    descargando $url"
        try {
            [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
            Invoke-WebRequest -Uri $url -OutFile $ZipPath -UseBasicParsing
        } catch {
            Fail "No se pudo descargar Electron del mirror: $($_.Exception.Message). Usa -ElectronZip <ruta>."
        }
    }

    $tmp = Join-Path $cacheDir 'electron-extract'
    if (Test-Path $tmp) { Remove-Item $tmp -Recurse -Force }
    New-Item -ItemType Directory -Path $tmp -Force | Out-Null
    Expand-Archive -LiteralPath $ZipPath -DestinationPath $tmp -Force

    $inner = Join-Path $tmp 'electron-v'
    # el zip contiene los archivos en la raiz
    New-Item -ItemType Directory -Path $ElectronDist -Force | Out-Null
    Copy-Item -Path (Join-Path $tmp '*') -Destination $ElectronDist -Recurse -Force
    Write-Ok "Electron extraido en $ElectronDist"
}

$electronVersion = Get-ElectronVersion

if (Test-ElectronDist) {
    Write-Ok ("usando {0} (v{1})" -f $ElectronDist, $electronVersion)
} else {
    Write-Warn2 "electron dist no encontrado o incompleto: intentando instalarlo con npm"
    Push-Location $DesktopDir
    try {
        $env:ELECTRON_MIRROR = $Mirror
        $env:npm_config_electron_mirror = $Mirror
        & npm install --no-audit --no-fund 2>&1 | Out-Host
        if (-not (Test-ElectronDist) -and (Test-Path (Join-Path $DesktopDir 'node_modules\electron\install.js'))) {
            & node (Join-Path $DesktopDir 'node_modules\electron\install.js') 2>&1 | Out-Host
        }
    } finally {
        Pop-Location
    }
}

if (-not (Test-ElectronDist)) {
    Write-Warn2 "npm no dejo un dist valido: descargando el zip del mirror"
    Install-ElectronFromMirror -Version $electronVersion -ZipPath $ElectronZip
}

if (-not (Test-ElectronDist)) { Fail "No hay paquete de Electron en $ElectronDist" }
Write-Ok "electron.exe + icudtl.dat + resources.pak + locales verificados"

# ---------------------------------------------------------------- 5. construir el paquete
Write-Step "Construyendo $Dist"

if (Test-Path $Dist) { Remove-Item $Dist -Recurse -Force }
New-Item -ItemType Directory -Path $Dist -Force | Out-Null
Copy-Item -Path (Join-Path $ElectronDist '*') -Destination $Dist -Recurse -Force
Write-Ok "paquete Electron copiado entero"

$srcExe = Join-Path $Dist 'electron.exe'
$dstExe = Join-Path $Dist 'StudyHub.exe'
if (Test-Path $srcExe) { Move-Item -Path $srcExe -Destination $dstExe -Force }
if (-not (Test-Path $dstExe)) { Fail "No se encontro electron.exe en el paquete copiado" }

$defaultApp = Join-Path $Resources 'default_app.asar'
if (Test-Path $defaultApp) { Remove-Item $defaultApp -Force }
Write-Ok "electron.exe -> StudyHub.exe"

New-Item -ItemType Directory -Path $AppTarget -Force | Out-Null
Copy-Item -Path (Join-Path $DesktopDir 'main.js')      -Destination (Join-Path $AppTarget 'main.js') -Force
Copy-Item -Path (Join-Path $DesktopDir 'package.json') -Destination (Join-Path $AppTarget 'package.json') -Force
Copy-Item -Path (Join-Path $AppDir '*')                -Destination $AppTarget -Recurse -Force
Write-Ok "app PHP + main.js copiados en resources\app"

New-Item -ItemType Directory -Path $DataTarget -Force | Out-Null

# PHP
if (Test-Path $PhpTarget) { Remove-Item $PhpTarget -Recurse -Force }
New-Item -ItemType Directory -Path $PhpTarget -Force | Out-Null
Copy-Item -Path (Join-Path $PhpDir '*') -Destination $PhpTarget -Recurse -Force
Remove-Item (Join-Path $PhpTarget 'php.ini-development') -Force -ErrorAction SilentlyContinue
Remove-Item (Join-Path $PhpTarget 'php.ini-production')  -Force -ErrorAction SilentlyContinue

$iniTemplate = Join-Path $Root 'tools\php.ini.template'
$iniTarget   = Join-Path $PhpTarget 'php.ini'
if (Test-Path $iniTemplate) {
    $phpDirForIni = $PhpTarget.Replace('\', '/')
    (Get-Content $iniTemplate -Raw).Replace('__PHP_DIR__', $phpDirForIni) |
        Set-Content -Path $iniTarget -Encoding ASCII
} else {
    Write-Warn2 "tools\php.ini.template no encontrado: PHP usara su configuracion por defecto (sin extensiones)"
}
Write-Ok "PHP incluido en resources\php"

# icono
if ($hasIconIco) {
    Copy-Item (Join-Path $AssetsDir 'icon.ico') (Join-Path $Dist 'icon.ico') -Force
}
if (Test-Path (Join-Path $AssetsDir 'icon.png')) {
    Copy-Item (Join-Path $AssetsDir 'icon.png') (Join-Path $Resources 'icon.png') -Force
}

$rcedit = @(
    (Join-Path $Root 'tools\rcedit\rcedit-x64.exe'),
    (Join-Path $DesktopDir 'node_modules\rcedit\bin\rcedit-x64.exe'),
    (Join-Path $DesktopDir 'node_modules\@electron\rcedit\bin\rcedit-x64.exe'),
    (Join-Path $DesktopDir 'node_modules\electron-winstaller\vendor\rcedit.exe')
) | Where-Object { Test-Path $_ } | Select-Object -First 1

if ($hasIconIco -and $rcedit) {
    & $rcedit $dstExe --set-icon (Join-Path $Dist 'icon.ico') 2>&1 | Out-Host
    if ($LASTEXITCODE -eq 0) {
        & $rcedit $dstExe --set-version-string 'ProductName' 'StudyHub' 2>&1 | Out-Host
        & $rcedit $dstExe --set-version-string 'FileDescription' 'StudyHub' 2>&1 | Out-Host
        & $rcedit $dstExe --set-file-version '1.0.0.0' 2>&1 | Out-Host
        & $rcedit $dstExe --set-product-version '1.0.0.0' 2>&1 | Out-Host
        Write-Ok "icono aplicado con rcedit"
    } else {
        Write-Warn2 "rcedit fallo al aplicar el icono (se continua)"
    }
} elseif ($hasIconIco) {
    Write-Warn2 "rcedit no disponible: el exe conserva el icono de Electron"
}

# ---------------------------------------------------------------- 6. restaurar datos
Write-Step "Restaurando la base de datos"

if ($restoreFrom -and -not $ResetDatos) {
    Copy-Item -Path (Join-Path $restoreFrom '*') -Destination $DataTarget -Recurse -Force
    $restored = Get-ChildItem $DataTarget -Recurse -File -ErrorAction SilentlyContinue |
                Where-Object { $_.Name -match '\.sqlite($|-wal$|-shm$|-journal$)' }
    if ($restored) {
        foreach ($f in $restored) {
            Write-Ok ("{0} ({1:N0} bytes)" -f $f.Name, $f.Length)
        }
    } else {
        Write-Warn2 "el respaldo no contenia archivos .sqlite"
    }
} elseif ($ResetDatos) {
    Get-ChildItem $DataTarget -File -ErrorAction SilentlyContinue |
        Where-Object { $_.Name -match '\.sqlite($|-wal$|-shm$|-journal$)' } |
        ForEach-Object { Remove-Item $_.FullName -Force }
    Write-Ok "datos de la app reiniciados (se recrearan al arrancar)"
} else {
    Write-Ok "sin datos previos: la app creara la base al arrancar"
}

# ---------------------------------------------------------------- 7. acceso directo
if (-not $SinAccesoDirecto) {
    Write-Step "Creando acceso directo en el escritorio"
    $desktop = [Environment]::GetFolderPath('Desktop')
    $lnk = Join-Path $desktop 'StudyHub.lnk'
    if (Test-Path $lnk) { Remove-Item $lnk -Force }
    $shell = New-Object -ComObject WScript.Shell
    $sc = $shell.CreateShortcut($lnk)
    $sc.TargetPath       = $dstExe
    $sc.WorkingDirectory = $Dist
    $sc.IconLocation     = "$dstExe,0"
    $sc.Description      = 'StudyHub'
    $sc.WindowStyle      = 1
    $sc.Save()
    Write-Ok "acceso directo: $lnk -> $dstExe"
}

# ---------------------------------------------------------------- 8. resumen
Write-Step "Listo"
Write-Host "    Paquete:   $Dist"
Write-Host "    Ejecutable: $dstExe"
Write-Host "    Datos:      $DataTarget"
if ($restoreFrom) { Write-Host "    Respaldo:   $restoreFrom" }
Write-Host ""
Write-Host "    Arranca con el acceso directo del escritorio o con StudyHub.exe." -ForegroundColor White
exit 0
