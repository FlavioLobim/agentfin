<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
ensure_current_month_recurring();

$currentMonth = date('Y-m');
$month = (string) ($_GET['month'] ?? $currentMonth);
if (!is_valid_month($month)) {
    $month = $currentMonth;
}
$userId = (int) ($_GET['user_id'] ?? 0);
$isCurrent = $month === $currentMonth;

$totals    = dashboard_totals($month, $userId);
$saldo     = $totals['saldo_pago'];
$previsto  = $totals['receitas'] - $totals['despesas'];
$byCat     = expenses_by_category($month, $userId);
$byWeek    = expenses_by_week($month, $userId);
$history   = income_vs_expense($month, $userId, 6);
$biggest   = biggest_expense($month, $userId);
$bills     = $isCurrent ? upcoming_bills(5) : [];
$recent    = list_transactions(['month' => $month, 'user_id' => $userId], 8);
$daily     = daily_balance($month, $userId);
$today     = date('Y-m-d');

$url = static function (array $changes) use ($month, $userId): string {
    $q = array_filter(array_merge(['month' => $month, 'user_id' => $userId], $changes), static fn ($v) => $v !== 0 && $v !== '');
    return '/dashboard.php' . ($q ? '?' . http_build_query($q) : '');
};
$monthTitle = mb_convert_case(mb_substr(month_label($month), 0, 1), MB_CASE_UPPER) . mb_substr(month_label($month), 1);

// Dados dos gráficos (valores em reais)
$chartData = [
    'month'  => $month,
    'userId' => $userId,
    'categories' => [
        'ids'    => array_column($byCat, 'id'),
        'labels' => array_column($byCat, 'name'),
        'values' => array_map(static fn ($r) => round($r['total'] / 100, 2), $byCat),
    ],
    'weeks' => [
        'labels' => array_map(static fn ($w) => $w['label'], $byWeek),
        'values' => array_map(static fn ($w) => round($w['total'] / 100, 2), $byWeek),
    ],
    'daily' => [
        'labels'   => $daily['labels'],
        'pago'     => array_map(static fn ($v) => $v === null ? null : round($v / 100, 2), $daily['pago']),
        'previsto' => array_map(static fn ($v) => round($v / 100, 2), $daily['previsto']),
        'showPago' => $month <= $currentMonth,
        // num mês já fechado, "com previstos" é igual ao "já pago": mostra uma linha só
        'showPrevisto' => $month >= $currentMonth || $daily['pago'] !== $daily['previsto'],
    ],
    'history' => [
        'months'   => array_column($history, 'month'),
        'labels'   => array_column($history, 'label'),
        'receitas' => array_map(static fn ($h) => round($h['receitas'] / 100, 2), $history),
        'despesas' => array_map(static fn ($h) => round($h['despesas'] / 100, 2), $history),
    ],
];

render_header('Início', 'inicio', $user, true);
?>
<div class="dash-head">
<section class="mb-3 dash-title">
    <p class="text-soft mb-1">Olá, <?= e($user['name']) ?> 👋</p>
    <div class="month-nav">
        <a href="<?= e($url(['month' => shift_month($month, -1)])) ?>" aria-label="Mês anterior"><i class="bi bi-chevron-left"></i></a>
        <h1 class="h5 mb-0"><?= e($monthTitle) ?></h1>
        <a href="<?= e($url(['month' => shift_month($month, 1)])) ?>" aria-label="Próximo mês"><i class="bi bi-chevron-right"></i></a>
    </div>
</section>

<div class="chips mb-3" aria-label="Filtrar por pessoa">
    <a class="chip<?= $userId === 0 ? ' active' : '' ?>" href="<?= e($url(['user_id' => 0])) ?>">Casa toda</a>
    <?php foreach (active_users() as $u): ?>
        <a class="chip<?= $userId === (int) $u['id'] ? ' active' : '' ?>" href="<?= e($url(['user_id' => (int) $u['id']])) ?>"><?= e($u['name']) ?></a>
    <?php endforeach; ?>
    <?php if (!$isCurrent): ?>
        <span class="chip-sep"></span>
        <a class="chip" href="<?= e($url(['month' => $currentMonth])) ?>">Voltar para hoje</a>
    <?php endif; ?>
</div>
</div>

<div class="dash-grid">
<div class="dash-kpis">

<section class="glass-card hero-card mb-3 area-hero">
    <span class="text-soft small"><?= $isCurrent ? 'Saldo do mês até agora' : 'Saldo pago no mês' ?></span>
    <div class="hero-value <?= $saldo < 0 ? 'text-expense' : '' ?>"><?= e(money($saldo)) ?></div>
    <span class="text-soft small">
        <?= $isCurrent ? 'Previsto até o fim do mês:' : 'Contando os previstos:' ?>
        <strong class="<?= $previsto < 0 ? 'text-expense' : 'text-income' ?>"><?= e(money($previsto)) ?></strong>
    </span>
</section>

<section class="stat-grid mb-3 area-stats">
    <div class="glass-card stat">
        <i class="bi bi-arrow-down-left stat-icon text-income"></i>
        <span class="text-soft small">Receitas</span>
        <strong class="text-income"><?= e(money($totals['receitas'])) ?></strong>
        <?php if ($totals['a_receber']): ?><span class="text-soft xsmall"><?= e(money($totals['a_receber'])) ?> a receber</span><?php endif; ?>
    </div>
    <div class="glass-card stat">
        <i class="bi bi-arrow-up-right stat-icon text-expense"></i>
        <span class="text-soft small">Despesas</span>
        <strong class="text-expense"><?= e(money($totals['despesas'])) ?></strong>
        <?php if ($totals['a_pagar']): ?><span class="text-soft xsmall"><?= e(money($totals['a_pagar'])) ?> a pagar</span><?php endif; ?>
    </div>
    <div class="glass-card stat">
        <i class="bi bi-trophy stat-icon text-accent"></i>
        <span class="text-soft small">Maior despesa</span>
        <?php if ($biggest): ?>
            <strong><?= e(money((int) $biggest['amount_cents'])) ?></strong>
            <span class="text-soft xsmall text-truncate"><?= e($biggest['merchant'] ?: ($biggest['description'] ?: $biggest['category_name'])) ?></span>
        <?php else: ?>
            <strong>—</strong>
        <?php endif; ?>
    </div>
    <div class="glass-card stat">
        <i class="bi bi-pie-chart stat-icon text-accent"></i>
        <span class="text-soft small">Top categoria</span>
        <?php if ($byCat): ?>
            <strong class="text-truncate"><?= e($byCat[0]['name']) ?></strong>
            <span class="text-soft xsmall">
                <?= e(money((int) $byCat[0]['total'])) ?>
                <?php if ($totals['despesas'] > 0): ?>· <?= (int) round($byCat[0]['total'] * 100 / $totals['despesas']) ?>%<?php endif; ?>
            </span>
        <?php else: ?>
            <strong>—</strong>
        <?php endif; ?>
    </div>
</section>

</div>

<section class="glass-card chart-card mb-3 area-daily">
    <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
        <div>
            <h2 class="h6 mb-1">Saldo ao longo do mês</h2>
            <p class="text-soft xsmall mb-2">Receitas menos despesas, somando dia a dia</p>
        </div>
        <div class="chart-legend" data-legend-for="chart-daily">
            <?php $series = 0; ?>
            <?php if ($chartData['daily']['showPago']): ?><button type="button" data-series="<?= $series++ ?>"><i class="swatch swatch-line"></i>Já pago</button><?php endif; ?>
            <?php if ($chartData['daily']['showPrevisto']): ?><button type="button" data-series="<?= $series++ ?>"><i class="swatch swatch-dashed"></i>Com previstos</button><?php endif; ?>
        </div>
    </div>
    <div class="chart-box chart-daily">
        <canvas id="chart-daily" role="img" aria-label="Saldo acumulado ao longo do mês"></canvas>
    </div>
</section>

<?php if ($bills): ?>
<section class="mb-4 area-bills">
    <h2 class="h6 mb-2">Próximas contas</h2>
    <ul class="glass-card tx-list">
        <?php foreach ($bills as $b):
            $label = $b['date'] < $today ? 'atrasada' : ($b['date'] === $today ? 'vence hoje' : 'dia ' . (int) substr($b['date'], 8, 2));
            $cls = $b['date'] < $today ? 'is-late' : ($b['date'] === $today ? 'is-today' : '');
            ?>
            <li class="tx-item">
                <a class="tx-main" href="/transaction-form.php?id=<?= (int) $b['id'] ?>">
                    <span class="tx-icon is-expense"><i class="bi <?= e($b['category_icon'] ?: 'bi-tag') ?>"></i></span>
                    <span class="tx-text">
                        <span class="tx-title"><?= e($b['description'] ?: ($b['merchant'] ?: $b['category_name'])) ?></span>
                        <span class="tx-meta"><span class="due <?= $cls ?>"><?= e($label) ?></span> · <?= e(money((int) $b['amount_cents'])) ?></span>
                    </span>
                </a>
                <form method="post" action="/transaction-action.php" class="tx-pay">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="pay">
                    <input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                    <input type="hidden" name="back" value="<?= e($url([])) ?>">
                    <button type="submit" class="btn btn-sm btn-pill btn-glass"><i class="bi bi-check2"></i> Pago</button>
                </form>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<?php if ($byCat): ?>
<section class="glass-card chart-card mb-3 area-cat">
    <h2 class="h6 mb-1">Gastos por categoria</h2>
    <p class="text-soft xsmall mb-2">Inclui contas previstas do mês · clique numa barra para ver os lançamentos</p>
    <div class="chart-box" style="height: <?= max(140, count($byCat) * 34 + 30) ?>px">
        <canvas id="chart-categories" role="img" aria-label="Gastos por categoria"></canvas>
    </div>
    <details class="chart-table">
        <summary>Ver em tabela</summary>
        <table class="table table-sm mb-0">
            <?php foreach ($byCat as $c): ?>
                <tr><td><?= e($c['name']) ?></td><td class="text-end"><?= e(money((int) $c['total'])) ?></td></tr>
            <?php endforeach; ?>
        </table>
    </details>
</section>

<section class="glass-card chart-card mb-3 area-weeks">
    <h2 class="h6 mb-1">Gastos por semana</h2>
    <p class="text-soft xsmall mb-2">Dias do mês · clique para ver os lançamentos da semana</p>
    <div class="chart-box chart-weeks">
        <canvas id="chart-weeks" role="img" aria-label="Gastos por semana do mês"></canvas>
    </div>
    <details class="chart-table">
        <summary>Ver em tabela</summary>
        <table class="table table-sm mb-0">
            <?php foreach ($byWeek as $w): ?>
                <tr><td>Dias <?= e($w['label']) ?></td><td class="text-end"><?= e(money($w['total'])) ?></td></tr>
            <?php endforeach; ?>
        </table>
    </details>
</section>
<?php endif; ?>

<?php if (array_sum(array_column($history, 'receitas')) + array_sum(array_column($history, 'despesas')) > 0): ?>
<section class="glass-card chart-card mb-4 area-history">
    <h2 class="h6 mb-1">Receitas × despesas</h2>
    <p class="text-soft xsmall mb-2">Últimos 6 meses · clique num mês para abrir o Início dele</p>
    <div class="chart-legend mb-2" data-legend-for="chart-history">
        <button type="button" data-series="0"><i class="swatch swatch-income"></i>Receitas</button>
        <button type="button" data-series="1"><i class="swatch swatch-expense"></i>Despesas</button>
    </div>
    <div class="chart-box chart-history">
        <canvas id="chart-history" role="img" aria-label="Receitas e despesas nos últimos 6 meses"></canvas>
    </div>
    <details class="chart-table">
        <summary>Ver em tabela</summary>
        <table class="table table-sm mb-0">
            <tr><th>Mês</th><th class="text-end">Receitas</th><th class="text-end">Despesas</th></tr>
            <?php foreach ($history as $h): ?>
                <tr><td><?= e($h['label']) ?></td><td class="text-end"><?= e(money($h['receitas'])) ?></td><td class="text-end"><?= e(money($h['despesas'])) ?></td></tr>
            <?php endforeach; ?>
        </table>
    </details>
</section>
<?php endif; ?>

<section class="mb-3 area-recent">
    <div class="d-flex justify-content-between align-items-baseline mb-2">
        <h2 class="h6 mb-0">Últimos lançamentos</h2>
        <a href="/transactions.php?<?= e(http_build_query(array_filter(['month' => $month, 'user_id' => $userId]))) ?>" class="small link-accent">Ver todos</a>
    </div>
    <?php if (!$recent): ?>
        <div class="glass-card empty-state">
            <i class="bi bi-stars"></i>
            <p class="mb-0">Nada lançado neste mês. Toque no <strong>+</strong> para começar.</p>
        </div>
    <?php else: ?>
        <ul class="glass-card tx-list">
            <?php foreach ($recent as $t) {
                render_transaction_item($t);
            } ?>
        </ul>
    <?php endif; ?>
</section>

</div>

<script type="application/json" id="chart-data"><?= json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php
render_footer('inicio', true, ['/assets/vendor/chartjs/chart.umd.js', '/assets/js/charts-common.js', '/assets/js/charts.js']);
