<?php
declare(strict_types=1);

/** Ícones que dá para escolher para uma categoria (Bootstrap Icons). */
const CATEGORY_ICONS = [
    'bi-cart', 'bi-cup-hot', 'bi-basket', 'bi-egg-fried', 'bi-house-door', 'bi-lightning-charge',
    'bi-droplet', 'bi-wifi', 'bi-phone', 'bi-car-front', 'bi-fuel-pump', 'bi-bus-front',
    'bi-heart-pulse', 'bi-capsule', 'bi-scissors', 'bi-mortarboard', 'bi-book', 'bi-controller',
    'bi-film', 'bi-airplane', 'bi-bag', 'bi-gift', 'bi-credit-card', 'bi-bank',
    'bi-cash-coin', 'bi-piggy-bank', 'bi-graph-up-arrow', 'bi-briefcase', 'bi-tools', 'bi-receipt',
    'bi-file-earmark-text', 'bi-person-heart', 'bi-balloon-heart', 'bi-bicycle', 'bi-tag',
];

/** Todas as categorias, com quantos lançamentos e fixos usam cada uma. */
function list_categories(): array
{
    return db()->query(
        "SELECT c.*,
                (SELECT COUNT(*) FROM transactions t WHERE t.category_id = c.id) AS uses,
                (SELECT COUNT(*) FROM recurring r WHERE r.category_id = c.id AND r.active = 1) AS fixed_uses
           FROM categories c
          ORDER BY c.type, c.active DESC, c.name = 'Outros', c.name"
    )->fetchAll();
}

function find_category(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM categories WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/** Todas as categorias (ativas ou não) para filtros, agrupadas por tipo. */
function categories_for_filter(): array
{
    $out = ['despesa' => [], 'receita' => []];
    foreach (db()->query("SELECT id, name, type, active FROM categories ORDER BY active DESC, name = 'Outros', name") as $c) {
        $out[$c['type']][] = $c;
    }
    return $out;
}

/**
 * @return array{0: array<string, mixed>, 1: array<string, string>} [dados limpos, erros por campo]
 */
function validate_category(array $input, ?array $existing): array
{
    $errors = [];
    $data = [
        'name' => trim(preg_replace('/\s+/u', ' ', (string) ($input['name'] ?? ''))),
        'type' => (string) ($input['type'] ?? ($existing['type'] ?? '')),
        'icon' => (string) ($input['icon'] ?? ''),
    ];

    if ($data['name'] === '') {
        $errors['name'] = 'Dê um nome para a categoria.';
    } elseif (mb_strlen($data['name']) > 40) {
        $errors['name'] = 'Use no máximo 40 letras.';
    }
    if (!isset(TRANSACTION_TYPES[$data['type']])) {
        $errors['type'] = 'Escolha despesa ou receita.';
    } elseif ($existing && $existing['type'] !== $data['type'] && category_usage($existing) > 0) {
        $errors['type'] = 'Essa categoria já tem lançamentos, então não dá para trocar o tipo.';
    }
    if (!in_array($data['icon'], CATEGORY_ICONS, true)) {
        $data['icon'] = 'bi-tag';
    }

    if (!isset($errors['name']) && !isset($errors['type'])) {
        $stmt = db()->prepare('SELECT id FROM categories WHERE name = ? COLLATE NOCASE AND type = ? AND id <> ?');
        $stmt->execute([$data['name'], $data['type'], $existing['id'] ?? 0]);
        if ($stmt->fetchColumn() !== false) {
            $errors['name'] = 'Já existe uma categoria de ' . mb_strtolower(TRANSACTION_TYPES[$data['type']]) . ' com esse nome.';
        }
    }
    return [$data, $errors];
}

function category_usage(array $category): int
{
    $stmt = db()->prepare(
        'SELECT (SELECT COUNT(*) FROM transactions WHERE category_id = :id) + (SELECT COUNT(*) FROM recurring WHERE category_id = :id)'
    );
    $stmt->execute([':id' => $category['id']]);
    return (int) $stmt->fetchColumn();
}

function save_category(array $data, ?int $id): int
{
    if ($id === null) {
        $stmt = db()->prepare('INSERT INTO categories (name, type, icon) VALUES (?, ?, ?)');
        $stmt->execute([$data['name'], $data['type'], $data['icon']]);
        return (int) db()->lastInsertId();
    }
    $stmt = db()->prepare('UPDATE categories SET name = ?, type = ?, icon = ? WHERE id = ?');
    $stmt->execute([$data['name'], $data['type'], $data['icon'], $id]);
    return $id;
}

/** Desativar só esconde a categoria dos formulários; os lançamentos antigos continuam com ela. */
function set_category_active(array $category, bool $active): ?string
{
    if (!$active) {
        $stmt = db()->prepare('SELECT COUNT(*) FROM recurring WHERE category_id = ? AND active = 1');
        $stmt->execute([$category['id']]);
        if ((int) $stmt->fetchColumn() > 0) {
            return 'Há fixos ativos usando essa categoria. Troque a categoria deles antes de desativar.';
        }
        $stmt = db()->prepare('SELECT COUNT(*) FROM categories WHERE type = ? AND active = 1 AND id <> ?');
        $stmt->execute([$category['type'], $category['id']]);
        if ((int) $stmt->fetchColumn() === 0) {
            return 'Precisa ficar pelo menos uma categoria de ' . mb_strtolower(TRANSACTION_TYPES[$category['type']]) . ' ativa.';
        }
    }
    db()->prepare('UPDATE categories SET active = ? WHERE id = ?')->execute([$active ? 1 : 0, $category['id']]);
    return null;
}

/** Apaga de vez só se nunca foi usada. */
function delete_category(array $category): ?string
{
    if (category_usage($category) > 0) {
        return 'Essa categoria já foi usada. Você pode desativá-la.';
    }
    db()->prepare('DELETE FROM categories WHERE id = ?')->execute([$category['id']]);
    return null;
}
