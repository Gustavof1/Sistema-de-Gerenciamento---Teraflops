-- =====================================================================
--  TERAFLOPS — Esquema do sistema de gestão (SQLite)
-- =====================================================================
--  Convenções adotadas em todo o esquema:
--
--  DINHEIRO  -> INTEGER em centavos. Nunca use REAL para dinheiro:
--               0.1 + 0.2 != 0.3 em ponto flutuante e o financeiro
--               fecha errado. R$ 1.250,90 é gravado como 125090.
--
--  DATAS     -> TEXT no formato ISO-8601 'YYYY-MM-DD HH:MM:SS' (UTC).
--               É o formato que o SQLite ordena e compara corretamente
--               e o que o Laravel grava por padrão.
--
--  BOOLEANOS -> INTEGER 0/1.
--
--  EXCLUSÃO  -> soft delete via deleted_at. Nada de dado fiscal ou
--               histórico de OS some do banco.
--
--  Este arquivo é a referência do modelo. Em produção quem cria as
--  tabelas são as migrations do Laravel (admin/app-files/migrations),
--  que espelham exatamente o que está aqui.
-- =====================================================================

PRAGMA foreign_keys = ON;
PRAGMA journal_mode = WAL;          -- leitura não trava escrita
PRAGMA synchronous = NORMAL;        -- seguro com WAL, bem mais rápido


-- =====================================================================
--  1. EQUIPE E ACESSO
-- =====================================================================

CREATE TABLE users (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    name              TEXT    NOT NULL,
    email             TEXT    NOT NULL UNIQUE,
    email_verified_at TEXT,
    password          TEXT    NOT NULL,          -- hash bcrypt/argon2
    role              TEXT    NOT NULL DEFAULT 'tecnico'
                              CHECK (role IN ('admin','gerente','tecnico','atendimento','financeiro')),
    phone             TEXT,
    document          TEXT,                      -- CPF do colaborador
    hourly_rate_cents INTEGER NOT NULL DEFAULT 0,-- custo/hora p/ relatório de rentabilidade
    is_active         INTEGER NOT NULL DEFAULT 1,
    last_login_at     TEXT,
    remember_token    TEXT,
    created_at        TEXT,
    updated_at        TEXT,
    deleted_at        TEXT
);
CREATE INDEX idx_users_role   ON users(role);
CREATE INDEX idx_users_active ON users(is_active);


-- =====================================================================
--  2. CLIENTES E EQUIPAMENTOS
-- =====================================================================

CREATE TABLE clients (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    type           TEXT NOT NULL DEFAULT 'pf' CHECK (type IN ('pf','pj')),
    name           TEXT NOT NULL,                    -- nome ou razão social
    trade_name     TEXT,                             -- nome fantasia (PJ)
    document       TEXT,                             -- CPF ou CNPJ, só dígitos
    state_registration TEXT,                         -- inscrição estadual (PJ)
    email          TEXT,
    phone          TEXT,
    whatsapp       TEXT,
    -- endereço
    zip_code       TEXT,
    street         TEXT,
    number         TEXT,
    complement     TEXT,
    district       TEXT,                             -- bairro
    city           TEXT NOT NULL DEFAULT 'Belo Horizonte',
    state          TEXT NOT NULL DEFAULT 'MG',
    -- relacionamento
    source         TEXT,                             -- como chegou: site, indicação, Google...
    notes          TEXT,
    is_active      INTEGER NOT NULL DEFAULT 1,
    created_at     TEXT,
    updated_at     TEXT,
    deleted_at     TEXT
);
CREATE UNIQUE INDEX idx_clients_document ON clients(document) WHERE document IS NOT NULL AND deleted_at IS NULL;
CREATE INDEX idx_clients_name    ON clients(name);
CREATE INDEX idx_clients_phone   ON clients(phone);
CREATE INDEX idx_clients_city    ON clients(city, district);


-- Equipamentos do cliente. Um cliente traz o mesmo notebook várias
-- vezes — guardar o equipamento separado dá histórico por máquina.
CREATE TABLE equipments (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    client_id      INTEGER NOT NULL REFERENCES clients(id) ON DELETE RESTRICT,
    type           TEXT NOT NULL DEFAULT 'desktop'
                        CHECK (type IN ('desktop','notebook','all_in_one','monitor','impressora','servidor','console','outro')),
    brand          TEXT,
    model          TEXT,
    serial_number  TEXT,
    specs          TEXT,                             -- CPU/GPU/RAM/armazenamento em texto livre
    accessories    TEXT,                             -- o que veio junto: fonte, mochila, mouse
    condition_notes TEXT,                            -- avarias visíveis na entrada (protege dos dois lados)
    notes          TEXT,
    created_at     TEXT,
    updated_at     TEXT,
    deleted_at     TEXT
);
CREATE INDEX idx_equip_client ON equipments(client_id);
CREATE INDEX idx_equip_serial ON equipments(serial_number);


-- =====================================================================
--  3. FORNECEDORES, PEÇAS E ESTOQUE
-- =====================================================================

CREATE TABLE suppliers (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    name        TEXT NOT NULL,
    document    TEXT,                                -- CNPJ
    contact_name TEXT,
    email       TEXT,
    phone       TEXT,
    website     TEXT,
    lead_time_days INTEGER,                          -- prazo médio de entrega
    notes       TEXT,
    is_active   INTEGER NOT NULL DEFAULT 1,
    created_at  TEXT,
    updated_at  TEXT,
    deleted_at  TEXT
);
CREATE INDEX idx_suppliers_name ON suppliers(name);


CREATE TABLE part_categories (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    name        TEXT NOT NULL UNIQUE,                -- Placa de vídeo, Memória, SSD...
    slug        TEXT NOT NULL UNIQUE,
    parent_id   INTEGER REFERENCES part_categories(id) ON DELETE SET NULL,
    sort_order  INTEGER NOT NULL DEFAULT 0,
    created_at  TEXT,
    updated_at  TEXT
);


CREATE TABLE parts (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    sku               TEXT UNIQUE,                   -- código interno
    name              TEXT NOT NULL,
    category_id       INTEGER REFERENCES part_categories(id) ON DELETE SET NULL,
    supplier_id       INTEGER REFERENCES suppliers(id)       ON DELETE SET NULL,
    brand             TEXT,
    model             TEXT,
    description       TEXT,
    barcode           TEXT,
    -- valores
    cost_cents        INTEGER NOT NULL DEFAULT 0,    -- custo de compra
    price_cents       INTEGER NOT NULL DEFAULT 0,    -- preço de venda
    -- estoque
    stock_qty         INTEGER NOT NULL DEFAULT 0,
    min_stock_qty     INTEGER NOT NULL DEFAULT 0,    -- alerta de reposição
    location          TEXT,                          -- prateleira/gaveta
    unit              TEXT NOT NULL DEFAULT 'un',
    warranty_months   INTEGER NOT NULL DEFAULT 12,
    is_active         INTEGER NOT NULL DEFAULT 1,
    created_at        TEXT,
    updated_at        TEXT,
    deleted_at        TEXT
);
CREATE INDEX idx_parts_name     ON parts(name);
CREATE INDEX idx_parts_category ON parts(category_id);
CREATE INDEX idx_parts_supplier ON parts(supplier_id);
CREATE INDEX idx_parts_low      ON parts(stock_qty, min_stock_qty);


-- Livro-razão do estoque. stock_qty em parts é o saldo consolidado;
-- esta tabela é o histórico que explica como chegou nele.
CREATE TABLE stock_movements (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    part_id        INTEGER NOT NULL REFERENCES parts(id) ON DELETE RESTRICT,
    user_id        INTEGER REFERENCES users(id) ON DELETE SET NULL,
    type           TEXT NOT NULL CHECK (type IN ('entrada','saida','ajuste','devolucao','perda')),
    quantity       INTEGER NOT NULL,                 -- sempre positivo; o sinal vem do type
    unit_cost_cents INTEGER NOT NULL DEFAULT 0,
    balance_after  INTEGER NOT NULL,                 -- saldo após o movimento (auditoria)
    reason         TEXT,
    -- origem do movimento (polimórfico simplificado)
    service_order_id INTEGER REFERENCES service_orders(id) ON DELETE SET NULL,
    supplier_id      INTEGER REFERENCES suppliers(id)      ON DELETE SET NULL,
    invoice_number   TEXT,                           -- NF de compra
    created_at     TEXT,
    updated_at     TEXT
);
CREATE INDEX idx_stockmov_part ON stock_movements(part_id, created_at);
CREATE INDEX idx_stockmov_os   ON stock_movements(service_order_id);


-- =====================================================================
--  4. ORDENS DE SERVIÇO — o coração do sistema
-- =====================================================================

CREATE TABLE service_orders (
    id                 INTEGER PRIMARY KEY AUTOINCREMENT,
    number             TEXT NOT NULL UNIQUE,          -- OS-2026-0001, exibido ao cliente
    client_id          INTEGER NOT NULL REFERENCES clients(id)    ON DELETE RESTRICT,
    equipment_id       INTEGER REFERENCES equipments(id)          ON DELETE SET NULL,
    technician_id      INTEGER REFERENCES users(id)               ON DELETE SET NULL,
    created_by_id      INTEGER REFERENCES users(id)               ON DELETE SET NULL,

    status             TEXT NOT NULL DEFAULT 'aberta' CHECK (status IN (
                            'aberta',          -- recebida no balcão
                            'em_diagnostico',
                            'aguardando_aprovacao',
                            'aprovada',
                            'aguardando_peca',
                            'em_execucao',
                            'pronta',          -- pronta para retirada
                            'entregue',
                            'cancelada',
                            'recusada'         -- cliente não aprovou o orçamento
                        )),
    priority           TEXT NOT NULL DEFAULT 'normal' CHECK (priority IN ('baixa','normal','alta','urgente')),
    service_type       TEXT NOT NULL DEFAULT 'manutencao' CHECK (service_type IN (
                            'montagem','manutencao','upgrade','formatacao','conserto',
                            'recuperacao_dados','orcamento','garantia','contrato'
                        )),

    reported_problem   TEXT NOT NULL,                 -- na palavra do cliente
    diagnosis          TEXT,                          -- laudo técnico
    solution           TEXT,                          -- o que foi feito
    internal_notes     TEXT,                          -- não sai no documento do cliente

    -- valores (calculados a partir dos itens, gravados para histórico fiscal)
    labor_cents        INTEGER NOT NULL DEFAULT 0,
    parts_cents        INTEGER NOT NULL DEFAULT 0,
    discount_cents     INTEGER NOT NULL DEFAULT 0,
    total_cents        INTEGER NOT NULL DEFAULT 0,

    -- datas do fluxo
    received_at        TEXT,
    diagnosed_at       TEXT,
    quoted_at          TEXT,
    approved_at        TEXT,
    approved_by        TEXT,                          -- quem do lado do cliente aprovou
    promised_at        TEXT,                          -- prazo prometido
    finished_at        TEXT,
    delivered_at       TEXT,

    warranty_days      INTEGER NOT NULL DEFAULT 90,
    warranty_until     TEXT,
    pickup_required    INTEGER NOT NULL DEFAULT 0,    -- leva e traz
    pickup_address     TEXT,

    created_at         TEXT,
    updated_at         TEXT,
    deleted_at         TEXT
);
CREATE INDEX idx_os_client     ON service_orders(client_id);
CREATE INDEX idx_os_status     ON service_orders(status);
CREATE INDEX idx_os_technician ON service_orders(technician_id, status);
CREATE INDEX idx_os_promised   ON service_orders(promised_at);
CREATE INDEX idx_os_created    ON service_orders(created_at);


-- Linhas da OS: peças usadas e mão de obra.
CREATE TABLE service_order_items (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    service_order_id  INTEGER NOT NULL REFERENCES service_orders(id) ON DELETE CASCADE,
    part_id           INTEGER REFERENCES parts(id) ON DELETE SET NULL, -- nulo quando é mão de obra
    type              TEXT NOT NULL DEFAULT 'peca' CHECK (type IN ('peca','servico','deslocamento','outro')),
    description       TEXT NOT NULL,                 -- congelado: o nome da peça na data da venda
    quantity          INTEGER NOT NULL DEFAULT 1,
    unit_price_cents  INTEGER NOT NULL DEFAULT 0,
    unit_cost_cents   INTEGER NOT NULL DEFAULT 0,    -- para calcular margem
    discount_cents    INTEGER NOT NULL DEFAULT 0,
    total_cents       INTEGER NOT NULL DEFAULT 0,
    warranty_months   INTEGER NOT NULL DEFAULT 0,
    sort_order        INTEGER NOT NULL DEFAULT 0,
    created_at        TEXT,
    updated_at        TEXT
);
CREATE INDEX idx_osi_os   ON service_order_items(service_order_id);
CREATE INDEX idx_osi_part ON service_order_items(part_id);


-- Linha do tempo da OS: cada mudança de status e cada anotação.
-- É o que responde "por que essa OS está parada há 5 dias".
CREATE TABLE service_order_events (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    service_order_id  INTEGER NOT NULL REFERENCES service_orders(id) ON DELETE CASCADE,
    user_id           INTEGER REFERENCES users(id) ON DELETE SET NULL,
    type              TEXT NOT NULL DEFAULT 'nota'
                           CHECK (type IN ('status','nota','contato_cliente','anexo','pagamento')),
    from_status       TEXT,
    to_status         TEXT,
    description       TEXT NOT NULL,
    is_visible_to_client INTEGER NOT NULL DEFAULT 0, -- para futura consulta pública da OS
    created_at        TEXT,
    updated_at        TEXT
);
CREATE INDEX idx_ose_os ON service_order_events(service_order_id, created_at);


-- =====================================================================
--  5. ORÇAMENTOS (montagens e vendas que ainda não viraram OS)
-- =====================================================================

CREATE TABLE quotes (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    number          TEXT NOT NULL UNIQUE,             -- ORC-2026-0001
    client_id       INTEGER REFERENCES clients(id) ON DELETE RESTRICT,
    created_by_id   INTEGER REFERENCES users(id)   ON DELETE SET NULL,
    -- lead que ainda não é cliente cadastrado
    lead_name       TEXT,
    lead_phone      TEXT,
    lead_email      TEXT,

    title           TEXT NOT NULL,                    -- "PC Gamer 1440p — Marcelo"
    status          TEXT NOT NULL DEFAULT 'rascunho'
                         CHECK (status IN ('rascunho','enviado','aprovado','recusado','expirado','convertido')),
    purpose         TEXT,                             -- jogos/resolução/uso pretendido
    notes           TEXT,

    subtotal_cents  INTEGER NOT NULL DEFAULT 0,
    discount_cents  INTEGER NOT NULL DEFAULT 0,
    total_cents     INTEGER NOT NULL DEFAULT 0,

    valid_until     TEXT,                             -- preço de GPU muda toda semana
    sent_at         TEXT,
    responded_at    TEXT,
    service_order_id INTEGER REFERENCES service_orders(id) ON DELETE SET NULL, -- virou OS
    created_at      TEXT,
    updated_at      TEXT,
    deleted_at      TEXT
);
CREATE INDEX idx_quotes_client ON quotes(client_id);
CREATE INDEX idx_quotes_status ON quotes(status);


CREATE TABLE quote_items (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    quote_id         INTEGER NOT NULL REFERENCES quotes(id) ON DELETE CASCADE,
    part_id          INTEGER REFERENCES parts(id) ON DELETE SET NULL,
    type             TEXT NOT NULL DEFAULT 'peca' CHECK (type IN ('peca','servico','outro')),
    description      TEXT NOT NULL,
    quantity         INTEGER NOT NULL DEFAULT 1,
    unit_price_cents INTEGER NOT NULL DEFAULT 0,
    unit_cost_cents  INTEGER NOT NULL DEFAULT 0,
    total_cents      INTEGER NOT NULL DEFAULT 0,
    sort_order       INTEGER NOT NULL DEFAULT 0,
    created_at       TEXT,
    updated_at       TEXT
);
CREATE INDEX idx_qi_quote ON quote_items(quote_id);


-- =====================================================================
--  6. CONTRATOS (manutenção mensal para empresas)
-- =====================================================================

CREATE TABLE contracts (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    number           TEXT NOT NULL UNIQUE,            -- CTR-2026-0001
    client_id        INTEGER NOT NULL REFERENCES clients(id) ON DELETE RESTRICT,
    title            TEXT NOT NULL,
    description      TEXT,
    status           TEXT NOT NULL DEFAULT 'ativo'
                          CHECK (status IN ('rascunho','ativo','suspenso','encerrado','cancelado')),
    billing_cycle    TEXT NOT NULL DEFAULT 'mensal'
                          CHECK (billing_cycle IN ('mensal','trimestral','semestral','anual')),
    amount_cents     INTEGER NOT NULL DEFAULT 0,
    billing_day      INTEGER NOT NULL DEFAULT 1 CHECK (billing_day BETWEEN 1 AND 28),
    included_hours   INTEGER,                         -- horas inclusas por ciclo
    included_devices INTEGER,                         -- nº de máquinas cobertas
    sla_hours        INTEGER,                         -- prazo de resposta acordado
    starts_on        TEXT NOT NULL,
    ends_on          TEXT,
    auto_renew       INTEGER NOT NULL DEFAULT 1,
    document_path    TEXT,                            -- PDF assinado
    notes            TEXT,
    created_at       TEXT,
    updated_at       TEXT,
    deleted_at       TEXT
);
CREATE INDEX idx_contracts_client ON contracts(client_id, status);


-- =====================================================================
--  7. FATURAMENTO E RECEBIMENTO
-- =====================================================================

CREATE TABLE invoices (
    id                INTEGER PRIMARY KEY AUTOINCREMENT,
    number            TEXT NOT NULL UNIQUE,           -- FAT-2026-0001 (controle interno)
    nfe_number        TEXT,                           -- número da NFS-e/NF-e emitida
    nfe_key           TEXT,                           -- chave de acesso
    nfe_url           TEXT,
    client_id         INTEGER NOT NULL REFERENCES clients(id) ON DELETE RESTRICT,
    -- origem do faturamento (apenas uma delas preenchida)
    service_order_id  INTEGER REFERENCES service_orders(id) ON DELETE SET NULL,
    quote_id          INTEGER REFERENCES quotes(id)         ON DELETE SET NULL,
    contract_id       INTEGER REFERENCES contracts(id)      ON DELETE SET NULL,

    status            TEXT NOT NULL DEFAULT 'aberta'
                           CHECK (status IN ('rascunho','aberta','paga','parcial','vencida','cancelada')),
    description       TEXT,
    subtotal_cents    INTEGER NOT NULL DEFAULT 0,
    discount_cents    INTEGER NOT NULL DEFAULT 0,
    total_cents       INTEGER NOT NULL DEFAULT 0,
    paid_cents        INTEGER NOT NULL DEFAULT 0,

    issued_on         TEXT,
    due_on            TEXT,
    paid_on           TEXT,
    installments      INTEGER NOT NULL DEFAULT 1,
    notes             TEXT,
    created_at        TEXT,
    updated_at        TEXT,
    deleted_at        TEXT
);
CREATE INDEX idx_inv_client ON invoices(client_id);
CREATE INDEX idx_inv_status ON invoices(status, due_on);
CREATE INDEX idx_inv_os     ON invoices(service_order_id);


CREATE TABLE payments (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    invoice_id     INTEGER NOT NULL REFERENCES invoices(id) ON DELETE CASCADE,
    user_id        INTEGER REFERENCES users(id) ON DELETE SET NULL,
    amount_cents   INTEGER NOT NULL,
    method         TEXT NOT NULL CHECK (method IN ('pix','dinheiro','debito','credito','boleto','transferencia','outro')),
    installment_no INTEGER NOT NULL DEFAULT 1,
    fee_cents      INTEGER NOT NULL DEFAULT 0,        -- taxa da maquininha
    paid_at        TEXT NOT NULL,
    reference      TEXT,                              -- NSU, id da transação
    notes          TEXT,
    created_at     TEXT,
    updated_at     TEXT
);
CREATE INDEX idx_pay_invoice ON payments(invoice_id);
CREATE INDEX idx_pay_date    ON payments(paid_at);


-- =====================================================================
--  8. FINANCEIRO (fluxo de caixa — entradas e saídas)
-- =====================================================================

CREATE TABLE finance_categories (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    name       TEXT NOT NULL,
    kind       TEXT NOT NULL CHECK (kind IN ('receita','despesa')),
    slug       TEXT NOT NULL UNIQUE,
    is_active  INTEGER NOT NULL DEFAULT 1,
    created_at TEXT,
    updated_at TEXT
);


CREATE TABLE finance_entries (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    category_id     INTEGER REFERENCES finance_categories(id) ON DELETE SET NULL,
    user_id         INTEGER REFERENCES users(id) ON DELETE SET NULL,
    kind            TEXT NOT NULL CHECK (kind IN ('receita','despesa')),
    status          TEXT NOT NULL DEFAULT 'previsto'
                         CHECK (status IN ('previsto','pago','atrasado','cancelado')),
    description     TEXT NOT NULL,
    amount_cents    INTEGER NOT NULL,
    due_on          TEXT NOT NULL,
    paid_on         TEXT,
    method          TEXT CHECK (method IN ('pix','dinheiro','debito','credito','boleto','transferencia','outro')),
    -- vínculos opcionais
    client_id       INTEGER REFERENCES clients(id)    ON DELETE SET NULL,
    supplier_id     INTEGER REFERENCES suppliers(id)  ON DELETE SET NULL,
    invoice_id      INTEGER REFERENCES invoices(id)   ON DELETE SET NULL,
    -- recorrência (aluguel, internet, salários)
    is_recurring    INTEGER NOT NULL DEFAULT 0,
    recurrence      TEXT CHECK (recurrence IN ('mensal','trimestral','semestral','anual')),
    parent_entry_id INTEGER REFERENCES finance_entries(id) ON DELETE SET NULL,
    attachment_path TEXT,
    notes           TEXT,
    created_at      TEXT,
    updated_at      TEXT,
    deleted_at      TEXT
);
CREATE INDEX idx_fin_due    ON finance_entries(due_on, status);
CREATE INDEX idx_fin_kind   ON finance_entries(kind, status);
CREATE INDEX idx_fin_client ON finance_entries(client_id);


-- =====================================================================
--  9. AGENDA
-- =====================================================================

CREATE TABLE appointments (
    id               INTEGER PRIMARY KEY AUTOINCREMENT,
    title            TEXT NOT NULL,
    type             TEXT NOT NULL DEFAULT 'atendimento'
                          CHECK (type IN ('coleta','entrega','visita','atendimento','interno')),
    status           TEXT NOT NULL DEFAULT 'agendado'
                          CHECK (status IN ('agendado','confirmado','concluido','cancelado','faltou')),
    client_id        INTEGER REFERENCES clients(id)        ON DELETE SET NULL,
    service_order_id INTEGER REFERENCES service_orders(id) ON DELETE SET NULL,
    user_id          INTEGER REFERENCES users(id)          ON DELETE SET NULL, -- responsável
    starts_at        TEXT NOT NULL,
    ends_at          TEXT,
    address          TEXT,
    description      TEXT,
    created_at       TEXT,
    updated_at       TEXT,
    deleted_at       TEXT
);
CREATE INDEX idx_appt_start ON appointments(starts_at);
CREATE INDEX idx_appt_user  ON appointments(user_id, starts_at);


-- =====================================================================
--  10. ANEXOS, CONFIGURAÇÕES E AUDITORIA
-- =====================================================================

-- Anexos genéricos: fotos da avaria, NF de compra, contrato assinado.
-- Guardamos só o caminho; o arquivo vai comprimido para /storage.
CREATE TABLE attachments (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    attachable_type TEXT    NOT NULL,                 -- 'service_order', 'client', 'part'...
    attachable_id   INTEGER NOT NULL,
    user_id         INTEGER REFERENCES users(id) ON DELETE SET NULL,
    filename        TEXT NOT NULL,
    path            TEXT NOT NULL,
    mime_type       TEXT,
    size_bytes      INTEGER,
    description     TEXT,
    created_at      TEXT,
    updated_at      TEXT
);
CREATE INDEX idx_att_owner ON attachments(attachable_type, attachable_id);


CREATE TABLE settings (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    key        TEXT NOT NULL UNIQUE,
    value      TEXT,
    type       TEXT NOT NULL DEFAULT 'string' CHECK (type IN ('string','int','bool','json')),
    group_name TEXT NOT NULL DEFAULT 'geral',
    created_at TEXT,
    updated_at TEXT
);


-- Auditoria: quem mudou o quê. Numa oficina com várias mãos no
-- mesmo estoque e no mesmo caixa, isso resolve discussão.
CREATE TABLE activity_log (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id      INTEGER REFERENCES users(id) ON DELETE SET NULL,
    action       TEXT NOT NULL,                       -- created, updated, deleted, login
    subject_type TEXT,
    subject_id   INTEGER,
    description  TEXT,
    changes_json TEXT,                                -- diff antes/depois
    ip_address   TEXT,
    created_at   TEXT
);
CREATE INDEX idx_log_user    ON activity_log(user_id, created_at);
CREATE INDEX idx_log_subject ON activity_log(subject_type, subject_id);


-- =====================================================================
--  11. TABELAS DE INFRAESTRUTURA DO LARAVEL
-- =====================================================================

CREATE TABLE sessions (
    id            TEXT PRIMARY KEY,
    user_id       INTEGER,
    ip_address    TEXT,
    user_agent    TEXT,
    payload       TEXT NOT NULL,
    last_activity INTEGER NOT NULL
);
CREATE INDEX idx_sessions_user     ON sessions(user_id);
CREATE INDEX idx_sessions_activity ON sessions(last_activity);

CREATE TABLE cache (
    key        TEXT PRIMARY KEY,
    value      TEXT NOT NULL,
    expiration INTEGER NOT NULL
);

CREATE TABLE jobs (
    id           INTEGER PRIMARY KEY AUTOINCREMENT,
    queue        TEXT NOT NULL,
    payload      TEXT NOT NULL,
    attempts     INTEGER NOT NULL,
    reserved_at  INTEGER,
    available_at INTEGER NOT NULL,
    created_at   INTEGER NOT NULL
);
CREATE INDEX idx_jobs_queue ON jobs(queue);

CREATE TABLE password_reset_tokens (
    email      TEXT PRIMARY KEY,
    token      TEXT NOT NULL,
    created_at TEXT
);


-- =====================================================================
--  12. VIEWS DE APOIO PARA OS RELATÓRIOS
-- =====================================================================

-- Peças abaixo do estoque mínimo — alimenta o alerta do painel.
CREATE VIEW v_low_stock AS
SELECT p.id, p.sku, p.name, p.stock_qty, p.min_stock_qty,
       (p.min_stock_qty - p.stock_qty) AS missing_qty,
       s.name AS supplier_name
FROM parts p
LEFT JOIN suppliers s ON s.id = p.supplier_id
WHERE p.is_active = 1
  AND p.deleted_at IS NULL
  AND p.stock_qty <= p.min_stock_qty;

-- Rentabilidade por OS: quanto entrou vs. quanto a peça custou.
CREATE VIEW v_service_order_margin AS
SELECT so.id,
       so.number,
       so.status,
       so.total_cents,
       COALESCE(SUM(i.unit_cost_cents * i.quantity), 0) AS cost_cents,
       so.total_cents - COALESCE(SUM(i.unit_cost_cents * i.quantity), 0) AS margin_cents,
       so.delivered_at
FROM service_orders so
LEFT JOIN service_order_items i ON i.service_order_id = so.id
WHERE so.deleted_at IS NULL
GROUP BY so.id;

-- Contas a receber e a pagar em aberto.
CREATE VIEW v_open_finance AS
SELECT kind, status, due_on, description, amount_cents,
       CASE WHEN due_on < date('now') AND status = 'previsto' THEN 1 ELSE 0 END AS is_overdue
FROM finance_entries
WHERE status IN ('previsto','atrasado')
  AND deleted_at IS NULL;
