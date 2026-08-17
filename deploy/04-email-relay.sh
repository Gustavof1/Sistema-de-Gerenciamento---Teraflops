#!/usr/bin/env bash
# =====================================================================
#  TeraFlops — passo 4: envio de e-mail via relay
#
#  POR QUE ISTO É NECESSÁRIO
#  -------------------------
#  A Linode bloqueia por padrão as portas 25, 465 e 587 de SAÍDA em
#  todas as contas criadas depois de novembro de 2019. Ou seja: o seu
#  servidor RECEBE e-mail normalmente (entrada na 25 é liberada), mas
#  não consegue ENTREGAR nada para fora.
#
#  Existem dois caminhos:
#
#    A) Abrir um ticket na Linode pedindo o desbloqueio. É gratuito,
#       mas depende de aprovação (contas novas costumam ser negadas) e,
#       mesmo liberado, um IP recém-criado não tem reputação nenhuma —
#       o Gmail manda para o spam durante semanas.
#
#    B) Mandar o correio de saída por um relay que já tem reputação.
#       Continua sendo o SEU servidor, com as SUAS caixas; só a última
#       milha de entrega é terceirizada. É o que este script faz.
#
#  Usamos a Brevo: 300 e-mails/dia no plano gratuito (muito acima do
#  volume de uma assistência técnica) e, o que importa aqui, oferece a
#  porta 2525, que a Linode não bloqueia.
#
#  ANTES DE RODAR:
#    1. Crie a conta em https://www.brevo.com
#    2. Valide o domínio teraflops.com.br lá (eles pedem uns registros
#       DNS — cadastre no registro.br junto com os outros)
#    3. Pegue a chave SMTP em: SMTP & API -> SMTP
#
#      sudo bash 04-email-relay.sh
# =====================================================================
set -euo pipefail

say() { printf '\n\033[1;36m==> %s\033[0m\n' "$1"; }
[ "$(id -u)" -eq 0 ] || { echo "Rode com sudo."; exit 1; }

RELAY_HOST="smtp-relay.brevo.com"
RELAY_PORT="2525"

read -rp  "Login SMTP da Brevo (parece um e-mail): " RELAY_USER
read -rsp "Chave SMTP da Brevo: " RELAY_PASS; echo

[ -n "$RELAY_USER" ] && [ -n "$RELAY_PASS" ] || { echo "Login e chave são obrigatórios."; exit 1; }

# --- Confirma o bloqueio, para não configurar relay à toa ---
say "Testando se a porta 25 de saída está mesmo bloqueada"
if timeout 8 bash -c "cat < /dev/null > /dev/tcp/gmail-smtp-in.l.google.com/25" 2>/dev/null; then
  echo "  A porta 25 de saída está ABERTA nesta conta."
  echo "  Você pode enviar direto, sem relay — mas a reputação do IP novo"
  echo "  ainda vai jogar suas mensagens no spam por um tempo."
  read -rp "  Configurar o relay mesmo assim? (S/n) " go
  [ "$go" != "n" ] || exit 0
else
  echo "  Confirmado: porta 25 de saída bloqueada. O relay é necessário."
fi

# ---------------------------------------------------------------------
#  Exim: roteia tudo que não for domínio local para o relay
# ---------------------------------------------------------------------
say "Configurando o Exim"

CONF=/etc/exim4/exim4.conf.template
[ -f "$CONF" ] || CONF=/etc/exim4/exim.conf
[ -f "$CONF" ] || { echo "Configuração do Exim não encontrada."; exit 1; }

cp "$CONF" "${CONF}.bak.$(date +%Y%m%d%H%M%S)"
echo "  Backup salvo em ${CONF}.bak.*"

# Credenciais fora do arquivo principal, com permissão restrita.
cat > /etc/exim4/relay-password <<EOF
${RELAY_HOST}:${RELAY_USER}:${RELAY_PASS}
EOF
chmod 640 /etc/exim4/relay-password
chown root:Debian-exim /etc/exim4/relay-password 2>/dev/null || chown root:mail /etc/exim4/relay-password

if grep -q 'send_via_relay' "$CONF"; then
  echo "  Relay já configurado. Só atualizei a senha."
else
  python3 - "$CONF" <<'PY'
import sys, re

path = sys.argv[1]
src  = open(path, encoding='utf-8').read()

ROUTER = """
# --- TeraFlops: envio de saída via relay -----------------------------
# A Linode bloqueia 25/465/587 de saída; a porta 2525 passa.
# Este router precisa vir ANTES do dnslookup, senão o Exim tenta
# entregar direto e a mensagem fica presa na fila para sempre.
send_via_relay:
  driver = manualroute
  domains = ! +local_domains
  transport = relay_smtp
  route_list = * RELAY_HOST_PLACEHOLDER::RELAY_PORT_PLACEHOLDER
  no_more
# --------------------------------------------------------------------

"""

TRANSPORT = """
# --- TeraFlops: transporte do relay ---------------------------------
relay_smtp:
  driver = smtp
  port = RELAY_PORT_PLACEHOLDER
  hosts_require_auth = *
  hosts_require_tls = *
# --------------------------------------------------------------------

"""

AUTH = """
# --- TeraFlops: autenticação no relay -------------------------------
relay_login:
  driver = plaintext
  public_name = LOGIN
  client_send = : ${extract{2}{:}{${lookup{$host}nwildlsearch{/etc/exim4/relay-password}{$value}fail}}} \
                : ${extract{3}{:}{${lookup{$host}nwildlsearch{/etc/exim4/relay-password}{$value}fail}}}

relay_plain:
  driver = plaintext
  public_name = PLAIN
  client_send = ^${extract{2}{:}{${lookup{$host}nwildlsearch{/etc/exim4/relay-password}{$value}fail}}}\
^${extract{3}{:}{${lookup{$host}nwildlsearch{/etc/exim4/relay-password}{$value}fail}}}
# --------------------------------------------------------------------

"""

def insert_after(text, marker, block):
    i = text.find(marker)
    if i == -1:
        return None
    j = text.find('\n', i) + 1
    return text[:j] + block + text[j:]

out = src
for marker, block in (
    ('begin routers',        ROUTER),
    ('begin transports',     TRANSPORT),
    ('begin authenticators', AUTH),
):
    res = insert_after(out, marker, block)
    if res is None:
        print(f"AVISO: seção '{marker}' não encontrada — insira o bloco à mão.")
    else:
        out = res

open(path, 'w', encoding='utf-8').write(out)
print("Blocos inseridos na configuração do Exim.")
PY

  sed -i "s/RELAY_HOST_PLACEHOLDER/${RELAY_HOST}/g; s/RELAY_PORT_PLACEHOLDER/${RELAY_PORT}/g" "$CONF"
fi

say "Validando a configuração"
if exim -bV >/dev/null 2>&1; then
  echo "  Sintaxe do Exim OK."
else
  echo "  !! O Exim recusou a configuração. Restaurando o backup."
  cp "$(ls -t ${CONF}.bak.* | head -1)" "$CONF"
  exit 1
fi

systemctl restart exim4 2>/dev/null || systemctl restart exim

say "Testando o roteamento"
exim -bt teste@gmail.com || true

cat <<TXT

  ------------------------------------------------------------------
  FALTA AJUSTAR O DNS no registro.br para o Gmail confiar em você.
  Sem estes três registros a mensagem chega, mas cai no spam:

  SPF   (TXT em @)
        v=spf1 a mx include:spf.brevo.com ~all

  DKIM  (TXT) — dois conjuntos:
        1. o que o Hestia gerou (mail._domainkey)
        2. o que a Brevo pede no painel de validação de domínio

  DMARC (TXT em _dmarc)
        v=DMARC1; p=none; rua=mailto:dmarc@teraflops.com.br

  Comece com p=none. Depois de umas semanas lendo os relatórios,
  aperte para p=quarantine.
  ------------------------------------------------------------------

  TESTE DE VERDADE (faça isso antes de considerar pronto):

    echo "teste" | mail -s "teste teraflops" seu-email@gmail.com

  Depois mande uma mensagem para  check-auth@verifier.port25.com
  e leia a resposta: ela diz se SPF, DKIM e DMARC passaram.

  Acompanhe a fila com:   exim -bp
  Log de erros:           tail -f /var/log/exim4/mainlog

TXT
