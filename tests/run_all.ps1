# tests/run_all.ps1
# Uso local completo: .\tests\run_all.ps1
# Uso smoke Hostinger: .\tests\run_all.ps1 -ProdUrl "https://darkgreen-echidna-539072.hostingersite.com"
param(
    [string]$ProdUrl = "",
    [int]$Port = 8099
)

$ErrorActionPreference = "Stop"
$php = "C:\xampp\php\php.exe"
$root = Split-Path -Parent $PSScriptRoot

if (-not (Test-Path $php)) {
    Write-Error "No se encontro PHP en $php"
    exit 1
}

Write-Host "=== 1/2 Validando sintaxis PHP (php -l) ===" -ForegroundColor Cyan
$phpFiles = Get-ChildItem -Path (Join-Path $root "backend") -Filter "*.php" -Recurse
foreach ($f in $phpFiles) {
    & $php -l $f.FullName | Out-Null
    if ($LASTEXITCODE -ne 0) {
        Write-Error "Error de sintaxis en $($f.FullName)"
        exit 1
    }
}
Write-Host "OK: $($phpFiles.Count) archivos PHP sin errores de sintaxis.`n" -ForegroundColor Green

if ($ProdUrl -ne "") {
    Write-Host "=== 2/2 Ejecutando Smoke Test contra $ProdUrl ===" -ForegroundColor Cyan
    & $php (Join-Path $PSScriptRoot "run_api_tests.php") --url=$ProdUrl --smoke
    exit $LASTEXITCODE
}

Write-Host "=== 2/2 Levantando servidor PHP local en 127.0.0.1:$Port y ejecutando Suite Completa ===" -ForegroundColor Cyan
$proc = Start-Process -FilePath $php -ArgumentList "-S 127.0.0.1:$Port -t `"$root`"" -PassThru -WindowStyle Hidden
Start-Sleep -Seconds 1
try {
    & $php (Join-Path $PSScriptRoot "run_api_tests.php") --url="http://127.0.0.1:$Port"
    $code = $LASTEXITCODE
} finally {
    if ($proc -and -not $proc.HasExited) {
        Stop-Process -Id $proc.Id -Force
    }
}
exit $code
