<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
ensure_current_month_recurring();

$today = date('Y-m-d');
$f = report_filters($_GET, $today);
$opts = ['user_id' => $f['user_id'], 'only_paid' => $f['only_paid']];
$months = report_months($f['from'], $f['to']);
$nMonths = count($months);

$monthly = report_monthly($f['from'], $f['to'], $opts);
$byCat   = report_by_category($f['from'], $f['to'], $f['tipo'], $opts);
$people  = report_by_person($f['from'], $f['to'], $opts);
$top     = report_top_expenses($f['from'], $f['to'], $opts, 10);

$receitas = array_sum(array_column($monthly, 'receitas'));
$despesas = array_sum(array_column($monthly, 'despesas'));
$saldo = $receitas - $despesas;
$economia = $receitas > 0 ? (int) round($saldo * 100 / $receitas) : null;
$catTotal = array_sum(array_column($byCat, 'total'));
$cellMax = 0;
foreach ($byCat as $c) {
    $cellMax = max($cellMax, ...array_values($c['months'] ?: [0]));
}

$url = static fn (array $changes = []): string => '/relatorios.php?' . report_query($f, $changes);
$txUrl = static function (string $month, array $extra = []) use ($f): string {
    return '/transactions.php?' . http_build_query(array_filter(
        ['month' => $month, 'user_id' => $f['user_id']] + $extra,
        static fn ($v) => $v !== '' && $v !== 0
    ));
};
$periodLabel = $f['from'] === $f['to']
    ? month_label($f['from'])
    : month_short_label($f['from']) . ' a ' . month_short_label($f['to']);
$tipoPlural = $f['tipo'] === 'receita' ? 'receitas' : 'despesas';

$chartData = [
    'monthly' => [
        'months'   => array_column($monthly, 'month'),
        'labels'   => array_column($monthly, 'label'),
        'receitas' => array_map(static fn ($r) => round($r['receitas'] / 100, 2), $monthly),
        'despesas' => array_map(static fn ($r) => round($r['despesas'] / 100, 2), $monthly),
        'saldo'    => array_map(static fn ($r) => round($r['saldo'] / 100, 2), $monthly),
    ],
    'categories' => [
        'tipo'   => $f['tipo'],
        'ids'    => array_column($byCat, 'id'),
        'labels' => array_column($byCat, 'name'),
        'values' => array_map(static fn ($c) => round($c['total'] / 100, 2), $byCat),
        'months' => array_map(static fn ($c) => array_map(static fn ($m) => round(($c['months'][$m] ?? 0) / 100, 2), $months), $byCat),
    ],
    'monthLabels' => array_map('month_short_label', $months),
    'monthKeys'   => $months,
    'userId'      => $f['user_id'],
];

render_header('Relatórios', 'relatorios', $user, true);
?>
<div class="dash-head">
    <section class="mb-3 dash-title">
        <p class="text-soft mb-1">Relatórios</p>
        <h1 class="h4 mb-0"><?= e(mb_strtoupper(mb_substr($periodLabel, 0, 1)) . mb_substr($periodLabel, 1)) ?></h1>
    </section>
    <a href="/relatorio-csv.php?<?= e(report_query($f)) ?>" class="btn btn-sm btn-pill btn-glass mb-3">
        <i class="bi bi-download me-1"></i> Baixar planilha (CSV)
    </a>
</div>

<div class="report-filters mb-3">
    <div class="chips" aria-label="Período">
        <?php foreach (report_presets($today) as $key => [$label]): ?>
            <a class="chip<?= $f['preset'] === $key ? ' active' : '' ?>" href="<?= e($url(['preset' => $key])) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>
    <form method="get" action="/relatorios.php" class="period-form">
        <?php if ($f['user_id']): ?><input type="hidden" name="user_id" value="<?= (int) $f['user_id'] ?>"><?php endif; ?>
        <?php if ($f['only_paid']): ?><input type="hidden" name="pagos" value="1"><?php endif; ?>
        <?php if ($f['tipo'] !== 'despesa'): ?><input type="hidden" name="tipo" value="<?= e($f['tipo']) ?>"><?php endif; ?>
        <label class="visually-hidden" for="de">De</label>
        <input type="month" id="de" name="de" value="<?= e($f['from']) ?>" class="form-control glass-input form-control-sm">
        <span class="text-soft small">até</span>
        <label class="visually-hidden" for="ate">Até</label>
        <input type="month" id="ate" name="ate" value="<?= e($f['to']) ?>" class="form-control glass-input form-control-sm">
        <button type="submit" class="btn btn-sm btn-pill btn-glass">Ver</button>
    </form>
    <div class="chips" aria-label="Pessoa e status">
        <a class="chip<?= $f['user_id'] === 0 ? ' active' : '' ?>" href="<?= e($url(['user_id' => 0])) ?>">Casa toda</a>
        <?php foreach (active_users() as $u): ?>
            <a class="chip<?= $f['user_id'] === (int) $u['id'] ? ' active' : '' ?>" href="<?= e($url(['user_id' => (int) $u['id']])) ?>"><?= e($u['name']) ?></a>
        <?php endforeach; ?>
        <span class="chip-sep"></span>
        <a class="chip<?= $f['only_paid'] ? ' active' : '' ?>" href="<?= e($url(['only_paid' => !$f['only_paid']])) ?>"
           title="Liga/desliga: contar só o que já foi pago">
            <i class="bi <?= $f['only_paid'] ? 'bi-check2-square' : 'bi-square' ?> me-1"></i>Só pagos
        </a>
    </div>
</div>

<div class="report-grid">

<section class="report-kpis">
    <div class="glass-card stat">
        <i class="bi bi-arrow-down-left stat-icon text-income"></i>
        <span class="text-soft small">Receitas</span>
        <strong class="text-income"><?= e(money($receitas)) ?></strong>
        <span class="text-soft xsmall">média <?= e(money(intdiv($receitas, max(1, $nMonths)))) ?>/mês</span>
    </div>
    <div class="glass-card stat">
        <i class="bi bi-arrow-up-right stat-icon text-expense"></i>
        <span class="text-soft small">Despesas</span>
        <strong class="text-expense"><?= e(money($despesas)) ?></strong>
        <span class="text-soft xsmall">média <?= e(money(intdiv($despesas, max(1, $nMonths)))) ?>/mês</span>
    </div>
    <div class="glass-card stat">
        <i class="bi bi-wallet2 stat-icon text-accent"></i>
        <span class="text-soft small">Saldo do período</span>
        <strong class="<?= $saldo < 0 ? 'text-expense' : '' ?>"><?= e(money($saldo)) ?></strong>
        <span class="text-soft xsmall"><?= $nMonths ?> <?= $nMonths === 1 ? 'mês' : 'meses' ?></span>
    </div>
    <div class="glass-card stat">
        <i class="bi bi-piggy-bank stat-icon text-accent"></i>
        <span class="text-soft small">Quanto sobrou</span>
        <strong class="<?= ($economia ?? 0) < 0 ? 'text-expense' : '' ?>"><?= $economia === null ? '—' : $economia . '%' ?></strong>
        <span class="text-soft xsmall">das receitas</span>
    </div>
</section>

<section class="glass-card chart-card area-monthly">
    <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
        <div>
            <h2 class="h6 mb-1">Mês a mês</h2>
            <p class="text-soft xsmall mb-2">Clique num mês para ver os lançamentos dele</p>
        </div>
        <div class="chart-legend" data-legend-for="chart-monthly">
            <button type="button" data-series="0"><i class="swatch swatch-income"></i>Receitas</button>
            <button type="button" data-series="1"><i class="swatch swatch-expense"></i>Despesas</button>
            <button type="button" data-series="2"><i class="swatch swatch-line"></i>Saldo</button>
        </div>
    </div>
    <div class="chart-box chart-monthly">
        <canvas id="chart-monthly" role="img" aria-label="Receitas, despesas e saldo por mês"></canvas>
    </div>
    <details class="chart-table">
        <summary>Ver em tabela</summary>
        <table class="table table-sm mb-0">
            <tr><th>Mês</th><th class="text-end">Receitas</th><th class="text-end">Despesas</th><th class="text-end">Saldo</th></tr>
            <?php foreach ($monthly as $r): ?>
                <tr>
                    <td><a class="link-accent" href="<?= e($txUrl($r['month'])) ?>"><?= e($r['label']) ?></a></td>
                    <td class="text-end"><?= e(money($r['receitas'])) ?></td>
                    <td class="text-end"><?= e(money($r['despesas'])) ?></td>
                    <td class="text-end <?= $r['saldo'] < 0 ? 'text-expense' : '' ?>"><?= e(money($r['saldo'])) ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </details>
</section>

<section class="glass-card chart-card area-catbars">
    <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap mb-2">
        <div>
            <h2 class="h6 mb-1"><?= $f['tipo'] === 'receita' ? 'Receitas' : 'Gastos' ?> por categoria</h2>
            <p class="text-soft xsmall mb-0">Clique numa categoria para ver a evolução dela</p>
        </div>
        <div class="segmented segmented-sm segmented-inline" role="tablist" aria-label="Tipo">
            <?php foreach (TRANSACTION_TYPES as $tk => $tl): ?>
                <a href="<?= e($url(['tipo' => $tk])) ?>" class="segmented-option is-<?= $tk ?><?= $f['tipo'] === $tk ? ' is-active' : '' ?>"
                   role="tab" aria-selected="<?= $f['tipo'] === $tk ? 'true' : 'false' ?>"><?= e($tl) ?>s</a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php if (!$byCat): ?>
        <div class="empty-state"><i class="bi bi-inbox"></i><p class="mb-0">Nenhuma <?= e(mb_substr($tipoPlural, 0, -1)) ?> no período.</p></div>
    <?php else: ?>
        <div class="chart-box" style="height: <?= max(140, min(count($byCat), 12) * 32 + 30) ?>px">
            <canvas id="chart-catbars" role="img" aria-label="Total por categoria no período"></canvas>
        </div>
        <?php if (count($byCat) > 12): ?><p class="text-soft xsmall mt-2 mb-0">Mostrando as 12 maiores. Todas estão na tabela abaixo.</p><?php endif; ?>
    <?php endif; ?>
</section>

<?php if ($byCat): ?>
<section class="glass-card chart-card area-cattrend">
    <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
        <div>
            <h2 class="h6 mb-1">Evolução: <span id="trend-name"><?= e($byCat[0]['name']) ?></span></h2>
            <p class="text-soft xsmall mb-2" id="trend-meta"></p>
        </div>
        <select id="trend-select" class="form-select form-select-sm glass-input w-auto" aria-label="Categoria">
            <?php foreach ($byCat as $i => $c): ?>
                <option value="<?= $i ?>"><?= e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="chart-box chart-trend">
        <canvas id="chart-trend" role="img" aria-label="Evolução mensal da categoria escolhida"></canvas>
    </div>
</section>
<?php endif; ?>

<?php if ($people && $f['user_id'] === 0): ?>
<section class="glass-card area-people">
    <h2 class="h6 mb-1">Por pessoa</h2>
    <p class="text-soft xsmall mb-3">Quem lançou cada valor</p>
    <div class="people-list">
    <?php
    $maxPerson = max(array_map(static fn ($p) => max((int) $p['receitas'], (int) $p['despesas']), $people)) ?: 1;
    foreach ($people as $p): ?>
        <div class="person-row">
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="avatar avatar-sm"><?= e(mb_strtoupper(mb_substr($p['name'], 0, 1))) ?></span>
                <strong class="small"><?= e($p['name']) ?></strong>
                <span class="text-soft xsmall ms-auto"><?= (int) $p['n'] ?> lançamentos</span>
            </div>
            <div class="meter" title="Receitas: <?= e(money((int) $p['receitas'])) ?>">
                <span class="meter-fill is-income" style="width: <?= round((int) $p['receitas'] * 100 / $maxPerson, 1) ?>%"></span>
                <span class="meter-label">Receitas <?= e(money((int) $p['receitas'])) ?></span>
            </div>
            <div class="meter" title="Despesas: <?= e(money((int) $p['despesas'])) ?>">
                <span class="meter-fill is-expense" style="width: <?= round((int) $p['despesas'] * 100 / $maxPerson, 1) ?>%"></span>
                <span class="meter-label">Despesas <?= e(money((int) $p['despesas'])) ?></span>
            </div>
        </div>
    <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<?php if ($byCat): ?>
<section class="glass-card area-matrix">
    <h2 class="h6 mb-1">Categoria × mês</h2>
    <p class="text-soft xsmall mb-2">Quanto mais forte a cor, maior o valor. Clique num valor para abrir os lançamentos.</p>
    <div class="table-responsive matrix-wrap">
        <table class="table table-sm matrix mb-0">
            <thead>
                <tr>
                    <th scope="col">Categoria</th>
                    <?php foreach ($months as $m): ?><th scope="col" class="text-end"><?= e(month_short_label($m)) ?></th><?php endforeach; ?>
                    <th scope="col" class="text-end">Total</th>
                    <th scope="col" class="text-end">%</th>
                    <th scope="col" class="text-end">Média/mês</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($byCat as $c): ?>
                    <tr>
                        <th scope="row"><i class="bi <?= e($c['icon'] ?: 'bi-tag') ?> me-1 text-soft"></i><?= e($c['name']) ?></th>
                        <?php foreach ($months as $m):
                            $v = $c['months'][$m] ?? 0;
                            $alpha = $cellMax > 0 && $v > 0 ? 0.08 + 0.5 * ($v / $cellMax) : 0;
                            ?>
                            <td class="text-end" <?= $alpha ? 'style="--heat: ' . number_format($alpha, 2, '.', '') . '"' : '' ?>>
                                <?php if ($v): ?>
                                    <a href="<?= e($txUrl($m, ['category_id' => $c['id'], 'type' => $f['tipo']])) ?>"><?= e(money($v)) ?></a>
                                <?php else: ?><span class="text-soft">—</span><?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                        <td class="text-end fw-semibold"><?= e(money($c['total'])) ?></td>
                        <td class="text-end"><?= $catTotal ? number_format($c['total'] * 100 / $catTotal, 1, ',', '') : '0' ?>%</td>
                        <td class="text-end"><?= e(money(intdiv($c['total'], max(1, $nMonths)))) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <th scope="row">Total</th>
                    <?php foreach ($monthly as $r): ?>
                        <td class="text-end fw-semibold"><?= e(money($f['tipo'] === 'receita' ? $r['receitas'] : $r['despesas'])) ?></td>
                    <?php endforeach; ?>
                    <td class="text-end fw-semibold"><?= e(money($catTotal)) ?></td>
                    <td class="text-end">100%</td>
                    <td class="text-end"><?= e(money(intdiv($catTotal, max(1, $nMonths)))) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</section>
<?php endif; ?>

<section class="area-top">
    <h2 class="h6 mb-2">Maiores despesas do período</h2>
    <?php if (!$top): ?>
        <div class="glass-card empty-state"><i class="bi bi-inbox"></i><p class="mb-0">Nenhuma despesa no período.</p></div>
    <?php else: ?>
        <ul class="glass-card tx-list">
            <?php foreach ($top as $t) {
                render_transaction_item($t, false);
            } ?>
        </ul>
    <?php endif; ?>
</section>

</div>

<script type="application/json" id="report-data"><?= json_encode($chartData, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php
render_footer('relatorios', false, ['/assets/vendor/chartjs/chart.umd.js', '/assets/js/charts-common.js', '/assets/js/reports.js']);
