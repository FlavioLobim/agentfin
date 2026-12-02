<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__));

/**
 * Carrega o arquivo .env (formato CHAVE=valor) para $_ENV.
 * Linhas vazias e comentários (#) são ignorados.
 */
function load_env(string $file): void
{
    if (!is_file($file)) {
        return;
    }
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = array_map('trim', explode('=', $line, 2));
        // Remove comentário no fim da linha (" # ...") e aspas
        $value = preg_replace('/\s+#.*$/', '', $value);
        $value = trim($value, "\"'");
        $_ENV[$key] = $value;
    }
}

function env(string $key, ?string $default = null): ?string
{
    $value = $_ENV[$key] ?? getenv($key);
    return ($value === false || $value === '') ? $default : (string) $value;
}

function is_production(): bool
{
    return env('APP_ENV', 'local') === 'production';
}

function storage_path(string $path = ''): string
{
    return ROOT_PATH . '/storage' . ($path !== '' ? '/' . ltrim($path, '/') : '');
}

load_env(ROOT_PATH . '/.env');
date_default_timezone_set(env('APP_TIMEZONE', 'America/Sao_Paulo'));
