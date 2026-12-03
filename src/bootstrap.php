<?php
declare(strict_types=1);

require __DIR__ . '/config.php';
require __DIR__ . '/database.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/csrf.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/transactions.php';
require __DIR__ . '/openai.php';
require __DIR__ . '/receipts.php';
require __DIR__ . '/recurring.php';
require __DIR__ . '/dashboard.php';
require __DIR__ . '/users.php';
require __DIR__ . '/categories.php';
require __DIR__ . '/reports.php';
require __DIR__ . '/views/layout.php';

if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', is_production() ? '0' : '1');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    start_session();
}
