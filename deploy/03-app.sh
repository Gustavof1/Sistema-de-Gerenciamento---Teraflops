#!/usr/bin/env bash
# =====================================================================
#  TeraFlops — passo 3: publicar o site e o sistema no servidor
#
#  Prepara as pastas, o pool dedicado do PHP-FPM, o Nginx e o backup.
#  Rode UMA VEZ. Para atualizações do dia a dia use o deploy.sh.
#
#      sudo bash 03-app.sh
# =====================================================================
set -euo pipefail

DOMAIN="teraflops.com.br"
ROOT="/var/www/teraflops"
PHP_VER="8.3"
WEB_USER="www-data"

say() { printf '\n\033[1;36m==> %s\033[0m\n' "$1"; }
[ "$(id -u)" -eq 0 ] || { echo "Rode com sudo."; exit 1; }

# ---------------------------------------------------------------------
#  Estrutura de pastas
# ---------------------------------------------------------------------
say "Criando a estrutura em ${ROOT}"
mkdir -p "$ROOT"/{site,admin,data,config,backups,releases}
chown -R "$WEB_USER:$WEB_USER" "$ROOT"

# data/ guarda o SQLite dos leads: fora da raiz web, sem leitura pública
chmod 750 "$ROOT/data" "$ROOT/config" "$ROOT/backups"

# ---------------------------------------------------------------------
#  PHP
# ---------------------------------------------------------------------
say "Instalando o PHP ${PHP_VER} e as extensões necessárias"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -y -q \
  "php${PHP_VER}-fpm" "php${PHP_VER}-cli" "php${PHP_VER}-sqlite3" \
  "php${PHP_VER}-mbstring" "php${PHP_VER}-xml" "php${PHP_VER}-curl" \
  "php${PHP_VER}-zip" "php${PHP_VER}-gd" "php${PHP_VER}-intl" \
  "php${PHP_VER}-bcmath" "php${PHP_VER}-opcache" \
  sqlite3 webp jpegoptim optipng

# ---------------------------------------------------------------------
#  Pool dedicado do PHP-FPM
#
#  pm=ondemand em vez de dynamic: numa oficina com 3 pessoas usando o
#  sistema, manter processos ociosos vivos só desperdiça RAM. Com
#  ondemand os workers morrem sozinhos depois de 10s parados.
#  4 workers x ~70 MB = 280 MB de teto, o que cabe no orçamento.
# ---------------------------------------------------------------------
say "Criando o pool do PHP-FPM"
cat > "/etc/php/${PHP_VER}/fpm/pool.d/teraflops.conf" <<EOF
[teraflops]
user  = ${WEB_USER}
group = ${WEB_USER}

listen       = /run/php/php${PHP_VER}-fpm-teraflops.sock
listen.owner = ${WEB_USER}
listen.group = ${WEB_USER}
listen.mode  = 0660

pm                   = ondemand
pm.max_children      = 4
pm.process_idle_timeout = 10s
pm.max_requests      = 500

php_admin_value[memory_limit]       = 192M
php_admin_value[upload_max_filesize] = 12M
php_admin_value[post_max_size]       = 12M
php_admin_value[max_execution_time]  = 60
php_admin_value[expose_php]          = Off
php_admin_value[error_log]           = /var/log/php-teraflops.log
php_admin_flag[log_errors]           = On
php_admin_flag[display_errors]       = Off

; open_basedir: mesmo que alguém consiga executar código, ele não
; enxerga nada fora destas pastas.
php_admin_value[open_basedir] = ${ROOT}:/tmp:/usr/share/php
EOF

say "Ajustando o OPcache"
cat > "/etc/php/${PHP_VER}/fpm/conf.d/99-teraflops.ini" <<'EOF'
; Sem OPcache o Laravel recompila tudo a cada requisição — em 1 vCPU
; isso é a diferença entre 80ms e 400ms de resposta.
opcache.enable=1
opcache.memory_consumption=96
opcache.interned_strings_buffer=12
opcache.max_accelerated_files=12000
opcache.revalidate_freq=60
opcache.validate_timestamps=1
opcache.save_comments=1
opcache.fast_shutdown=1

realpath_cache_size=4096k
realpath_cache_ttl=600
EOF

systemctl restart "php${PHP_VER}-fpm"

# ---------------------------------------------------------------------
#  Nginx
# ---------------------------------------------------------------------
say "Instalando a configuração do Nginx"
mkdir -p /var/cache/nginx/teraflops /var/www/certbot
chown -R "$WEB_USER:$WEB_USER" /var/cache/nginx/teraflops

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
if [ -f "$HERE/nginx-teraflops.conf" ]; then
  cp "$HERE/nginx-teraflops.conf" /etc/nginx/sites-available/teraflops
  ln -sf /etc/nginx/sites-available/teraflops /etc/nginx/sites-enabled/teraflops
  rm -f /etc/nginx/sites-enabled/default
else
  echo "  !! nginx-teraflops.conf não encontrado ao lado deste script."
fi

# ---------------------------------------------------------------------
#  SSL
# ---------------------------------------------------------------------
if [ ! -d "/etc/letsencrypt/live/${DOMAIN}" ]; then
  say "Emitindo o certificado SSL"
  apt-get install -y -q certbot python3-certbot-nginx
  certbot certonly --webroot -w /var/www/certbot \
    -d "$DOMAIN" -d "www.${DOMAIN}" \
    --non-interactive --agree-tos --register-unsafely-without-email \
    || echo "  !! Certbot falhou. Confira se o DNS já aponta para cá."
fi

nginx -t && systemctl reload nginx

# ---------------------------------------------------------------------
#  Configuração do formulário de contato
# ---------------------------------------------------------------------
if [ ! -f "$ROOT/config/contato.php" ]; then
  say "Criando a configuração do formulário"
  cat > "$ROOT/config/contato.php" <<EOF
<?php
return [
    'to'   => 'contato@${DOMAIN}',
    'from' => 'site@${DOMAIN}',
    'db'   => '${ROOT}/data/leads.sqlite',
];
EOF
  chown "$WEB_USER:$WEB_USER" "$ROOT/config/contato.php"
  chmod 640 "$ROOT/config/contato.php"
fi

# ---------------------------------------------------------------------
#  Backup diário
#
#  O SQLite não pode ser copiado com cp enquanto está sendo escrito —
#  o arquivo sai corrompido. O comando .backup do sqlite3 faz uma
#  cópia consistente com o banco em uso.
# ---------------------------------------------------------------------
say "Configurando o backup diário"
cat > /usr/local/bin/teraflops-backup <<'EOF'
#!/usr/bin/env bash
set -euo pipefail

ROOT="/var/www/teraflops"
DEST="${ROOT}/backups"
STAMP=$(date +%Y%m%d-%H%M)
KEEP_DAYS=30

mkdir -p "$DEST"

# Bancos SQLite — .backup é seguro com o banco aberto
for db in "${ROOT}/admin/database/database.sqlite" "${ROOT}/data/leads.sqlite"; do
  [ -f "$db" ] || continue
  name=$(basename "$db" .sqlite)
  sqlite3 "$db" ".backup '${DEST}/${name}-${STAMP}.sqlite'"
  gzip -f "${DEST}/${name}-${STAMP}.sqlite"
done

# Anexos e uploads
if [ -d "${ROOT}/admin/storage/app" ]; then
  tar -czf "${DEST}/storage-${STAMP}.tar.gz" -C "${ROOT}/admin/storage" app
fi

# Configuração (contém segredos: permissão restrita)
tar -czf "${DEST}/config-${STAMP}.tar.gz" \
    -C "$ROOT" config \
    $([ -f "${ROOT}/admin/.env" ] && echo "admin/.env") 2>/dev/null || true
chmod 600 "${DEST}/config-${STAMP}.tar.gz"

find "$DEST" -type f -mtime +${KEEP_DAYS} -delete

echo "[$(date '+%F %T')] backup concluído: ${STAMP}"
EOF
chmod +x /usr/local/bin/teraflops-backup

cat > /etc/cron.d/teraflops-backup <<'EOF'
# Backup diário às 3h da manhã
0 3 * * * root /usr/local/bin/teraflops-backup >> /var/log/teraflops-backup.log 2>&1
EOF

# Fila e agendador do Laravel
cat > /etc/cron.d/teraflops-scheduler <<'EOF'
* * * * * www-data cd /var/www/teraflops/admin && php artisan schedule:run >> /dev/null 2>&1
EOF

say "Pronto"
cat <<TXT

  Estrutura criada. Agora envie os arquivos da sua máquina:

      ./deploy.sh

  Depois confira:

      https://${DOMAIN}            -> landing page
      https://${DOMAIN}/login      -> painel da equipe

  ------------------------------------------------------------------
  O BACKUP SÓ VALE SE SAIR DESTE SERVIDOR.
  O cron guarda 30 dias em ${ROOT}/backups, mas se o Linode sumir,
  o backup some junto. Configure uma cópia externa — Linode Object
  Storage, Backblaze B2 ou um rclone para o Google Drive.
  ------------------------------------------------------------------

TXT
free -h
