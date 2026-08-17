#!/usr/bin/env bash
# =====================================================================
#  TeraFlops — passo 2: instalar o Hestia enxuto
#
#  IMPORTANTE: só rode DEPOIS que o DNS do registro.br já estiver
#  apontando para o IP deste servidor. O Let's Encrypt valida por HTTP
#  e falha se o domínio ainda não resolver.
#
#      ssh teraflops@SEU_IP
#      sudo bash 02-hestia.sh
#
#  Por que estes flags:
#    --apache no      -> só Nginx. Apache atrás de Nginx dobra o consumo
#                        de RAM sem entregar nada que a gente precise.
#    --mysql no       -> o sistema usa SQLite. MariaDB ociosa come
#                        80-150 MB, ou seja, 15% da máquina à toa.
#    --clamav no      -> o ClamAV sozinho passa de 800 MB. Num servidor
#                        de 1 GB ele é a diferença entre funcionar e não.
#    --spamassassin no-> mesma lógica: caro para o que entrega aqui.
#                        O filtro de spam fica por conta do Rspamd leve
#                        ou da própria triagem do Dovecot.
#    --exim/--dovecot -> o correio em si, que é o motivo de usar Hestia.
# =====================================================================
set -euo pipefail

DOMAIN="teraflops.com.br"
HOSTNAME_FQDN="srv.${DOMAIN}"
ADMIN_EMAIL="${1:-}"

say() { printf '\n\033[1;36m==> %s\033[0m\n' "$1"; }
[ "$(id -u)" -eq 0 ] || { echo "Rode com sudo."; exit 1; }

if [ -z "$ADMIN_EMAIL" ]; then
  read -rp "E-mail do administrador (recebe alertas do servidor): " ADMIN_EMAIL
fi

# --- Confere se o DNS já resolve ---
say "Conferindo o DNS"
SERVER_IP=$(curl -4 -s https://ifconfig.me || curl -4 -s https://icanhazip.com)
DNS_IP=$(getent hosts "$DOMAIN" | awk '{print $1}' | head -1 || true)

echo "  IP deste servidor : $SERVER_IP"
echo "  IP no DNS         : ${DNS_IP:-<não resolve ainda>}"

if [ "$DNS_IP" != "$SERVER_IP" ]; then
  echo
  echo "  !! O domínio ainda não aponta para este servidor."
  echo "  !! Ajuste o DNS no registro.br e espere propagar (pode levar horas)."
  read -rp "  Continuar mesmo assim? O SSL vai falhar. (s/N) " go
  [ "$go" = "s" ] || exit 1
fi

# --- Baixa o instalador ---
say "Baixando o instalador do Hestia"
cd /root
wget -q https://raw.githubusercontent.com/hestiacp/hestiacp/release/install/hst-install.sh -O hst-install.sh
chmod +x hst-install.sh

# Os nomes dos flags mudam entre versões do Hestia.
# Confira com './hst-install.sh -h' se algum for recusado.
say "Flags disponíveis nesta versão (confira antes de seguir)"
bash hst-install.sh -h 2>&1 | head -50 || true

cat <<TXT

  Vou instalar com esta configuração:

    Nginx + PHP-FPM ....... sim
    Apache ................ NÃO   (economia de ~120 MB)
    MariaDB ............... NÃO   (o sistema usa SQLite)
    PostgreSQL ............ NÃO
    Exim + Dovecot ........ sim   (o correio @${DOMAIN})
    ClamAV ................ NÃO   (sozinho passa de 800 MB)
    SpamAssassin .......... NÃO   (caro demais para 1 GB)
    Firewall + fail2ban ... sim
    DNS (bind) ............ NÃO   (o DNS fica no registro.br)

TXT
read -rp "  Prosseguir? (s/N) " go
[ "$go" = "s" ] || exit 1

say "Instalando o Hestia — isso demora de 10 a 20 minutos"
bash hst-install.sh \
  --apache no \
  --phpfpm yes \
  --multiphp no \
  --named no \
  --mysql no \
  --postgresql no \
  --exim yes \
  --dovecot yes \
  --sieve yes \
  --clamav no \
  --spamassassin no \
  --vsftpd no \
  --proftpd no \
  --iptables yes \
  --fail2ban yes \
  --quota no \
  --api yes \
  --interactive no \
  --hostname "$HOSTNAME_FQDN" \
  --email "$ADMIN_EMAIL" \
  --lang pt-br \
  --force

say "Instalação do Hestia concluída"
cat <<TXT

  Painel:  https://${HOSTNAME_FQDN}:8083
           (ou https://${SERVER_IP}:8083 enquanto o DNS não propaga)

  Usuário e senha do admin foram exibidos acima E enviados para
  ${ADMIN_EMAIL}. Anote agora.

  ------------------------------------------------------------------
  PRÓXIMOS PASSOS, no painel do Hestia:

  1. Web  -> Add Web Domain -> ${DOMAIN}
             marque "Enable SSL" e "Use Let's Encrypt"
             marque "Enable additional FTP" NÃO

  2. Mail -> Add Mail Domain -> ${DOMAIN}
             marque "DKIM" (o Hestia gera a chave sozinho)
             depois crie as contas: contato@, financeiro@, seu-nome@

  3. Copie a chave DKIM que o Hestia gerou e cadastre no registro.br.
     Ela aparece em Mail -> ${DOMAIN} -> ícone de informação.

  4. Rode o 03-app.sh para publicar o site e o sistema.

  5. Rode o 04-email-relay.sh para configurar o envio via Brevo
     (obrigatório: a Linode bloqueia as portas 25/465/587 de saída).
  ------------------------------------------------------------------

TXT
free -h
