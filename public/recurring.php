<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
ensure_current_month_recurring();

$items = list_recurring();
$totalIncome = $totalExpense = 0;
foreach ($items as $r) {
    if ((int) $r['active'] && $r['start_month'] <= date('Y-m') && ($r['end_month'] === null || $r['end_month'] >= date('Y-m'))) {
        $r['type'] === 'receita' ? $totalIncome += (int) $r['amount_cents'] : $totalExpense += (int) $r['amount_cents'];
    }
}

render_header('Fixos', 'fixos', $user);
?>
<div class="d-flex justify-content-between align-items-center mb-1">
    <h1 class="h4 mb-0">Fixos do mês</h1>
    <a href="/recurring-form.php" class="btn btn-sm btn-pill btn-primary"><i class="bi bi-plus-lg me-1"></i>Novo</a>
</div>
<p class="text-soft small mb-3">Contas e receitas que se repetem. Todo mês elas entram sozinhas como <strong>previstas</strong>.</p>

<section class="stat-grid mb-3">
    <div class="glass-card stat">
        <span class="text-soft small">Receitas fixas</span>
        <strong class="text-income"><?= e(money($totalIncome)) ?></strong>
    </div>
    <div class="glass-card stat">
        <span class="text-soft small">Despesas fixas</span>
        <strong class="text-expense"><?= e(money($totalExpense)) ?></strong>
    </div>
</section>

<?php if (!$items): ?>
    <section class="glass-card empty-state">
        <i class="bi bi-arrow-repeat"></i>
        <p class="mb-0">Cadastre aluguel, salário, internet, escola… Toque em <strong>Novo</strong>.</p>
    </section>
<?php else: ?>
    <ul class="glass-card tx-list">
        <?php foreach ($items as $r):
            $isIncome = $r['type'] === 'receita';
            $active = (int) $r['active'] === 1;
            ?>
            <li class="tx-item<?= $active ? '' : ' is-inactive' ?>">
                <a class="tx-main" href="/recurring-form.php?id=<?= (int) $r['id'] ?>">
                    <span class="tx-icon <?= $isIncome ? 'is-income' : 'is-expense' ?>">
                        <i class="bi <?= e($r['category_icon'] ?: 'bi-tag') ?>"></i>
                    </span>
                    <span class="tx-text">
                        <span class="tx-title"><?= e($r['description']) ?></span>
                        <span class="tx-meta">
                            Todo dia <?= (int) $r['day_of_month'] ?> · <?= e($r['category_name']) ?> · <?= e($r['user_name']) ?>
                            <?= $active ? '' : ' · pausado' ?>
                            <?= $r['end_month'] ? ' · até ' . e(substr($r['end_month'], 5, 2) . '/' . substr($r['end_month'], 0, 4)) : '' ?>
                        </span>
                    </span>
                    <span class="tx-amount <?= $isIncome ? 'text-income' : 'text-expense' ?>">
                        <?= $isIncome ? '+' : '−' ?> <?= e(money((int) $r['amount_cents'])) ?>
                    </span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
<?php
render_footer('fixos');
