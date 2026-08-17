# =====================================================================
#  TeraFlops — versão Windows/PowerShell do bootstrap.
#  Uso:  cd admin ; .\bootstrap.ps1
# =====================================================================
$ErrorActionPreference = 'Stop'

$Here = Split-Path -Parent $MyInvocation.MyCommand.Path
$App  = Join-Path $Here 'app'
$Src  = Join-Path $Here 'app-files'

function Say($m) { Write-Host "`n==> $m" -ForegroundColor Cyan }
function Fail($m) { Write-Host "`nERRO: $m" -ForegroundColor Red; exit 1 }

Say 'Conferindo pré-requisitos'
if (-not (Get-Command php -ErrorAction SilentlyContinue))      { Fail 'PHP não encontrado. Instale PHP 8.3+ (recomendo Laragon ou XAMPP).' }
if (-not (Get-Command composer -ErrorAction SilentlyContinue)) { Fail 'Composer não encontrado. https://getcomposer.org/download/' }

$phpOk = php -r 'echo version_compare(PHP_VERSION, "8.3.0", ">=") ? "1" : "0";'
if ($phpOk -ne '1') { Fail "PHP 8.3+ é necessário. Atual: $(php -r 'echo PHP_VERSION;')" }

foreach ($ext in @('pdo_sqlite','mbstring','openssl','tokenizer','xml','curl','fileinfo')) {
  if (-not (php -m | Select-String -Quiet "^$ext$")) { Fail "Extensão PHP ausente: $ext (habilite no php.ini)" }
}

if (Test-Path $App) {
  Say 'Pasta app/ já existe — pulando a criação do esqueleto'
} else {
  Say 'Criando o projeto Laravel 12'
  composer create-project laravel/laravel $App --prefer-dist --no-interaction
}

Set-Location $App

if (-not (Test-Path 'vendor/filament/filament')) {
  Say 'Instalando o Filament 5'
  composer require filament/filament:"^5.0" -W --no-interaction
  php artisan filament:install --panels --no-interaction
}

Say 'Copiando models, migrations, resources e widgets do projeto'
Remove-Item 'database/migrations/0001_01_01_000000_create_users_table.php' -ErrorAction SilentlyContinue
Copy-Item "$Src/app/*"      'app/'      -Recurse -Force
Copy-Item "$Src/database/*" 'database/' -Recurse -Force

Say 'Configurando .env para SQLite'
if (-not (Test-Path '.env')) { Copy-Item '.env.example' '.env' }
$dbFile = Join-Path $App 'database/database.sqlite'
if (-not (Test-Path $dbFile)) { New-Item $dbFile -ItemType File | Out-Null }

function Set-Env($k, $v) {
  $content = Get-Content '.env' -Raw
  if ($content -match "(?m)^$k=") { $content = $content -replace "(?m)^$k=.*", "$k=$v" }
  else { $content += "`n$k=$v" }
  Set-Content '.env' $content -NoNewline
}

Set-Env 'APP_NAME'            'TeraFlops'
Set-Env 'APP_TIMEZONE'        'America/Sao_Paulo'
Set-Env 'APP_LOCALE'          'pt_BR'
Set-Env 'DB_CONNECTION'       'sqlite'
Set-Env 'DB_DATABASE'         $dbFile
Set-Env 'SESSION_DRIVER'      'database'
Set-Env 'CACHE_STORE'         'database'
Set-Env 'QUEUE_CONNECTION'    'database'

$newAdmin = $false
if (-not ((Get-Content '.env' -Raw) -match 'ADMIN_INITIAL_PASSWORD=')) {
  $adminPass = php -r 'echo bin2hex(random_bytes(9));'
  Set-Env 'ADMIN_EMAIL'            'admin@teraflops.com.br'
  Set-Env 'ADMIN_NAME'             'Administrador'
  Set-Env 'ADMIN_INITIAL_PASSWORD' $adminPass
  $newAdmin = $true
}

php artisan key:generate --force

Say 'Rodando as migrations e o seed'
php artisan migrate:fresh --seed --force
php artisan storage:link
php artisan optimize:clear

Say 'Instalação concluída'
Write-Host @"

  Suba o servidor com:   cd admin\app ; php artisan serve
  Acesse:                http://localhost:8000/sistema

"@

if ($newAdmin) {
  Write-Host @"
  ------------------------------------------------------------------
   ACESSO INICIAL  (anote agora — está apenas em admin\app\.env)

     E-mail:  admin@teraflops.com.br
     Senha:   $adminPass

   Troque no primeiro login, em Perfil.
  ------------------------------------------------------------------

"@ -ForegroundColor Yellow
}
