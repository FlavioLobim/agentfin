<?php
declare(strict_types=1);

const LOGIN_MAX_FAILURES = 5;   // tentativas erradas...
const LOGIN_WINDOW_MINUTES = 15; // ...dentro desta janela bloqueiam o login

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off';
    session_name('agentfin');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https || is_production(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

/** @return array{id:int, name:string, email:string, role:string}|null */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        redirect('/index.php');
    }

    // Confere no banco a cada página: quem foi desativado sai na hora,
    // e mudanças de nome/e-mail/tipo de acesso valem sem precisar entrar de novo.
    $stmt = db()->prepare('SELECT id, name, email, role, active FROM users WHERE id = ?');
    $stmt->execute([$user['id']]);
    $fresh = $stmt->fetch();
    if (!$fresh || !(int) $fresh['active']) {
        logout();
        start_session();
        flash('error', 'Seu acesso foi desativado.');
        redirect('/index.php');
    }

    $_SESSION['user'] = [
        'id'    => (int) $fresh['id'],
        'name'  => $fresh['name'],
        'email' => $fresh['email'],
        'role'  => $fresh['role'],
    ];
    return $_SESSION['user'];
}

function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        exit('Acesso negado.');
    }
    return $user;
}

function too_many_attempts(string $email): bool
{
    $stmt = db()->prepare(
        "SELECT COUNT(*) FROM login_attempts
          WHERE success = 0
            AND (email = :email OR ip = :ip)
            AND created_at >= datetime('now', :window)"
    );
    $stmt->execute([
        ':email'  => $email,
        ':ip'     => client_ip(),
        ':window' => '-' . LOGIN_WINDOW_MINUTES . ' minutes',
    ]);
    return (int) $stmt->fetchColumn() >= LOGIN_MAX_FAILURES;
}

function record_attempt(string $email, bool $success): void
{
    db()->prepare('INSERT INTO login_attempts (email, ip, success) VALUES (?, ?, ?)')
        ->execute([$email, client_ip(), $success ? 1 : 0]);
}

/**
 * Tenta logar. Retorna null em caso de sucesso ou a mensagem de erro.
 */
function attempt_login(string $email, string $password): ?string
{
    $email = mb_strtolower(trim($email));

    if (too_many_attempts($email)) {
        return 'Muitas tentativas. Aguarde ' . LOGIN_WINDOW_MINUTES . ' minutos e tente de novo.';
    }

    $stmt = db()->prepare('SELECT id, name, email, role, password_hash, active FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        record_attempt($email, false);
        return 'E-mail ou senha incorretos.';
    }
    if (!(int) $user['active']) {
        record_attempt($email, false);
        return 'Este usuário está desativado.';
    }

    record_attempt($email, true);
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'    => (int) $user['id'],
        'name'  => $user['name'],
        'email' => $user['email'],
        'role'  => $user['role'],
    ];
    return null;
}

function logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}
