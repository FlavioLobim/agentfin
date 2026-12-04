<?php
declare(strict_types=1);

/** @return array<int, array<string, mixed>> */
function list_recurring(): array
{
    return db()->query(
        "SELECT r.*, c.name AS category_name, c.icon AS category_icon, u.name AS user_name
           FROM recurring r
           JOIN categories c ON c.id = r.category_id
           JOIN users u ON u.id = r.user_id
          ORDER BY r.active DESC, r.type = 'despesa', r.day_of_month, r.description"
    )->fetchAll();
}

function find_recurring(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM recurring WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/**
 * @return array{0: array<string, mixed>, 1: array<string, string>}
 */
function validate_recurring(array $input): array
{
    $errors = [];
    $data = [
        'type'           => (string) ($input['type'] ?? ''),
        'amount_cents'   => parse_money_to_cents((string) ($input['amount'] ?? '')),
        'category_id'    => (int) ($input['category_id'] ?? 0),
        'description'    => trim((string) ($input['description'] ?? '')),
        'merchant'       => trim((string) ($input['merchant'] ?? '')),
        'payment_method' => trim((string) ($input['payment_method'] ?? '')),
        'day_of_month'   => (int) ($input['day_of_month'] ?? 0),
        'start_month'    => (string) ($input['start_month'] ?? ''),
        'end_month'      => trim((string) ($input['end_month'] ?? '')),
        'owner_id'       => (int) ($input['owner_id'] ?? 0), // 0 = quem está lançando
    ];

    if ($data['owner_id'] !== 0 && !is_active_user($data['owner_id'])) {
        $errors['owner_id'] = 'Escolha uma pessoa da casa.';
    }

    if (!isset(TRANSACTION_TYPES[$data['type']])) {
        $errors['type'] = 'Escolha despesa ou receita.';
    }
    if ($data['amount_cents'] === null || $data['amount_cents'] <= 0) {
        $errors['amount'] = 'Informe um valor maior que zero.';
    }
    if ($data['description'] === '') {
        $errors['description'] = 'Dê um nome. Ex.: Aluguel, Salário, Internet.';
    } elseif (mb_strlen($data['description']) > 120) {
        $errors['description'] = 'Máximo de 120 caracteres.';
    }
    if (mb_strlen($data['merchant']) > 120) {
        $errors['merchant'] = 'Máximo de 120 caracteres.';
    }
    if ($data['payment_method'] !== '' && !in_array($data['payment_method'], PAYMENT_METHODS, true)) {
        $errors['payment_method'] = 'Forma de pagamento inválida.';
    }
    if ($data['day_of_month'] < 1 || $data['day_of_month'] > 31) {
        $errors['day_of_month'] = 'Escolha um dia entre 1 e 31.';
    }
    if (!is_valid_month($data['start_month'])) {
        $errors['start_month'] = 'Informe o mês de início.';
    }
    if ($data['end_month'] !== '') {
        if (!is_valid_month($data['end_month'])) {
            $errors['end_month'] = 'Mês final inválido.';
        } elseif (!isset($errors['start_month']) && $data['end_month'] < $data['start_month']) {
            $errors['end_month'] = 'O mês final deve ser depois do início.';
        }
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

function save_recurring(array $data, int $userId, ?int $id = null): int
{
    $fields = [
        ':type'           => $data['type'],
        ':amount_cents'   => $data['amount_cents'],
        ':category_id'    => $data['category_id'],
        ':description'    => $data['description'],
        ':merchant'       => $data['merchant'] !== '' ? $data['merchant'] : null,
        ':payment_method' => $data['payment_method'] !== '' ? $data['payment_method'] : null,
        ':day_of_month'   => $data['day_of_month'],
        ':start_month'    => $data['start_month'],
        ':end_month'      => $data['end_month'] !== '' ? $data['end_month'] : null,
        ':user_id'        => !empty($data['owner_id']) ? (int) $data['owner_id'] : $userId,
    ];

    if ($id === null) {
        db()->prepare(
            'INSERT INTO recurring (user_id, type, amount_cents, category_id, description, merchant, payment_method,
                                    day_of_month, start_month, end_month)
             VALUES (:user_id, :type, :amount_cents, :category_id, :description, :merchant, :payment_method,
                     :day_of_month, :start_month, :end_month)'
        )->execute($fields);
        $id = (int) db()->lastInsertId();
    } else {
        db()->prepare(
            "UPDATE recurring SET user_id = :user_id, type = :type, amount_cents = :amount_cents, category_id = :category_id,
                    description = :description, merchant = :merchant, payment_method = :payment_method,
                    day_of_month = :day_of_month, start_month = :start_month, end_month = :end_month,
                    updated_at = datetime('now')
              WHERE id = :id"
        )->execute($fields + [':id' => $id]);

        // O lançamento deste mês que ainda está "previsto" acompanha a alteração
        $month = date('Y-m');
        db()->prepare(
            "UPDATE transactions SET user_id = :user_id, type = :type, amount_cents = :amount_cents, category_id = :category_id,
                    description = :description, merchant = :merchant, payment_method = :payment_method,
                    date = :date, updated_at = datetime('now')
              WHERE recurring_id = :id AND recurring_month = :month AND status = 'previsto'"
        )->execute([
            ':user_id'        => $fields[':user_id'],
            ':type'           => $fields[':type'],
            ':amount_cents'   => $fields[':amount_cents'],
            ':category_id'    => $fields[':category_id'],
            ':description'    => $fields[':description'],
            ':merchant'       => $fields[':merchant'],
            ':payment_method' => $fields[':payment_method'],
            ':date'           => recurring_date($month, $data['day_of_month']),
            ':id'             => $id,
            ':month'          => $month,
        ]);
    }

    generate_recurring_for_month(date('Y-m'));
    return $id;
}

function set_recurring_active(int $id, bool $active): void
{
    db()->prepare("UPDATE recurring SET active = ?, updated_at = datetime('now') WHERE id = ?")
        ->execute([$active ? 1 : 0, $id]);
    if ($active) {
        generate_recurring_for_month(date('Y-m'));
    }
}

/** Exclui o fixo. Os lançamentos já gerados ficam (perdem só o vínculo). */
function delete_recurring(int $id): void
{
    db()->prepare('DELETE FROM recurring WHERE id = ?')->execute([$id]);
}

/** Data do lançamento no mês: dia 31 em fevereiro vira o último dia do mês. */
function recurring_date(string $month, int $day): string
{
    $lastDay = (int) (new DateTimeImmutable($month . '-01'))->format('t');
    return sprintf('%s-%02d', $month, min($day, $lastDay));
}

/**
 * Cria, como "previsto", os lançamentos fixos do mês que ainda não foram gerados.
 * Pode ser chamada quantas vezes quiser: nunca duplica.
 * @return int quantos lançamentos foram criados
 */
function generate_recurring_for_month(string $month): int
{
    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT r.* FROM recurring r
          WHERE r.active = 1
            AND r.start_month <= :month
            AND (r.end_month IS NULL OR r.end_month >= :month)
            AND NOT EXISTS (SELECT 1 FROM recurring_runs rr WHERE rr.recurring_id = r.id AND rr.month = :month)'
    );
    $stmt->execute([':month' => $month]);
    $pending = $stmt->fetchAll();
    if (!$pending) {
        return 0;
    }

    $insertRun = $pdo->prepare('INSERT OR IGNORE INTO recurring_runs (recurring_id, month) VALUES (?, ?)');
    $insertTx = $pdo->prepare(
        "INSERT OR IGNORE INTO transactions
            (user_id, category_id, type, amount_cents, date, status, merchant, description, payment_method,
             source, recurring_id, recurring_month)
         VALUES (?, ?, ?, ?, ?, 'previsto', ?, ?, ?, 'recorrente', ?, ?)"
    );

    $created = 0;
    $pdo->beginTransaction();
    try {
        foreach ($pending as $r) {
            $insertRun->execute([$r['id'], $month]);
            if ($insertRun->rowCount() === 0) {
                continue; // outro processo já gerou
            }
            $insertTx->execute([
                $r['user_id'], $r['category_id'], $r['type'], $r['amount_cents'],
                recurring_date($month, (int) $r['day_of_month']),
                $r['merchant'], $r['description'], $r['payment_method'], $r['id'], $month,
            ]);
            $created += $insertTx->rowCount();
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return $created;
}

/** Garante os fixos do mês atual (chamado ao abrir as telas principais). */
function ensure_current_month_recurring(): void
{
    try {
        generate_recurring_for_month(date('Y-m'));
    } catch (Throwable $e) {
        error_log('[fixos] ' . $e->getMessage());
    }
}

/** Próximas contas previstas (despesas) a partir de hoje, incluindo atrasadas do mês. */
function upcoming_bills(int $limit = 5): array
{
    $stmt = db()->prepare(
        "SELECT t.*, c.name AS category_name, c.icon AS category_icon, u.name AS user_name
           FROM transactions t
           JOIN categories c ON c.id = t.category_id
           JOIN users u ON u.id = t.user_id
          WHERE t.status = 'previsto' AND t.type = 'despesa' AND t.date <= :until
          ORDER BY t.date, t.id
          LIMIT " . max(1, $limit)
    );
    $stmt->execute([':until' => date('Y-m-t')]);
    return $stmt->fetchAll();
}
