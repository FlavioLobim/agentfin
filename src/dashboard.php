<?php
declare(strict_types=1);

/**
 * Consultas do Início (dashboard). Todas aceitam um mês (YYYY-MM) e,
 * opcionalmente, uma pessoa (user_id). Contam lançamentos pagos e previstos.
 */

/** @return array{0:string, 1:array<string, mixed>} [trecho SQL, parâmetros] */
function dashboard_where(string $month, int $userId, string $alias = 't'): array
{
    $start = $month . '-01';
    $sql = "{$alias}.date BETWEEN :start AND :end";
    $params = [':start' => $start, ':end' => (new DateTimeImmutable($start))->format('Y-m-t')];
    if ($userId > 0) {
        $sql .= " AND {$alias}.user_id = :user_id";
        $params[':user_id'] = $userId;
    }
    return [$sql, $params];
}

function dashboard_totals(string $month, int $userId): array
{
    [$where, $params] = dashboard_where($month, $userId);
    $stmt = db()->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN type = 'receita' THEN amount_cents END), 0) AS receitas,
            COALESCE(SUM(CASE WHEN type = 'despesa' THEN amount_cents END), 0) AS despesas,
            COALESCE(SUM(CASE WHEN type = 'despesa' AND status = 'previsto' THEN amount_cents END), 0) AS a_pagar,
            COALESCE(SUM(CASE WHEN type = 'receita' AND status = 'previsto' THEN amount_cents END), 0) AS a_receber,
            COALESCE(SUM(CASE WHEN status = 'pago' THEN (CASE WHEN type = 'receita' THEN amount_cents ELSE -amount_cents END) END), 0) AS saldo_pago
           FROM transactions t
          WHERE {$where}"
    );
    $stmt->execute($params);
    return array_map('intval', $stmt->fetch());
}

/** Despesas do mês somadas por categoria, da maior para a menor. */
function expenses_by_category(string $month, int $userId): array
{
    [$where, $params] = dashboard_where($month, $userId);
    $stmt = db()->prepare(
        "SELECT c.id, c.name, c.icon, SUM(t.amount_cents) AS total
           FROM transactions t JOIN categories c ON c.id = t.category_id
          WHERE t.type = 'despesa' AND {$where}
          GROUP BY c.id
          ORDER BY total DESC"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Despesas por semana do mês: semana 1 = dias 1–7, 2 = 8–14, 3 = 15–21, 4 = 22–28, 5 = 29 ao fim.
 * @return array<int, array{label:string, total:int}>
 */
function expenses_by_week(string $month, int $userId): array
{
    [$where, $params] = dashboard_where($month, $userId);
    $stmt = db()->prepare(
        "SELECT (CAST(strftime('%d', t.date) AS INTEGER) - 1) / 7 + 1 AS week, SUM(t.amount_cents) AS total
           FROM transactions t
          WHERE t.type = 'despesa' AND {$where}
          GROUP BY week"
    );
    $stmt->execute($params);
    $byWeek = array_column($stmt->fetchAll(), 'total', 'week');

    $lastDay = (int) (new DateTimeImmutable($month . '-01'))->format('t');
    $weeks = [];
    for ($w = 1; ($w - 1) * 7 + 1 <= $lastDay; $w++) {
        $from = ($w - 1) * 7 + 1;
        $to = $w === 5 ? $lastDay : min($w * 7, $lastDay);
        $weeks[] = ['label' => "{$from}–{$to}", 'total' => (int) ($byWeek[$w] ?? 0)];
    }
    return $weeks;
}

/**
 * Receitas e despesas dos últimos N meses (terminando no mês escolhido).
 * @return array<int, array{month:string, label:string, receitas:int, despesas:int}>
 */
function income_vs_expense(string $month, int $userId, int $months = 6): array
{
    static $short = ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    $first = shift_month($month, -($months - 1));
    $params = [':start' => $first . '-01', ':end' => (new DateTimeImmutable($month . '-01'))->format('Y-m-t')];
    $userSql = '';
    if ($userId > 0) {
        $userSql = ' AND user_id = :user_id';
        $params[':user_id'] = $userId;
    }
    $stmt = db()->prepare(
        "SELECT substr(date, 1, 7) AS month,
                SUM(CASE WHEN type = 'receita' THEN amount_cents ELSE 0 END) AS receitas,
                SUM(CASE WHEN type = 'despesa' THEN amount_cents ELSE 0 END) AS despesas
           FROM transactions
          WHERE date BETWEEN :start AND :end{$userSql}
          GROUP BY substr(date, 1, 7)"
    );
    $stmt->execute($params);
    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $rows[$r['month']] = $r;
    }

    $out = [];
    for ($i = 0; $i < $months; $i++) {
        $m = shift_month($first, $i);
        $out[] = [
            'month'    => $m,
            'label'    => $short[(int) substr($m, 5, 2)] . '/' . substr($m, 2, 2),
            'receitas' => (int) ($rows[$m]['receitas'] ?? 0),
            'despesas' => (int) ($rows[$m]['despesas'] ?? 0),
        ];
    }
    return $out;
}

function biggest_expense(string $month, int $userId): ?array
{
    [$where, $params] = dashboard_where($month, $userId);
    $stmt = db()->prepare(
        "SELECT t.*, c.name AS category_name
           FROM transactions t JOIN categories c ON c.id = t.category_id
          WHERE t.type = 'despesa' AND {$where}
          ORDER BY t.amount_cents DESC, t.date DESC
          LIMIT 1"
    );
    $stmt->execute($params);
    return $stmt->fetch() ?: null;
}

/**
 * Saldo acumulado dia a dia no mês.
 * 'pago' = só o que já foi pago/recebido (no mês atual, até hoje);
 * 'previsto' = contando também os previstos (até o fim do mês).
 * @return array{labels: string[], pago: array<int, ?int>, previsto: int[]}
 */
function daily_balance(string $month, int $userId): array
{
    [$where, $params] = dashboard_where($month, $userId);
    $stmt = db()->prepare(
        "SELECT CAST(substr(t.date, 9, 2) AS INTEGER) AS d,
                SUM(CASE WHEN status = 'pago' THEN (CASE WHEN type = 'receita' THEN amount_cents ELSE -amount_cents END) ELSE 0 END) AS pago,
                SUM(CASE WHEN type = 'receita' THEN amount_cents ELSE -amount_cents END) AS total
           FROM transactions t
          WHERE {$where}
          GROUP BY d"
    );
    $stmt->execute($params);
    $byDay = [];
    foreach ($stmt as $r) {
        $byDay[(int) $r['d']] = [(int) $r['pago'], (int) $r['total']];
    }

    $days = (int) (new DateTimeImmutable($month . '-01'))->format('t');
    $lastPaidDay = $month === date('Y-m') ? (int) date('j') : ($month < date('Y-m') ? $days : 0);
    $out = ['labels' => [], 'pago' => [], 'previsto' => []];
    $accPago = $accTotal = 0;
    for ($d = 1; $d <= $days; $d++) {
        $accPago += $byDay[$d][0] ?? 0;
        $accTotal += $byDay[$d][1] ?? 0;
        $out['labels'][] = sprintf('%02d/%s', $d, substr($month, 5, 2));
        $out['pago'][] = $d <= $lastPaidDay ? $accPago : null;
        $out['previsto'][] = $accTotal;
    }
    return $out;
}
