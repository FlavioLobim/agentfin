<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

require_login();

$f = report_filters($_GET, date('Y-m-d'));
$rows = report_transactions($f['from'], $f['to'], ['user_id' => $f['user_id'], 'only_paid' => $f['only_paid']]);

$name = 'agentfin-' . $f['from'] . ($f['from'] !== $f['to'] ? '-a-' . $f['to'] : '') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $name . '"');
header('Cache-Control: no-store');

$out = fopen('php://output', 'wb');
fwrite($out, "\xEF\xBB\xBF"); // BOM: o Excel abre com acentos certos
// Ponto e vírgula e vírgula decimal: o padrão do Excel em português
$put = static fn (array $row) => fputcsv($out, $row, ';', '"', '');
// Texto que começa com = + - @ vira fórmula no Excel: protege com apóstrofo
$txt = static fn (?string $v): string => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
$put(['Data', 'Tipo', 'Status', 'Categoria', 'Descrição', 'Local', 'Forma de pagamento', 'Valor', 'Pessoa', 'Parcela']);
foreach ($rows as $r) {
    $value = ((int) $r['amount_cents']) / 100 * ($r['type'] === 'despesa' ? -1 : 1);
    $put([
        format_date_br($r['date']),
        TRANSACTION_TYPES[$r['type']] ?? $r['type'],
        TRANSACTION_STATUSES[$r['status']] ?? $r['status'],
        $txt($r['category']),
        $txt($r['description']),
        $txt($r['merchant']),
        $txt($r['payment_method']),
        number_format($value, 2, ',', ''),
        $txt($r['user_name']),
        $r['installment_total'] ? $r['installment_number'] . ' de ' . $r['installment_total'] : '',
    ]);
}
fclose($out);
