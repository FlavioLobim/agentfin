<?php
declare(strict_types=1);

/**
 * Chamada simples à API da OpenAI (Chat Completions) via cURL.
 * A chave fica só no .env (OPENAI_API_KEY) e nunca vai para o navegador.
 *
 * @throws RuntimeException em erro de rede ou resposta inválida
 */
function openai_chat(array $payload, int $timeout = 60): array
{
    $key = env('OPENAI_API_KEY');
    if ($key === null) {
        throw new RuntimeException('OPENAI_API_KEY não configurada.');
    }
    $base = rtrim(env('OPENAI_BASE_URL', 'https://api.openai.com/v1'), '/');

    $ch = curl_init($base . '/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $key,
        ],
        CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException('Falha de conexão com a OpenAI: ' . $error);
    }
    $json = json_decode((string) $body, true);
    if ($status !== 200 || !is_array($json)) {
        $message = is_array($json) ? ($json['error']['message'] ?? 'erro desconhecido') : 'resposta inválida';
        throw new RuntimeException("OpenAI respondeu {$status}: {$message}");
    }
    return $json;
}
