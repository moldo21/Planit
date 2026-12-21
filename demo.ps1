# Run in a child PowerShell process so the environment only applies to this demo.
$ErrorActionPreference = 'Stop'
Set-Location -LiteralPath $PSScriptRoot
if (-not (Test-Path -LiteralPath 'vendor/autoload.php')) {
    throw 'Ejecuta composer install antes de abrir la demo.'
}

$phpOptions = @()
if (-not (php -m | Select-String '^pdo_sqlite$')) {
    $phpOptions = @('-d', 'extension=pdo_sqlite')
}
if (-not (php @phpOptions -m | Select-String '^pdo_sqlite$')) { throw 'Activa pdo_sqlite en PHP.' }

$env:APP_ENV = 'local'
$env:APP_DEBUG = 'false'
$env:APP_URL = 'http://127.0.0.1:8735'
$env:APP_KEY = 'base64:' + (php -r 'echo base64_encode(random_bytes(32));')
$env:PLANIT_DEMO = 'true'
$env:DB_CONNECTION = 'sqlite'
$env:DB_URL = 'null'
$env:SESSION_DRIVER = 'file'
$env:SESSION_COOKIE = 'planit_demo'
$env:SESSION_DOMAIN = 'null'
$env:SESSION_SECURE_COOKIE = 'false'
$env:CACHE_STORE = 'array'
$env:QUEUE_CONNECTION = 'sync'
$env:MAIL_MAILER = 'log'
$env:APP_CONFIG_CACHE = Join-Path $PSScriptRoot 'storage/demo-config.php'
$demoFile = Join-Path $PSScriptRoot ('storage/demo-' + [guid]::NewGuid() + '.sqlite')
$env:DB_DATABASE = (New-Item -Path $demoFile -ItemType File).FullName
try {
    php @phpOptions artisan migrate --seed --no-interaction
    if ($LASTEXITCODE -ne 0) { throw 'No se pudo preparar la base de demostracion.' }
    Write-Host 'Planit: http://127.0.0.1:8735/login  |  Ctrl+C para terminar'
    Set-Location -LiteralPath (Join-Path $PSScriptRoot 'public')
    php @phpOptions -S 127.0.0.1:8735 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
} finally {
    Set-Location -LiteralPath $PSScriptRoot
    Remove-Item -LiteralPath $demoFile -ErrorAction SilentlyContinue
}
