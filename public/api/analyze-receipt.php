<?php
declare(strict_types=1);

// Recebe a foto do recibo, guarda fora da pasta pública e pede à OpenAI para ler.
// Responde JSON. Nunca salva o lançamento: o usuário revisa e confirma no formulário.

require __DIR__ . '/../../src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');

$respond = static function (int $status, array $body): never {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
};

if (current_user() === null) {
    $respond(401, ['ok' => false, 'error' => 'Sessão expirada. Entre de novo.']);
}
if (!is_post()) {
    $respond(405, ['ok' => false, 'error' => 'Método não permitido.']);
}
$sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
    $respond(419, ['ok' => false, 'error' => 'Sessão expirada. Recarregue a página.']);
}

try {
    $relative = store_receipt_upload($_FILES['receipt'] ?? []);
} catch (RuntimeException $e) {
    $respond(422, ['ok' => false, 'error' => $e->getMessage()]);
}

$fields = [];
$raw = null;
$warning = null;

if (env('OPENAI_API_KEY') === null) {
    $warning = 'A leitura automática ainda não está configurada. Preencha os dados à mão; a foto fica guardada.';
} else {
    try {
        [$fields, $raw] = analyze_receipt_image($relative);
    } catch (Throwable $e) {
        error_log('[recibo] ' . $e->getMessage());
        $warning = 'Não consegui ler este recibo. Preencha os dados à mão; a foto fica guardada.';
    }
}

$respond(200, [
    'ok'      => true,
    'token'   => remember_pending_receipt($relative, $raw),
    'fields'  => $fields,
    'warning' => $warning,
]);
