#!/usr/bin/env bash
# Atualiza o AgentFin na VPS: baixa o código novo, reconstrói o container e aplica migrações.
# Uso (na pasta do projeto na VPS): ./deploy/deploy.sh
set -euo pipefail
cd "$(dirname "$0")/.."

if [[ ! -f deploy.env ]]; then
  echo "Falta o arquivo deploy.env (copie de deploy/deploy.env.example)." >&2
  exit 1
fi

git pull --ff-only
docker compose --env-file deploy.env up -d --build
sleep 2
docker exec -u www-data agentfin php database/migrate.php
docker image prune -f >/dev/null
echo "AgentFin atualizado."
