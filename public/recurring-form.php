<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_login();

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$existing = $id ? find_recurring($id) : null;
if ($id && $existing === null) {
    flash('error', 'Fixo não encontrado.');
    redirect('/recurring.php');
}

$errors = [];
$form = $existing
    ? [
        'type'           => $existing['type'],
        'amount'         => cents_to_input((int) $existing['amount_cents']),
        'category_id'    => (int) $existing['category_id'],
        'description'    => (string) $existing['description'],
        'merchant'       => (string) $existing['merchant'],
        'payment_method' => (string) $existing['payment_method'],
        'day_of_month'   => (int) $existing['day_of_month'],
        'start_month'    => $existing['start_month'],
        'end_month'      => (string) $existing['end_month'],
        'owner_id'       => (int) $existing['user_id'],
    ]
    : [
        'type'           => ($_GET['type'] ?? '') === 'receita' ? 'receita' : 'despesa',
        'amount'         => '',
        'category_id'    => 0,
        'description'    => '',
        'merchant'       => '',
        'payment_method' => '',
        'day_of_month'   => (int) date('j'),
        'start_month'    => date('Y-m'),
        'end_month'      => '',
        'owner_id'       => 0,
    ];

if (is_post()) {
    csrf_verify();
    [$data, $errors] = validate_recurring($_POST);
    $form = array_merge($form, array_intersect_key($_POST, $form));
    $form['category_id'] = (int) $form['category_id'];
    $form['day_of_month'] = (int) $form['day_of_month'];
    $form['owner_id'] = (int) ($form['owner_id'] ?? 0);

    if (!$errors) {
        save_recurring($data, $user['id'], $existing ? (int) $existing['id'] : null);
        flash('success', $existing ? 'Fixo atualizado.' : 'Fixo criado. O lançamento deste mês já entrou como previsto.');
        redirect('/recurring.php');
    }
}

$categories = active_categories();
$title = $existing ? 'Editar fixo' : 'Novo fixo';
$fieldError = static fn (string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback d-block">' . e($errors[$f]) . '</div>' : '';
$invalid = static fn (string $f): string => isset($errors[$f]) ? ' is-invalid' : '';

render_header($title, 'fixos', $user);
?>
<div class="d-flex align-items-center gap-2 mb-3">
    <a href="/recurring.php" class="btn-back" aria-label="Voltar"><i class="bi bi-chevron-left"></i></a>
    <h1 class="h4 mb-0"><?= e($title) ?></h1>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger glass-alert">Confira os campos destacados.</div>
<?php endif; ?>

<form method="post" class="glass-card form-card" id="transaction-form" novalidate>
    <?= csrf_field() ?>

    <div class="segmented mb-3" role="radiogroup" aria-label="Tipo">
        <?php foreach (TRANSACTION_TYPES as $value => $label): ?>
            <input type="radio" class="btn-check" name="type" id="type-<?= $value ?>" value="<?= $value ?>"
                   <?= $form['type'] === $value ? 'checked' : '' ?>>
            <label class="segmented-option is-<?= $value ?>" for="type-<?= $value ?>"><?= e($label) ?></label>
        <?php endforeach; ?>
    </div>
    <?= $fieldError('type') ?>

    <div class="mb-3">
        <label for="description" class="form-label">Nome</label>
        <input type="text" class="form-control glass-input<?= $invalid('description') ?>" id="description" name="description"
               value="<?= e((string) $form['description']) ?>" maxlength="120" placeholder="Ex.: Aluguel, Salário, Internet" required>
        <?= $fieldError('description') ?>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-7">
            <label for="amount" class="form-label">Valor</label>
            <div class="input-money">
                <span>R$</span>
                <input type="text" inputmode="decimal" class="form-control glass-input amount-input amount-sm<?= $invalid('amount') ?>"
                       id="amount" name="amount" value="<?= e((string) $form['amount']) ?>" placeholder="0,00" required autocomplete="off">
            </div>
            <?= $fieldError('amount') ?>
        </div>
        <div class="col-5">
            <label for="day_of_month" class="form-label">Todo dia</label>
            <select class="form-select glass-input<?= $invalid('day_of_month') ?>" id="day_of_month" name="day_of_month">
                <?php for ($d = 1; $d <= 31; $d++): ?>
                    <option value="<?= $d ?>" <?= $d === (int) $form['day_of_month'] ? 'selected' : '' ?>><?= $d ?></option>
                <?php endfor; ?>
            </select>
            <?= $fieldError('day_of_month') ?>
        </div>
    </div>
    <p class="text-soft small mt-n2 mb-3">Valor que muda todo mês (ex.: luz)? Coloque uma média e ajuste no lançamento do mês.</p>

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
        <label for="merchant" class="form-label" data-label-despesa="Para quem (opcional)" data-label-receita="De quem (opcional)">Para quem (opcional)</label>
        <input type="text" class="form-control glass-input<?= $invalid('merchant') ?>" id="merchant" name="merchant"
               value="<?= e((string) $form['merchant']) ?>" maxlength="120" placeholder="Ex.: Imobiliária, Empresa">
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

    <div class="row g-3 mb-4">
        <div class="col-6">
            <label for="start_month" class="form-label">Começa em</label>
            <input type="month" class="form-control glass-input<?= $invalid('start_month') ?>" id="start_month" name="start_month"
                   value="<?= e((string) $form['start_month']) ?>" required>
            <?= $fieldError('start_month') ?>
        </div>
        <div class="col-6">
            <label for="end_month" class="form-label">Termina em <span class="text-soft">(opcional)</span></label>
            <input type="month" class="form-control glass-input<?= $invalid('end_month') ?>" id="end_month" name="end_month"
                   value="<?= e((string) $form['end_month']) ?>">
            <?= $fieldError('end_month') ?>
        </div>
    </div>

    <button type="submit" class="btn btn-pill btn-primary w-100">
        <?= $existing ? 'Salvar alterações' : 'Criar fixo' ?>
    </button>
</form>

<?php if ($existing): ?>
    <p class="text-soft small text-center mt-3 mb-2">
        Alterações valem para os próximos meses e para o lançamento deste mês, se ainda estiver previsto.
    </p>
    <form method="post" action="/recurring-action.php" class="mb-2">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $existing['id'] ?>">
        <input type="hidden" name="action" value="<?= (int) $existing['active'] ? 'pause' : 'resume' ?>">
        <button type="submit" class="btn btn-pill btn-glass w-100">
            <?php if ((int) $existing['active']): ?>
                <i class="bi bi-pause-circle me-1"></i> Pausar (não gerar nos próximos meses)
            <?php else: ?>
                <i class="bi bi-play-circle me-1"></i> Reativar
            <?php endif; ?>
        </button>
    </form>
    <form method="post" action="/recurring-action.php" data-confirm="Excluir este fixo? Os lançamentos que já foram gerados continuam na lista.">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $existing['id'] ?>">
        <input type="hidden" name="action" value="delete">
        <button type="submit" class="btn btn-pill btn-outline-danger w-100">
            <i class="bi bi-trash3 me-1"></i> Excluir fixo
        </button>
    </form>
<?php endif; ?>
<?php
render_footer('fixos', false);
