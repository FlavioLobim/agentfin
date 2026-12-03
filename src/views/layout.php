<?php
declare(strict_types=1);

/**
 * Itens da navegação inferior (celular). 'ready' = false mostra o item como "em breve".
 */
function nav_items(): array
{
    return [
        'inicio'      => ['label' => 'Início',      'icon' => 'bi-house-door',     'href' => '/dashboard.php', 'ready' => true],
        'lancamentos' => ['label' => 'Lançamentos', 'icon' => 'bi-list-ul',        'href' => '/transactions.php', 'ready' => true],
        'fixos'       => ['label' => 'Fixos',       'icon' => 'bi-arrow-repeat',   'href' => '/recurring.php', 'ready' => true],
        'mais'        => ['label' => 'Mais',        'icon' => 'bi-grid',           'href' => '/mais.php',      'ready' => true],
    ];
}

/** Itens do menu lateral (computador). */
function side_nav_items(array $user): array
{
    $items = [
        'inicio'      => ['label' => 'Início',      'icon' => 'bi-house-door',   'href' => '/dashboard.php'],
        'lancamentos' => ['label' => 'Lançamentos', 'icon' => 'bi-list-ul',      'href' => '/transactions.php'],
        'fixos'       => ['label' => 'Fixos',       'icon' => 'bi-arrow-repeat', 'href' => '/recurring.php'],
        'relatorios'  => ['label' => 'Relatórios',  'icon' => 'bi-bar-chart-line', 'href' => '/relatorios.php'],
    ];
    $setup = ['categorias' => ['label' => 'Categorias', 'icon' => 'bi-tags', 'href' => '/categorias.php']];
    if ($user['role'] === 'admin') {
        $setup['usuarios'] = ['label' => 'Usuários', 'icon' => 'bi-people', 'href' => '/usuarios.php'];
    }
    $account = ['senha' => ['label' => 'Trocar senha', 'icon' => 'bi-key', 'href' => '/senha.php']];
    return ['Menu' => $items, 'Cadastros' => $setup, 'Conta' => $account];
}

function render_head(string $title): void
{
    ?>
<!doctype html>
<html lang="pt-BR" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0b0f17">
    <title><?= e($title) ?> · AgentFin</title>
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/assets/icons/icon-192.png" type="image/png">
    <link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="AgentFin">
    <link rel="stylesheet" href="/assets/vendor/bootstrap/bootstrap.min.css">
    <link rel="stylesheet" href="/assets/vendor/bootstrap-icons/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<?php
}

function render_flashes(): void
{
    foreach (take_flashes() as $flash) {
        $type = $flash['type'] === 'error' ? 'danger' : $flash['type'];
        echo '<div class="alert alert-' . e($type) . ' glass-alert">' . e($flash['message']) . '</div>';
    }
}

/** Abre a página autenticada: topo + container principal. */
function render_header(string $title, string $active, array $user, bool $wide = false): void
{
    render_head($title);
    ?>
<body class="app">
<div class="bg-orbs" aria-hidden="true"></div>

<aside class="sidebar" aria-label="Menu">
    <a href="/dashboard.php" class="brand brand-side">
        <span class="brand-dot"></span>
        <span>AgentFin</span>
    </a>
    <a href="/transaction-form.php" class="btn btn-pill btn-primary w-100 mb-3">
        <i class="bi bi-plus-lg me-1"></i> Novo lançamento
    </a>
    <?php foreach (side_nav_items($user) as $group => $items): ?>
        <div class="side-group"><?= e($group) ?></div>
        <?php foreach ($items as $key => $item): ?>
            <a href="<?= e($item['href']) ?>" class="side-link<?= $key === $active ? ' active' : '' ?>"
               <?= $key === $active ? 'aria-current="page"' : '' ?>>
                <i class="bi <?= e($item['icon']) ?>"></i><span><?= e($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
    <?php endforeach; ?>
    <div class="side-user">
        <div class="avatar"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></div>
        <div class="side-user-text">
            <strong><?= e($user['name']) ?></strong>
            <span><?= e($user['email']) ?></span>
        </div>
        <form method="post" action="/logout.php">
            <?= csrf_field() ?>
            <button type="submit" class="btn-icon" title="Sair" aria-label="Sair"><i class="bi bi-box-arrow-right"></i></button>
        </form>
    </div>
</aside>

<header class="topbar">
    <div class="brand">
        <span class="brand-dot"></span>
        <span>AgentFin</span>
    </div>
    <div class="avatar" title="<?= e($user['name']) ?>"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></div>
</header>

<main class="container-app<?= $wide ? ' is-wide' : '' ?>">
    <?php render_flashes(); ?>
<?php
}

/** Fecha a página autenticada: botão "+" e navegação inferior. */
/** @param string[] $scripts scripts extras desta página (caminhos em /assets) */
function render_footer(string $active, bool $showFab = true, array $scripts = []): void
{
    ?>
</main>

<?php if ($showFab): ?>
<a href="/transaction-form.php" class="fab" title="Novo lançamento" aria-label="Novo lançamento">
    <i class="bi bi-plus-lg"></i>
</a>
<?php endif; ?>

<?php $bottomActive = in_array($active, ['senha', 'usuarios', 'categorias', 'relatorios'], true) ? 'mais' : $active; ?>
<nav class="bottom-nav" aria-label="Navegação principal">
    <?php foreach (nav_items() as $key => $item): ?>
        <a href="<?= e($item['href']) ?>"
           class="nav-item<?= $key === $bottomActive ? ' active' : '' ?><?= $item['ready'] ? '' : ' is-disabled' ?>"
           <?= $item['ready'] ? '' : 'aria-disabled="true" title="Em breve"' ?>>
            <i class="bi <?= e($item['icon']) ?>"></i>
            <span><?= e($item['label']) ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<script src="/assets/vendor/bootstrap/bootstrap.bundle.min.js"></script>
<script src="/assets/js/app.js"></script>
<?php foreach ($scripts as $src): ?>
<script src="<?= e($src) ?>"></script>
<?php endforeach; ?>
</body>
</html>
<?php
}
