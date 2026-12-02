<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
$errors = [];

if (is_post()) {
    csrf_verify();
    $errors = change_own_password(
        $user['id'],
        (string) ($_POST['current'] ?? ''),
        (string) ($_POST['password'] ?? ''),
        (string) ($_POST['password_confirm'] ?? '')
    );
    if (!$errors) {
        session_regenerate_id(true);
        flash('success', 'Senha trocada. Use a nova senha no próximo acesso.');
        redirect('/mais.php');
    }
}

$fieldError = static fn (string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback d-block">' . e($errors[$f]) . '</div>' : '';
$invalid = static fn (string $f): string => isset($errors[$f]) ? ' is-invalid' : '';

render_header('Trocar senha', 'senha', $user);
?>
<div class="d-flex align-items-center gap-2 mb-3">
    <a href="/mais.php" class="btn-back" aria-label="Voltar"><i class="bi bi-chevron-left"></i></a>
    <h1 class="h4 mb-0">Trocar senha</h1>
</div>

<form method="post" class="glass-card form-card" novalidate>
    <?= csrf_field() ?>
    <input type="text" name="username" value="<?= e($user['email']) ?>" autocomplete="username" hidden>

    <div class="mb-3">
        <label for="current" class="form-label">Senha atual</label>
        <input type="password" class="form-control glass-input<?= $invalid('current') ?>" id="current" name="current"
               autocomplete="current-password" required autofocus>
        <?= $fieldError('current') ?>
    </div>
    <div class="mb-3">
        <label for="password" class="form-label">Nova senha</label>
        <input type="password" class="form-control glass-input<?= $invalid('password') ?>" id="password" name="password"
               autocomplete="new-password" minlength="<?= PASSWORD_MIN_LENGTH ?>" required>
        <div class="form-text text-soft">Pelo menos <?= PASSWORD_MIN_LENGTH ?> caracteres.</div>
        <?= $fieldError('password') ?>
    </div>
    <div class="mb-4">
        <label for="password_confirm" class="form-label">Repita a nova senha</label>
        <input type="password" class="form-control glass-input<?= $invalid('password') ?>" id="password_confirm" name="password_confirm"
               autocomplete="new-password" required>
    </div>
    <button type="submit" class="btn btn-pill btn-primary w-100">Salvar nova senha</button>
</form>
<?php
render_footer('senha', false);
