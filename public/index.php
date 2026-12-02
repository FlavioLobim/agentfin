<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

if (current_user()) {
    redirect('/dashboard.php');
}

$error = null;
$email = '';

if (is_post()) {
    csrf_verify();
    $email = (string) ($_POST['email'] ?? '');
    $error = attempt_login($email, (string) ($_POST['password'] ?? ''));
    if ($error === null) {
        redirect('/dashboard.php');
    }
}

render_head('Entrar');
?>
<body class="app auth">
<div class="bg-orbs" aria-hidden="true"></div>

<main class="auth-wrap">
    <div class="glass-card auth-card">
        <div class="brand brand-lg mb-1">
            <span class="brand-dot"></span>
            <span>AgentFin</span>
        </div>
        <p class="text-soft mb-4">Finanças da casa</p>

        <?php render_flashes(); ?>
        <?php if ($error): ?>
            <div class="alert alert-danger glass-alert" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label for="email" class="form-label">E-mail</label>
                <input type="email" class="form-control glass-input" id="email" name="email"
                       value="<?= e($email) ?>" autocomplete="username" required autofocus>
            </div>
            <div class="mb-4">
                <label for="password" class="form-label">Senha</label>
                <input type="password" class="form-control glass-input" id="password" name="password"
                       autocomplete="current-password" required>
            </div>
            <button type="submit" class="btn btn-pill btn-primary w-100">Entrar</button>
        </form>
    </div>
</main>
</body>
</html>
