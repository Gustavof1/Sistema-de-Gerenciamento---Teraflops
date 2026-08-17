#!/usr/bin/env bash
# =====================================================================
#  TeraFlops — passo 1: preparar o Linode recém-criado
#
#  Rode como root, logo depois de criar o Nanode (Ubuntu 24.04 LTS).
#  Faz: swap, firewall, fail2ban, usuário sem root, timezone, tuning
#  de memória para 1 GB de RAM.
#
#      ssh root@SEU_IP
#      bash 01-hardening.sh seunome
# =====================================================================
set -euo pipefail

DEPLOY_USER="${1:-teraflops}"
HOSTNAME_FQDN="${2:-srv.teraflops.com.br}"

say() { printf '\n\033[1;36m==> %s\033[0m\n' "$1"; }
[ "$(id -u)" -eq 0 ] || { echo "Rode como root."; exit 1; }

say "Atualizando o sistema"
export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get upgrade -y -q
apt-get install -y -q curl wget git unzip ufw fail2ban htop ca-certificates \
                      software-properties-common unattended-upgrades

say "Fuso horário e hostname"
timedatectl set-timezone America/Sao_Paulo
hostnamectl set-hostname "$HOSTNAME_FQDN"
grep -q "$HOSTNAME_FQDN" /etc/hosts || echo "127.0.1.1 $HOSTNAME_FQDN ${HOSTNAME_FQDN%%.*}" >> /etc/hosts

# ---------------------------------------------------------------------
#  SWAP — inegociável num servidor de 1 GB.
#  Sem swap, o PHP-FPM sob carga leva OOM kill e o site cai. Com 2 GB
#  de swap o pico é absorvido; como o disco é SSD NVMe, a lentidão
#  momentânea é preferível ao processo morto.
# ---------------------------------------------------------------------
if ! swapon --show | grep -q '/swapfile'; then
  say "Criando 2 GB de swap"
  fallocate -l 2G /swapfile || dd if=/dev/zero of=/swapfile bs=1M count=2048
  chmod 600 /swapfile
  mkswap /swapfile
  swapon /swapfile
  echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

say "Ajustando parâmetros de memória para 1 GB"
cat > /etc/sysctl.d/99-teraflops.conf <<'SYSCTL'
# Só usa swap quando realmente precisa (padrão 60 é agressivo demais aqui)
vm.swappiness = 10
vm.vfs_cache_pressure = 50
# Mais conexões pendentes antes de recusar
net.core.somaxconn = 1024
net.ipv4.tcp_max_syn_backlog = 2048
# Fecha conexões mortas mais rápido, libera memória
net.ipv4.tcp_fin_timeout = 20
net.ipv4.tcp_keepalive_time = 300
SYSCTL
sysctl -p /etc/sysctl.d/99-teraflops.conf >/dev/null

# ---------------------------------------------------------------------
#  Usuário de trabalho
# ---------------------------------------------------------------------
if ! id "$DEPLOY_USER" &>/dev/null; then
  say "Criando o usuário $DEPLOY_USER"
  adduser --disabled-password --gecos "" "$DEPLOY_USER"
  usermod -aG sudo "$DEPLOY_USER"

  # Copia a chave SSH que você já usou para entrar como root
  if [ -f /root/.ssh/authorized_keys ]; then
    mkdir -p "/home/$DEPLOY_USER/.ssh"
    cp /root/.ssh/authorized_keys "/home/$DEPLOY_USER/.ssh/"
    chown -R "$DEPLOY_USER:$DEPLOY_USER" "/home/$DEPLOY_USER/.ssh"
    chmod 700 "/home/$DEPLOY_USER/.ssh"
    chmod 600 "/home/$DEPLOY_USER/.ssh/authorized_keys"
    echo "Chave SSH copiada para $DEPLOY_USER."
  else
    echo "!! Nenhuma chave em /root/.ssh/authorized_keys."
    echo "!! Cadastre a sua chave antes de desativar o login por senha."
  fi
fi

# ---------------------------------------------------------------------
#  SSH
# ---------------------------------------------------------------------
say "Endurecendo o SSH"
cat > /etc/ssh/sshd_config.d/99-teraflops.conf <<'SSHD'
PermitRootLogin no
PasswordAuthentication no
KbdInteractiveAuthentication no
MaxAuthTries 3
X11Forwarding no
ClientAliveInterval 300
ClientAliveCountMax 2
SSHD
echo
echo "  ATENÇÃO: login por senha e acesso root via SSH foram desativados."
echo "  ANTES de reiniciar o SSH, abra OUTRO terminal e confirme que"
echo "  'ssh $DEPLOY_USER@IP' funciona com a sua chave."
echo
read -rp "  Confirma que o acesso com chave está funcionando? (digite SIM) " ok
if [ "$ok" = "SIM" ]; then
  systemctl restart ssh
  echo "  SSH reiniciado."
else
  echo "  Pulei o restart. Rode 'systemctl restart ssh' quando confirmar."
fi

# ---------------------------------------------------------------------
#  Firewall
# ---------------------------------------------------------------------
say "Configurando o firewall"
ufw default deny incoming
ufw default allow outgoing
ufw allow 22/tcp    comment 'SSH'
ufw allow 80/tcp    comment 'HTTP'
ufw allow 443/tcp   comment 'HTTPS'
# --- Portas de e-mail (só se for hospedar o correio aqui) ---
ufw allow 25/tcp    comment 'SMTP entrada'
ufw allow 465/tcp   comment 'SMTPS'
ufw allow 587/tcp   comment 'Submission'
ufw allow 993/tcp   comment 'IMAPS'
# Painel do Hestia — remova se não for usar
ufw allow 8083/tcp  comment 'Hestia'
ufw --force enable
ufw status numbered

say "Ativando fail2ban"
cat > /etc/fail2ban/jail.local <<'F2B'
[DEFAULT]
bantime  = 1h
findtime = 10m
maxretry = 5
backend  = systemd

[sshd]
enabled = true
maxretry = 3
bantime  = 6h
F2B
systemctl enable --now fail2ban

say "Ligando atualizações de segurança automáticas"
dpkg-reconfigure -f noninteractive unattended-upgrades

say "Pronto"
cat <<TXT

  Servidor preparado. Confira:

    free -h            (deve mostrar 2 GB de swap)
    ufw status
    fail2ban-client status sshd

  Próximo passo: apontar o DNS no registro.br (docs/DEPLOY.md),
  esperar propagar, e só então instalar o Hestia (02-hestia.sh).
  O Let's Encrypt precisa do DNS já resolvendo para emitir o certificado.

TXT
