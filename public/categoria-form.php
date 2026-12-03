<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_login();

$id = isset($_GET['id']) ? (int) $_GET['id'] : null;
$existing = $id ? find_category($id) : null;
if ($id && $existing === null) {
    flash('error', 'Categoria não encontrada.');
    redirect('/categorias.php');
}
$usage = $existing ? category_usage($existing) : 0;

$errors = [];
$form = [
    'name' => (string) ($existing['name'] ?? ''),
    'type' => (string) ($existing['type'] ?? (isset(TRANSACTION_TYPES[$_GET['type'] ?? '']) ? $_GET['type'] : 'despesa')),
    'icon' => (string) ($existing['icon'] ?? 'bi-tag'),
];
$listUrl = static fn (string $type): string => '/categorias.php?type=' . $type;

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? 'save');

    if ($existing && in_array($action, ['activate', 'deactivate'], true)) {
        $error = set_category_active($existing, $action === 'activate');
        flash($error ? 'error' : 'success', $error ?? ($action === 'activate' ? 'Categoria reativada.' : 'Categoria desativada. Os lançamentos antigos continuam com ela.'));
        redirect($error ? '/categoria-form.php?id=' . (int) $existing['id'] : $listUrl($existing['type']));
    }
    if ($existing && $action === 'delete') {
        $error = delete_category($existing);
        flash($error ? 'error' : 'success', $error ?? 'Categoria apagada.');
        redirect($error ? '/categoria-form.php?id=' . (int) $existing['id'] : $listUrl($existing['type']));
    }

    [$data, $errors] = validate_category($_POST, $existing);
    $form = array_merge($form, $data);
    if (!$errors) {
        save_category($data, $existing ? (int) $existing['id'] : null);
        flash('success', $existing ? 'Categoria atualizada.' : 'Categoria criada.');
        redirect($listUrl($data['type']));
    }
}

$title = $existing ? 'Editar categoria' : 'Nova categoria';
$fieldError = static fn (string $f): string => isset($errors[$f]) ? '<div class="invalid-feedback d-block">' . e($errors[$f]) . '</div>' : '';
$invalid = static fn (string $f): string => isset($errors[$f]) ? ' is-invalid' : '';
$typeLocked = $existing && $usage > 0;

render_header($title, 'categorias', $user);
?>
<div class="d-flex align-items-center gap-2 mb-3">
    <a href="<?= e($listUrl($form['type'])) ?>" class="btn-back" aria-label="Voltar"><i class="bi bi-chevron-left"></i></a>
    <h1 class="h4 mb-0"><?= e($title) ?></h1>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger glass-alert">Confira os campos destacados.</div>
<?php endif; ?>

<form method="post" class="glass-card form-card" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">

    <div class="segmented mb-1" role="radiogroup" aria-label="Tipo">
        <?php foreach (TRANSACTION_TYPES as $value => $label): ?>
            <input type="radio" class="btn-check" name="type" id="type-<?= $value ?>" value="<?= $value ?>"
                   <?= $form['type'] === $value ? 'checked' : '' ?> <?= $typeLocked && $form['type'] !== $value ? 'disabled' : '' ?>>
            <label class="segmented-option is-<?= $value ?>" for="type-<?= $value ?>"><?= e($label) ?></label>
        <?php endforeach; ?>
    </div>
    <?php if ($typeLocked): ?><div class="form-text text-soft mb-2">O tipo não muda porque a categoria já tem lançamentos.</div><?php endif; ?>
    <?= $fieldError('type') ?>

    <div class="mb-3 mt-3">
        <label for="name" class="form-label">Nome</label>
        <input type="text" class="form-control glass-input<?= $invalid('name') ?>" id="name" name="name"
               value="<?= e($form['name']) ?>" maxlength="40" required autofocus placeholder="Ex.: Farmácia, Pet, Escola">
        <?= $fieldError('name') ?>
    </div>

    <fieldset class="mb-4">
        <legend class="form-label fs-6">Ícone</legend>
        <div class="icon-grid">
            <?php foreach (CATEGORY_ICONS as $icon): ?>
                <input type="radio" class="btn-check" name="icon" id="icon-<?= e($icon) ?>" value="<?= e($icon) ?>"
                       <?= $form['icon'] === $icon ? 'checked' : '' ?>>
                <label class="icon-option" for="icon-<?= e($icon) ?>" title="<?= e(str_replace('bi-', '', $icon)) ?>">
                    <i class="bi <?= e($icon) ?>"></i>
                </label>
            <?php endforeach; ?>
        </div>
    </fieldset>

    <button type="submit" class="btn btn-pill btn-primary w-100"><?= $existing ? 'Salvar alterações' : 'Criar categoria' ?></button>
</form>

<?php if ($existing): ?>
    <p class="text-soft small mt-3 mb-2 text-center">
        <?= $usage === 0 ? 'Ainda não tem lançamentos nem fixos.' : 'Usada em ' . $usage . ' lançamento' . ($usage > 1 ? 's' : '') . ' ou fixo' . ($usage > 1 ? 's' : '') . '.' ?>
        <?php if ($usage > 0): ?>
            <a class="link-accent" href="/transactions.php?<?= e(http_build_query(['category_id' => (int) $existing['id'], 'type' => $existing['type']])) ?>">Ver lançamentos</a>
        <?php endif; ?>
    </p>
    <?php if ($usage === 0): ?>
        <form method="post" data-confirm="Apagar esta categoria?">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <button type="submit" class="btn btn-pill btn-outline-danger w-100"><i class="bi bi-trash me-1"></i> Apagar categoria</button>
        </form>
    <?php else: ?>
        <form method="post" <?= (int) $existing['active'] ? 'data-confirm="Desativar esta categoria? Ela some dos formulários, mas os lançamentos antigos continuam com ela."' : '' ?>>
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= (int) $existing['active'] ? 'deactivate' : 'activate' ?>">
            <button type="submit" class="btn btn-pill <?= (int) $existing['active'] ? 'btn-outline-danger' : 'btn-glass' ?> w-100">
                <?= (int) $existing['active'] ? '<i class="bi bi-eye-slash me-1"></i> Desativar categoria' : '<i class="bi bi-eye me-1"></i> Reativar categoria' ?>
            </button>
        </form>
    <?php endif; ?>
<?php endif; ?>
<?php
render_footer('categorias', false);
