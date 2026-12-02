<?php
declare(strict_types=1);

// Cria as categorias iniciais e os usuários definidos no .env (USER1_*, USER2_*).
// Pode rodar mais de uma vez: não duplica nada.
// Uso: php database/seed.php

if (PHP_SAPI !== 'cli') {
    exit('Execute pela linha de comando.');
}

require __DIR__ . '/../src/bootstrap.php';

$pdo = db();

// --- Categorias -----------------------------------------------------------
$categories = [
    'despesa' => [
        ['Alimentação', 'bi-cup-hot'],
        ['Mercado', 'bi-cart'],
        ['Transporte', 'bi-bus-front'],
        ['Combustível', 'bi-fuel-pump'],
        ['Moradia', 'bi-house'],
        ['Contas da casa', 'bi-lightning-charge'],
        ['Saúde', 'bi-heart-pulse'],
        ['Lazer', 'bi-controller'],
        ['Compras', 'bi-bag'],
        ['Educação', 'bi-book'],
        ['Assinaturas', 'bi-collection-play'],
        ['Trabalho', 'bi-briefcase'],
        ['Outros', 'bi-three-dots'],
    ],
    'receita' => [
        ['Salário', 'bi-cash-stack'],
        ['Renda extra', 'bi-graph-up-arrow'],
        ['Reembolso', 'bi-arrow-counterclockwise'],
        ['Outros', 'bi-three-dots'],
    ],
];

$insertCategory = $pdo->prepare('INSERT OR IGNORE INTO categories (name, type, icon) VALUES (?, ?, ?)');
$newCategories = 0;
foreach ($categories as $type => $items) {
    foreach ($items as [$name, $icon]) {
        $insertCategory->execute([$name, $type, $icon]);
        $newCategories += $insertCategory->rowCount();
    }
}
echo "Categorias novas: {$newCategories}\n";

// --- Usuários -------------------------------------------------------------
$findUser = $pdo->prepare('SELECT id FROM users WHERE email = ?');
$insertUser = $pdo->prepare(
    'INSERT INTO users (name, email, password_hash, role, whatsapp_phone) VALUES (?, ?, ?, ?, ?)'
);

foreach ([1, 2] as $n) {
    $email = mb_strtolower(trim((string) env("USER{$n}_EMAIL", '')));
    if ($email === '') {
        echo "USER{$n}_EMAIL vazio no .env, pulando.\n";
        continue;
    }
    $findUser->execute([$email]);
    if ($findUser->fetchColumn()) {
        echo "Usuário {$email} já existe.\n";
        continue;
    }

    $password = substr(strtr(base64_encode(random_bytes(12)), '+/', 'xy'), 0, 12);
    $insertUser->execute([
        env("USER{$n}_NAME", "Usuário {$n}"),
        $email,
        password_hash($password, PASSWORD_DEFAULT),
        env("USER{$n}_ROLE", 'user') === 'admin' ? 'admin' : 'user',
        preg_replace('/\D/', '', (string) env("USER{$n}_PHONE", '')) ?: null,
    ]);
    echo "Usuário criado: {$email}  senha provisória: {$password}\n";
}

echo "Pronto. Troque as senhas com: php scripts/set-password.php EMAIL\n";
