<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_login();
ensure_current_month_recurring();

// Totais do mês atual (lançamentos pagos e previstos)
$monthStart = date('Y-m-01');
$monthEnd   = date('Y-m-t');
$stmt = db()->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN type = 'receita' THEN amount_cents END), 0) AS receitas,
        COALESCE(SUM(CASE WHEN type = 'despesa' THEN amount_cents END), 0) AS despesas,
        COALESCE(SUM(CASE WHEN type = 'despesa' AND status = 'previsto' THEN amount_cents END), 0) AS a_pagar,
        COALESCE(SUM(CASE WHEN status = 'pago' THEN (CASE WHEN type = 'receita' THEN amount_cents ELSE -amount_cents END) END), 0) AS saldo_pago
       FROM transactions
      WHERE date BETWEEN ? AND ?"
);
$stmt->execute([$monthStart, $monthEnd]);
$totals = $stmt->fetch();
$saldoPrevisto = (int) $totals['receitas'] - (int) $totals['despesas'];
$saldo = (int) $totals['saldo_pago'];

$meses = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho',
          'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$mesAtual = $meses[(int) date('n')] . ' de ' . date('Y');

render_header('Início', 'inicio', $user);
?>
<section class="mb-4">
    <p class="text-soft mb-1">Olá, <?= e($user['name']) ?> 👋</p>
    <h1 class="h4 mb-0">Resumo de <?= e($mesAtual) ?></h1>
</section>

<section class="glass-card hero-card mb-3">
    <span class="text-soft small">Saldo do mês até agora</span>
    <div class="hero-value <?= $saldo < 0 ? 'text-expense' : '' ?>"><?= e(money($saldo)) ?></div>
    <span class="text-soft small">
        Previsto até o fim do mês:
        <strong class="<?= $saldoPrevisto < 0 ? 'text-expense' : 'text-income' ?>"><?= e(money($saldoPrevisto)) ?></strong>
    </span>
</section>

<section class="stat-grid mb-4">
    <div class="glass-card stat">
        <i class="bi bi-arrow-down-left stat-icon text-income"></i>
        <span class="text-soft small">Receitas</span>
        <strong class="text-income"><?= e(money((int) $totals['receitas'])) ?></strong>
    </div>
    <div class="glass-card stat">
        <i class="bi bi-arrow-up-right stat-icon text-expense"></i>
        <span class="text-soft small">Despesas</span>
        <strong class="text-expense"><?= e(money((int) $totals['despesas'])) ?></strong>
    </div>
    <div class="glass-card stat stat-wide">
        <i class="bi bi-calendar-event stat-icon text-accent"></i>
        <span class="text-soft small">A pagar ainda este mês</span>
        <strong><?= e(money((int) $totals['a_pagar'])) ?></strong>
    </div>
</section>

<?php
$bills = upcoming_bills(5);
$recent = list_transactions(['month' => date('Y-m')], 6);
$today = date('Y-m-d');
?>
<?php if ($bills): ?>
<section class="mb-4">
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
                    <input type="hidden" name="back" value="/dashboard.php">
                    <button type="submit" class="btn btn-sm btn-pill btn-glass"><i class="bi bi-check2"></i> Pago</button>
                </form>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
<section class="mb-3">
    <div class="d-flex justify-content-between align-items-baseline mb-2">
        <h2 class="h6 mb-0">Últimos lançamentos</h2>
        <a href="/transactions.php" class="small link-accent">Ver todos</a>
    </div>
    <?php if (!$recent): ?>
        <div class="glass-card empty-state">
            <i class="bi bi-stars"></i>
            <p class="mb-0">Nada lançado este mês. Toque no <strong>+</strong> para começar.</p>
        </div>
    <?php else: ?>
        <ul class="glass-card tx-list">
            <?php foreach ($recent as $t) {
                render_transaction_item($t);
            } ?>
        </ul>
    <?php endif; ?>
</section>
<?php
render_footer('inicio');
