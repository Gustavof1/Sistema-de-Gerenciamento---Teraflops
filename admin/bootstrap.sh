#!/usr/bin/env bash
# =====================================================================
#  TeraFlops — cria o app Laravel + Filament a partir dos arquivos
#  do projeto. Roda na SUA máquina (precisa de internet, PHP e Composer).
#
#  Uso:  cd admin && ./bootstrap.sh
# =====================================================================
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SRC="$HERE/app-files"    # nossos arquivos de domínio

# Onde o Laravel será criado. Por padrão fica em admin/app, mas no WSL
# você DEVE apontar para o filesystem nativo do Linux:
#
#     APP_DIR=~/teraflops-admin ./bootstrap.sh
#
# Rodar Laravel de dentro de /mnt/c é de 5 a 10 vezes mais lento: cada
# acesso a arquivo atravessa a ponte 9p entre Windows e Linux, e o
# Laravel + Filament tocam milhares de arquivos por requisição.
APP="${APP_DIR:-$HERE/app}"
APP="${APP/#\~/$HOME}"                      # expande o ~
mkdir -p "$(dirname "$APP")"
APP="$(cd "$(dirname "$APP")" && pwd)/$(basename "$APP")"

# Guarda o caminho para o sync.sh e o deploy.sh encontrarem depois
echo "$APP" > "$HERE/.app-path"

# Qual binário do PHP usar. Existe para quem tem várias versões
# instaladas lado a lado e não quer mexer no padrão do sistema:
#
#     PHP_BIN=php8.3 APP_DIR=~/teraflops-admin ./bootstrap.sh
#
# Assim o `php` do sistema continua apontando para o que já era.
PHP="${PHP_BIN:-php}"
echo "$PHP" > "$HERE/.php-bin"

say()  { printf '\n\033[1;36m==> %s\033[0m\n' "$1"; }
fail() { printf '\n\033[1;31mERRO: %s\033[0m\n' "$1"; exit 1; }

# ---------- 1. Pré-requisitos ----------
say "Conferindo pré-requisitos"

# Aviso de desempenho no WSL
if grep -qi microsoft /proc/version 2>/dev/null && [[ "$APP" == /mnt/* ]]; then
  cat <<'AVISO'

  ------------------------------------------------------------------
   ATENÇÃO: você está no WSL e o app será criado dentro de /mnt/c.

   Isso funciona, mas fica MUITO lento — o composer install pode
   levar 10 minutos em vez de 1, e cada página do painel demora
   segundos para carregar.

   Cancele (Ctrl+C) e rode assim:

       APP_DIR=~/teraflops-admin ./bootstrap.sh

   O código-fonte continua aqui no Windows; só o app gerado
   (com o vendor/, que tem milhares de arquivos) vai para o
   filesystem nativo do Linux.
  ------------------------------------------------------------------

AVISO
  read -rp "  Continuar mesmo assim? (s/N) " go
  [ "$go" = "s" ] || exit 1
fi

# Diagnóstico da distribuição: a causa mais comum de "PHP 8.3 não
# existe" é estar numa versão do Ubuntu anterior à 24.04.
diagnostico_distro() {
  [ -f /etc/os-release ] || return 0
  . /etc/os-release

  echo
  echo "  Distribuição detectada: ${PRETTY_NAME:-desconhecida}"

  case "${VERSION_CODENAME:-}" in
    noble|oracular|plucky) return 0 ;;   # 24.04+ tem php8.3 nativo
  esac

  cat <<AJUDA

  ------------------------------------------------------------------
   O PHP 8.3 não existe nos repositórios desta versão do Ubuntu.
   Cada versão traz uma única série de PHP:

       Ubuntu 20.04 (focal)  -> PHP 7.4
       Ubuntu 22.04 (jammy)  -> PHP 8.1
       Ubuntu 24.04 (noble)  -> PHP 8.3   <- o que o servidor usa

   OPÇÃO A (recomendada) — instale a 24.04 ao lado desta.
   No PowerShell do Windows:

       wsl --install -d Ubuntu-24.04
       wsl -d Ubuntu-24.04

   Sua distribuição atual continua intacta, com Docker, CUDA e o
   resto. As duas convivem sem conflito.

   OPÇÃO B — usar o PPA do ondrej nesta distribuição mesmo:

       sudo add-apt-repository -y ppa:ondrej/php
       sudo apt update

   Funciona, mas você fica com um PHP diferente do de produção,
   que é justamente o que o WSL deveria evitar.
  ------------------------------------------------------------------

AJUDA
}

if ! command -v "$PHP" >/dev/null; then
  diagnostico_distro
  fail "PHP não encontrado."
fi

PHP_OK=$("$PHP" -r 'echo version_compare(PHP_VERSION, "8.3.0", ">=") ? "1" : "0";')
if [ "$PHP_OK" != "1" ]; then
  diagnostico_distro
  echo
  echo "  Dica: se você tem o 8.3 instalado ao lado de outra versão, aponte"
  echo "  explicitamente em vez de trocar o padrão do sistema:"
  echo
  echo "      PHP_BIN=php8.3 APP_DIR=~/teraflops-admin ./bootstrap.sh"
  echo
  fail "PHP 8.3+ é necessário. '$PHP' é $("$PHP" -r 'echo PHP_VERSION;')"
fi

command -v composer >/dev/null || fail "Composer não encontrado. https://getcomposer.org/download/"

# O composer é um phar com shebang '#!/usr/bin/env php' — sem isso ele
# rodaria no PHP padrão do sistema, não no 8.3 que escolhemos acima.
COMPOSER="$PHP $(command -v composer)"

for ext in pdo_sqlite mbstring openssl tokenizer xml curl fileinfo; do
  "$PHP" -m | grep -qi "^${ext}$" || fail "Extensão PHP ausente: ${ext}. Instale com: sudo apt install -y php8.3-${ext#pdo_}"
done
echo "PHP $("$PHP" -r 'echo PHP_VERSION;') ($PHP) e Composer prontos."

# ---------- 2. Esqueleto do Laravel ----------
# A existência da PASTA não prova nada: o Docker cria o ponto de
# montagem vazio antes de o contêiner subir, e o `mkdir -p` do ./dev
# faz o mesmo. Quem prova que há um Laravel ali é o artisan.
if [ -f "$APP/artisan" ] && [ -f "$APP/composer.json" ]; then
  say "Laravel já instalado em $APP — pulando a criação do esqueleto"

elif [ -d "$APP" ] && [ -n "$(ls -A "$APP" 2>/dev/null)" ]; then
  # Pasta com sobras de uma tentativa interrompida. Instalar por cima
  # gera um estado meio quebrado difícil de diagnosticar depois.
  echo
  echo "  A pasta $APP tem arquivos, mas não é um projeto Laravel:"
  echo "  não encontrei o artisan. Provavelmente sobrou de uma"
  echo "  tentativa que parou no meio."
  echo
  ls -A "$APP" | head -8 | sed 's/^/      /'
  echo
  fail "Esvazie a pasta e rode de novo. Com Docker:  ./dev reset"

else
  say "Criando o projeto Laravel (isso baixa bastante coisa, tenha paciência)"
  $COMPOSER create-project laravel/laravel "$APP" --prefer-dist --no-interaction
  [ -f "$APP/artisan" ] || fail "O create-project terminou sem gerar o artisan em $APP."
fi

cd "$APP"

# ---------- 3. Filament ----------
if [ ! -f vendor/filament/filament/composer.json ]; then
  say "Instalando o Filament 5"
  $COMPOSER require filament/filament:"^5.0" -W --no-interaction
  "$PHP" artisan filament:install --panels --no-interaction
fi

# ---------- 4. Nossos arquivos ----------
# Antes de copiar, confirma que o skeleton está inteiro. Sem isto o
# erro só apareceria lá na frente, como "Could not open input file".
for req in artisan composer.json app bootstrap config database public; do
  [ -e "$req" ] || fail "Instalação incompleta: falta '$req' em $APP. Esvazie e rode de novo."
done

say "Copiando models, migrations, resources e widgets do projeto"
# Remove as migrations padrão que substituímos (users/cache/jobs vêm no nosso esquema)
rm -f database/migrations/0001_01_01_000000_create_users_table.php
cp -R "$SRC/app/."      app/
cp -R "$SRC/database/." database/

# ---------- 5. Ambiente ----------
say "Configurando .env para SQLite"
[ -f .env ] || cp .env.example .env
DB_FILE="$APP/database/database.sqlite"
touch "$DB_FILE"

set_env() {  # set_env CHAVE valor
  local k="$1" v="$2"
  if grep -qE "^${k}=" .env; then
    # separador | evita conflito com barras de caminho
    sed -i.bak "s|^${k}=.*|${k}=${v}|" .env && rm -f .env.bak
  else
    printf '%s=%s\n' "$k" "$v" >> .env
  fi
}

set_env APP_NAME            TeraFlops
set_env APP_ENV             local
set_env APP_DEBUG           true
set_env APP_URL             http://localhost:8000
set_env APP_TIMEZONE        America/Sao_Paulo
set_env APP_LOCALE          pt_BR
set_env APP_FALLBACK_LOCALE en
set_env DB_CONNECTION       sqlite
set_env DB_DATABASE         "$DB_FILE"
set_env SESSION_DRIVER      database
set_env CACHE_STORE         database
set_env QUEUE_CONNECTION    database

# Senha inicial do admin: gerada aqui, nunca versionada.
if ! grep -q '^ADMIN_INITIAL_PASSWORD=' .env; then
  ADMIN_PASS=$("$PHP" -r 'echo bin2hex(random_bytes(9));')
  set_env ADMIN_EMAIL             admin@teraflops.com.br
  set_env ADMIN_NAME              Administrador
  set_env ADMIN_INITIAL_PASSWORD  "$ADMIN_PASS"
  NEW_ADMIN=1
fi

"$PHP" artisan key:generate --force

# ---------- 6. Banco ----------
say "Rodando as migrations e o seed"
"$PHP" artisan migrate:fresh --seed --force

# Melhora concorrência do SQLite: leitura não bloqueia escrita.
"$PHP" artisan tinker --execute="DB::statement('PRAGMA journal_mode=WAL'); echo DB::select('PRAGMA journal_mode')[0]->journal_mode;" || true

"$PHP" artisan storage:link || true
"$PHP" artisan optimize:clear

# ---------- 7. Pronto ----------
say "Instalação concluída"
cat <<TXT

  Suba o servidor de desenvolvimento com:

      cd ${APP} && ${PHP} artisan serve

  E acesse:  http://localhost:8000/sistema

  Depois de eu alterar algum arquivo em admin/app-files, rode
  ./sync.sh para aplicar as mudanças no app.

TXT

if [ "${NEW_ADMIN:-0}" = "1" ]; then
cat <<TXT
  ------------------------------------------------------------------
   ACESSO INICIAL   (anote agora — está apenas no admin/app/.env)

     E-mail:  admin@teraflops.com.br
     Senha:   ${ADMIN_PASS}

   Troque essa senha no primeiro login, em Perfil.
  ------------------------------------------------------------------

TXT
fi
