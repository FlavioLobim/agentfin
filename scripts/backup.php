<?php
declare(strict_types=1);

// Cópia de segurança do banco (consistente, mesmo com o app rodando) e dos recibos.
// Guarda em storage/backups e apaga cópias com mais de 14 dias.
// Uso: php scripts/backup.php

if (PHP_SAPI !== 'cli') {
    exit('Execute pela linha de comando.');
}

require __DIR__ . '/../src/bootstrap.php';

$dir = storage_path('backups');
if (!is_dir($dir) && !mkdir($dir, 0770, true)) {
    fwrite(STDERR, "Não consegui criar {$dir}\n");
    exit(1);
}

$stamp = date('Y-m-d_His');
$dbFile = "{$dir}/app-{$stamp}.sqlite";
db()->exec('VACUUM INTO ' . db()->quote($dbFile));

$tarFile = "{$dir}/recibos-{$stamp}.tar.gz";
$hasReceipts = is_dir(receipts_dir())
    && (new FilesystemIterator(receipts_dir(), FilesystemIterator::SKIP_DOTS))->valid();
if ($hasReceipts) { // pasta vazia: nada a compactar
    $tar = new PharData("{$dir}/recibos-{$stamp}.tar");
    $tar->buildFromDirectory(receipts_dir());
    $tar->compress(Phar::GZ);
    if (is_file("{$dir}/recibos-{$stamp}.tar")) {
        unlink("{$dir}/recibos-{$stamp}.tar");
    }
}

$limit = time() - 14 * 86400;
foreach (glob("{$dir}/{app-*.sqlite,recibos-*.tar.gz}", GLOB_BRACE) ?: [] as $old) {
    if (filemtime($old) < $limit) {
        unlink($old);
    }
}

echo "Backup feito: " . basename($dbFile) . (is_file($tarFile) ? ' + ' . basename($tarFile) : '') . "\n";
