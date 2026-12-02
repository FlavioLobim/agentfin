<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_login();

render_header('Mais', 'mais', $user);
?>
<h1 class="h4 mb-3">Mais</h1>

<section class="glass-card mb-3">
    <div class="d-flex align-items-center gap-3">
        <div class="avatar avatar-lg"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></div>
        <div>
            <strong><?= e($user['name']) ?></strong>
            <div class="text-soft small"><?= e($user['email']) ?></div>
        </div>
    </div>
</section>

<form method="post" action="/logout.php">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-pill btn-glass w-100">
        <i class="bi bi-box-arrow-right me-2"></i>Sair
    </button>
</form>
<?php
render_footer('mais');
