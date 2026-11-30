param([int] $Port = 8001, [switch] $PrepareOnly)
$ErrorActionPreference = 'Stop'
$projectPath = Split-Path -Parent $PSScriptRoot
Set-Location -LiteralPath $projectPath
$localPhp = Join-Path $projectPath '.tools/php/php.exe'
$phpProgram = if (Test-Path -LiteralPath $localPhp) { $localPhp } else { 'php' }
$env:APP_ENV = 'local'
$env:APP_DEBUG = 'false'
$env:APP_URL = "http://localhost:$Port"
$env:APP_CONFIG_CACHE = 'bootstrap/cache/config.mobile-demo.php'
$env:APP_ROUTES_CACHE = 'bootstrap/cache/routes.mobile-demo.php'
$env:APP_EVENTS_CACHE = 'bootstrap/cache/events.mobile-demo.php'
$env:APP_SERVICES_CACHE = 'bootstrap/cache/services.mobile-demo.php'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = Join-Path $projectPath 'database/mobile-demo.sqlite'
$env:DB_URL = ''
$env:CACHE_STORE = 'file'
$env:SESSION_DRIVER = 'file'
$env:SESSION_SECURE_COOKIE = 'false'
$env:LOG_CHANNEL = 'stderr'
# Public demonstration key, only for this separate fictitious-data database.
$env:APP_KEY = 'base64:MTIzNDU2Nzg5MDEyMzQ1Njc4OTAxMjM0NTY3ODkwMTI='
if (-not (Test-Path -LiteralPath $env:DB_DATABASE)) { New-Item -ItemType File -Path $env:DB_DATABASE | Out-Null }
$phpArgs = @()
$writeProbe = Join-Path $projectPath '.tools/windows-write-probe.php'
if (Test-Path -LiteralPath $writeProbe) { $phpArgs = @('-d', "auto_prepend_file=$writeProbe") }
& $phpProgram @phpArgs artisan migrate --force
if ($LASTEXITCODE -ne 0) { throw 'No se pudo preparar la base aislada.' }
& $phpProgram @phpArgs artisan db:seed --class=MobileDemoSeeder --force
if ($LASTEXITCODE -ne 0) { throw 'No se pudieron preparar los datos ficticios.' }
if ($PrepareOnly) { return }
Write-Output "Demo: http://localhost:$Port · Trabajador DNI 70000031 · Administrador DNI 70000032"
Write-Output 'Contraseña de ambas cuentas ficticias: DemoMovil2026!'
Write-Output 'En el teléfono usa la IP local de esta computadora y el mismo puerto. Ambos deben estar en la misma red.'
$routerPath = Join-Path $projectPath 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
Set-Location -LiteralPath (Join-Path $projectPath 'public')
& $phpProgram @phpArgs -S "0.0.0.0:$Port" -t . $routerPath
