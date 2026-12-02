<?php
declare(strict_types=1);

const PASSWORD_MIN_LENGTH = 8;
const USER_ROLES = ['user' => 'Usuário', 'admin' => 'Administrador'];

function list_users(): array
{
    return db()->query('SELECT id, name, email, role, whatsapp_phone, active FROM users ORDER BY active DESC, name')
        ->fetchAll();
}

function find_user(int $id): ?array
{
    $stmt = db()->prepare('SELECT id, name, email, role, whatsapp_phone, active FROM users WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function count_active_admins(?int $exceptId = null): int
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM users WHERE role = 'admin' AND active = 1 AND id != ?");
    $stmt->execute([$exceptId ?? 0]);
    return (int) $stmt->fetchColumn();
}

/** Valida senha nova + confirmação. Retorna mensagem de erro ou null. */
function password_problem(string $password, string $confirm): ?string
{
    if (mb_strlen($password) < PASSWORD_MIN_LENGTH) {
        return 'A senha precisa ter pelo menos ' . PASSWORD_MIN_LENGTH . ' caracteres.';
    }
    if ($password !== $confirm) {
        return 'As duas senhas não são iguais.';
    }
    return null;
}

/**
 * Valida o formulário de usuário (criar ou editar).
 * Na criação a senha é obrigatória; na edição, opcional (vazia = não muda).
 * @return array{0: array, 1: array<string,string>}
 */
function validate_user(array $input, ?array $existing): array
{
    $errors = [];
    $data = [
        'name'           => trim((string) ($input['name'] ?? '')),
        'email'          => mb_strtolower(trim((string) ($input['email'] ?? ''))),
        'whatsapp_phone' => preg_replace('/\D+/', '', (string) ($input['whatsapp_phone'] ?? '')),
        'role'           => (string) ($input['role'] ?? 'user'),
        'password'       => (string) ($input['password'] ?? ''),
    ];

    if ($data['name'] === '' || mb_strlen($data['name']) > 60) {
        $errors['name'] = 'Informe o nome (até 60 letras).';
    }
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'E-mail inválido.';
    } else {
        $stmt = db()->prepare('SELECT id FROM users WHERE email = ? AND id != ?');
        $stmt->execute([$data['email'], $existing['id'] ?? 0]);
        if ($stmt->fetchColumn()) {
            $errors['email'] = 'Já existe um usuário com este e-mail.';
        }
    }
    if (preg_match('/^\d{10,11}$/', $data['whatsapp_phone'])) {
        $data['whatsapp_phone'] = '55' . $data['whatsapp_phone']; // só DDD + número: assume Brasil
    }
    if ($data['whatsapp_phone'] !== '' && !preg_match('/^\d{12,15}$/', $data['whatsapp_phone'])) {
        $errors['whatsapp_phone'] = 'Use DDI + DDD + número, ex.: 5534999998888.';
    }
    if (!isset(USER_ROLES[$data['role']])) {
        $errors['role'] = 'Escolha o tipo de acesso.';
    } elseif ($existing && $existing['role'] === 'admin' && $data['role'] !== 'admin'
        && (int) $existing['active'] === 1 && count_active_admins((int) $existing['id']) === 0) {
        $errors['role'] = 'Precisa ficar pelo menos um administrador.';
    }
    if ($existing === null || $data['password'] !== '') {
        $problem = password_problem($data['password'], (string) ($input['password_confirm'] ?? ''));
        if ($problem !== null) {
            $errors['password'] = $problem;
        }
    }

    return [$data, $errors];
}

function save_user(array $data, ?int $id = null): int
{
    $phone = $data['whatsapp_phone'] !== '' ? $data['whatsapp_phone'] : null;
    if ($id === null) {
        db()->prepare('INSERT INTO users (name, email, password_hash, role, whatsapp_phone) VALUES (?, ?, ?, ?, ?)')
            ->execute([$data['name'], $data['email'], password_hash($data['password'], PASSWORD_DEFAULT), $data['role'], $phone]);
        return (int) db()->lastInsertId();
    }

    db()->prepare('UPDATE users SET name = ?, email = ?, role = ?, whatsapp_phone = ? WHERE id = ?')
        ->execute([$data['name'], $data['email'], $data['role'], $phone, $id]);
    if ($data['password'] !== '') {
        set_user_password($id, $data['password']);
    }
    return $id;
}

function set_user_password(int $id, string $password): void
{
    db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
}

/** Ativa/desativa. Retorna mensagem de erro ou null. */
function set_user_active(array $target, bool $active, int $currentUserId): ?string
{
    if (!$active && (int) $target['id'] === $currentUserId) {
        return 'Você não pode desativar o seu próprio acesso.';
    }
    if (!$active && $target['role'] === 'admin' && count_active_admins((int) $target['id']) === 0) {
        return 'Precisa ficar pelo menos um administrador ativo.';
    }
    db()->prepare('UPDATE users SET active = ? WHERE id = ?')->execute([$active ? 1 : 0, (int) $target['id']]);
    return null;
}

/**
 * Troca a própria senha conferindo a atual.
 * @return array<string,string> erros por campo (vazio = sucesso)
 */
function change_own_password(int $userId, string $current, string $new, string $confirm): array
{
    $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $hash = (string) $stmt->fetchColumn();

    if ($hash === '' || !password_verify($current, $hash)) {
        return ['current' => 'Senha atual incorreta.'];
    }
    $problem = password_problem($new, $confirm);
    if ($problem !== null) {
        return ['password' => $problem];
    }
    if (password_verify($new, $hash)) {
        return ['password' => 'A nova senha precisa ser diferente da atual.'];
    }
    set_user_password($userId, $new);
    return [];
}
