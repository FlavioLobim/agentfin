<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

$user = require_login();

render_header('Mais', 'mais', $user);
?>
<h1 class="h4 mb-3">Mais</h1>

<section class="glass-card mb-3">
    <div class="d-flex align-items-center gap-3">
        <div class="avatar avatar-lg"><?= e(mb_strtoupper(mb_substr($user['name'], 0, 1))) ?></div>
        <div>
            <strong><?= e($user['name']) ?></strong>
            <div class="text-soft small"><?= e($user['email']) ?></div>
        </div>
    </div>
</section>

<nav class="glass-card tx-list mb-3">
    <a class="tx-item tx-main" href="/relatorios.php">
        <span class="tx-icon is-income"><i class="bi bi-bar-chart-line"></i></span>
        <span class="tx-text">
            <span class="tx-title">Relatórios</span>
            <span class="tx-meta">Mês a mês, por categoria, maiores gastos, planilha</span>
        </span>
        <i class="bi bi-chevron-right text-soft"></i>
    </a>
    <a class="tx-item tx-main" href="/categorias.php">
        <span class="tx-icon is-income"><i class="bi bi-tags"></i></span>
        <span class="tx-text">
            <span class="tx-title">Categorias</span>
            <span class="tx-meta">Criar, renomear e trocar ícones</span>
        </span>
        <i class="bi bi-chevron-right text-soft"></i>
    </a>
    <a class="tx-item tx-main" href="/senha.php">
        <span class="tx-icon is-income"><i class="bi bi-key"></i></span>
        <span class="tx-text"><span class="tx-title">Trocar senha</span></span>
        <i class="bi bi-chevron-right text-soft"></i>
    </a>
    <?php if ($user['role'] === 'admin'): ?>
        <a class="tx-item tx-main" href="/usuarios.php">
            <span class="tx-icon is-income"><i class="bi bi-people"></i></span>
            <span class="tx-text">
                <span class="tx-title">Usuários</span>
                <span class="tx-meta">Incluir pessoas, trocar senhas, desativar</span>
            </span>
            <i class="bi bi-chevron-right text-soft"></i>
        </a>
    <?php endif; ?>
</nav>

<section class="glass-card mb-3 install-card" id="install-card" hidden>
    <div class="d-flex align-items-center gap-3">
        <img src="/assets/icons/icon-192.png" alt="" width="48" height="48" class="rounded-3">
        <div class="flex-grow-1">
            <strong>Instalar o AgentFin</strong>
            <div class="text-soft small" id="install-text">Abre direto da tela inicial, como um aplicativo.</div>
        </div>
        <button type="button" class="btn btn-sm btn-pill btn-primary" id="install-btn" hidden>Instalar</button>
    </div>
</section>

<form method="post" action="/logout.php">
    <?= csrf_field() ?>
    <button type="submit" class="btn btn-pill btn-glass w-100">
        <i class="bi bi-box-arrow-right me-2"></i>Sair
    </button>
</form>
<?php
render_footer('mais');
