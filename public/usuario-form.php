<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_admin();

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$existing = $id ? find_user($id) : null;
if ($id && $existing === null) {
    flash('error', 'Usuário não encontrado.');
    redirect('/usuarios.php');
}
$isSelf = $existing && (int) $existing['id'] === $user['id'];

$errors = [];
$form = [
    'name'           => (string) ($existing['name'] ?? ''),
    'email'          => (string) ($existing['email'] ?? ''),
    'whatsapp_phone' => (string) ($existing['whatsapp_phone'] ?? ''),
    'role'           => (string) ($existing['role'] ?? 'user'),
];

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($existing && in_array($action, ['activate', 'deactivate'], true)) {
        $error = set_user_active($existing, $action === 'activate', $user['id']);
        flash($error ? 'error' : 'success', $error ?? ($action === 'activate' ? 'Usuário reativado.' : 'Usuário desativado. Os lançamentos dele continuam na base.'));
        redirect($error ? '/usuario-form.php?id=' . (int) $existing['id'] : '/usuarios.php');
    }

    [$data, $errors] = validate_user($_POST, $existing);
    $form = array_merge($form, array_intersect_key($data, $form));

    if (!$errors) {
        save_user($data, $existing ? (int) $existing['id'] : null);
        flash('success', $existing ? 'Usuário atualizado.' : 'Usuário criado. Passe o e-mail e a senha para a pessoa.');
        redirect('/usuarios.php');
    }
}

$title = $existing ? 'Editar usuário' : 'Novo usuário';
$fieldError = static fn (string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback d-block">' . e($errors[$f]) . '</div>' : '';
$invalid = static fn (string $f): string => isset($errors[$f]) ? ' is-invalid' : '';

render_header($title, 'usuarios', $user);
?>
<div class="d-flex align-items-center gap-2 mb-3">
    <a href="/usuarios.php" class="btn-back" aria-label="Voltar"><i class="bi bi-chevron-left"></i></a>
    <h1 class="h4 mb-0"><?= e($title) ?></h1>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger glass-alert">Confira os campos destacados.</div>
<?php endif; ?>

<form method="post" class="glass-card form-card" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">

    <div class="mb-3">
        <label for="name" class="form-label">Nome</label>
        <input type="text" class="form-control glass-input<?= $invalid('name') ?>" id="name" name="name"
               value="<?= e($form['name']) ?>" maxlength="60" required>
        <?= $fieldError('name') ?>
    </div>
    <div class="mb-3">
        <label for="email" class="form-label">E-mail (é o login)</label>
        <input type="email" class="form-control glass-input<?= $invalid('email') ?>" id="email" name="email"
               value="<?= e($form['email']) ?>" autocomplete="off" required>
        <?= $fieldError('email') ?>
    </div>
    <div class="mb-3">
        <label for="whatsapp_phone" class="form-label">WhatsApp <span class="text-soft">(opcional)</span></label>
        <input type="tel" inputmode="numeric" class="form-control glass-input<?= $invalid('whatsapp_phone') ?>" id="whatsapp_phone"
               name="whatsapp_phone" value="<?= e($form['whatsapp_phone']) ?>" placeholder="5534999998888">
        <div class="form-text text-soft">Para os avisos no WhatsApp (em breve).</div>
        <?= $fieldError('whatsapp_phone') ?>
    </div>
    <div class="mb-3">
        <label for="role" class="form-label">Tipo de acesso</label>
        <select class="form-select glass-input<?= $invalid('role') ?>" id="role" name="role">
            <?php foreach (USER_ROLES as $value => $label): ?>
                <option value="<?= $value ?>" <?= $form['role'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $fieldError('role') ?>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6">
            <label for="password" class="form-label"><?= $existing ? 'Nova senha' : 'Senha' ?></label>
            <input type="password" class="form-control glass-input<?= $invalid('password') ?>" id="password" name="password"
                   autocomplete="new-password" minlength="<?= PASSWORD_MIN_LENGTH ?>" <?= $existing ? '' : 'required' ?>>
        </div>
        <div class="col-6">
            <label for="password_confirm" class="form-label">Repita</label>
            <input type="password" class="form-control glass-input<?= $invalid('password') ?>" id="password_confirm"
                   name="password_confirm" autocomplete="new-password">
        </div>
        <div class="col-12 mt-1">
            <?= $fieldError('password') ?>
            <div class="form-text text-soft">
                <?= $existing ? 'Deixe em branco para manter a senha atual.' : 'Pelo menos ' . PASSWORD_MIN_LENGTH . ' caracteres. A pessoa pode trocar depois em Mais → Trocar senha.' ?>
            </div>
        </div>
    </div>

    <button type="submit" class="btn btn-pill btn-primary w-100"><?= $existing ? 'Salvar alterações' : 'Criar usuário' ?></button>
</form>

<?php if ($existing && !$isSelf): ?>
    <form method="post" class="mt-3"
          <?= (int) $existing['active'] ? 'data-confirm="Desativar este usuário? Ele não consegue mais entrar, mas os lançamentos dele continuam."' : '' ?>>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= (int) $existing['active'] ? 'deactivate' : 'activate' ?>">
        <button type="submit" class="btn btn-pill <?= (int) $existing['active'] ? 'btn-outline-danger' : 'btn-glass' ?> w-100">
            <?php if ((int) $existing['active']): ?>
                <i class="bi bi-person-slash me-1"></i> Desativar acesso
            <?php else: ?>
                <i class="bi bi-person-check me-1"></i> Reativar acesso
            <?php endif; ?>
        </button>
    </form>
<?php endif; ?>
<?php
render_footer('usuarios', false);
