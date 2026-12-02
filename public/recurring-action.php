<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

require_login();
if (!is_post()) {
    redirect('/recurring.php');
}
csrf_verify();

$id = (int) ($_POST['id'] ?? 0);
if (find_recurring($id) === null) {
    flash('error', 'Fixo não encontrado.');
    redirect('/recurring.php');
}

switch ($_POST['action'] ?? '') {
    case 'pause':
        set_recurring_active($id, false);
        flash('success', 'Fixo pausado. Ele não será gerado nos próximos meses.');
        break;
    case 'resume':
        set_recurring_active($id, true);
        flash('success', 'Fixo reativado.');
        break;
    case 'delete':
        delete_recurring($id);
        flash('success', 'Fixo excluído.');
        break;
    default:
        flash('error', 'Ação inválida.');
}

redirect('/recurring.php');
