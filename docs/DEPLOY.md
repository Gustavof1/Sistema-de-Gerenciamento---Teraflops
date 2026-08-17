# Colocando a TeraFlops no ar

Ordem importa. O passo 4 (SSL) falha se o passo 2 (DNS) não estiver pronto,
e o passo 2 leva horas para propagar — então comece por ele e vá fazendo o
resto enquanto espera.

---

## 1. Criar o Linode

No painel da Linode, **Create → Linode**:

| Campo | Valor | Por quê |
|---|---|---|
| Distribuição | **Ubuntu 24.04 LTS** | LTS tem suporte até 2029. Não use versão não-LTS num servidor de produção. |
| Região | **São Paulo (br-gru)** | Seus clientes estão em BH. De São Paulo o ping é ~10 ms; de Newark, ~120 ms. Isso entra direto no TTFB, que o Google mede como fator de ranqueamento. Confirme o preço da região antes — regiões fora dos EUA às vezes custam mais que o Nanode padrão. |
| Plano | **Nanode 1 GB** | 1 vCPU, 1 GB RAM, 25 GB SSD. |
| Root password | senha longa e única | Você vai desativar o login por senha logo em seguida, mas ela ainda protege o console LISH. |
| SSH Key | **adicione a sua** | Sem isso o passo de endurecimento te tranca para fora. |

Depois de criar, anote o **IP público** (aba Network).

> **Reverse DNS.** Ainda na aba Network, edite o RDNS do IP para `srv.teraflops.com.br`.
> Servidor de e-mail sem rDNS batendo com o hostname é rejeitado de cara por
> muitos destinatários. Você só consegue salvar depois que o DNS do passo 2
> estiver propagado — deixe anotado para voltar aqui.

---

## 2. DNS no registro.br

Entre em [registro.br](https://registro.br) → seu domínio → **Editar zona DNS**.

Substitua `SEU_IP` pelo IP do Linode em todos os registros:

```
; --- Site ---
@       A       SEU_IP
www     A       SEU_IP

; --- Servidor (usado pelo rDNS e pelo painel do Hestia) ---
srv     A       SEU_IP

; --- E-mail ---
mail    A       SEU_IP
@       MX  10  mail.teraflops.com.br.

; --- Autenticação do e-mail: sem isto tudo cai no spam ---
@       TXT     "v=spf1 a mx include:spf.brevo.com ~all"
_dmarc  TXT     "v=DMARC1; p=none; rua=mailto:dmarc@teraflops.com.br"
```

Faltam dois registros DKIM, que só existem depois de instalar o Hestia e criar
a conta na Brevo. Volte aqui e adicione:

- `mail._domainkey TXT "..."` — o Hestia gera. Fica em **Mail → teraflops.com.br → ícone (i)**.
- o par que a Brevo pedir na tela de validação de domínio.

**Propagação.** O registro.br costuma levar de 30 minutos a algumas horas.
Acompanhe com:

```bash
dig +short teraflops.com.br
dig +short MX teraflops.com.br
```

Só siga para o passo 4 quando o primeiro comando devolver o IP do seu Linode.

---

## 3. Preparar o servidor

```bash
ssh root@SEU_IP

# envie o script (de outro terminal, na sua máquina):
scp deploy/01-hardening.sh root@SEU_IP:/root/

# de volta no servidor:
bash 01-hardening.sh gustavo
```

O script cria 2 GB de swap, ajusta os parâmetros de memória para 1 GB, cria o
seu usuário, desativa login por senha e root via SSH, sobe o firewall e o
fail2ban.

> Ele vai pedir uma confirmação antes de reiniciar o SSH. **Abra outro terminal
> e teste `ssh gustavo@SEU_IP` antes de digitar SIM.** Se a chave não estiver
> funcionando e você confirmar, perde o acesso (recuperável pelo console LISH
> da Linode, mas é chato).

Ao final, confira:

```bash
free -h                       # deve mostrar 2 GB de swap
ufw status
fail2ban-client status sshd
```

---

## 4. Instalar o Hestia

Só depois que `dig +short teraflops.com.br` devolver o IP certo.

```bash
scp deploy/02-hestia.sh gustavo@SEU_IP:~
ssh gustavo@SEU_IP
sudo bash 02-hestia.sh seu-email@gmail.com
```

Leva de 10 a 20 minutos. Instala Nginx, PHP-FPM, Exim, Dovecot e o painel —
**sem** Apache, MariaDB, ClamAV e SpamAssassin, que juntos passariam de 1 GB.

Anote o usuário e senha do painel que aparecem no final.

### No painel (`https://srv.teraflops.com.br:8083`)

1. **Web → Add Web Domain** → `teraflops.com.br`
   marque *Enable SSL* e *Use Lets Encrypt*
2. **Mail → Add Mail Domain** → `teraflops.com.br`
   marque *DKIM*
3. Crie as contas: `contato@`, `financeiro@`, `seunome@`
4. Copie a chave DKIM e cadastre no registro.br (volte ao passo 2)

---

## 5. Publicar o site e o sistema

```bash
scp deploy/03-app.sh deploy/nginx-teraflops.conf gustavo@SEU_IP:~
ssh gustavo@SEU_IP
sudo bash 03-app.sh
```

Depois, **na sua máquina**, edite `deploy/deploy.sh` (primeiras linhas:
`SERVER_USER` e `SERVER_HOST`) e rode:

```bash
cd deploy
./deploy.sh --dry-run     # confira o que vai ser enviado
./deploy.sh
```

---

## 6. E-mail de saída

Este é o passo que costuma pegar as pessoas de surpresa.

**A Linode bloqueia as portas 25, 465 e 587 de saída** em todas as contas
criadas depois de novembro de 2019. O seu servidor *recebe* e-mail sem
problema — entrada na porta 25 é liberada — mas não consegue *entregar* nada.

Dois caminhos:

**A) Pedir desbloqueio à Linode.** Abra um ticket informando que o rDNS e os
registros DNS já estão configurados e que suas práticas seguem a CAN-SPAM.
É gratuito. Contas novas costumam ser negadas; contas com 3+ meses de
pagamento em dia têm boa chance. E mesmo liberado, um IP recém-criado não tem
reputação nenhuma — o Gmail vai mandar tudo para o spam por algumas semanas.

**B) Usar um relay (recomendado).** As caixas continuam no seu servidor; só a
entrega final sai por um provedor que já tem reputação. A Brevo dá 300
e-mails/dia de graça e oferece a **porta 2525**, que a Linode não bloqueia —
mais que suficiente para uma assistência técnica.

```bash
sudo bash 04-email-relay.sh
```

### Testar de verdade

Não confie no "parece que funcionou". Mande uma mensagem para
`check-auth@verifier.port25.com`: a resposta automática diz, item por item,
se SPF, DKIM e DMARC passaram.

```bash
echo "teste" | mail -s "teste" check-auth@verifier.port25.com
exim -bp                          # fila (deve estar vazia)
tail -f /var/log/exim4/mainlog    # erros
```

Depois que os relatórios DMARC estiverem limpos por algumas semanas, aperte a
política de `p=none` para `p=quarantine` no registro.br.

---

## 7. Google Search Console

Publicado o site, registre-o — sem isso o Google leva muito mais tempo para
descobrir as páginas.

1. [search.google.com/search-console](https://search.google.com/search-console)
   → adicionar propriedade → **Prefixo do URL** → `https://teraflops.com.br`
2. Verificação por **registro DNS TXT** (é o método mais estável; cadastre no
   registro.br)
3. **Sitemaps** → enviar `https://teraflops.com.br/sitemap.xml`
4. **Inspeção de URL** → cole a home → *Solicitar indexação*

### Google Meu Negócio

Para uma assistência técnica local isto pesa mais que o site em si — é o que
coloca a TeraFlops no mapa e no bloco de resultados locais.

- Cadastre em [business.google.com](https://business.google.com)
- **Nome, endereço e telefone precisam ser idênticos** aos do site, caractere
  por caractere. "Rua X, 123" no site e "R. X, 123" no perfil já conta como
  divergência e enfraquece o sinal.
- Categoria principal: *Serviço de reparo de computadores*
- Peça avaliação a todo cliente satisfeito. É o fator que mais move o ranking
  local, mais que qualquer coisa que se faça no HTML.

---

## Manutenção

```bash
# Atualizar o site/sistema (na sua máquina)
cd deploy && ./deploy.sh

# Ver consumo de memória
free -h && ps aux --sort=-%mem | head -8

# Backup manual
sudo /usr/local/bin/teraflops-backup

# Renovação do SSL (o certbot já faz sozinho; para testar)
sudo certbot renew --dry-run

# Atualizar o sistema operacional
sudo apt update && sudo apt upgrade -y
```

### O backup precisa sair do servidor

O cron guarda 30 dias em `/var/www/teraflops/backups`. Se o Linode for
apagado ou corromper o disco, o backup vai junto. Configure uma cópia externa —
Linode Object Storage, Backblaze B2, ou `rclone` para o Google Drive. Um
backup que mora no mesmo disco que o original não é backup.

---

## Se algo der errado

| Sintoma | Onde olhar |
|---|---|
| Site fora do ar | `sudo nginx -t` e `sudo systemctl status nginx` |
| Erro 502 | `sudo systemctl status php8.3-fpm` e `/var/log/php-teraflops.log` |
| Erro 500 no sistema | `admin/storage/logs/laravel.log` |
| E-mail não sai | `exim -bp` e `/var/log/exim4/mainlog` |
| Tudo lento | `free -h` — se a swap estiver cheia, é hora dos 2 GB |
| SSL expirado | `sudo certbot renew --force-renewal` |
| Sem acesso SSH | Console **LISH** no painel da Linode |

### Quando migrar para 2 GB

Fique de olho em `free -h`. Se a swap passar de ~500 MB usados no dia a dia,
o servidor está trocando página com disco constantemente e tudo fica lento.
O upgrade na Linode é um reboot de dois minutos, sem reinstalar nada.
