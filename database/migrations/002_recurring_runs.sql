-- Registra em quais meses cada lançamento fixo já foi gerado.
-- Assim, se alguém excluir o lançamento gerado de um mês, ele não volta sozinho.
CREATE TABLE recurring_runs (
    recurring_id INTEGER NOT NULL REFERENCES recurring(id) ON DELETE CASCADE,
    month        TEXT    NOT NULL, -- YYYY-MM
    created_at   TEXT    NOT NULL DEFAULT (datetime('now')),
    PRIMARY KEY (recurring_id, month)
);
