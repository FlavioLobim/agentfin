<?php
declare(strict_types=1);

// Gera os lançamentos fixos do mês atual (status "previsto").
// Roda todo dia pelo cron da VPS; também é chamado ao abrir o app.
// Uso: php cron/generate-recurring.php [YYYY-MM]

if (PHP_SAPI !== 'cli') {
    exit('Execute pela linha de comando.');
}

require __DIR__ . '/../src/bootstrap.php';

$month = $argv[1] ?? date('Y-m');
if (!is_valid_month($month)) {
    fwrite(STDERR, "Mês inválido: {$month}\n");
    exit(1);
}

$created = generate_recurring_for_month($month);
echo date('Y-m-d H:i:s') . " fixos de {$month}: {$created} lançamento(s) criado(s)\n";
