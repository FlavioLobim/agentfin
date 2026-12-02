# AgentFin

App de finanças da casa: despesas e receitas, lançamentos fixos mensais, leitura de recibos com IA e, depois, uma "secretária" no WhatsApp.

- **Stack:** PHP 8 + SQLite (PDO) + Bootstrap 5.3 + Chart.js
- **Hospedagem:** VPS Hostinger, num container atrás do Traefik (HTTPS automático) — ver [deploy/README.md](deploy/README.md)
- **IA:** OpenAI API
- **WhatsApp (pós-MVP):** Evolution API

O plano completo está em [docs/plano.md](docs/plano.md).

## Status

- [x] Fase 1 — Base (login, banco, layout)
- [x] Fase 2 — Lançamentos
- [x] Fase 3 — Recibos com OpenAI
- [x] Fase 4 — Lançamentos fixos
- [x] Fase 5 — Dashboard
- [x] Fase 6 — Publicação na VPS

## Rodando no computador

Requisitos: PHP 8.1+ com as extensões `pdo_sqlite`, `mbstring`, `curl` e `fileinfo`.

Para a leitura de recibos, coloque sua chave em `OPENAI_API_KEY` no `.env`. Sem a chave, o app funciona e guarda a foto, mas não preenche os campos sozinho.

```bash
cp .env.example .env          # preencha os e-mails (USER1_EMAIL, USER2_EMAIL)
php database/migrate.php      # cria o banco em storage/app.sqlite
php database/seed.php         # cria categorias e usuários (mostra senhas provisórias)
php scripts/set-password.php seu@email.com   # define sua senha
php -S localhost:8000 -t public
```

Abra http://localhost:8000.

## Estrutura

```text
public/      raiz do servidor web (só isso fica exposto); Bootstrap e ícones ficam em public/assets/vendor
src/         configuração, banco, login, CSRF, layout
database/    migrações SQL, migrate.php e seed.php
scripts/     utilitários de linha de comando (senha, backup, limpeza)
deploy/      publicação na VPS (Docker + Traefik, crons)
storage/     banco SQLite e recibos (fora do Git)
docs/        plano do projeto
```

## Segurança

- `.env`, banco e recibos **nunca** vão para o Git.
- Queries sempre preparadas (PDO), senhas com `password_hash()`.
- Token CSRF em todos os formulários e limite de 5 tentativas de login a cada 15 minutos.
