<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
$type = (string) ($_GET['type'] ?? 'despesa');
if (!isset(TRANSACTION_TYPES[$type])) {
    $type = 'despesa';
}
$all = list_categories();
$items = array_values(array_filter($all, static fn ($c) => $c['type'] === $type));
$counts = ['despesa' => 0, 'receita' => 0];
foreach ($all as $c) {
    $counts[$c['type']]++;
}

render_header('Categorias', 'categorias', $user);
?>
<div class="d-flex justify-content-between align-items-center mb-1">
    <div class="d-flex align-items-center gap-2">
        <a href="/mais.php" class="btn-back d-lg-none" aria-label="Voltar"><i class="bi bi-chevron-left"></i></a>
        <h1 class="h4 mb-0">Categorias</h1>
    </div>
    <a href="/categoria-form.php?type=<?= e($type) ?>" class="btn btn-sm btn-pill btn-primary"><i class="bi bi-plus-lg me-1"></i>Nova</a>
</div>
<p class="text-soft small mb-3">Organizam os lançamentos e os gráficos. Uma categoria já usada pode ser desativada: ela some dos formulários, mas o histórico continua.</p>

<div class="segmented segmented-sm mb-3" role="tablist" aria-label="Tipo">
    <?php foreach (TRANSACTION_TYPES as $value => $label): ?>
        <a href="/categorias.php?type=<?= $value ?>" role="tab" aria-selected="<?= $value === $type ? 'true' : 'false' ?>"
           class="segmented-option is-<?= $value ?><?= $value === $type ? ' is-active' : '' ?>">
            <?= e($label) ?>s <span class="opacity-75">(<?= $counts[$value] ?>)</span>
        </a>
    <?php endforeach; ?>
</div>

<ul class="glass-card tx-list">
    <?php foreach ($items as $c):
        $active = (int) $c['active'] === 1;
        $uses = (int) $c['uses'];
        ?>
        <li class="tx-item<?= $active ? '' : ' is-inactive' ?>">
            <a class="tx-main" href="/categoria-form.php?id=<?= (int) $c['id'] ?>">
                <span class="tx-icon <?= $type === 'receita' ? 'is-income' : 'is-expense' ?>"><i class="bi <?= e($c['icon'] ?: 'bi-tag') ?>"></i></span>
                <span class="tx-text">
                    <span class="tx-title"><?= e($c['name']) ?></span>
                    <span class="tx-meta">
                        <?= $uses === 0 ? 'Sem lançamentos' : ($uses === 1 ? '1 lançamento' : $uses . ' lançamentos') ?>
                        <?php if ((int) $c['fixed_uses'] > 0): ?> · <?= (int) $c['fixed_uses'] ?> fixo<?= (int) $c['fixed_uses'] > 1 ? 's' : '' ?><?php endif; ?>
                    </span>
                </span>
                <?php if (!$active): ?><span class="text-soft small">desativada</span><?php endif; ?>
                <i class="bi bi-chevron-right text-soft"></i>
            </a>
        </li>
    <?php endforeach; ?>
</ul>
<?php
render_footer('categorias', false);
