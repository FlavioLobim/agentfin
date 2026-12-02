<?php
declare(strict_types=1);

const RECEIPT_MAX_BYTES = 8 * 1024 * 1024; // 8 MB
const RECEIPT_MIME_EXT = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
];

function receipts_dir(): string
{
    return storage_path('receipts');
}

/** Caminho absoluto de um recibo salvo (ex.: "2026/12/abc...jpg"), ou null se o nome for inválido. */
function receipt_file_path(string $relative): ?string
{
    if (!preg_match('#^\d{4}/\d{2}/[a-f0-9]{32}\.(jpg|png|webp)$#', $relative)) {
        return null;
    }
    return receipts_dir() . '/' . $relative;
}

/**
 * Valida e guarda a imagem enviada. Retorna o caminho relativo.
 * @throws RuntimeException com mensagem para o usuário
 */
function store_receipt_upload(array $file): string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException(match ($file['error'] ?? null) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'A imagem é grande demais.',
            UPLOAD_ERR_NO_FILE => 'Nenhuma imagem recebida.',
            default => 'Não foi possível receber a imagem.',
        });
    }
    if ($file['size'] > RECEIPT_MAX_BYTES) {
        throw new RuntimeException('A imagem é grande demais (máximo 8 MB).');
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('Upload inválido.');
    }

    // Confere o tipo REAL do arquivo, não a extensão nem o que o navegador diz
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!isset(RECEIPT_MIME_EXT[$mime]) || @getimagesize($file['tmp_name']) === false) {
        throw new RuntimeException('Envie uma foto em JPG, PNG ou WEBP.');
    }

    $relative = date('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . RECEIPT_MIME_EXT[$mime];
    $target = receipt_file_path($relative);
    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0750, true) && !is_dir(dirname($target))) {
        throw new RuntimeException('Não foi possível salvar a imagem.');
    }
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        throw new RuntimeException('Não foi possível salvar a imagem.');
    }
    chmod($target, 0640);
    return $relative;
}

function delete_receipt_file(?string $relative): void
{
    $path = $relative ? receipt_file_path($relative) : null;
    if ($path !== null && is_file($path)) {
        unlink($path);
    }
}

/**
 * Pede à OpenAI para ler o recibo. Retorna [campos normalizados, resposta bruta].
 * @return array{0: array<string, mixed>, 1: string}
 */
function analyze_receipt_image(string $relative): array
{
    $path = receipt_file_path($relative);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $dataUrl = 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($path));

    $expenseCategories = array_values(array_map(
        static fn (array $c): string => $c['name'],
        array_filter(active_categories(), static fn (array $c): bool => $c['type'] === 'despesa')
    ));

    $schema = [
        'type' => 'object',
        'additionalProperties' => false,
        'required' => ['estabelecimento', 'valor', 'data', 'categoria', 'descricao', 'forma_pagamento'],
        'properties' => [
            'estabelecimento' => ['type' => ['string', 'null'], 'description' => 'Nome fantasia da loja/empresa.'],
            'valor'           => ['type' => ['number', 'null'], 'description' => 'Valor TOTAL pago, em reais. Ex.: 250.9'],
            'data'            => ['type' => ['string', 'null'], 'description' => 'Data da compra no formato YYYY-MM-DD.'],
            'categoria'       => ['type' => 'string', 'enum' => $expenseCategories],
            'descricao'       => ['type' => ['string', 'null'], 'description' => 'Resumo curto do que foi comprado (até 60 caracteres).'],
            'forma_pagamento' => ['type' => ['string', 'null'], 'enum' => array_merge(PAYMENT_METHODS, [null])],
        ],
    ];

    $response = openai_chat([
        'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
        'temperature' => 0,
        'response_format' => [
            'type' => 'json_schema',
            'json_schema' => ['name' => 'recibo', 'strict' => true, 'schema' => $schema],
        ],
        'messages' => [
            [
                'role' => 'system',
                'content' => 'Você lê recibos, notas fiscais e comprovantes brasileiros e extrai os dados. '
                    . 'Use o valor TOTAL (não subtotal). Se um dado não estiver legível, use null. '
                    . 'Hoje é ' . date('Y-m-d') . '; se o ano não aparecer, use o ano atual.',
            ],
            [
                'role' => 'user',
                'content' => [
                    ['type' => 'text', 'text' => 'Extraia os dados deste recibo.'],
                    ['type' => 'image_url', 'image_url' => ['url' => $dataUrl, 'detail' => 'high']],
                ],
            ],
        ],
    ]);

    $raw = (string) ($response['choices'][0]['message']['content'] ?? '');
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        throw new RuntimeException('A IA não conseguiu ler o recibo.');
    }

    return [normalize_receipt_fields($data), $raw];
}

/** Converte o JSON da IA nos campos do formulário, descartando o que vier inválido. */
function normalize_receipt_fields(array $data): array
{
    $fields = ['type' => 'despesa'];

    if (is_numeric($data['valor'] ?? null) && (float) $data['valor'] > 0) {
        $fields['amount'] = cents_to_input((int) round(((float) $data['valor']) * 100));
    }
    if (is_string($data['data'] ?? null) && is_valid_date($data['data'])) {
        $fields['date'] = $data['data'];
    }
    if (is_string($data['estabelecimento'] ?? null)) {
        $fields['merchant'] = mb_substr(trim($data['estabelecimento']), 0, 120);
    }
    if (is_string($data['descricao'] ?? null)) {
        $fields['description'] = mb_substr(trim($data['descricao']), 0, 500);
    }
    if (in_array($data['forma_pagamento'] ?? null, PAYMENT_METHODS, true)) {
        $fields['payment_method'] = $data['forma_pagamento'];
    }
    foreach (active_categories() as $c) {
        if ($c['type'] === 'despesa' && $c['name'] === ($data['categoria'] ?? null)) {
            $fields['category_id'] = (int) $c['id'];
        }
    }
    return $fields;
}

/**
 * Recibos analisados que ainda não foram salvos ficam na sessão do usuário.
 * Só um recibo que passou por aqui pode ser ligado a um lançamento.
 */
function remember_pending_receipt(string $relative, ?string $raw): string
{
    $token = bin2hex(random_bytes(16));
    $_SESSION['pending_receipts'][$token] = ['file' => $relative, 'raw' => $raw];
    // Guarda só os 10 mais recentes
    $_SESSION['pending_receipts'] = array_slice($_SESSION['pending_receipts'], -10, null, true);
    return $token;
}

/** @return array{file:string, raw:?string}|null */
function take_pending_receipt(string $token): ?array
{
    $item = $_SESSION['pending_receipts'][$token] ?? null;
    unset($_SESSION['pending_receipts'][$token]);
    return $item;
}

function peek_pending_receipt(string $token): ?array
{
    return $_SESSION['pending_receipts'][$token] ?? null;
}
