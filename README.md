# TeraFlops

Landing page e sistema de gestão para assistência técnica de computadores em
Belo Horizonte.

```
teraflops/
├── site/            Landing page estática (HTML/CSS/JS, sem build)
│   ├── index.html   Página única — todo o CSS embutido, 1 requisição
│   ├── api/         Endpoint do formulário de contato (PHP puro)
│   └── assets/img/  Ícones e imagem de compartilhamento
│
├── admin/           Sistema de gestão (Laravel 12 + Filament 5 + SQLite)
│   ├── bootstrap.sh   Cria o app Laravel na sua máquina (Linux/macOS/WSL)
│   ├── bootstrap.ps1  Idem, no Windows nativo
│   ├── sync.sh        Aplica mudanças de app-files/ no app já criado
│   ├── app-files/     Models, migrations, resources e widgets do projeto
│   └── database/
│       └── schema.sql Esquema completo, comentado — a referência do modelo
│
├── deploy/          Scripts do servidor
│   ├── 01-hardening.sh    Swap, firewall, fail2ban, SSH
│   ├── 02-hestia.sh       Hestia enxuto (sem Apache/MariaDB/ClamAV)
│   ├── 03-app.sh          PHP-FPM, Nginx, SSL, backup
│   ├── 04-email-relay.sh  Envio de e-mail contornando o bloqueio da Linode
│   ├── deploy.sh          Envio do dia a dia (roda na sua máquina)
│   └── nginx-teraflops.conf
│
└── docs/
    ├── DESENVOLVIMENTO.md  Rodar localmente no WSL2 — comece por aqui
    ├── DEPLOY.md           Passo a passo para colocar no ar
    └── CONFIGURAR.md       Placeholders a substituir antes de publicar
```

---

## Arquitetura

**A landing page é estática e o Nginx a serve direto do disco** — nunca passa
pelo PHP. É isso que garante TTFB baixo e nota alta de Core Web Vitals, que o
Google usa como sinal de ranqueamento. O sistema de gestão, que é pesado, roda
atrás de `/sistema` e não afeta a velocidade da página pública em nada.

**O banco é SQLite**, um arquivo só. Para o volume de uma assistência técnica
isso não é um atalho — é a escolha certa: zero processo de banco consumindo
RAM, backup com um comando, e desempenho superior ao MySQL em leitura numa
máquina de 1 vCPU. O modo WAL deixa leitura e escrita acontecerem em paralelo.

**Dinheiro é sempre inteiro em centavos.** `R$ 1.250,90` é gravado como
`125090`. Ponto flutuante não representa decimais exatamente e o financeiro
fecharia com centavos de diferença.

---

## Começando

### 1. Ver a landing page

Não precisa de nada instalado — é só abrir:

```bash
open site/index.html          # macOS
xdg-open site/index.html      # Linux
start site\index.html         # Windows
```

Para testar o formulário de contato, precisa de PHP:

```bash
cd site && php -S localhost:8000
```

### 2. Subir o sistema de gestão

Precisa de **PHP 8.3+** e **Composer**. No Windows, o caminho recomendado é
WSL2 com Ubuntu 24.04 — mesmo sistema e mesmo PHP do servidor. O passo a passo
completo está em **[docs/DESENVOLVIMENTO.md](docs/DESENVOLVIMENTO.md)**.

```bash
cd admin
APP_DIR=~/teraflops-admin ./bootstrap.sh    # WSL/Linux/macOS
.\bootstrap.ps1                              # Windows nativo
```

O script cria o Laravel, instala o Filament, copia os arquivos do projeto,
gera o banco e imprime a senha inicial do administrador. Depois:

```bash
cd ~/teraflops-admin && php artisan serve
```

Acesse <http://localhost:8000/sistema>.

> No WSL, aponte o `APP_DIR` para o filesystem nativo do Linux (`~/...`) e não
> para `/mnt/c`. O código-fonte continua no Windows; só o app gerado, com os
> milhares de arquivos do `vendor/`, vai para o lado Linux — de outro modo cada
> página do painel leva segundos para carregar.

### 3. Publicar

Leia [docs/DEPLOY.md](docs/DEPLOY.md). Antes disso, resolva os placeholders
listados em [docs/CONFIGURAR.md](docs/CONFIGURAR.md).

---

## O que o sistema cobre

| Módulo | Situação |
|---|---|
| Ordens de serviço, com linha do tempo e cálculo de margem | pronto |
| Clientes e equipamentos, com histórico por máquina | pronto |
| Estoque de peças, com livro-razão de movimentos | pronto |
| Fornecedores | pronto |
| Colaboradores e papéis de acesso | pronto |
| Painel com OS atrasadas, caixa do mês e alerta de reposição | pronto |
| Orçamentos (converte em OS) | modelo e tabelas prontos, falta a tela |
| Faturas, pagamentos e fluxo de caixa | modelo e tabelas prontos, falta a tela |
| Contratos de manutenção mensal | modelo e tabelas prontos, falta a tela |
| Agenda de coletas e entregas | modelo e tabelas prontos, falta a tela |
| Relatórios em PDF | a fazer |

As telas que faltam são geradas rápido a partir dos models existentes —
`php artisan make:filament-resource Quote --generate` cria a base, e o
padrão a seguir está em `ServiceOrderResource.php`.

---

## Notas de segurança

- Senha do admin é gerada aleatoriamente no bootstrap e gravada só no `.env`,
  que nunca é versionado nem enviado no deploy.
- O formulário de contato tem honeypot, limite de 3 envios por hora por IP e
  rate limit no Nginx.
- `open_basedir` no pool do PHP-FPM restringe o acesso a arquivos fora do
  diretório da aplicação.
- O Nginx bloqueia `.env`, `.git`, `*.sqlite`, `*.log` e as pastas internas
  do Laravel.
- Todo movimento de estoque passa por `Part::moveStock()`, dentro de uma
  transação, com registro de quem fez e do saldo resultante.

---

## Custo mensal

| Item | Valor |
|---|---|
| Linode Nanode 1 GB | ~US$ 5 (confirme o preço da região São Paulo) |
| Domínio `.com.br` | ~R$ 40/ano |
| E-mail | R$ 0 — hospedado no próprio servidor |
| Relay de envio (Brevo) | R$ 0 até 300 e-mails/dia |
| SSL (Let's Encrypt) | R$ 0 |
