<#
    empaquetar-desde-portatil.ps1  -  EJECUTAR EN EL PORTATIL.

    Crea un unico ZIP con exactamente lo que falta en el otro PC:
        app\...                  copia completa de la app PHP (sin bases de datos sueltas)
        app\data\studyhub.sqlite  la base de datos REAL, con -wal y -shm si existen
        assets\icon.ico
        assets\icon.png
        _LEEME.txt                manifiesto (rutas, tamanos, fechas, SHA256)

    No modifica nada: solo lee y copia. La comprobacion de integridad de SQLite se
    hace sobre una copia temporal, nunca sobre tu base de datos.

    Uso:
        .\empaquetar-desde-portatil.ps1
        .\empaquetar-desde-portatil.ps1 -Origen "D:\otra\ruta\studyhub"
        .\empaquetar-desde-portatil.ps1 -BaseDatos app     # usar app\data en vez de dist\
#>
[CmdletBinding()]
param(
    [string]$Origen  = "C:\Users\Aitor\Downloads\studyhub",
    [string]$Destino = "",
    [ValidateSet('auto', 'dist', 'app')]
    [string]$BaseDatos = 'auto',
    [switch]$Forzar
)

$ErrorActionPreference = 'Stop'

function Write-Step([string]$t) { Write-Host ""; Write-Host "==> $t" -ForegroundColor Cyan }
function Write-Ok([string]$t)   { Write-Host "    [ok] $t" -ForegroundColor Green }
function Write-Warn([string]$t) { Write-Host "    [!]  $t" -ForegroundColor Yellow }
function Write-Bad([string]$t)  { Write-Host "    [x]  $t" -ForegroundColor Red }
function Fail([string]$t) { Write-Host ""; Write-Host "ERROR: $t" -ForegroundColor Red; exit 1 }

Write-Host "StudyHub - empaquetar la app para llevarla a otro PC" -ForegroundColor White
Write-Host "Origen: $Origen"

# ------------------------------------------------------------------ 1. comprobaciones
Write-Step "Comprobando el proyecto de origen"

if (-not (Test-Path $Origen)) { Fail "No existe la carpeta $Origen (usa -Origen <ruta>)." }
$AppSrc = Join-Path $Origen 'app'
if (-not (Test-Path $AppSrc)) { Fail "No existe $AppSrc" }
if (-not (Test-Path (Join-Path $AppSrc 'index.php'))) { Fail "No existe $AppSrc\index.php: esa no parece la carpeta de StudyHub." }
Write-Ok "app\index.php encontrado"

$iconIco = Join-Path $Origen 'assets\icon.ico'
$iconPng = Join-Path $Origen 'assets\icon.png'
if (Test-Path $iconIco) { Write-Ok "assets\icon.ico ($((Get-Item $iconIco).Length) bytes)" } else { Write-Warn "falta assets\icon.ico (el exe usara el icono de Electron)" }
if (Test-Path $iconPng) { Write-Ok "assets\icon.png ($((Get-Item $iconPng).Length) bytes)" } else { Write-Warn "falta assets\icon.png" }

# ------------------------------------------------------------------ 2. app cerrada
Write-Step "Comprobando que StudyHub esta cerrado"

$abiertos = @()
Get-Process -Name 'StudyHub' -ErrorAction SilentlyContinue | ForEach-Object { $abiertos += "StudyHub.exe (pid $($_.Id))" }
Get-Process -Name 'php' -ErrorAction SilentlyContinue | Where-Object {
    $_.Path -and $_.Path.StartsWith($Origen, [StringComparison]::OrdinalIgnoreCase)
} | ForEach-Object { $abiertos += "php.exe del paquete (pid $($_.Id))" }

if ($abiertos.Count -gt 0) {
    Write-Bad "hay procesos abiertos:"
    $abiertos | ForEach-Object { Write-Host "         - $_" }
    if (-not $Forzar) {
        Fail "Cierra StudyHub (y espera 3 segundos) y vuelve a ejecutar el script. Copiar una base de datos SQLite abierta puede dar un archivo incompleto."
    }
    Write-Warn "-Forzar: se copia igualmente; puede quedar una copia inconsistente"
} else {
    Write-Ok "no hay procesos de StudyHub en marcha"
}

# ------------------------------------------------------------------ 3. elegir la base de datos
Write-Step "Localizando la base de datos"

$candidatos = @(
    @{ Etiqueta = 'dist (la que usa la app de escritorio)'; Ruta = (Join-Path $Origen 'dist\StudyHub-win32-x64\resources\app\data\studyhub.sqlite'); Tipo = 'dist' },
    @{ Etiqueta = 'app\data (fuente del proyecto)';         Ruta = (Join-Path $Origen 'app\data\studyhub.sqlite');                                Tipo = 'app' }
)

$existentes = @()
foreach ($c in $candidatos) {
    if (Test-Path $c.Ruta) {
        $f = Get-Item $c.Ruta
        $wal = "$($c.Ruta)-wal"; $shm = "$($c.Ruta)-shm"
        $extra = @()
        if (Test-Path $wal) { $extra += '-wal' }
        if (Test-Path $shm) { $extra += '-shm' }
        $extraTxt = if ($extra.Count -gt 0) { " (con " + ($extra -join ' ') + ")" } else { "" }
        Write-Ok ("{0}: {1:N0} bytes, modificada {2:yyyy-MM-dd HH:mm:ss}{3}" -f $c.Etiqueta, $f.Length, $f.LastWriteTime, $extraTxt)
        $existentes += [pscustomobject]@{ Etiqueta = $c.Etiqueta; Ruta = $c.Ruta; Tipo = $c.Tipo; Fecha = $f.LastWriteTime; Tam = $f.Length }
    }
}

if ($existentes.Count -eq 0) {
    Write-Warn "no he encontrado ninguna studyhub.sqlite"
    Write-Warn "se empaquetara la app sin base de datos (el otro PC creara una vacia)"
    $elegida = $null
} else {
    if ($BaseDatos -eq 'auto') {
        # Preferencia: la de dist (es la que el usuario esta usando de verdad).
        $elegida = $existentes | Where-Object { $_.Tipo -eq 'dist' } | Select-Object -First 1
        if (-not $elegida) { $elegida = $existentes[0] }
        if ($existentes.Count -gt 1) {
            $otra = $existentes | Where-Object { $_.Ruta -ne $elegida.Ruta } | Select-Object -First 1
            if ($otra.Fecha -gt $elegida.Fecha) {
                Write-Warn ("ojo: {0} es MAS RECIENTE ({1:yyyy-MM-dd HH:mm}) que la elegida" -f $otra.Etiqueta, $otra.Fecha)
                Write-Warn "si tus datos buenos estan ahi, repite con: -BaseDatos $($otra.Tipo)"
            }
        }
    } else {
        $elegida = $existentes | Where-Object { $_.Tipo -eq $BaseDatos } | Select-Object -First 1
        if (-not $elegida) { Fail "Pediste -BaseDatos $BaseDatos pero esa base de datos no existe." }
    }
    Write-Host "    -> se empaqueta: $($elegida.Etiqueta)" -ForegroundColor White
}

# ------------------------------------------------------------------ 4. staging
$stamp   = Get-Date -Format 'yyyyMMdd-HHmmss'
if (-not $Destino) { $Destino = Join-Path ([Environment]::GetFolderPath('Desktop')) "studyhub-traslado-$stamp.zip" }
$destDir = Split-Path -Parent $Destino
if ($destDir -and -not (Test-Path $destDir)) { New-Item -ItemType Directory -Path $destDir -Force | Out-Null }

$stage = Join-Path $env:TEMP "studyhub-stage-$stamp"
$verify = Join-Path $env:TEMP "studyhub-verify-$stamp"
New-Item -ItemType Directory -Path $stage -Force | Out-Null
New-Item -ItemType Directory -Path $verify -Force | Out-Null

Write-Step "Copiando la app (sin bases de datos sueltas)"

$excluir = '\.sqlite$|\.sqlite-wal$|\.sqlite-shm$|\.sqlite-journal$|\.db-journal$'
$copiados = 0; $bytes = 0
Get-ChildItem -Path $AppSrc -Recurse -File -Force | Where-Object {
    $_.FullName -notmatch $excluir
} | ForEach-Object {
    $rel = $_.FullName.Substring($AppSrc.Length).TrimStart('\')
    $dst = Join-Path (Join-Path $stage 'app') $rel
    $dstParent = Split-Path -Parent $dst
    if (-not (Test-Path $dstParent)) { New-Item -ItemType Directory -Path $dstParent -Force | Out-Null }
    Copy-Item -LiteralPath $_.FullName -Destination $dst -Force
    $script:copiados++
    $script:bytes += $_.Length
}
Write-Ok ("{0} archivos ({1:N1} MB)" -f $copiados, ($bytes / 1MB))

if ($elegida) {
    Write-Step "Copiando la base de datos (con -wal / -shm si existen)"
    $dataStage = Join-Path $stage 'app\data'
    if (-not (Test-Path $dataStage)) { New-Item -ItemType Directory -Path $dataStage -Force | Out-Null }

    $origenDb = $elegida.Ruta
    $ficheros = @($origenDb)
    foreach ($sufijo in @('-wal', '-shm', '-journal')) {
        if (Test-Path "$origenDb$sufijo") { $ficheros += "$origenDb$sufijo" }
    }
    foreach ($f in $ficheros) {
        Copy-Item -LiteralPath $f -Destination (Join-Path $dataStage (Split-Path -Leaf $f)) -Force
        $i = Get-Item (Join-Path $dataStage (Split-Path -Leaf $f))
        Write-Ok ("{0} ({1:N0} bytes)" -f $i.Name, $i.Length)
    }

    # Comprobacion de integridad SOBRE UNA COPIA (no toca el original).
    $phpExe = $null
    foreach ($p in @(
        (Join-Path $Origen 'tools\php\php.exe'),
        (Join-Path $Origen 'resources\php\php.exe')
    )) { if ((-not $phpExe) -and (Test-Path $p)) { $phpExe = $p } }
    if (-not $phpExe) {
        $lar = Get-ChildItem -Path 'C:\laragon\bin\php' -Filter 'php.exe' -Recurse -ErrorAction SilentlyContinue |
               Sort-Object FullName -Descending | Select-Object -First 1
        if ($lar) { $phpExe = $lar.FullName }
    }
    if (-not $phpExe) {
        $cmd = Get-Command php -ErrorAction SilentlyContinue
        if ($cmd) { $phpExe = $cmd.Source }
    }

    if ($phpExe) {
        $vdir = Join-Path $verify 'dbcopy'
        New-Item -ItemType Directory -Path $vdir -Force | Out-Null
        foreach ($f in $ficheros) { Copy-Item -LiteralPath $f -Destination $vdir -Force }
        $check = Join-Path $verify 'check.php'
        @'
<?php
$f = $argv[1];
try {
    $p = new PDO('sqlite:' . $f);
    $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "integrity=" . $p->query('PRAGMA integrity_check')->fetchColumn() . "\n";
    $t = $p->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
    echo "tablas=" . count($t) . "\n";
    $n = 0;
    foreach (array_slice($t, 0, 8) as $name) {
        $c = $p->query('SELECT COUNT(*) FROM "' . str_replace('"', '""', $name) . '"')->fetchColumn();
        echo "  $name: $c filas\n";
        $n += (int) $c;
    }
    echo "filas_mostradas=$n\n";
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    exit(2);
}
'@ | Set-Content -Path $check -Encoding ASCII
        Write-Host "    comprobando integridad con $phpExe (sobre una copia)"
        $out = & $phpExe $check (Join-Path $vdir 'studyhub.sqlite') 2>&1
        $code = $LASTEXITCODE
        $out | ForEach-Object { Write-Host "      $_" }
        if ($code -eq 0) { Write-Ok "SQLite abre y responde" } else { Write-Warn "la comprobacion SQLite devolvio codigo $code (revisalo antes de llevarlo)" }
    } else {
        Write-Warn "no hay php.exe para comprobar la integridad; el ZIP se crea igualmente"
    }
}

# ------------------------------------------------------------------ 5. iconos + manifiesto
Write-Step "Copiando iconos"

$assetsStage = Join-Path $stage 'assets'
New-Item -ItemType Directory -Path $assetsStage -Force | Out-Null
foreach ($i in @($iconIco, $iconPng)) {
    if (Test-Path $i) {
        Copy-Item -LiteralPath $i -Destination (Join-Path $assetsStage (Split-Path -Leaf $i)) -Force
        Write-Ok (Split-Path -Leaf $i)
    }
}

$lineas = @()
$lineas += "StudyHub - paquete de traslado"
$lineas += "Generado: $(Get-Date -Format 'yyyy-MM-dd HH:mm:ss') en $env:COMPUTERNAME"
$lineas += "Origen:  $Origen"
$lineas += ""
if ($elegida) {
    $lineas += "Base de datos incluida: $($elegida.Etiqueta)"
    $lineas += "  ruta original: $($elegida.Ruta)"
    $lineas += "  fecha:         $($elegida.Fecha.ToString('yyyy-MM-dd HH:mm:ss'))"
    $lineas += "  bytes:         $($elegida.Tam)"
} else {
    $lineas += "Base de datos incluida: NINGUNA"
}
$lineas += ""
$lineas += "Contenido:"
$lineas += "  app\            app PHP completa (index.php incluido)"
$lineas += "  app\data\       base de datos real (sqlite + -wal + -shm)"
$lineas += "  assets\         icon.ico / icon.png"
$lineas += ""
$lineas += "En el PC destino: descomprimir dentro de la carpeta del proyecto StudyHub"
$lineas += "(sobreescribiendo app\ y assets\) y ejecutar instalar.bat."
$lineas += ""
$lineas += "SHA256 de los archivos de datos:"
Get-ChildItem -Path $stage -Recurse -File | Sort-Object FullName | ForEach-Object {
    $rel = $_.FullName.Substring($stage.Length).TrimStart('\')
    $h = (Get-FileHash -LiteralPath $_.FullName -Algorithm SHA256).Hash
    $lineas += ("  {0}  {1}  {2}" -f $h, $_.Length, $rel)
}
$lineas | Set-Content -Path (Join-Path $stage '_LEEME.txt') -Encoding UTF8
Write-Ok "manifiesto _LEEME.txt"

# ------------------------------------------------------------------ 6. ZIP
Write-Step "Creando el ZIP"
if (Test-Path $Destino) { Remove-Item $Destino -Force }
Compress-Archive -Path (Join-Path $stage '*') -DestinationPath $Destino -CompressionLevel Optimal -Force
$zip = Get-Item $Destino
Write-Ok ("{0} ({1:N1} MB)" -f $zip.FullName, ($zip.Length / 1MB))

# ------------------------------------------------------------------ 7. verificar el ZIP
Write-Step "Verificando el ZIP"
$unz = Join-Path $verify 'unzip'
New-Item -ItemType Directory -Path $unz -Force | Out-Null
Expand-Archive -LiteralPath $Destino -DestinationPath $unz -Force

$err = 0
if (-not (Test-Path (Join-Path $unz 'app\index.php'))) { Write-Bad "falta app\index.php en el ZIP"; $err++ }
foreach ($i in @('icon.ico', 'icon.png')) {
    if (Test-Path (Join-Path $assetsStage $i)) {
        if (-not (Test-Path (Join-Path $unz "assets\$i"))) { Write-Bad "falta assets\$i"; $err++ }
    }
}
if ($elegida) {
    $h1 = (Get-FileHash -LiteralPath $elegida.Ruta -Algorithm SHA256).Hash
    $zd = Join-Path $unz 'app\data\studyhub.sqlite'
    if (-not (Test-Path $zd)) { Write-Bad "falta app\data\studyhub.sqlite en el ZIP"; $err++ }
    else {
        $h2 = (Get-FileHash -LiteralPath $zd -Algorithm SHA256).Hash
        if ($h1 -eq $h2) { Write-Ok "la base de datos del ZIP es identica a la original (SHA256 $h2)" }
        else { Write-Bad "la base de datos del ZIP NO coincide con la original"; $err++ }
    }
    foreach ($sufijo in @('-wal', '-shm')) {
        if (Test-Path "$($elegida.Ruta)$sufijo") {
            if (Test-Path (Join-Path $unz "app\data\studyhub.sqlite$sufijo")) { Write-Ok "incluido studyhub.sqlite$sufijo" }
            else { Write-Bad "falta studyhub.sqlite$sufijo en el ZIP"; $err++ }
        }
    }
}
$nStage = (Get-ChildItem $stage -Recurse -File | Measure-Object).Count
$nUnz   = (Get-ChildItem $unz -Recurse -File | Measure-Object).Count
if ($nStage -eq $nUnz) { Write-Ok "$nUnz archivos en el ZIP (coincide con el origen)" } else { Write-Bad "archivos: $nStage preparados vs $nUnz en el ZIP"; $err++ }

Remove-Item $stage -Recurse -Force -ErrorAction SilentlyContinue
Remove-Item $verify -Recurse -Force -ErrorAction SilentlyContinue

Write-Step "Listo"
if ($err -gt 0) {
    Write-Bad "el ZIP tiene $err problema(s): revisa los mensajes de arriba"
    exit 1
}
Write-Host "    ZIP:    $($zip.FullName)"
Write-Host ("    tamano: {0:N1} MB" -f ($zip.Length / 1MB))
Write-Host ("    SHA256: {0}" -f (Get-FileHash -LiteralPath $Destino -Algorithm SHA256).Hash)
Write-Host ""
Write-Host "    Lleva ese ZIP al otro PC, descomprimelo dentro de la carpeta del" -ForegroundColor White
Write-Host "    proyecto StudyHub (sobreescribiendo app\ y assets\) y ejecuta instalar.bat." -ForegroundColor White
exit 0
