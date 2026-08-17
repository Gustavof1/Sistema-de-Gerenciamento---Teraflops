# Rodando o sistema localmente (WSL2)

Você desenvolve no mesmo Ubuntu 24.04 que roda no Linode, com o mesmo PHP 8.3.
"Funciona aqui mas quebra no servidor" praticamente deixa de existir.

Tempo total: uns 30 minutos, quase todos esperando download.

---

## 1. Instalar o WSL2

### Se você já usa WSL

Veja primeiro o que existe na máquina. No **PowerShell**:

```powershell
wsl -l -v
```

Se aparecer só `Ubuntu` (sem número), provavelmente é uma versão antiga.
Confirme dentro dela:

```bash
lsb_release -a
```

**A versão do Ubuntu determina qual PHP existe.** Não dá para instalar
`php8.3-cli` numa 20.04: o pacote não existe no repositório dela.

| Ubuntu | PHP nativo |
|---|---|
| 20.04 (focal) | 7.4 |
| 22.04 (jammy) | 8.1 |
| **24.04 (noble)** | **8.3** ← o do servidor |

Se a sua não for a 24.04, você tem três caminhos. Todos funcionam; mudam o
quanto você mexe na distribuição que já usa.

### A) Instalar a 24.04 ao lado (paridade total)

As duas distribuições convivem sem conflito, e a antiga fica intocada com o
Docker, o CUDA e o resto. Siga a seção "Instalar" logo abaixo.

### B) Docker — nada é instalado na distribuição

Se você já tem Docker (bem provável, se usa essa distribuição para trabalhar),
o PHP 8.3 roda dentro do contêiner e o host não muda em nada:

```bash
cd /mnt/c/Users/Gustavo/Desktop/teraflops/admin
chmod +x dev
./dev build          # uma vez só
./dev bootstrap      # cria o app em ~/teraflops-admin
./dev serve          # http://localhost:8000/sistema
```

Depois: `./dev artisan ...`, `./dev composer ...`, `./dev sync`.
O app é criado em `~/teraflops-admin` — dentro do filesystem do Linux, nunca
em `/mnt/c`, senão o bind mount deixa tudo lento demais.

### C) PPA do ondrej na 20.04

Funciona, com duas ressalvas honestas: o PPA declara suporte apenas às versões
do Ubuntu ainda em suporte padrão, e a 20.04 entrou em ESM em abril de 2025 —
os pacotes do PHP 8.3 para focal seguem no arquivo, mas não recebem mais
correções novas. Para uma máquina de desenvolvimento local isso é aceitável.

```bash
sudo add-apt-repository -y ppa:ondrej/php
sudo apt update
sudo apt install -y php8.3-cli php8.3-sqlite3 php8.3-mbstring php8.3-xml \
  php8.3-curl php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath php8.3-opcache \
  sqlite3 unzip git rsync
```

**Não troque o PHP padrão do sistema.** Se algo na sua distribuição depende do
7.4, mudar o `update-alternatives` pode quebrar. Em vez disso, aponte o binário
explicitamente:

```bash
PHP_BIN=php8.3 APP_DIR=~/teraflops-admin ./bootstrap.sh
```

O `bootstrap.sh` grava essa escolha em `.php-bin`, e o `sync.sh` passa a usar o
mesmo binário sozinho. Seu `php` continua sendo o 7.4 para todo o resto.

Para rodar o servidor, use o mesmo binário:

```bash
cd ~/teraflops-admin && php8.3 artisan serve
```

### Instalar

No **PowerShell como administrador**:

```powershell
wsl --install -d Ubuntu-24.04
```

> Se der "Invalid distribution name", veja os nomes exatos disponíveis com
> `wsl --list --online`.

Reinicie se ele pedir. Na primeira abertura ele pede um usuário e senha do
Linux — **não precisa ser igual ao do Windows**. Anote a senha: ela é pedida a
cada `sudo`.

### Entrar na distribuição certa

Este é o passo que passa despercebido. `wsl` sem argumento abre a distribuição
**padrão**, que continua sendo a antiga. Para abrir a nova:

```powershell
wsl -d Ubuntu-24.04
```

Confirme, já dentro dela:

```bash
lsb_release -a      # deve dizer 24.04 / noble
```

Se quiser que ela vire a padrão (só faça isso se não atrapalhar seus outros
fluxos):

```powershell
wsl --set-default Ubuntu-24.04
```

Confira também que está em WSL 2:

```powershell
wsl -l -v           # a coluna VERSION precisa ser 2
```

---

## 2. Instalar PHP, Composer e SQLite

Daqui em diante, tudo dentro do **terminal do Ubuntu**.

```bash
sudo apt update && sudo apt upgrade -y

# PHP 8.3 é o padrão do Ubuntu 24.04 — o mesmo do servidor.
# Não instale PPA de terceiros: a graça aqui é a paridade com produção.
sudo apt install -y \
  php8.3-cli php8.3-sqlite3 php8.3-mbstring php8.3-xml php8.3-curl \
  php8.3-zip php8.3-gd php8.3-intl php8.3-bcmath php8.3-opcache \
  sqlite3 unzip git rsync
```

Composer:

```bash
curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
sudo php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
rm /tmp/composer-setup.php
```

Confira:

```bash
php -v          # PHP 8.3.x
composer -V     # Composer 2.x
php -m | grep -E 'sqlite|mbstring|curl'
```

---

## 3. Criar o app

O projeto está no Windows, e o WSL enxerga isso em `/mnt/c/...`.

> **O detalhe que mais importa aqui.** Rodar Laravel de dentro de `/mnt/c` é de
> 5 a 10 vezes mais lento — cada leitura de arquivo atravessa a ponte entre
> Windows e Linux, e o Filament toca milhares de arquivos por requisição. O
> `composer install` pode levar 10 minutos em vez de 1, e cada página do painel
> demora segundos.
>
> Por isso o app gerado (com o `vendor/`) vai para o filesystem nativo do Linux.
> **O código-fonte continua no Windows**, onde você edita e onde eu trabalho.

```bash
cd /mnt/c/Users/Gustavo/Desktop/teraflops/admin
chmod +x bootstrap.sh sync.sh
APP_DIR=~/teraflops-admin ./bootstrap.sh
```

O script confere os pré-requisitos, baixa o Laravel 12, instala o Filament 5,
copia os models/migrations/resources, cria o banco SQLite e imprime a **senha
inicial do administrador**. Anote — ela só existe no `.env`.

---

## 4. Subir

```bash
cd ~/teraflops-admin
php artisan serve
```

Abra no navegador **do Windows** (o WSL2 encaminha a porta sozinho):

```
http://localhost:8000/sistema
```

Entre com `admin@teraflops.com.br` e a senha que apareceu no passo 3.

---

## 5. Confirmar que funciona

O sistema começa vazio, então vale seguir este roteiro — ele exercita as
partes que têm lógica de verdade, não só formulário:

1. **Colaboradores → Novo** — crie um técnico. Confirme que a senha exige 10
   caracteres.
2. **Fornecedores → Novo** — cadastre um qualquer.
3. **Estoque → Nova peça** — crie uma memória, custo R$ 210, venda R$ 329,
   estoque inicial 2, mínimo 3.
   → A coluna *Margem* deve mostrar **36,2%**, e o saldo deve ficar
   **amarelo** (abaixo do mínimo). Um badge de alerta aparece no menu lateral.
4. **Estoque → botão Movimentar** — dê entrada de 5 unidades.
   → Saldo vai para 7 e a cor muda para verde. Tente uma saída de 100:
   deve **recusar** com "Estoque insuficiente".
5. **Clientes → Novo** — cadastre um cliente e, na seção Equipamentos,
   adicione um notebook.
6. **Ordens de serviço → Nova OS** — escolha o cliente.
   → O campo Equipamento deve carregar só os equipamentos dele.
   Adicione um item do tipo *Peça* e selecione a memória: descrição, preço e
   custo devem **preencher sozinhos**. Adicione um item *Mão de obra* de
   R$ 150. Salve.
   → O total da OS deve ficar **R$ 479,00**, e o número **OS-2026-0001**.
7. **Edite a OS e mude o status** para *Pronta para retirada*.
   → Reabra: a linha do tempo deve ter registrado a mudança sozinha, com
   data e autor.
8. Coloque o **prazo prometido** para ontem e salve.
   → Na listagem, a data fica **vermelha** com "Atrasada", e o painel passa a
   mostrar a OS no bloco "Precisa de atenção".

Se os oito passos se comportarem assim, a camada de regra de negócio está
funcionando — que é a parte que realmente importa.

---

## 6. Ciclo de trabalho

Sempre que eu alterar algo em `admin/app-files/`:

```bash
cd /mnt/c/Users/Gustavo/Desktop/teraflops/admin
./sync.sh
```

Ele copia os arquivos, roda as migrations pendentes e limpa os caches.

```bash
./sync.sh              # copia + migrations novas (não apaga nada)
./sync.sh --fresh      # recria o banco do zero, com seed (APAGA TUDO)
```

### Onde editar o quê

| O quê | Onde | Observação |
|---|---|---|
| Models, migrations, telas | `admin/app-files/` no Windows | é o que eu edito; rode `sync.sh` depois |
| Ajustes rápidos de teste | `~/teraflops-admin/` no WSL | **o `sync.sh` sobrescreve.** Copie de volta para `app-files/` o que quiser manter |
| Landing page | `site/index.html` | é só abrir no navegador, não precisa de servidor |

---

## Editor

Se usa VS Code, instale a extensão **WSL** e abra o projeto assim:

```bash
cd ~/teraflops-admin && code .
```

O VS Code roda o servidor de linguagem dentro do Linux — autocomplete e
navegação de código funcionam de verdade, coisa que não acontece editando
`/mnt/c` de fora.

---

## Problemas comuns

| Sintoma | Causa e solução |
|---|---|
| `Unable to locate package php8.3-cli` | Você está numa Ubuntu anterior à 24.04. Rode `lsb_release -a` e escolha uma das opções A, B ou C do passo 1 |
| Instalei o 8.3 pelo PPA mas `php -v` mostra 7.4 | Correto e esperado. Use `PHP_BIN=php8.3` em vez de trocar o padrão do sistema |
| `./dev` diz que o daemon não responde | Abra o Docker Desktop e ligue a integração desta distribuição, ou `sudo service docker start` |
| Instalei a 24.04 mas continua PHP 7.4 | Você abriu a distribuição antiga. Use `wsl -d Ubuntu-24.04` |
| `could not find driver` | Falta o SQLite: `sudo apt install php8.3-sqlite3` |
| Tudo lentíssimo | O app foi criado em `/mnt/c`. Refaça com `APP_DIR=~/teraflops-admin` |
| `Permission denied` ao rodar o script | `chmod +x bootstrap.sh sync.sh` |
| `localhost:8000` não abre no Windows | `wsl --shutdown` no PowerShell e abra o Ubuntu de novo |
| Página em branco, sem erro | `tail -f ~/teraflops-admin/storage/logs/laravel.log` |
| Mudei um arquivo e nada mudou | Faltou `./sync.sh`, ou o cache: `php artisan optimize:clear` |
| Esqueci a senha do admin | `grep ADMIN_INITIAL_PASSWORD ~/teraflops-admin/.env` |
| `composer` sem memória | `COMPOSER_MEMORY_LIMIT=-1 composer install` |

### Resetar tudo e começar de novo

```bash
rm -rf ~/teraflops-admin
rm -f /mnt/c/Users/Gustavo/Desktop/teraflops/admin/.app-path
cd /mnt/c/Users/Gustavo/Desktop/teraflops/admin
APP_DIR=~/teraflops-admin ./bootstrap.sh
```

---

## Antes de mandar para produção

O `.env` local tem `APP_DEBUG=true`, que mostra o rastro completo do erro na
tela — ótimo aqui, **perigoso no servidor**, porque expõe caminhos e trechos de
configuração para quem visitar a página. O `deploy.sh` nunca envia o `.env`
justamente por isso; o do servidor é criado separado, com `APP_DEBUG=false` e
`APP_ENV=production`.
