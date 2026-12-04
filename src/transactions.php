<?php
declare(strict_types=1);

const TRANSACTION_TYPES = ['despesa' => 'Despesa', 'receita' => 'Receita'];
const TRANSACTION_STATUSES = ['pago' => 'Pago', 'previsto' => 'Previsto'];
const PAYMENT_METHODS = ['Pix', 'Cartão de débito', 'Cartão de crédito', 'Dinheiro', 'Boleto', 'Transferência', 'Outro'];

/**
 * Converte texto digitado em reais para centavos.
 * Aceita "250", "250,5", "250,50", "1.250,50", "R$ 1.250,50" e "1250.50".
 */
function parse_money_to_cents(string $input): ?int
{
    $value = preg_replace('/[^\d,.\-]/', '', $input);
    if ($value === '' || $value === null) {
        return null;
    }
    if (str_contains($value, ',')) {
        // Formato brasileiro: ponto = milhar, vírgula = decimal
        $value = str_replace('.', '', $value);
        $value = str_replace(',', '.', $value);
    } elseif (substr_count($value, '.') > 1 || preg_match('/^\d{1,3}\.\d{3}$/', $value)) {
        // "1.250" ou "1.250.000": pontos de milhar
        $value = str_replace('.', '', $value);
    }
    if (!is_numeric($value)) {
        return null;
    }
    return (int) round(((float) $value) * 100);
}

/** Centavos para o formato do campo de valor: 125050 -> "1.250,50". */
function cents_to_input(int $cents): string
{
    return number_format($cents / 100, 2, ',', '.');
}

function format_date_br(string $isoDate): string
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', substr($isoDate, 0, 10));
    return $d ? $d->format('d/m/Y') : $isoDate;
}

function is_valid_date(string $date): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

function is_valid_month(string $month): bool
{
    $d = DateTimeImmutable::createFromFormat('!Y-m', $month);
    return $d !== false && $d->format('Y-m') === $month;
}

function month_label(string $month): string
{
    static $names = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho',
                     'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
    [$y, $m] = array_map('intval', explode('-', $month));
    return $names[$m] . ' de ' . $y;
}

function shift_month(string $month, int $delta): string
{
    return (new DateTimeImmutable($month . '-01'))->modify(($delta >= 0 ? '+' : '') . $delta . ' month')->format('Y-m');
}

/** @return array<int, array{id:int, name:string, type:string, icon:?string}> */
function active_categories(): array
{
    return db()->query(
        "SELECT id, name, type, icon FROM categories WHERE active = 1 ORDER BY type, name = 'Outros', name"
    )->fetchAll();
}

/** @return array<int, array{id:int, name:string}> */
function active_users(): array
{
    return db()->query('SELECT id, name FROM users WHERE active = 1 ORDER BY id')->fetchAll();
}

function is_active_user(int $id): bool
{
    $stmt = db()->prepare('SELECT 1 FROM users WHERE id = ? AND active = 1');
    $stmt->execute([$id]);
    return (bool) $stmt->fetchColumn();
}

function find_transaction(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT t.*, u.name AS user_name, cb.name AS created_by_name
           FROM transactions t
           JOIN users u ON u.id = t.user_id
           LEFT JOIN users cb ON cb.id = t.created_by
          WHERE t.id = ?'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/**
 * Valida os dados do formulário.
 * @return array{0: array<string, mixed>, 1: array<string, string>} [dados limpos, erros por campo]
 */
function validate_transaction(array $input): array
{
    $errors = [];
    $data = [
        'type'           => (string) ($input['type'] ?? ''),
        'amount_cents'   => parse_money_to_cents((string) ($input['amount'] ?? '')),
        'date'           => (string) ($input['date'] ?? ''),
        'category_id'    => (int) ($input['category_id'] ?? 0),
        'status'         => (string) ($input['status'] ?? 'pago'),
        'merchant'       => trim((string) ($input['merchant'] ?? '')),
        'description'    => trim((string) ($input['description'] ?? '')),
        'payment_method' => trim((string) ($input['payment_method'] ?? '')),
        'owner_id'       => (int) ($input['owner_id'] ?? 0), // 0 = quem está lançando
    ];

    if (!isset(TRANSACTION_TYPES[$data['type']])) {
        $errors['type'] = 'Escolha despesa ou receita.';
    }
    if ($data['owner_id'] !== 0 && !is_active_user($data['owner_id'])) {
        $errors['owner_id'] = 'Escolha uma pessoa da casa.';
    }
    if ($data['amount_cents'] === null || $data['amount_cents'] <= 0) {
        $errors['amount'] = 'Informe um valor maior que zero.';
    } elseif ($data['amount_cents'] > 100_000_000_00) {
        $errors['amount'] = 'Valor alto demais.';
    }
    if (!is_valid_date($data['date'])) {
        $errors['date'] = 'Informe uma data válida.';
    }
    if (!isset(TRANSACTION_STATUSES[$data['status']])) {
        $errors['status'] = 'Status inválido.';
    }
    if ($data['payment_method'] !== '' && !in_array($data['payment_method'], PAYMENT_METHODS, true)) {
        $errors['payment_method'] = 'Forma de pagamento inválida.';
    }
    if (mb_strlen($data['merchant']) > 120) {
        $errors['merchant'] = 'Máximo de 120 caracteres.';
    }
    if (mb_strlen($data['description']) > 500) {
        $errors['description'] = 'Máximo de 500 caracteres.';
    }

    $stmt = db()->prepare('SELECT type FROM categories WHERE id = ? AND active = 1');
    $stmt->execute([$data['category_id']]);
    $categoryType = $stmt->fetchColumn();
    if ($categoryType === false) {
        $errors['category_id'] = 'Escolha uma categoria.';
    } elseif (!isset($errors['type']) && $categoryType !== $data['type']) {
        $errors['category_id'] = 'Essa categoria não é de ' . mb_strtolower(TRANSACTION_TYPES[$data['type']]) . '.';
    }

    return [$data, $errors];
}

/**
 * $userId é quem está lançando. O lançamento fica de $data['owner_id'] (de quem é);
 * se não foi escolhido, fica de quem está lançando.
 * @param array{file:string, raw:?string}|null $receipt recibo analisado a ligar ao lançamento
 */
function save_transaction(array $data, int $userId, ?int $id = null, ?array $receipt = null): int
{
    $paidAt = $data['status'] === 'pago' ? date('Y-m-d H:i:s') : null;
    $fields = [
        ':user_id'        => !empty($data['owner_id']) ? (int) $data['owner_id'] : $userId,
        ':type'           => $data['type'],
        ':amount_cents'   => $data['amount_cents'],
        ':date'           => $data['date'],
        ':category_id'    => $data['category_id'],
        ':status'         => $data['status'],
        ':merchant'       => $data['merchant'] !== '' ? $data['merchant'] : null,
        ':description'    => $data['description'] !== '' ? $data['description'] : null,
        ':payment_method' => $data['payment_method'] !== '' ? $data['payment_method'] : null,
    ];

    if ($id === null) {
        $stmt = db()->prepare(
            'INSERT INTO transactions
                (user_id, created_by, type, amount_cents, date, category_id, status, paid_at, merchant, description,
                 payment_method, source, receipt_image, ai_raw_json)
             VALUES
                (:user_id, :created_by, :type, :amount_cents, :date, :category_id, :status, :paid_at, :merchant, :description,
                 :payment_method, :source, :receipt_image, :ai_raw_json)'
        );
        $stmt->execute($fields + [
            ':created_by'    => $userId,
            ':paid_at'       => $paidAt,
            ':source'        => $receipt ? 'recibo' : 'manual',
            ':receipt_image' => $receipt['file'] ?? null,
            ':ai_raw_json'   => $receipt['raw'] ?? null,
        ]);
        return (int) db()->lastInsertId();
    }

    if ($receipt !== null) {
        // Troca o recibo do lançamento e apaga a imagem antiga
        $old = find_transaction($id);
        db()->prepare('UPDATE transactions SET receipt_image = ?, ai_raw_json = ? WHERE id = ?')
            ->execute([$receipt['file'], $receipt['raw'], $id]);
        if ($old && $old['receipt_image'] && $old['receipt_image'] !== $receipt['file']) {
            delete_receipt_file($old['receipt_image']);
        }
    }

    // Na edição, mantém o paid_at original se continuar pago
    $stmt = db()->prepare(
        "UPDATE transactions SET
            user_id = :user_id, type = :type, amount_cents = :amount_cents, date = :date, category_id = :category_id,
            status = :status,
            paid_at = CASE WHEN :status = 'pago' THEN COALESCE(paid_at, :paid_at) ELSE NULL END,
            merchant = :merchant, description = :description, payment_method = :payment_method,
            updated_at = datetime('now')
         WHERE id = :id"
    );
    $stmt->execute($fields + [':paid_at' => $paidAt ?? date('Y-m-d H:i:s'), ':id' => $id]);
    return $id;
}

const INSTALLMENTS_MAX = 48;

/**
 * Lê os campos de parcelamento do formulário (só para lançamento novo).
 * @return array{0: ?array{count:int, mode:string}, 1: array<string, string>} [parcelamento ou null, erros]
 */
function validate_installments(array $input): array
{
    if (empty($input['installments_on'])) {
        return [null, []];
    }
    $count = (int) ($input['installments'] ?? 0);
    $mode = ($input['installment_mode'] ?? 'total') === 'parcela' ? 'parcela' : 'total';
    if ($count < 2 || $count > INSTALLMENTS_MAX) {
        return [null, ['installments' => 'Escolha de 2 a ' . INSTALLMENTS_MAX . ' parcelas.']];
    }
    return [['count' => $count, 'mode' => $mode], []];
}

/**
 * Divide o valor e as datas das parcelas. O centavo que sobra da divisão vai na 1ª parcela.
 * A partir da 2ª, a data é o mesmo dia nos meses seguintes (ou o último dia, em meses mais curtos).
 * @return array<int, array{number:int, amount_cents:int, date:string}>
 */
function plan_installments(int $amountCents, string $mode, int $count, string $firstDate): array
{
    $total = $mode === 'parcela' ? $amountCents * $count : $amountCents;
    $base = intdiv($total, $count);
    $first = new DateTimeImmutable($firstDate);
    $day = (int) $first->format('d');
    $out = [];
    for ($i = 0; $i < $count; $i++) {
        $month = $first->modify('first day of this month')->modify("+{$i} month");
        $d = min($day, (int) $month->format('t'));
        $out[] = [
            'number'       => $i + 1,
            'amount_cents' => $base + ($i === 0 ? $total - $base * $count : 0),
            'date'         => $month->format('Y-m-') . str_pad((string) $d, 2, '0', STR_PAD_LEFT),
        ];
    }
    return $out;
}

/**
 * Cria todas as parcelas de uma compra. As parcelas com data futura ficam como "previsto".
 * @return int id da 1ª parcela
 */
function save_installments(array $data, array $installments, int $userId, ?array $receipt = null): int
{
    $plan = plan_installments((int) $data['amount_cents'], $installments['mode'], $installments['count'], $data['date']);
    $group = bin2hex(random_bytes(8));
    $today = date('Y-m-d');
    $firstId = 0;
    db()->beginTransaction();
    try {
        foreach ($plan as $p) {
            $row = $data;
            $row['amount_cents'] = $p['amount_cents'];
            $row['date'] = $p['date'];
            if ($p['number'] > 1 && $p['date'] > $today) {
                $row['status'] = 'previsto';
            }
            $id = save_transaction($row, $userId, null, $p['number'] === 1 ? $receipt : null);
            db()->prepare(
                'UPDATE transactions SET installment_group = ?, installment_number = ?, installment_total = ? WHERE id = ?'
            )->execute([$group, $p['number'], $installments['count'], $id]);
            $firstId = $firstId ?: $id;
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
    return $firstId;
}

/** Parcelas do mesmo grupo, a partir de um número (inclusive). */
function installment_siblings(array $t, int $fromNumber = 1): array
{
    if (empty($t['installment_group'])) {
        return [];
    }
    $stmt = db()->prepare(
        'SELECT id, installment_number, date, amount_cents, status FROM transactions
          WHERE installment_group = ? AND installment_number >= ? ORDER BY installment_number'
    );
    $stmt->execute([$t['installment_group'], $fromNumber]);
    return $stmt->fetchAll();
}

/** Exclui esta parcela e as seguintes do mesmo grupo. @return int quantas foram excluídas */
function delete_installments_from(array $t): int
{
    $ids = array_column(installment_siblings($t, (int) $t['installment_number']), 'id');
    foreach ($ids as $id) {
        delete_transaction((int) $id);
    }
    return count($ids);
}

function mark_transaction_paid(int $id): void
{
    db()->prepare(
        "UPDATE transactions SET status = 'pago', paid_at = ?, updated_at = datetime('now')
          WHERE id = ? AND status = 'previsto'"
    )->execute([date('Y-m-d H:i:s'), $id]);
}

function delete_transaction(int $id): void
{
    $t = find_transaction($id);
    db()->prepare('DELETE FROM transactions WHERE id = ?')->execute([$id]);
    if ($t) {
        delete_receipt_file($t['receipt_image']);
    }
}

/**
 * Lista lançamentos de um mês com filtros opcionais.
 * @param array{month:string, type?:string, status?:string, user_id?:int} $filters
 */
function list_transactions(array $filters, ?int $limit = null): array
{
    $where = ['t.date BETWEEN :start AND :end'];
    $start = $filters['month'] . '-01';
    $params = [
        ':start' => $start,
        ':end'   => (new DateTimeImmutable($start))->format('Y-m-t'),
    ];
    if (!empty($filters['type']) && isset(TRANSACTION_TYPES[$filters['type']])) {
        $where[] = 't.type = :type';
        $params[':type'] = $filters['type'];
    }
    if (!empty($filters['status']) && isset(TRANSACTION_STATUSES[$filters['status']])) {
        $where[] = 't.status = :status';
        $params[':status'] = $filters['status'];
    }
    if (!empty($filters['user_id'])) {
        $where[] = 't.user_id = :user_id';
        $params[':user_id'] = (int) $filters['user_id'];
    }
    if (!empty($filters['category_id'])) {
        $where[] = 't.category_id = :category_id';
        $params[':category_id'] = (int) $filters['category_id'];
    }
    // semana do mês, como no gráfico do Início: 1 = dias 1–7 ... 5 = 29 ao fim
    if (!empty($filters['week']) && (int) $filters['week'] >= 1 && (int) $filters['week'] <= 5) {
        // número inteiro direto no SQL: parâmetro chegaria como texto e não bateria com a conta
        $where[] = '(CAST(strftime(\'%d\', t.date) AS INTEGER) - 1) / 7 + 1 = ' . (int) $filters['week'];
    }
    // forma de pagamento: uma das PAYMENT_METHODS, ou 'nenhuma' para os lançamentos sem forma informada
    if (!empty($filters['payment'])) {
        if ($filters['payment'] === 'nenhuma') {
            $where[] = "(t.payment_method IS NULL OR t.payment_method = '')";
        } elseif (in_array($filters['payment'], PAYMENT_METHODS, true)) {
            $where[] = 't.payment_method = :payment';
            $params[':payment'] = $filters['payment'];
        }
    }
    if (isset($filters['q']) && trim((string) $filters['q']) !== '') {
        $where[] = "(t.merchant LIKE :q ESCAPE '\\' OR t.description LIKE :q ESCAPE '\\')";
        $params[':q'] = '%' . addcslashes(trim((string) $filters['q']), '%_\\') . '%';
    }

    $sql = 'SELECT t.*, c.name AS category_name, c.icon AS category_icon, u.name AS user_name
              FROM transactions t
              JOIN categories c ON c.id = t.category_id
              JOIN users u ON u.id = t.user_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY t.date DESC, t.id DESC';
    if ($limit !== null) {
        $sql .= ' LIMIT ' . max(1, $limit);
    }
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Campo "De quem é" dos formulários. Em branco = fica de quem está lançando.
 */
function render_owner_select(int $selected, string $loggedName, ?string $error = null): void
{
    ?>
    <div class="mb-3">
        <label for="owner_id" class="form-label">De quem é</label>
        <select class="form-select glass-input<?= $error ? ' is-invalid' : '' ?>" id="owner_id" name="owner_id">
            <option value="">— (fica com você, <?= e($loggedName) ?>)</option>
            <?php foreach (active_users() as $u): ?>
                <option value="<?= (int) $u['id'] ?>" <?= (int) $u['id'] === $selected ? 'selected' : '' ?>><?= e($u['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($error): ?><div class="invalid-feedback d-block"><?= e($error) ?></div><?php endif; ?>
    </div>
    <?php
}

/** Bloco HTML de um lançamento na lista. */
function render_transaction_item(array $t, bool $withActions = true): void
{
    $isIncome = $t['type'] === 'receita';
    $title = $t['merchant'] ?: ($t['description'] ?: $t['category_name']);
    ?>
    <li class="tx-item">
        <a class="tx-main" href="/transaction-form.php?id=<?= (int) $t['id'] ?>">
            <span class="tx-icon <?= $isIncome ? 'is-income' : 'is-expense' ?>">
                <i class="bi <?= e($t['category_icon'] ?: 'bi-tag') ?>"></i>
            </span>
            <span class="tx-text">
                <span class="tx-title"><?= e($title) ?></span>
                <span class="tx-meta">
                    <?php if (!empty($t['receipt_image'])): ?><i class="bi bi-receipt" title="Com recibo"></i> <?php endif; ?>
                    <?php if (!empty($t['recurring_id'])): ?><i class="bi bi-arrow-repeat" title="Fixo"></i> <?php endif; ?>
                    <?php if (!empty($t['installment_total'])): ?><span class="badge-parcela" title="Parcela"><?= (int) $t['installment_number'] ?>/<?= (int) $t['installment_total'] ?></span> <?php endif; ?>
                    <?= e($t['category_name']) ?> · <?= e(substr(format_date_br($t['date']), 0, 5)) ?> · <?= e($t['user_name']) ?>
                </span>
            </span>
            <span class="tx-amount <?= $isIncome ? 'text-income' : 'text-expense' ?>">
                <?= $isIncome ? '+' : '−' ?> <?= e(money((int) $t['amount_cents'])) ?>
                <?php if ($t['status'] === 'previsto'): ?>
                    <span class="badge-previsto">previsto</span>
                <?php endif; ?>
            </span>
        </a>
        <?php if ($withActions && $t['status'] === 'previsto'): ?>
            <form method="post" action="/transaction-action.php" class="tx-pay">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="pay">
                <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '/transactions.php') ?>">
                <button type="submit" class="btn btn-sm btn-pill btn-glass">
                    <i class="bi bi-check2"></i> <?= $isIncome ? 'Recebido' : 'Pago' ?>
                </button>
            </form>
        <?php endif; ?>
    </li>
    <?php
}
