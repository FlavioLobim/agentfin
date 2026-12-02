<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_login();

// Totais do mês atual (lançamentos pagos e previstos)
$monthStart = date('Y-m-01');
$monthEnd   = date('Y-m-t');
$stmt = db()->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN type = 'receita' THEN amount_cents END), 0) AS receitas,
        COALESCE(SUM(CASE WHEN type = 'despesa' THEN amount_cents END), 0) AS despesas,
        COALESCE(SUM(CASE WHEN type = 'despesa' AND status = 'previsto' THEN amount_cents END), 0) AS a_pagar
       FROM transactions
      WHERE date BETWEEN ? AND ?"
);
$stmt->execute([$monthStart, $monthEnd]);
$totals = $stmt->fetch();
$saldo = (int) $totals['receitas'] - (int) $totals['despesas'];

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
    <span class="text-soft small">Saldo do mês</span>
    <div class="hero-value <?= $saldo < 0 ? 'text-expense' : '' ?>"><?= e(money($saldo)) ?></div>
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
$recent = list_transactions(['month' => date('Y-m')], 6);
?>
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
