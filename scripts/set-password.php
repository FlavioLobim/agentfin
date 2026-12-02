<?php
declare(strict_types=1);

// Define a senha de um usuário.
// Uso: php scripts/set-password.php email@exemplo.com

if (PHP_SAPI !== 'cli') {
    exit('Execute pela linha de comando.');
}

require __DIR__ . '/../src/bootstrap.php';

$email = mb_strtolower(trim($argv[1] ?? ''));
if ($email === '') {
    fwrite(STDERR, "Uso: php scripts/set-password.php EMAIL\n");
    exit(1);
}

$stmt = db()->prepare('SELECT id FROM users WHERE email = ?');
$stmt->execute([$email]);
$id = $stmt->fetchColumn();
if (!$id) {
    fwrite(STDERR, "Usuário não encontrado: {$email}\n");
    exit(1);
}

// Lê a senha sem mostrar na tela (quando o terminal permite)
echo 'Nova senha (mín. 8 caracteres): ';
$hide = DIRECTORY_SEPARATOR === '/' && stream_isatty(STDIN);
if ($hide) {
    shell_exec('stty -echo');
}
$password = trim((string) fgets(STDIN));
if ($hide) {
    shell_exec('stty echo');
    echo "\n";
}

if (mb_strlen($password) < 8) {
    fwrite(STDERR, "Senha muito curta.\n");
    exit(1);
}

db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
    ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);

echo "Senha atualizada para {$email}.\n";
