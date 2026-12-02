<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_admin();
$users = list_users();

render_header('Usuários', 'usuarios', $user);
?>
<div class="d-flex justify-content-between align-items-center mb-1">
    <div class="d-flex align-items-center gap-2">
        <a href="/mais.php" class="btn-back" aria-label="Voltar"><i class="bi bi-chevron-left"></i></a>
        <h1 class="h4 mb-0">Usuários</h1>
    </div>
    <a href="/usuario-form.php" class="btn btn-sm btn-pill btn-primary"><i class="bi bi-plus-lg me-1"></i>Novo</a>
</div>
<p class="text-soft small mb-3">Todos veem e lançam na mesma base da casa. O administrador também gerencia os usuários.</p>

<ul class="glass-card tx-list">
    <?php foreach ($users as $u):
        $active = (int) $u['active'] === 1;
        ?>
        <li class="tx-item<?= $active ? '' : ' is-inactive' ?>">
            <a class="tx-main" href="/usuario-form.php?id=<?= (int) $u['id'] ?>">
                <span class="avatar"><?= e(mb_strtoupper(mb_substr($u['name'], 0, 1))) ?></span>
                <span class="tx-text">
                    <span class="tx-title"><?= e($u['name']) ?><?= (int) $u['id'] === $user['id'] ? ' (você)' : '' ?></span>
                    <span class="tx-meta"><?= e($u['email']) ?></span>
                </span>
                <span class="text-soft small text-end">
                    <?= e(USER_ROLES[$u['role']] ?? $u['role']) ?><?= $active ? '' : '<br>desativado' ?>
                </span>
            </a>
        </li>
    <?php endforeach; ?>
</ul>
<?php
render_footer('usuarios', false);
