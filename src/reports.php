<?php
declare(strict_types=1);

/**
 * Consultas dos Relatórios. Período = mês inicial e final (YYYY-MM), no máximo 24 meses.
 * $opts: user_id (0 = casa toda), only_paid (bool: ignora os previstos).
 */

const REPORT_MAX_MONTHS = 24;

/** Atalhos de período: chave => [rótulo, de, até]. */
function report_presets(string $today): array
{
    $m = substr($today, 0, 7);
    $y = (int) substr($today, 0, 4);
    return [
        'mes'    => ['Este mês', $m, $m],
        '3m'     => ['3 meses', shift_month($m, -2), $m],
        '6m'     => ['6 meses', shift_month($m, -5), $m],
        '12m'    => ['12 meses', shift_month($m, -11), $m],
        'ano'    => ['Este ano', $y . '-01', $m],
        'ano-1'  => ['Ano passado', ($y - 1) . '-01', ($y - 1) . '-12'],
    ];
}

/** Lista de meses YYYY-MM de $from até $to. */
function report_months(string $from, string $to): array
{
    $out = [];
    for ($m = $from; $m <= $to && count($out) < REPORT_MAX_MONTHS; $m = shift_month($m, 1)) {
        $out[] = $m;
    }
    return $out;
}

function month_short_label(string $month): string
{
    static $short = ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    return $short[(int) substr($month, 5, 2)] . '/' . substr($month, 2, 2);
}

/** @return array{0:string, 1:array<string, mixed>} */
function report_where(string $from, string $to, array $opts): array
{
    $sql = 't.date BETWEEN :start AND :end';
    $params = [':start' => $from . '-01', ':end' => (new DateTimeImmutable($to . '-01'))->format('Y-m-t')];
    if (!empty($opts['user_id'])) {
        $sql .= ' AND t.user_id = :user_id';
        $params[':user_id'] = (int) $opts['user_id'];
    }
    if (!empty($opts['only_paid'])) {
        $sql .= " AND t.status = 'pago'";
    }
    return [$sql, $params];
}

/** Receitas, despesas e saldo de cada mês do período. */
function report_monthly(string $from, string $to, array $opts): array
{
    [$where, $params] = report_where($from, $to, $opts);
    $stmt = db()->prepare(
        "SELECT substr(t.date, 1, 7) AS month,
                SUM(CASE WHEN t.type = 'receita' THEN t.amount_cents ELSE 0 END) AS receitas,
                SUM(CASE WHEN t.type = 'despesa' THEN t.amount_cents ELSE 0 END) AS despesas
           FROM transactions t
          WHERE {$where}
          GROUP BY month"
    );
    $stmt->execute($params);
    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $rows[$r['month']] = $r;
    }
    $out = [];
    foreach (report_months($from, $to) as $m) {
        $rec = (int) ($rows[$m]['receitas'] ?? 0);
        $des = (int) ($rows[$m]['despesas'] ?? 0);
        $out[] = ['month' => $m, 'label' => month_short_label($m), 'receitas' => $rec, 'despesas' => $des, 'saldo' => $rec - $des];
    }
    return $out;
}

/**
 * Totais por categoria no período, com o valor de cada mês (para a tabela categoria × mês).
 * @return array<int, array{id:int, name:string, icon:?string, total:int, count:int, months:array<string,int>}>
 */
function report_by_category(string $from, string $to, string $type, array $opts): array
{
    [$where, $params] = report_where($from, $to, $opts);
    $params[':type'] = $type;
    $stmt = db()->prepare(
        "SELECT c.id, c.name, c.icon, substr(t.date, 1, 7) AS month, SUM(t.amount_cents) AS total, COUNT(*) AS n
           FROM transactions t JOIN categories c ON c.id = t.category_id
          WHERE t.type = :type AND {$where}
          GROUP BY c.id, month"
    );
    $stmt->execute($params);
    $cats = [];
    foreach ($stmt->fetchAll() as $r) {
        $id = (int) $r['id'];
        $cats[$id] ??= ['id' => $id, 'name' => $r['name'], 'icon' => $r['icon'], 'total' => 0, 'count' => 0, 'months' => []];
        $cats[$id]['total'] += (int) $r['total'];
        $cats[$id]['count'] += (int) $r['n'];
        $cats[$id]['months'][$r['month']] = (int) $r['total'];
    }
    usort($cats, static fn ($a, $b) => $b['total'] <=> $a['total']);
    return $cats;
}

/** Quanto cada pessoa lançou no período. */
function report_by_person(string $from, string $to, array $opts): array
{
    [$where, $params] = report_where($from, $to, ['only_paid' => $opts['only_paid'] ?? false]);
    $stmt = db()->prepare(
        "SELECT u.id, u.name,
                SUM(CASE WHEN t.type = 'receita' THEN t.amount_cents ELSE 0 END) AS receitas,
                SUM(CASE WHEN t.type = 'despesa' THEN t.amount_cents ELSE 0 END) AS despesas,
                COUNT(*) AS n
           FROM transactions t JOIN users u ON u.id = t.user_id
          WHERE {$where}
          GROUP BY u.id
          ORDER BY despesas DESC"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Maiores despesas do período. */
function report_top_expenses(string $from, string $to, array $opts, int $limit = 10): array
{
    [$where, $params] = report_where($from, $to, $opts);
    $stmt = db()->prepare(
        "SELECT t.*, c.name AS category_name, c.icon AS category_icon, u.name AS user_name
           FROM transactions t
           JOIN categories c ON c.id = t.category_id
           JOIN users u ON u.id = t.user_id
          WHERE t.type = 'despesa' AND {$where}
          ORDER BY t.amount_cents DESC, t.date DESC
          LIMIT " . max(1, $limit)
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Todos os lançamentos do período, para exportar. */
function report_transactions(string $from, string $to, array $opts): array
{
    [$where, $params] = report_where($from, $to, $opts);
    $stmt = db()->prepare(
        "SELECT t.date, t.type, t.status, c.name AS category, t.description, t.merchant, t.payment_method,
                t.amount_cents, u.name AS user_name, t.installment_number, t.installment_total
           FROM transactions t
           JOIN categories c ON c.id = t.category_id
           JOIN users u ON u.id = t.user_id
          WHERE {$where}
          ORDER BY t.date, t.id"
    );
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Lê e valida os filtros do relatório a partir da URL.
 * @return array{from:string, to:string, preset:string, user_id:int, only_paid:bool, tipo:string}
 */
function report_filters(array $get, string $today): array
{
    $presets = report_presets($today);
    $preset = (string) ($get['periodo'] ?? '6m');
    $from = (string) ($get['de'] ?? '');
    $to = (string) ($get['ate'] ?? '');
    if (is_valid_month($from) && is_valid_month($to)) {
        $preset = '';
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        if (count(report_months($from, $to)) >= REPORT_MAX_MONTHS) {
            $from = shift_month($to, -(REPORT_MAX_MONTHS - 1));
        }
        foreach ($presets as $key => [, $pf, $pt]) {
            if ($pf === $from && $pt === $to) {
                $preset = $key;
                break;
            }
        }
    } else {
        $preset = isset($presets[$preset]) ? $preset : '6m';
        [, $from, $to] = $presets[$preset];
    }
    $tipo = (string) ($get['tipo'] ?? 'despesa');
    return [
        'from'      => $from,
        'to'        => $to,
        'preset'    => $preset,
        'user_id'   => (int) ($get['user_id'] ?? 0),
        'only_paid' => ($get['pagos'] ?? '') === '1',
        'tipo'      => isset(TRANSACTION_TYPES[$tipo]) ? $tipo : 'despesa',
    ];
}

/** Query string dos filtros do relatório (sem os valores padrão). */
function report_query(array $f, array $changes = []): string
{
    $f = array_merge($f, $changes);
    $q = [];
    if (!empty($f['preset'])) {
        $q['periodo'] = $f['preset'];
    } else {
        $q['de'] = $f['from'];
        $q['ate'] = $f['to'];
    }
    if (!empty($f['user_id'])) {
        $q['user_id'] = (int) $f['user_id'];
    }
    if (!empty($f['only_paid'])) {
        $q['pagos'] = 1;
    }
    if (($f['tipo'] ?? 'despesa') !== 'despesa') {
        $q['tipo'] = $f['tipo'];
    }
    return http_build_query($q);
}
