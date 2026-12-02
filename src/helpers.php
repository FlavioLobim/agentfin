<?php
declare(strict_types=1);

/** Escapa texto para HTML. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** Formata centavos em reais: 25000 -> "R$ 250,00". */
function money(int $cents): string
{
    $sign = $cents < 0 ? '-' : '';
    return $sign . 'R$ ' . number_format(abs($cents) / 100, 2, ',', '.');
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** @return array<int, array{type:string, message:string}> */
function take_flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'cli';
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Só aceita caminhos internos ("/algo"), para evitar redirecionar para outro site. */
function safe_back(?string $url, string $fallback): string
{
    $url = (string) $url;
    return (str_starts_with($url, '/') && !str_starts_with($url, '//') && !str_contains($url, '\\')) ? $url : $fallback;
}
