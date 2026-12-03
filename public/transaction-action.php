<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

require_login();
if (!is_post()) {
    redirect('/transactions.php');
}
csrf_verify();

$id = (int) ($_POST['id'] ?? 0);
$back = safe_back($_POST['back'] ?? null, '/transactions.php');
$transaction = find_transaction($id);

if ($transaction === null) {
    flash('error', 'Lançamento não encontrado.');
    redirect($back);
}

switch ($_POST['action'] ?? '') {
    case 'pay':
        mark_transaction_paid($id);
        flash('success', $transaction['type'] === 'receita' ? 'Marcado como recebido.' : 'Marcado como pago.');
        break;
    case 'delete_rest':
        if (empty($transaction['installment_group'])) {
            delete_transaction($id);
            flash('success', 'Lançamento excluído.');
            break;
        }
        $n = delete_installments_from($transaction);
        flash('success', $n === 1 ? 'Parcela excluída.' : $n . ' parcelas excluídas.');
        break;
    case 'delete':
        delete_transaction($id);
        flash('success', 'Lançamento excluído.');
        break;
    default:
        flash('error', 'Ação inválida.');
}

redirect($back);
