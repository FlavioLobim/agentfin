<?php
declare(strict_types=1);

// Mostra a imagem de um recibo. Só para quem está logado.
// Os recibos ficam em storage/receipts, fora da pasta pública.

require __DIR__ . '/../src/bootstrap.php';

require_login();

$path = null;
if (isset($_GET['id'])) {
    $t = find_transaction((int) $_GET['id']);
    $path = ($t && $t['receipt_image']) ? receipt_file_path($t['receipt_image']) : null;
} elseif (isset($_GET['pending'])) {
    $pending = peek_pending_receipt((string) $_GET['pending']);
    $path = $pending ? receipt_file_path($pending['file']) : null;
}

if ($path === null || !is_file($path)) {
    http_response_code(404);
    exit('Recibo não encontrado.');
}

header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($path));
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=3600');
header('Content-Disposition: inline');
readfile($path);
