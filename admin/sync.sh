#!/usr/bin/env bash
# =====================================================================
#  TeraFlops — aplica as mudanças de app-files/ no app Laravel
#
#  Use sempre que os models, migrations, resources ou widgets forem
#  alterados. O app Laravel gerado (com vendor/) fica fora daqui;
#  este script só copia a nossa camada de domínio para dentro dele.
#
#      ./sync.sh              copia os arquivos
#      ./sync.sh --migrate    copia e recria o banco (APAGA OS DADOS)
#      ./sync.sh --fresh      idem, com seed
# =====================================================================
set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SRC="$HERE/app-files"

say()  { printf '\n\033[1;36m==> %s\033[0m\n' "$1"; }
fail() { printf '\n\033[1;31mERRO: %s\033[0m\n' "$1"; exit 1; }

# Descobre onde o app foi criado (o bootstrap.sh grava isso)
if [ -f "$HERE/.app-path" ]; then
  APP="$(cat "$HERE/.app-path")"
else
  APP="$HERE/app"
fi
[ -d "$APP" ] || fail "App não encontrado em $APP. Rode ./bootstrap.sh antes."

# Mesmo binário do PHP escolhido no bootstrap
if [ -f "$HERE/.php-bin" ]; then
  PHP="$(cat "$HERE/.php-bin")"
else
  PHP="${PHP_BIN:-php}"
fi

# Se o app foi criado via Docker não existe PHP no host: o wrapper
# correto é o ./dev, que roda os comandos dentro do contêiner.
if [ "$PHP" = "docker" ]; then
  fail "Este app roda via Docker. Use  ./dev sync  em vez de ./sync.sh"
fi

command -v "$PHP" >/dev/null || fail "Binário '$PHP' não encontrado."

say "Sincronizando app-files -> $APP"

# --delete só dentro das pastas que são nossas, para não apagar
# nada que o Laravel ou o Filament tenham gerado.
for d in Models Filament Support Providers/Filament; do
  if [ -d "$SRC/app/$d" ]; then
    mkdir -p "$APP/app/$d"
    rsync -a --delete "$SRC/app/$d/" "$APP/app/$d/"
    echo "  app/$d"
  fi
done

rsync -a "$SRC/database/migrations/" "$APP/database/migrations/"
rsync -a "$SRC/database/seeders/"    "$APP/database/seeders/"
echo "  database/migrations"
echo "  database/seeders"

cd "$APP"

case "${1:-}" in
  --fresh)
    say "Recriando o banco COM seed"
    read -rp "  Isso apaga todos os dados locais. Confirma? (s/N) " ok
    [ "$ok" = "s" ] || exit 1
    "$PHP" artisan migrate:fresh --seed
    ;;
  --migrate)
    say "Recriando o banco SEM seed"
    read -rp "  Isso apaga todos os dados locais. Confirma? (s/N) " ok
    [ "$ok" = "s" ] || exit 1
    "$PHP" artisan migrate:fresh
    ;;
  *)
    # Migrations novas que ainda não rodaram, sem destruir nada
    "$PHP" artisan migrate --no-interaction || true
    ;;
esac

say "Limpando os caches"
"$PHP" artisan optimize:clear
"$PHP" artisan filament:optimize-clear 2>/dev/null || true

say "Pronto"
echo "  Recarregue a página no navegador."
