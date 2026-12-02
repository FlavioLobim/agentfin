-- AgentFin — esquema inicial
-- Valores em dinheiro em CENTAVOS (inteiro). Datas em texto ISO.

CREATE TABLE users (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    name           TEXT    NOT NULL,
    email          TEXT    NOT NULL UNIQUE,
    password_hash  TEXT    NOT NULL,
    role           TEXT    NOT NULL DEFAULT 'user' CHECK (role IN ('admin', 'user')),
    whatsapp_phone TEXT,
    active         INTEGER NOT NULL DEFAULT 1,
    created_at     TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE categories (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    name       TEXT    NOT NULL,
    type       TEXT    NOT NULL CHECK (type IN ('despesa', 'receita')),
    icon       TEXT,
    active     INTEGER NOT NULL DEFAULT 1,
    created_at TEXT    NOT NULL DEFAULT (datetime('now')),
    UNIQUE (name, type)
);

CREATE TABLE recurring (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id        INTEGER NOT NULL REFERENCES users(id),
    category_id    INTEGER NOT NULL REFERENCES categories(id),
    type           TEXT    NOT NULL CHECK (type IN ('despesa', 'receita')),
    amount_cents   INTEGER NOT NULL CHECK (amount_cents >= 0),
    description    TEXT    NOT NULL,
    merchant       TEXT,
    payment_method TEXT,
    day_of_month   INTEGER NOT NULL CHECK (day_of_month BETWEEN 1 AND 31),
    start_month    TEXT    NOT NULL, -- YYYY-MM
    end_month      TEXT,             -- YYYY-MM (opcional)
    active         INTEGER NOT NULL DEFAULT 1,
    created_at     TEXT    NOT NULL DEFAULT (datetime('now')),
    updated_at     TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE TABLE transactions (
    id             INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id        INTEGER NOT NULL REFERENCES users(id),
    category_id    INTEGER NOT NULL REFERENCES categories(id),
    type           TEXT    NOT NULL CHECK (type IN ('despesa', 'receita')),
    amount_cents   INTEGER NOT NULL CHECK (amount_cents >= 0),
    date           TEXT    NOT NULL, -- YYYY-MM-DD
    status         TEXT    NOT NULL DEFAULT 'pago' CHECK (status IN ('previsto', 'pago')),
    paid_at        TEXT,
    merchant       TEXT,
    description    TEXT,
    payment_method TEXT,
    receipt_image  TEXT,
    source         TEXT    NOT NULL DEFAULT 'manual'
                   CHECK (source IN ('manual', 'recibo', 'recorrente', 'whatsapp')),
    recurring_id   INTEGER REFERENCES recurring(id) ON DELETE SET NULL,
    recurring_month TEXT,            -- YYYY-MM, evita duplicar o fixo no mesmo mês
    ai_raw_json    TEXT,
    created_at     TEXT    NOT NULL DEFAULT (datetime('now')),
    updated_at     TEXT    NOT NULL DEFAULT (datetime('now')),
    UNIQUE (recurring_id, recurring_month)
);

CREATE INDEX idx_transactions_date   ON transactions (date);
CREATE INDEX idx_transactions_status ON transactions (status, date);
CREATE INDEX idx_transactions_user   ON transactions (user_id);

CREATE TABLE login_attempts (
    id         INTEGER PRIMARY KEY AUTOINCREMENT,
    email      TEXT    NOT NULL,
    ip         TEXT    NOT NULL,
    success    INTEGER NOT NULL,
    created_at TEXT    NOT NULL DEFAULT (datetime('now'))
);

CREATE INDEX idx_login_attempts ON login_attempts (created_at);
