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
    'category_id' => (int) ($_GET['category_id'] ?? 0),
    'week'    => (int) ($_GET['week'] ?? 0),
    'payment' => (string) ($_GET['payment'] ?? ''),
    'q'       => trim((string) ($_GET['q'] ?? '')),
];
if ($filters['payment'] !== 'nenhuma' && !in_array($filters['payment'], PAYMENT_METHODS, true)) {
    $filters['payment'] = '';
}
$categories = categories_for_filter();
$category = $filters['category_id'] ? find_category($filters['category_id']) : null;
if ($filters['category_id'] && !$category) {
    $filters['category_id'] = 0;
}
// Ao escolher uma categoria, o tipo acompanha
if ($category && $filters['type'] !== '' && $filters['type'] !== $category['type']) {
    $filters['type'] = $category['type'];
}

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
$weekLabel = static function (int $w, string $month): string {
    $last = (int) (new DateTimeImmutable($month . '-01'))->format('t');
    $from = ($w - 1) * 7 + 1;
    return 'Dias ' . $from . '–' . ($w === 5 ? $last : min($w * 7, $last));
};
$hasExtra = $filters['category_id'] || $filters['week'] || $filters['payment'] !== '' || $filters['q'] !== '';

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
    <?php foreach (TRANSACTION_TYPES as $tk => $tl):
        // trocar o tipo tira a categoria, se ela for do outro tipo
        $change = ['type' => $tk] + ($category && $category['type'] !== $tk ? ['category_id' => 0] : []); ?>
        <a class="chip<?= $filters['type'] === $tk ? ' active' : '' ?>" href="<?= e($url($change)) ?>"><?= e($tl) ?>s</a>
    <?php endforeach; ?>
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

<form method="get" action="/transactions.php" class="filter-bar mb-3" role="search">
    <?php foreach (['month', 'type', 'status', 'user_id', 'week'] as $k): ?>
        <?php if ($filters[$k] !== '' && $filters[$k] !== 0): ?>
            <input type="hidden" name="<?= $k ?>" value="<?= e((string) $filters[$k]) ?>">
        <?php endif; ?>
    <?php endforeach; ?>
    <div class="filter-field">
        <i class="bi bi-tags"></i>
        <select name="category_id" class="form-select glass-input" aria-label="Categoria" data-autosubmit>
            <option value="">Todas as categorias</option>
            <?php foreach ($categories as $type => $list):
                if ($filters['type'] !== '' && $filters['type'] !== $type) {
                    continue;
                } ?>
                <optgroup label="<?= e(TRANSACTION_TYPES[$type]) ?>s">
                    <?php foreach ($list as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $filters['category_id'] ? 'selected' : '' ?>>
                            <?= e($c['name']) ?><?= (int) $c['active'] ? '' : ' (desativada)' ?>
                        </option>
                    <?php endforeach; ?>
                </optgroup>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="filter-field">
        <i class="bi bi-credit-card"></i>
        <select name="payment" class="form-select glass-input" aria-label="Forma de pagamento" data-autosubmit>
            <option value="">Todas as formas de pagamento</option>
            <?php foreach (PAYMENT_METHODS as $pm): ?>
                <option value="<?= e($pm) ?>" <?= $filters['payment'] === $pm ? 'selected' : '' ?>><?= e($pm) ?></option>
            <?php endforeach; ?>
            <option value="nenhuma" <?= $filters['payment'] === 'nenhuma' ? 'selected' : '' ?>>Sem forma informada</option>
        </select>
    </div>
    <div class="filter-field">
        <i class="bi bi-search"></i>
        <input type="search" name="q" value="<?= e($filters['q']) ?>" class="form-control glass-input"
               placeholder="Buscar descrição ou local" aria-label="Buscar">
    </div>
</form>

<?php if ($hasExtra): ?>
    <div class="chips mb-3" aria-label="Filtros ativos">
        <?php if ($category): ?>
            <a class="chip active chip-x" href="<?= e($url(['category_id' => 0])) ?>" title="Tirar filtro">
                <i class="bi <?= e($category['icon'] ?: 'bi-tag') ?>"></i> <?= e($category['name']) ?> <i class="bi bi-x-lg"></i></a>
        <?php endif; ?>
        <?php if ($filters['week']): ?>
            <a class="chip active chip-x" href="<?= e($url(['week' => 0])) ?>" title="Tirar filtro">
                <?= e($weekLabel($filters['week'], $month)) ?> <i class="bi bi-x-lg"></i></a>
        <?php endif; ?>
        <?php if ($filters['payment'] !== ''): ?>
            <a class="chip active chip-x" href="<?= e($url(['payment' => ''])) ?>" title="Tirar filtro">
                <i class="bi bi-credit-card"></i> <?= e($filters['payment'] === 'nenhuma' ? 'Sem forma informada' : $filters['payment']) ?> <i class="bi bi-x-lg"></i></a>
        <?php endif; ?>
        <?php if ($filters['q'] !== ''): ?>
            <a class="chip active chip-x" href="<?= e($url(['q' => ''])) ?>" title="Tirar filtro">
                “<?= e($filters['q']) ?>” <i class="bi bi-x-lg"></i></a>
        <?php endif; ?>
        <span class="text-soft small align-self-center ms-1"><?= count($items) ?> lançamento<?= count($items) === 1 ? '' : 's' ?></span>
    </div>
<?php endif; ?>

<?php if (!$items): ?>
    <section class="glass-card empty-state">
        <i class="bi bi-inbox"></i>
        <p class="mb-0"><?= $hasExtra ? 'Nenhum lançamento com esses filtros neste mês.' : 'Nenhum lançamento aqui. Toque no <strong>+</strong> para adicionar.' ?></p>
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
