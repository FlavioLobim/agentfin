<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_login();

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$existing = $id ? find_transaction($id) : null;
if ($id && $existing === null) {
    flash('error', 'Lançamento não encontrado.');
    redirect('/transactions.php');
}

$errors = [];
$form = $existing
    ? [
        'type'           => $existing['type'],
        'amount'         => cents_to_input((int) $existing['amount_cents']),
        'date'           => $existing['date'],
        'category_id'    => (int) $existing['category_id'],
        'status'         => $existing['status'],
        'merchant'       => (string) $existing['merchant'],
        'description'    => (string) $existing['description'],
        'payment_method' => (string) $existing['payment_method'],
        'owner_id'       => (int) $existing['user_id'],
    ]
    : [
        'type'           => ($_GET['type'] ?? '') === 'receita' ? 'receita' : 'despesa',
        'amount'         => '',
        'date'           => date('Y-m-d'),
        'category_id'    => 0,
        'status'         => 'pago',
        'merchant'       => '',
        'description'    => '',
        'payment_method' => '',
        'owner_id'       => 0,
        'installments_on' => false,
        'installments'    => 2,
        'installment_mode' => 'total',
    ];
$siblings = $existing ? installment_siblings($existing) : [];

$receiptToken = '';

if (is_post()) {
    csrf_verify();
    [$data, $errors] = validate_transaction($_POST);
    $form = array_merge($form, array_intersect_key($_POST, $form));
    $form['category_id'] = (int) ($form['category_id'] ?? 0);
    $form['owner_id'] = (int) ($form['owner_id'] ?? 0);

    // Recibo lido nesta tela (só vale se passou pela análise nesta sessão)
    $receiptToken = (string) ($_POST['receipt_token'] ?? '');
    if ($receiptToken !== '' && peek_pending_receipt($receiptToken) === null) {
        $receiptToken = '';
    }

    $installments = null;
    if (!$existing) {
        [$installments, $instErrors] = validate_installments($_POST);
        $errors += $instErrors;
        $form['installments_on'] = !empty($_POST['installments_on']);
        $form['installments'] = (int) ($_POST['installments'] ?? 2);
        $form['installment_mode'] = ($_POST['installment_mode'] ?? 'total') === 'parcela' ? 'parcela' : 'total';
    }

    if (!$errors) {
        $receipt = $receiptToken !== '' ? take_pending_receipt($receiptToken) : null;
        if ($installments) {
            save_installments($data, $installments, $user['id'], $receipt);
            flash('success', 'Compra parcelada em ' . $installments['count'] . 'x salva. As parcelas futuras ficaram como previstas.');
        } else {
            save_transaction($data, $user['id'], $existing ? (int) $existing['id'] : null, $receipt);
            flash('success', $existing ? 'Lançamento atualizado.' : 'Lançamento salvo.');
        }
        redirect('/transactions.php?month=' . substr($data['date'], 0, 7));
    }
}

$categories = active_categories();
$title = $existing ? 'Editar lançamento' : 'Novo lançamento';

/** Mostra a mensagem de erro de um campo, se houver. */
$fieldError = static function (string $field) use ($errors): string {
    return isset($errors[$field]) ? '<div class="invalid-feedback d-block">' . e($errors[$field]) . '</div>' : '';
};
$invalid = static fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';

render_header($title, 'lancamentos', $user);
?>
<div class="d-flex align-items-center gap-2 mb-3">
    <a href="/transactions.php" class="btn-back" aria-label="Voltar"><i class="bi bi-chevron-left"></i></a>
    <h1 class="h4 mb-0"><?= e($title) ?></h1>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger glass-alert">Confira os campos destacados.</div>
<?php endif; ?>

<form method="post" class="glass-card form-card" id="transaction-form" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="receipt_token" id="receipt_token" value="<?= e($receiptToken) ?>">

    <div class="receipt-box mb-3" id="receipt-box">
        <input type="file" id="receipt-file" accept="image/*" hidden>
        <!-- No celular, o botão principal abre direto a câmera traseira -->
        <input type="file" id="receipt-camera" accept="image/*" capture="environment" hidden>
        <div class="receipt-preview<?= ($receiptToken || !empty($existing['receipt_image'])) ? '' : ' d-none' ?>" id="receipt-preview">
            <img id="receipt-img" alt="Recibo"
                 src="<?= $receiptToken ? '/receipt.php?pending=' . e($receiptToken) : (!empty($existing['receipt_image']) ? '/receipt.php?id=' . (int) $existing['id'] : '') ?>">
            <div class="receipt-info">
                <strong id="receipt-status"><?= $receiptToken ? 'Recibo anexado' : 'Recibo salvo' ?></strong>
                <span class="text-soft small" id="receipt-hint">
                    <?php if (!empty($existing['receipt_image']) && !$receiptToken): ?>
                        <a href="/receipt.php?id=<?= (int) $existing['id'] ?>" target="_blank" class="link-accent">Abrir em tamanho real</a>
                    <?php endif; ?>
                </span>
            </div>
        </div>
        <?php $hasReceipt = !empty($existing['receipt_image']); ?>
        <button type="button" class="btn btn-pill w-100 receipt-main <?= $hasReceipt ? 'btn-glass' : 'btn-camera' ?>" id="receipt-button"
                data-label-mobile="<?= $hasReceipt ? 'Tirar outra foto do recibo' : 'Tirar foto do recibo' ?>"
                data-label-desktop="<?= $hasReceipt ? 'Trocar foto do recibo' : 'Ler recibo pela foto' ?>">
            <i class="bi bi-camera-fill me-2"></i><span><?= $hasReceipt ? 'Trocar foto do recibo' : 'Ler recibo pela foto' ?></span>
        </button>
        <button type="button" class="btn btn-link link-accent btn-sm receipt-gallery" id="receipt-gallery" hidden>
            <i class="bi bi-images me-1"></i>ou escolher uma foto da galeria
        </button>
        <div class="receipt-loading d-none" id="receipt-loading" role="status">
            <span class="ring"></span>
            <span>Lendo o recibo…</span>
        </div>
    </div>
    <div class="alert glass-alert d-none" id="receipt-alert" role="alert"></div>

    <div class="segmented mb-3" role="radiogroup" aria-label="Tipo">
        <?php foreach (TRANSACTION_TYPES as $value => $label): ?>
            <input type="radio" class="btn-check" name="type" id="type-<?= $value ?>" value="<?= $value ?>"
                   <?= $form['type'] === $value ? 'checked' : '' ?>>
            <label class="segmented-option is-<?= $value ?>" for="type-<?= $value ?>"><?= e($label) ?></label>
        <?php endforeach; ?>
    </div>
    <?= $fieldError('type') ?>

    <div class="mb-3">
        <label for="amount" class="form-label">Valor</label>
        <div class="input-money">
            <span>R$</span>
            <input type="text" inputmode="decimal" class="form-control glass-input amount-input<?= $invalid('amount') ?>"
                   id="amount" name="amount" value="<?= e((string) $form['amount']) ?>" placeholder="0,00" required autocomplete="off">
        </div>
        <?= $fieldError('amount') ?>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-7">
            <label for="date" class="form-label">Data</label>
            <input type="date" class="form-control glass-input<?= $invalid('date') ?>" id="date" name="date"
                   value="<?= e((string) $form['date']) ?>" required>
            <?= $fieldError('date') ?>
        </div>
        <div class="col-5">
            <label class="form-label">Status</label>
            <div class="segmented segmented-sm" role="radiogroup" aria-label="Status">
                <?php foreach (TRANSACTION_STATUSES as $value => $label): ?>
                    <input type="radio" class="btn-check" name="status" id="status-<?= $value ?>" value="<?= $value ?>"
                           <?= $form['status'] === $value ? 'checked' : '' ?>>
                    <label class="segmented-option" for="status-<?= $value ?>"><?= e($label) ?></label>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <?php if (!$existing): ?>
    <div class="installments-box mb-3<?= $form['installments_on'] ? ' is-on' : '' ?>" id="installments-box">
        <div class="form-check form-switch mb-0">
            <input class="form-check-input" type="checkbox" role="switch" id="installments_on" name="installments_on" value="1"
                   <?= $form['installments_on'] ? 'checked' : '' ?>>
            <label class="form-check-label" for="installments_on">Compra parcelada</label>
        </div>
        <div class="installments-fields mt-3">
            <div class="row g-3">
                <div class="col-5">
                    <label for="installments" class="form-label">Parcelas</label>
                    <select class="form-select glass-input<?= $invalid('installments') ?>" id="installments" name="installments">
                        <?php for ($n = 2; $n <= INSTALLMENTS_MAX; $n++): ?>
                            <option value="<?= $n ?>" <?= (int) $form['installments'] === $n ? 'selected' : '' ?>><?= $n ?>x</option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div class="col-7">
                    <label class="form-label">Valor digitado</label>
                    <div class="segmented segmented-sm" role="radiogroup" aria-label="O valor digitado é o total ou de cada parcela">
                        <input type="radio" class="btn-check" name="installment_mode" id="mode-total" value="total" <?= $form['installment_mode'] === 'total' ? 'checked' : '' ?>>
                        <label class="segmented-option" for="mode-total">Total</label>
                        <input type="radio" class="btn-check" name="installment_mode" id="mode-parcela" value="parcela" <?= $form['installment_mode'] === 'parcela' ? 'checked' : '' ?>>
                        <label class="segmented-option" for="mode-parcela">Parcela</label>
                    </div>
                </div>
            </div>
            <?= $fieldError('installments') ?>
            <p class="installments-preview text-soft small mt-2 mb-0" id="installments-preview" aria-live="polite"></p>
            <p class="text-soft xsmall mt-1 mb-0">A data acima é a da 1ª parcela. As próximas caem no mesmo dia dos meses seguintes e ficam como previstas.</p>
        </div>
    </div>
    <?php elseif ($siblings): ?>
    <div class="installments-box is-info mb-3">
        <i class="bi bi-layers me-1 text-accent"></i>
        Parcela <strong><?= (int) $existing['installment_number'] ?> de <?= (int) $existing['installment_total'] ?></strong>.
        <span class="text-soft">Alterar aqui muda só esta parcela.</span>
        <div class="installment-chips mt-2">
            <?php foreach ($siblings as $sb): ?>
                <a href="/transaction-form.php?id=<?= (int) $sb['id'] ?>"
                   class="chip<?= (int) $sb['id'] === (int) $existing['id'] ? ' active' : '' ?>"
                   title="<?= e(format_date_br($sb['date'])) ?> · <?= e(money((int) $sb['amount_cents'])) ?>">
                    <?= (int) $sb['installment_number'] ?>ª <span class="opacity-75"><?= e(substr(format_date_br($sb['date']), 3)) ?></span>
                    <?php if ($sb['status'] === 'pago'): ?><i class="bi bi-check2"></i><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php render_owner_select((int) $form['owner_id'], (string) $user['name'], $errors['owner_id'] ?? null); ?>

    <div class="mb-3">
        <label for="category_id" class="form-label">Categoria</label>
        <select class="form-select glass-input<?= $invalid('category_id') ?>" id="category_id" name="category_id" required>
            <option value="">Escolha…</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= (int) $c['id'] ?>" data-type="<?= e($c['type']) ?>"
                    <?= (int) $c['id'] === (int) $form['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $fieldError('category_id') ?>
    </div>

    <div class="mb-3">
        <label for="merchant" class="form-label" data-label-despesa="Estabelecimento" data-label-receita="Origem">Estabelecimento</label>
        <input type="text" class="form-control glass-input<?= $invalid('merchant') ?>" id="merchant" name="merchant"
               value="<?= e((string) $form['merchant']) ?>" maxlength="120" placeholder="Ex.: Mercado Bom Preço">
        <?= $fieldError('merchant') ?>
    </div>

    <div class="mb-3">
        <label for="payment_method" class="form-label">Forma de pagamento</label>
        <select class="form-select glass-input<?= $invalid('payment_method') ?>" id="payment_method" name="payment_method">
            <option value="">—</option>
            <?php foreach (PAYMENT_METHODS as $method): ?>
                <option <?= $form['payment_method'] === $method ? 'selected' : '' ?>><?= e($method) ?></option>
            <?php endforeach; ?>
        </select>
        <?= $fieldError('payment_method') ?>
    </div>

    <div class="mb-4">
        <label for="description" class="form-label">Descrição <span class="text-soft">(opcional)</span></label>
        <textarea class="form-control glass-input<?= $invalid('description') ?>" id="description" name="description"
                  rows="2" maxlength="500"><?= e((string) $form['description']) ?></textarea>
        <?= $fieldError('description') ?>
    </div>

    <button type="submit" class="btn btn-pill btn-primary w-100">
        <?= $existing ? 'Salvar alterações' : 'Salvar lançamento' ?>
    </button>
</form>

<?php if ($existing): ?>
    <p class="text-soft small text-center mt-3 mb-2 form-narrow">
        <?php if ($existing['created_by_name']): ?>
            Registrado por <?= e($existing['created_by_name']) ?>
        <?php else: ?>
            Gerado automaticamente<?= $existing['source'] === 'recorrente' ? ' pelo fixo' : '' ?>
        <?php endif; ?>
        em <?= e(format_date_br($existing['created_at'])) ?>
    </p>
    <form method="post" action="/transaction-action.php" class="form-narrow" data-confirm="<?= $siblings ? 'Excluir só esta parcela?' : 'Excluir este lançamento?' ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" value="<?= (int) $existing['id'] ?>">
        <input type="hidden" name="back" value="/transactions.php?month=<?= e(substr($existing['date'], 0, 7)) ?>">
        <button type="submit" class="btn btn-pill btn-outline-danger w-100">
            <i class="bi bi-trash3 me-1"></i> <?= $siblings ? 'Excluir só esta parcela' : 'Excluir' ?>
        </button>
    </form>
    <?php
    $rest = $siblings ? count(array_filter($siblings, static fn ($sb) => (int) $sb['installment_number'] >= (int) $existing['installment_number'])) : 0;
    if ($rest > 1): ?>
        <form method="post" action="/transaction-action.php" class="form-narrow mt-2"
              data-confirm="Excluir esta parcela e as <?= $rest - 1 ?> seguinte<?= $rest - 1 > 1 ? 's' : '' ?>?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_rest">
            <input type="hidden" name="id" value="<?= (int) $existing['id'] ?>">
            <input type="hidden" name="back" value="/transactions.php?month=<?= e(substr($existing['date'], 0, 7)) ?>">
            <button type="submit" class="btn btn-pill btn-outline-danger w-100">
                <i class="bi bi-layers me-1"></i> Excluir esta e as próximas (<?= $rest ?> parcelas)
            </button>
        </form>
    <?php endif; ?>
<?php endif; ?>
<?php
render_footer('lancamentos', false);
