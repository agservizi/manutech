param(
    [string]$SchemaPath = "$PSScriptRoot/../database/schema.sql"
)

if (-not (Test-Path $SchemaPath)) {
    Write-Error "Schema file non trovato: $SchemaPath"
    exit 1
}

$host = $Env:DB_HOST
$port = $Env:DB_PORT
$user = $Env:DB_USER
$pass = $Env:DB_PASS
$db   = $Env:DB_NAME

if (-not $host -or -not $user -or -not $db) {
    Write-Error "Impostare le variabili d'ambiente DB_HOST, DB_USER e DB_NAME prima di eseguire lo script."
    exit 1
}

if (-not $port) { $port = '3306' }

$mysqlArgs = @(
    "--host=$host",
    "--port=$port",
    "--user=$user",
    "--default-character-set=utf8mb4",
    $db
)

if ($pass) {
    $mysqlArgs += "--password=$pass"
}

$mysqlCommand = "mysql"

Write-Host "Import schema: $SchemaPath" -ForegroundColor Cyan

try {
    Get-Content -Raw -Path $SchemaPath | & $mysqlCommand @mysqlArgs
    Write-Host "Schema applicato con successo" -ForegroundColor Green
} catch {
    Write-Error "Errore durante l'esecuzione di mysql: $_"
    exit 1
}
