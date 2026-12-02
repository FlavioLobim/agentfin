# Plano Simplificado — AgentFin (Finanças da Casa)

> Versão 3 — revisada em 02/12/2026 (Evolution API, números do WhatsApp, recursos da VPS).
> Inspiração visual: [insp.jpg](insp.jpg).

## 1. Objetivo

Criar um Web App simples, responsivo (pensado primeiro para o celular) e hospedado na VPS da Hostinger para controlar as **finanças da casa**: despesas e receitas.

O sistema será usado por **duas pessoas (o casal)**, cada uma com o próprio login, compartilhando **a mesma base de dados**. Os dois veem e editam os mesmos lançamentos, e cada lançamento registra quem o criou.

Formas de registrar um lançamento:

- Manualmente, pelo formulário.
- Pela foto ou imagem de um recibo (câmera ou galeria), lida pela OpenAI.
- Automaticamente, pelos lançamentos fixos mensais.
- Pelo WhatsApp, numa fase futura (ver seção 14).

Objetivo de longo prazo: funcionar como uma **secretária financeira pessoal**, que avisa sobre contas a vencer e conversa pelo WhatsApp.

---

## 2. Tecnologias

| Parte | Tecnologia |
|---|---|
| Frontend | HTML + Bootstrap 5.3 (modo escuro) + JavaScript puro |
| Backend | PHP 8.x |
| Banco de dados | **SQLite** (via PDO) |
| Servidor | VPS Hostinger: container PHP + Apache atrás do Traefik que já roda na VPS (HTTPS automático) |
| Inteligência artificial | OpenAI API (leitura de recibos; depois, conversa no WhatsApp) |
| Gráficos | Chart.js |
| Controle de código | Git + GitHub |
| WhatsApp (fase futura) | Evolution API (não oficial), rodando na própria VPS |

### Princípio do projeto

Manter tudo o mais simples possível.

Não usar inicialmente:

- React
- Node.js
- Laravel
- Docker
- Frameworks complexos

**Ajuste (Fase 6):** a VPS já roda tudo em Docker, com o Traefik cuidando das portas 80/443 e do HTTPS. Por isso o AgentFin também roda num container pequeno (PHP + Apache), só para se encaixar no servidor. O código continua PHP puro, sem framework, e roda igual no computador com `php -S`. A Evolution API (WhatsApp) também é Docker.

### Por que SQLite

- O banco é um único arquivo: não há servidor de banco para instalar nem senha para gerenciar.
- Backup é copiar o arquivo.
- Para duas pessoas, o desempenho sobra.
- Como o acesso é por PDO, dá para migrar para MySQL no futuro sem reescrever o sistema.
- Configurar no início da conexão: `PRAGMA foreign_keys = ON;` e `PRAGMA journal_mode = WAL;`.

---

## 3. Usuários

O sistema é de uso **familiar**: duas pessoas, uma base compartilhada.

| Usuário | WhatsApp | Papel |
|---|---|---|
| Lobim | +55 34 9····-0100 | admin |
| Fabíola | +55 34 9····-9363 | user |

Os números completos ficam **só no `.env` / seed**, nunca no código nem neste plano (que irá para o GitHub).

### Usuário

Cada usuário poderá:

- Fazer login com e-mail e senha.
- Ver e editar **todos** os lançamentos da casa.
- Cadastrar despesas e receitas.
- Enviar foto ou imagem de recibos.
- Gerenciar os lançamentos fixos mensais.
- Ver o dashboard da casa, com filtro por pessoa ("Todos", "Lobim", "Fabíola").

Cada lançamento guarda quem o registrou (`user_id`).

### Administrador

Papel mínimo no MVP:

- Os dois usuários são criados na instalação (script de seed).
- Ativar ou desativar um usuário.

Fica para depois: tela de criação de usuários, redefinição de senha pela interface e lançamentos privados.

---

## 4. Lançamentos (despesas e receitas)

Todo registro financeiro é um **lançamento** com tipo `despesa` ou `receita`.

### 4.1 Cadastro manual

Campos:

- Tipo (despesa ou receita).
- Valor.
- Data (data da compra, do recebimento ou do vencimento).
- Categoria.
- Estabelecimento / origem.
- Descrição.
- Forma de pagamento.
- Status (previsto ou pago).

### 4.2 Recibo por foto ou imagem

Câmera e galeria usam **um único botão** (campo de arquivo com `accept="image/*"` e `capture`). No celular, ele já oferece as opções "Câmera" e "Galeria".

Fluxo:

1. Usuário abre a tela de novo lançamento.
2. Toca em **Recibo**.
3. Tira a foto ou escolhe uma imagem.
4. O navegador **reduz a imagem** (por exemplo, para no máximo 1600 px, em JPEG). Isso resolve fotos HEIC do iPhone, acelera o envio e reduz o custo da OpenAI.
5. A imagem é enviada ao backend.
6. O backend envia a imagem para a OpenAI.
7. A OpenAI devolve os dados em JSON estruturado.
8. O formulário é preenchido automaticamente.
9. Usuário revisa e corrige se precisar.
10. Usuário confirma e salva.

O sistema **nunca** salva sem a confirmação do usuário.

---

## 5. Dados extraídos pela OpenAI

A OpenAI deverá identificar:

- Estabelecimento.
- Valor total.
- Data da compra.
- Categoria sugerida (de uma lista enviada no pedido).
- Descrição resumida.

Usar a saída em **JSON estruturado** (com esquema definido), para o retorno vir sempre no mesmo formato:

```json
{
  "estabelecimento": "Posto Ipiranga",
  "valor": 250.00,
  "data": "2026-08-20",
  "categoria": "Combustível",
  "descricao": "Abastecimento"
}
```

A resposta completa da OpenAI é guardada em `ai_raw_json`, para entender leituras erradas.

---

## 6. Lançamentos fixos mensais

Contas e receitas que se repetem todo mês: aluguel, salário, internet, escola, assinaturas etc.

### Como funciona

1. O usuário cadastra um lançamento fixo: descrição, valor, tipo, categoria e dia do mês (ex.: aluguel, dia 5).
2. No início de cada mês, o sistema cria automaticamente o lançamento daquele mês com status **previsto**.
3. Quando a conta é paga ou o dinheiro entra, o usuário marca como **pago**. Se o valor mudou (ex.: conta de luz), ele ajusta antes.
4. O lançamento fixo pode ser desativado a qualquer momento.

### Geração automática

- Um `cron` na VPS roda diariamente e cria os lançamentos do mês que ainda não existem.
- Como garantia extra, a geração também é verificada ao abrir o dashboard.
- Nunca duplicar: no máximo um lançamento por fixo por mês (`recurring_id` + mês).
- Dia 29, 30 ou 31 em mês mais curto vira o último dia do mês.

---

## 7. Categorias iniciais

Despesas:

- Alimentação
- Mercado
- Transporte
- Combustível
- Moradia
- Contas da casa (luz, água, internet)
- Saúde
- Lazer
- Compras
- Educação
- Assinaturas
- Trabalho
- Outros

Receitas:

- Salário
- Renda extra
- Reembolso
- Outros

Os usuários poderão criar novas categorias.

---

## 8. Banco de dados (SQLite)

Valores em dinheiro são guardados em **centavos (inteiro)** para evitar erros de arredondamento. Ex.: R$ 250,00 = `25000`.

Datas são texto no formato ISO (`YYYY-MM-DD` ou `YYYY-MM-DD HH:MM:SS`).

### Tabela `users`

```text
id
name
email
password_hash
role             -- admin | user
whatsapp_phone   -- formato 5534999999999 (só dígitos, com DDI e DDD)
active
created_at
```

### Tabela `categories`

```text
id
name
type             -- despesa | receita
icon
active
created_at
```

### Tabela `transactions`

```text
id
user_id          -- quem registrou
category_id
type             -- despesa | receita
amount_cents
date             -- data da compra/recebimento ou vencimento
status           -- previsto | pago
paid_at
merchant
description
payment_method
receipt_image    -- nome do arquivo (fora da pasta pública)
source           -- manual | recibo | recorrente | whatsapp
recurring_id     -- se veio de um lançamento fixo
ai_raw_json
created_at
updated_at
```

### Tabela `recurring`

```text
id
user_id          -- quem cadastrou
category_id
type             -- despesa | receita
amount_cents
description
merchant
payment_method
day_of_month     -- 1 a 31
start_month      -- YYYY-MM
end_month        -- YYYY-MM, opcional
active
created_at
updated_at
```

### Tabela `notifications` (fase do WhatsApp)

Evita mandar o mesmo aviso duas vezes.

```text
id
transaction_id
user_id
kind             -- vence_em_breve | vence_hoje | atrasado
sent_at
```

### Migrações

Arquivos SQL numerados em `/database/migrations` (`001_init.sql`, `002_...sql`) e um script que aplica os que faltam.

---

## 9. Dashboard

Um dashboard **da casa**, com filtro por pessoa ("Todos", "Lobim", "Fabíola") e por mês.

### Cards principais

- Receitas do mês.
- Despesas do mês.
- Saldo do mês (receitas − despesas).
- **A pagar ainda neste mês** (lançamentos previstos).
- Maior despesa do mês.
- Categoria com maior gasto.

### Gráficos

- Gastos por categoria.
- Gastos por semana.
- Receitas × despesas.

### Listas

- Próximas contas a vencer.
- Últimos lançamentos.

---

## 10. Tela de lançamentos

A lista mostra:

- Data.
- Tipo.
- Categoria.
- Estabelecimento.
- Valor.
- Status (previsto ou pago).
- Quem registrou.
- Recibo (se houver).

Ações:

- Ver.
- Editar.
- Excluir.
- Marcar como pago.
- Abrir recibo.

Filtros (MVP): mês, tipo e status. Mais filtros e busca ficam para depois.

---

## 11. Login

Tela simples:

```text
E-mail
Senha

[ Entrar ]
```

Autenticação com:

- Sessão PHP (cookie `HttpOnly`, `Secure`, `SameSite=Lax`).
- `password_hash()` e `password_verify()`.
- Regenerar o ID da sessão após o login.
- Limite de tentativas de login.

Após o login, a sessão guarda `user_id`, `name` e `role`.

---

## 12. Design (inspiração: insp.jpg)

Estilo **"Neo-Tactile"**:

- Fundo escuro com cartões de vidro fosco (`backdrop-filter: blur`).
- Azul como cor principal e brilho ciano nos destaques.
- Cantos bem arredondados, sombras suaves e elementos que "flutuam" no hover.
- Botões em formato de pílula e interruptores (toggles) grandes.
- Animação discreta de carregamento (ex.: durante a leitura do recibo).

Base: Bootstrap 5.3 em modo escuro + um `style.css` próprio com as variáveis de cor.

Cuidados:

- **Contraste**: valores em reais precisam ser bem legíveis sobre o vidro.
- Verde para receitas e vermelho/laranja para despesas, sem perder o tema azul.
- **Celular primeiro**: navegação fixa embaixo (Início, Lançamentos, Fixos, Mais) e botão "+" flutuante para novo lançamento.
- Usar o desfoque com moderação, para não pesar em celulares mais simples.

---

## 13. Estrutura do projeto

O código público fica em `/public`. Banco, recibos e chaves ficam **fora** da pasta acessível pela web.

```text
/agentfin
├── /public                 ← raiz do servidor web
│   ├── index.php           (login)
│   ├── dashboard.php
│   ├── transactions.php
│   ├── transaction-form.php
│   ├── recurring.php
│   ├── receipt.php         (serve o recibo após checar o login)
│   ├── logout.php
│   ├── /api
│   │   └── analyze-receipt.php
│   ├── /webhooks           (fase do WhatsApp)
│   │   └── whatsapp.php
│   └── /assets
│       ├── /css/style.css
│       └── /js/app.js
│
├── /src
│   ├── config.php
│   ├── database.php
│   ├── auth.php
│   ├── csrf.php
│   ├── openai.php
│   └── whatsapp.php        (fase do WhatsApp)
│
├── /cron
│   ├── generate-recurring.php
│   └── due-reminders.php   (fase do WhatsApp)
│
├── /database
│   ├── /migrations
│   │   └── 001_init.sql
│   ├── migrate.php
│   └── seed.php            (categorias e os dois usuários)
│
├── /storage                ← fora do Git
│   ├── app.sqlite
│   └── /receipts
│
├── /scripts
│   ├── deploy.sh
│   └── backup.sh
│
├── .env                    ← fora do Git
├── .env.example
├── .gitignore
└── README.md
```

---

## 14. WhatsApp — secretária financeira (fases futuras)

### 14.1 Avisos de vencimento

Um `cron` diário (ex.: 8h) procura lançamentos **previstos** e manda mensagem no WhatsApp dos dois:

- 3 dias antes do vencimento.
- No dia do vencimento.
- Se ficou atrasado (1 dia depois).

Exemplo:

```text
📌 Lembrete: Aluguel (R$ 1.800,00) vence amanhã, 05/12.
Responda "paguei aluguel" para marcar como pago.
```

A tabela `notifications` impede avisos repetidos.

### 14.2 Conversar com o sistema

Vocês mandam mensagens para o número do sistema e ele entende e responde:

- "gastei 45 no mercado" → cria a despesa e pede confirmação.
- Foto de um recibo → lê pela OpenAI e pede confirmação.
- Áudio → transcreve pela OpenAI e trata como texto.
- "quanto gastei esse mês?" / "qual meu saldo?" → responde com os números.
- "o que vence essa semana?" → lista as contas previstas.
- "paguei a luz, deu 230" → marca como pago e ajusta o valor.

Como funciona por dentro:

1. A Evolution API chama o webhook `/webhooks/whatsapp.php`.
2. O sistema confere se o número está em `users.whatsapp_phone`. **Números desconhecidos são ignorados.**
3. A mensagem vai para a OpenAI com "ferramentas" que o sistema oferece (criar lançamento, consultar saldo, listar vencimentos, marcar como pago).
4. O PHP executa a ação no banco e responde no WhatsApp.
5. Lançamentos criados pelo WhatsApp seguem a regra de sempre: **só são salvos depois de confirmados**.

### 14.3 Integração escolhida: Evolution API

Decisão: usar a **Evolution API** (não oficial, gratuita), porque o volume é pequeno (duas pessoas).

Como funciona:

- A Evolution API roda na própria VPS, em Docker (com o banco dela), escutando só em `localhost`.
- Um **número dedicado ao sistema** (o "número da secretária") é conectado lendo um QR Code, como o WhatsApp Web.
- O PHP envia mensagens chamando a API local da Evolution (com chave no `.env`).
- A Evolution chama o webhook do PHP quando chega mensagem.

Requisitos:

- **Um terceiro chip** só para o sistema. Os números do Lobim e da Fabíola são os que conversam com ele; a secretária precisa do próprio número.
- Usar o WhatsApp Business nesse chip e manter um celular com ele ativo de vez em quando.

Cuidados (é não oficial):

- Existe risco de bloqueio do número. Para reduzir: só conversar com os dois números cadastrados, nada de mensagens em massa, e deixar o número "aquecer" (usar normalmente alguns dias antes).
- Se o WhatsApp mudar algo, pode precisar atualizar a Evolution.
- O painel e o acesso da Evolution não ficam expostos na internet; o webhook do PHP valida um token secreto.
- Se um dia der problema, dá para trocar pela API oficial da Meta mudando só o arquivo de envio/recebimento (`/src/whatsapp.php`).

---

## 15. Segurança

### Banco de dados

- PDO com queries preparadas, sempre.
- Arquivo do banco fora da pasta pública.

### Senhas e sessão

- Nunca salvar senha em texto puro (`password_hash()` / `password_verify()`).
- Token **CSRF** em todos os formulários.
- Limite de tentativas de login.

### Chaves (OpenAI, WhatsApp)

- Ficam no `.env`, fora do Git e fora da pasta pública.
- Nunca vão para o JavaScript.
- O repositório tem só o `.env.example`, sem valores.

### Recibos

- Validar tipo real do arquivo, tamanho e extensão.
- Gerar nomes aleatórios.
- Guardar em `/storage/receipts` (**fora da pasta pública**) e servir por `receipt.php`, que exige login.

### WhatsApp

- Evolution API acessível só por `localhost`, protegida por chave.
- Webhook do PHP valida um token secreto.
- Aceitar apenas os dois números cadastrados.

### Servidor

- HTTPS obrigatório (Let's Encrypt, emitido automaticamente pelo Traefik).
- Firewall liberando só as portas 22, 80 e 443.
- Atualizações automáticas de segurança do sistema operacional.

---

## 16. Fases do projeto

### Fase 1 — Base

- [ ] Criar repositório no GitHub (privado).
- [ ] Criar estrutura de pastas.
- [ ] Criar `.env.example` e `.gitignore`.
- [ ] Criar migração inicial do SQLite (users, categories, transactions, recurring).
- [ ] Criar seed (categorias e os dois usuários).
- [ ] Criar login, sessão e CSRF.
- [ ] Layout base no estilo Neo-Tactile (navegação inferior e botão "+").

### Fase 2 — Lançamentos

- [ ] Cadastro manual de despesas e receitas.
- [ ] Lista de lançamentos com filtros de mês, tipo e status.
- [ ] Editar, excluir e marcar como pago.
- [ ] Registrar quem criou cada lançamento.

### Fase 3 — Recibos com OpenAI

- [ ] Botão de recibo (câmera ou galeria).
- [ ] Redução da imagem no navegador.
- [ ] Upload seguro em `/storage/receipts`.
- [ ] Envio à OpenAI com JSON estruturado.
- [ ] Preencher o formulário automaticamente.
- [ ] Exigir confirmação antes de salvar.

### Fase 4 — Lançamentos fixos

- [ ] Tela de lançamentos fixos (criar, editar, desativar).
- [ ] Geração automática mensal (cron + verificação no dashboard).
- [ ] Status previsto → pago.

### Fase 5 — Dashboard

- [ ] Receitas, despesas e saldo do mês.
- [ ] A pagar ainda neste mês.
- [ ] Maior despesa e categoria com maior gasto.
- [ ] Gráficos por categoria, por semana e receitas × despesas.
- [ ] Próximas contas e últimos lançamentos.
- [ ] Filtro por pessoa.

### Fase 6 — Publicação na VPS

- [ ] `Dockerfile` (PHP + Apache) e `docker-compose.yml` com as labels do Traefik.
- [ ] Subdomínio provisório na Cloudflare (registro A, nuvem cinza) e HTTPS pelo Traefik.
- [ ] Clonar o repositório na VPS; `.env` e dados em `/opt/agentfin-data` (fora do código).
- [ ] Criar `deploy/deploy.sh` (git pull + rebuild + migrações).
- [ ] Configurar crons (lançamentos fixos, backup e limpeza de recibos).
- [ ] Backup diário do banco e dos recibos (`scripts/backup.php`, guarda 14 dias).

### Fase 7 — WhatsApp: avisos de vencimento

- [ ] Chip dedicado para o sistema, com WhatsApp Business.
- [ ] Instalar a Evolution API (Docker) na VPS e conectar o número por QR Code.
- [ ] `/src/whatsapp.php` para enviar mensagens.
- [ ] Cron diário de vencimentos.
- [ ] Tabela `notifications` para não repetir avisos.

### Fase 8 — WhatsApp: secretária

- [ ] Webhook com validação de assinatura e lista de números permitidos.
- [ ] Registrar lançamentos por texto, com confirmação.
- [ ] Recibos por foto pelo WhatsApp.
- [ ] Áudio transcrito.
- [ ] Consultas: saldo, gastos do mês e contas a vencer.
- [ ] Marcar conta como paga pelo WhatsApp.

### Fase 9 — Melhorias

- [ ] Orçamento por categoria (limite mensal e % usado).
- [ ] Resumo diário ou semanal pelo WhatsApp.
- [ ] Busca.
- [ ] Exportação CSV.
- [ ] Lançamentos privados.
- [ ] Parcelamentos e cartão de crédito.
- [ ] PWA (instalar como app no celular).

---

## 17. MVP

A primeira versão funcional (Fases 1 a 6) deverá ter:

- [ ] Login para os dois usuários.
- [ ] Base compartilhada, com registro de quem lançou.
- [ ] Despesas e receitas.
- [ ] Cadastro manual.
- [ ] Recibo por foto ou imagem lido pela OpenAI.
- [ ] Confirmação antes de salvar.
- [ ] Categorias.
- [ ] Lista com editar, excluir e marcar como pago.
- [ ] Lançamentos fixos mensais (previsto → pago).
- [ ] Dashboard da casa: receitas, despesas, saldo, a pagar, gráficos.
- [ ] Publicado na VPS com HTTPS e backup diário.

O WhatsApp entra logo depois do MVP (Fases 7 e 8), sem mudar a arquitetura.

---

## 18. Ambiente de produção

```text
Computador (desenvolvimento)
   ↓ git push
GitHub (repositório privado)
   ↓ git pull (deploy/deploy.sh)
VPS Hostinger
   ├── Traefik (já existente) → HTTPS do subdomínio
   ├── Container agentfin (PHP 8.4 + Apache)
   ├── /opt/agentfin-data/.env
   ├── /opt/agentfin-data/storage/app.sqlite
   ├── /opt/agentfin-data/storage/receipts
   ├── /opt/agentfin-data/storage/backups
   ├── Crons: lançamentos fixos, avisos, backup
   ├── → OpenAI API
   └── ↔ Evolution API (Docker, localhost) ↔ WhatsApp
```

### Uso de recursos da VPS (estimativa)

| Parte | Memória (RAM) aproximada |
|---|---|
| Container do app (PHP + Apache + SQLite) | 50 a 150 MB (limite de 256 MB) |
| Evolution API + banco dela (Docker) | 400 a 800 MB |
| **Total** | **cerca de 0,5 a 1 GB** |

- O app em si é levíssimo: duas pessoas usando é praticamente nada para a VPS.
- A parte mais pesada é a Evolution API.
- Uma VPS com 2 GB de RAM já roda tudo; com 4 GB ou mais sobra folga.
- Disco: o banco ocupa poucos MB por ano; os recibos (imagens reduzidas, ~200 KB cada) são o que mais cresce.
- O custo extra fica na OpenAI (centavos por recibo ou mensagem), não na VPS.

A prioridade é construir primeiro uma versão simples, funcional e estável.

Depois disso, novas funcionalidades poderão ser adicionadas sem mudar a arquitetura principal.

---

## 19. O que é preciso para começar

- [ ] Repositório privado no GitHub (ex.: `agentfin`) e acesso do Claude a ele.
- [ ] Dados da VPS: plano/RAM, sistema operacional e se já roda algo nela.
- [ ] Domínio ou subdomínio apontando para a VPS (ex.: `financas.seudominio.com.br`).
- [ ] Chave da API da OpenAI com créditos.
- [ ] E-mails de login do Lobim e da Fabíola.
- [ ] Chip dedicado para o WhatsApp da secretária (necessário só a partir da Fase 7).
