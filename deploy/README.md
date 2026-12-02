# Publicação na VPS

O AgentFin roda num container pequeno (PHP 8.4 + Apache) atrás do **Traefik** que já existe na VPS.
O Traefik cuida do HTTPS (Let's Encrypt) sozinho.

```text
Internet → Traefik (80/443) → container agentfin → /opt/agentfin-data (banco, recibos, .env)
```

O código fica em `/opt/agentfin` (clone do GitHub). Os dados ficam separados em `/opt/agentfin-data`,
então atualizar o código nunca apaga o banco.

## Primeira instalação

1. **DNS (Cloudflare):** registro `A` do subdomínio apontando para o IP da VPS, com a **nuvem cinza
   (somente DNS)**. O Traefik emite o certificado pelo desafio TLS, que não funciona com a nuvem laranja.
2. **Código:**
   ```bash
   sudo mkdir -p /opt/agentfin /opt/agentfin-data/storage
   sudo chown "$USER" /opt/agentfin
   git clone git@github.com:FlavioLobim/agentfin.git /opt/agentfin
   cd /opt/agentfin
   cp deploy/deploy.env.example deploy.env   # ajuste o subdomínio, a rede e o certresolver do Traefik
   ```
3. **Segredos:** crie `/opt/agentfin-data/.env` a partir de `.env.example`, com `APP_ENV=production`,
   os e-mails, os telefones e a `OPENAI_API_KEY`. Depois:
   ```bash
   sudo chown 33:33 /opt/agentfin-data/.env /opt/agentfin-data/storage   # 33 = www-data no container
   sudo chmod 600 /opt/agentfin-data/.env
   ```
4. **Subir:**
   ```bash
   docker compose --env-file deploy.env up -d --build
   docker exec -u www-data agentfin php database/migrate.php
   docker exec -u www-data agentfin php database/seed.php
   docker exec -it -u www-data agentfin php scripts/set-password.php EMAIL
   ```
5. **Rotinas:** acrescente as linhas de `deploy/crontab.txt` ao `crontab -e`.

## Atualizar

```bash
cd /opt/agentfin && ./deploy/deploy.sh
```

## Trocar o domínio

Crie o registro DNS do domínio novo, mude `AGENTFIN_HOST` no `deploy.env` e rode
`docker compose --env-file deploy.env up -d`. O certificado novo sai sozinho.

## Backups

`scripts/backup.php` roda toda madrugada e guarda 14 dias em `/opt/agentfin-data/storage/backups`
(cópia do banco + recibos compactados). Vale copiar essa pasta para fora da VPS de vez em quando.
