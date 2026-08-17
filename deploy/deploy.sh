#!/usr/bin/env bash
# =====================================================================
#  TeraFlops — envia o site e o sistema para o servidor
#
#  Roda na SUA máquina, não no servidor.
#  Comprime as imagens, sincroniza por rsync e recarrega o Laravel.
#
#      ./deploy.sh              -> envia tudo
#      ./deploy.sh site         -> só a landing page
#      ./deploy.sh admin        -> só o sistema
#      ./deploy.sh --dry-run    -> mostra o que faria, sem enviar
# =====================================================================
set -euo pipefail

# ---------- Configure aqui ----------
SERVER_USER="teraflops"
SERVER_HOST="teraflops.com.br"     # ou o IP, enquanto o DNS não propaga
SERVER_ROOT="/var/www/teraflops"
# ------------------------------------

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TARGET="${1:-all}"
DRY=""
[[ "${*}" == *--dry-run* ]] && { DRY="--dry-run"; TARGET="${TARGET/--dry-run/all}"; }

say()  { printf '\n\033[1;36m==> %s\033[0m\n' "$1"; }
fail() { printf '\n\033[1;31mERRO: %s\033[0m\n' "$1"; exit 1; }

command -v rsync >/dev/null || fail "rsync não encontrado."
ssh -o BatchMode=yes -o ConnectTimeout=8 "${SERVER_USER}@${SERVER_HOST}" true 2>/dev/null \
  || fail "Não consegui conectar em ${SERVER_USER}@${SERVER_HOST}. Confira a chave SSH."

# ---------------------------------------------------------------------
#  Comprime as imagens antes de subir
#
#  Imagem pesada é o item que mais derruba nota de Core Web Vitals.
#  Convertemos para WebP (60-80% menor que JPG na mesma qualidade) e
#  mantemos o original como fallback.
# ---------------------------------------------------------------------
if [ "$TARGET" = "all" ] || [ "$TARGET" = "site" ]; then
  if command -v cwebp >/dev/null; then
    say "Gerando versões WebP das imagens"
    find "$HERE/site/assets/img" -type f \( -iname '*.jpg' -o -iname '*.jpeg' -o -iname '*.png' \) |
    while read -r img; do
      out="${img%.*}.webp"
      # Só reconverte se o original for mais novo que o webp
      if [ ! -f "$out" ] || [ "$img" -nt "$out" ]; then
        cwebp -quiet -q 82 -m 6 "$img" -o "$out"
        echo "  $(basename "$out")  $(du -h "$out" | cut -f1)"
      fi
    done
  else
    echo "  (cwebp não instalado — pulando a conversão. 'apt install webp')"
  fi
fi

RSYNC_OPTS=(-az --delete --human-readable --info=progress2 $DRY
            --exclude '.DS_Store' --exclude 'Thumbs.db' --exclude '*.bak')

# ---------------------------------------------------------------------
#  Landing page
# ---------------------------------------------------------------------
if [ "$TARGET" = "all" ] || [ "$TARGET" = "site" ]; then
  say "Enviando a landing page"
  rsync "${RSYNC_OPTS[@]}" \
    "$HERE/site/" "${SERVER_USER}@${SERVER_HOST}:${SERVER_ROOT}/site/"

  # Atualiza a data do sitemap para o Google reindexar
  if [ -z "$DRY" ]; then
    ssh "${SERVER_USER}@${SERVER_HOST}" \
      "sudo sed -i \"s|<lastmod>.*</lastmod>|<lastmod>$(date +%F)</lastmod>|\" ${SERVER_ROOT}/site/sitemap.xml"
  fi
fi

# ---------------------------------------------------------------------
#  Sistema
# ---------------------------------------------------------------------
if [ "$TARGET" = "all" ] || [ "$TARGET" = "admin" ]; then
  # O app pode ter sido criado fora do repositório (recomendado no WSL);
  # o bootstrap.sh grava o caminho real em admin/.app-path.
  if [ -f "$HERE/admin/.app-path" ]; then
    APP_LOCAL="$(cat "$HERE/admin/.app-path")"
  else
    APP_LOCAL="$HERE/admin/app"
  fi

  if [ ! -d "$APP_LOCAL" ]; then
    echo "  (app Laravel não encontrado em $APP_LOCAL — rode admin/bootstrap.sh antes)"
  else
    say "Enviando o sistema"
    # NUNCA sincronizamos .env, o banco de produção nem o storage:
    # eles vivem no servidor e seriam sobrescritos pelos locais.
    rsync "${RSYNC_OPTS[@]}" \
      --exclude '.env' \
      --exclude '.env.*' \
      --exclude 'storage/' \
      --exclude 'database/database.sqlite*' \
      --exclude 'node_modules/' \
      --exclude '.git/' \
      --exclude 'tests/' \
      "$APP_LOCAL/" "${SERVER_USER}@${SERVER_HOST}:${SERVER_ROOT}/admin/"

    if [ -z "$DRY" ]; then
      say "Aplicando as mudanças no servidor"
      ssh "${SERVER_USER}@${SERVER_HOST}" bash -s <<'REMOTE'
set -euo pipefail
cd /var/www/teraflops/admin

sudo -u www-data php artisan down --render="errors::503" --retry=15 || true

sudo -u www-data composer install --no-dev --optimize-autoloader --no-interaction
sudo -u www-data php artisan migrate --force
sudo -u www-data php artisan optimize        # config + rotas + views em cache
sudo -u www-data php artisan filament:optimize
sudo -u www-data php artisan storage:link || true

sudo chown -R www-data:www-data storage bootstrap/cache database
sudo chmod -R 775 storage bootstrap/cache

sudo -u www-data php artisan up
sudo systemctl reload php8.3-fpm
echo "Sistema atualizado."
REMOTE
    fi
  fi
fi

# ---------------------------------------------------------------------
#  Verificação
# ---------------------------------------------------------------------
if [ -z "$DRY" ]; then
  say "Conferindo"
  for url in "https://${SERVER_HOST}/" "https://${SERVER_HOST}/robots.txt" "https://${SERVER_HOST}/sistema/login"; do
    code=$(curl -s -o /dev/null -w '%{http_code}' -m 15 "$url" || echo "000")
    ttfb=$(curl -s -o /dev/null -w '%{time_starttransfer}' -m 15 "$url" || echo "-")
    printf '  %-52s %s  (%ss)\n' "$url" "$code" "$ttfb"
  done
fi

say "Deploy concluído"
