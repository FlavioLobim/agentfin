<?php
declare(strict_types=1);

// Aplica as migrações de database/migrations que ainda não rodaram.
// Uso: php database/migrate.php

if (PHP_SAPI !== 'cli') {
    exit('Execute pela linha de comando.');
}

require __DIR__ . '/../src/bootstrap.php';

$pdo = db();
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS schema_migrations (
        name       TEXT PRIMARY KEY,
        applied_at TEXT NOT NULL DEFAULT (datetime('now'))
    )"
);

$applied = $pdo->query('SELECT name FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
$files = glob(__DIR__ . '/migrations/*.sql');
sort($files);

$count = 0;
foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $applied, true)) {
        continue;
    }
    echo "Aplicando {$name}... ";
    $pdo->beginTransaction();
    try {
        $pdo->exec(file_get_contents($file));
        $pdo->prepare('INSERT INTO schema_migrations (name) VALUES (?)')->execute([$name]);
        $pdo->commit();
        echo "ok\n";
        $count++;
    } catch (Throwable $e) {
        $pdo->rollBack();
        fwrite(STDERR, "ERRO\n" . $e->getMessage() . "\n");
        exit(1);
    }
}

echo $count === 0 ? "Nada a aplicar. Banco em dia.\n" : "{$count} migração(ões) aplicada(s).\n";
