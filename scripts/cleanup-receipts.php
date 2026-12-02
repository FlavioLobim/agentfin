<?php
declare(strict_types=1);

// Apaga fotos de recibo que foram enviadas mas nunca salvas num lançamento
// (ex.: a pessoa leu o recibo e desistiu). Só mexe em arquivos com mais de 2 dias.
// Uso: php scripts/cleanup-receipts.php   (rodará pelo cron na Fase 6)

if (PHP_SAPI !== 'cli') {
    exit('Execute pela linha de comando.');
}

require __DIR__ . '/../src/bootstrap.php';

$used = array_flip(db()->query('SELECT receipt_image FROM transactions WHERE receipt_image IS NOT NULL')
    ->fetchAll(PDO::FETCH_COLUMN));
$limit = time() - 2 * 86400;
$removed = 0;

if (is_dir(receipts_dir())) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(receipts_dir(), FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $relative = substr($file->getPathname(), strlen(receipts_dir()) + 1);
        if (receipt_file_path($relative) !== null && !isset($used[$relative]) && $file->getMTime() < $limit) {
            unlink($file->getPathname());
            $removed++;
        }
    }
}

echo "Recibos órfãos removidos: {$removed}\n";
