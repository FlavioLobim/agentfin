<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
ensure_current_month_recurring();

$month = (string) ($_GET['month'] ?? date('Y-m'));
if (!is_valid_month($month)) {
    $month = date('Y-m');
}
$filters = [
    'month'   => $month,
    'type'    => (string) ($_GET['type'] ?? ''),
    'status'  => (string) ($_GET['status'] ?? ''),
    'user_id' => (int) ($_GET['user_id'] ?? 0),
];

$items = list_transactions($filters);
$income = $expense = 0;
foreach ($items as $t) {
    if ($t['type'] === 'receita') {
        $income += (int) $t['amount_cents'];
    } else {
        $expense += (int) $t['amount_cents'];
    }
}

/** Monta a URL da lista mantendo os filtros e trocando alguns. */
$url = static function (array $changes) use ($filters): string {
    $query = array_filter(array_merge($filters, $changes), static fn ($v) => $v !== '' && $v !== 0);
    return '/transactions.php?' . http_build_query($query);
};

render_header('Lançamentos', 'lancamentos', $user);
?>
<div class="month-nav mb-3">
    <a href="<?= e($url(['month' => shift_month($month, -1)])) ?>" aria-label="Mês anterior"><i class="bi bi-chevron-left"></i></a>
    <h1 class="h5 mb-0"><?= e(mb_convert_case(mb_substr(month_label($month), 0, 1), MB_CASE_UPPER) . mb_substr(month_label($month), 1)) ?></h1>
    <a href="<?= e($url(['month' => shift_month($month, 1)])) ?>" aria-label="Próximo mês"><i class="bi bi-chevron-right"></i></a>
</div>

<section class="stat-grid mb-3">
    <div class="glass-card stat">
        <span class="text-soft small">Receitas</span>
        <strong class="text-income"><?= e(money($income)) ?></strong>
    </div>
    <div class="glass-card stat">
        <span class="text-soft small">Despesas</span>
        <strong class="text-expense"><?= e(money($expense)) ?></strong>
    </div>
</section>

<div class="chips mb-2" aria-label="Filtrar por tipo">
    <a class="chip<?= $filters['type'] === '' ? ' active' : '' ?>" href="<?= e($url(['type' => ''])) ?>">Tudo</a>
    <a class="chip<?= $filters['type'] === 'despesa' ? ' active' : '' ?>" href="<?= e($url(['type' => 'despesa'])) ?>">Despesas</a>
    <a class="chip<?= $filters['type'] === 'receita' ? ' active' : '' ?>" href="<?= e($url(['type' => 'receita'])) ?>">Receitas</a>
    <span class="chip-sep"></span>
    <a class="chip<?= $filters['status'] === 'previsto' ? ' active' : '' ?>"
       href="<?= e($url(['status' => $filters['status'] === 'previsto' ? '' : 'previsto'])) ?>">Previstos</a>
</div>
<div class="chips mb-3" aria-label="Filtrar por pessoa">
    <a class="chip<?= $filters['user_id'] === 0 ? ' active' : '' ?>" href="<?= e($url(['user_id' => 0])) ?>">Todos</a>
    <?php foreach (active_users() as $u): ?>
        <a class="chip<?= $filters['user_id'] === (int) $u['id'] ? ' active' : '' ?>"
           href="<?= e($url(['user_id' => (int) $u['id']])) ?>"><?= e($u['name']) ?></a>
    <?php endforeach; ?>
</div>

<?php if (!$items): ?>
    <section class="glass-card empty-state">
        <i class="bi bi-inbox"></i>
        <p class="mb-0">Nenhum lançamento aqui. Toque no <strong>+</strong> para adicionar.</p>
    </section>
<?php else: ?>
    <ul class="glass-card tx-list">
        <?php foreach ($items as $t) {
            render_transaction_item($t);
        } ?>
    </ul>
<?php endif; ?>
<?php
render_footer('lancamentos');
