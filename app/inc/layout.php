<?php
declare(strict_types=1);

function nav_pages(): array
{
    return [
        'dashboard' => ['Inicio',           'home'],
        'calendar'  => ['Calendario',       'calendar'],
        'subjects'  => ['Mis asignaturas',  'book'],
        'tasks'     => ['Tareas',           'check'],
        'exams'     => ['Examenes',         'clipboard'],
        'notes'     => ['Apuntes',          'note'],
        'schedule'  => ['Horario',          'grid'],
        'focus'     => ['Tiempo de estudio','timer'],
        'stats'     => ['Estadisticas',     'chart'],
        'settings'  => ['Configuracion',    'gear'],
    ];
}

function render_head(string $active, string $title, string $subtitle = ''): void
{
    $theme = setting('theme', 'dark');
    $collapsed = setting('sidebar_collapsed', '0') === '1';
    $user = current_user();
    $counts = task_counts();
    $pending = $counts['pendiente'] + $counts['en_progreso'];
    $notifs = notifications();
    $initials = strtoupper(substr(trim($user['name']) !== '' ? $user['name'] : 'E', 0, 1));
    ?>
<!doctype html>
<html lang="es" data-theme="<?= e($theme) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= APP_NAME ?></title>
<link rel="stylesheet" href="assets/css/app.css?v=<?= APP_VERSION ?>">
<script>
    // Evita el parpadeo al cargar con el tema guardado.
    try {
        var t = localStorage.getItem('sh-theme');
        if (t) { document.documentElement.dataset.theme = t; }
    } catch (e) {}
</script>
</head>
<body class="<?= $collapsed ? 'sidebar-collapsed' : '' ?>">
<div class="app">
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-logo">S</div>
            <div class="brand-name">Study<span>Hub</span></div>
        </div>

        <nav class="nav">
            <div class="nav-section">Academico</div>
            <?php foreach (nav_pages() as $key => [$label, $ic]): ?>
                <?php if ($key === 'focus'): ?><div class="nav-section">Productividad</div><?php endif; ?>
                <a class="nav-item <?= $key === $active ? 'active' : '' ?>" href="index.php?p=<?= $key ?>" title="<?= e($label) ?>">
                    <?= icon($ic, 18) ?>
                    <span><?= e($label) ?></span>
                    <?php if ($key === 'tasks' && $pending > 0): ?>
                        <em class="nav-badge"><?= $pending ?></em>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="sidebar-foot">
            <button class="collapse-btn" type="button" id="collapseBtn" title="Contraer barra lateral">
                <?= icon('menu', 18) ?><span>Contraer</span>
            </button>
        </div>
    </aside>

    <div class="main">
        <header class="topbar">
            <div class="topbar-title"><?= e($title) ?></div>

            <form class="topbar-search" method="get" action="index.php">
                <input type="hidden" name="p" value="search">
                <?= icon('search', 16) ?>
                <input type="search" name="q" placeholder="Buscar tareas, examenes, apuntes..."
                       value="<?= e($_GET['q'] ?? '') ?>" aria-label="Buscar">
            </form>

            <div class="topbar-right">
                <span class="topbar-date"><?= ucfirst(strftime_es(date('N'))) ?>, <?= date('d/m/Y') ?></span>

                <button class="icon-btn" type="button" id="notifBtn" title="Notificaciones" aria-label="Notificaciones">
                    <?= icon('bell', 18) ?>
                    <?php if ($notifs): ?><span class="dot"></span><?php endif; ?>
                </button>

                <div class="profile" title="Perfil">
                    <span class="avatar"><?= e($initials) ?></span>
                    <span class="profile-name"><?= e($user['name']) ?></span>
                </div>
            </div>
        </header>

        <div class="notif-panel" id="notifPanel">
            <?php if (!$notifs): ?>
                <div class="notif-item"><div><div class="t">Sin avisos</div><div class="d">Todo al dia</div></div></div>
            <?php else: ?>
                <?php foreach (array_slice($notifs, 0, 8) as $n): ?>
                    <a class="notif-item" href="index.php?p=<?= $n['type'] === 'err' ? 'tasks' : 'exams' ?>">
                        <?= icon($n['type'] === 'err' ? 'flag' : ($n['type'] === 'warn' ? 'clipboard' : 'check'), 16) ?>
                        <div>
                            <div class="t"><?= e($n['title']) ?></div>
                            <div class="d"><?= e($n['detail']) ?></div>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <main class="content fade-in">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <?php if ($subtitle !== ''): ?>
                <div class="page-head">
                    <div>
                        <h1><?= e($title) ?></h1>
                        <p><?= e($subtitle) ?></p>
                    </div>
                    <div class="spacer"></div>
                    <?php if (!empty($GLOBALS['page_actions'])): ?><?= $GLOBALS['page_actions'] ?><?php endif; ?>
                </div>
            <?php endif; ?>

            <?php foreach (take_flashes() as $f): ?>
                <div class="toasts" data-flash><div class="toast <?= e($f['type']) ?>"><?= icon($f['type'] === 'err' ? 'flag' : 'check', 16) ?><?= e($f['msg']) ?></div></div>
            <?php endforeach; ?>
    <?php
}

function strftime_es(string $n): string
{
    return WEEKDAYS[(int) $n] ?? '';
}

function render_foot(): void
{
    ?>
        </main>
    </div>
</div>
<script src="assets/js/app.js?v=<?= APP_VERSION ?>"></script>
</body>
</html>
    <?php
}

/** Cabecera comun de un panel. */
function panel_head(string $title, string $link = '', string $linkText = 'Ver todo'): void
{
    echo '<div class="card-head"><h3>' . e($title) . '</h3><div class="spacer"></div>';
    if ($link) {
        echo '<a class="link" href="' . e($link) . '">' . e($linkText) . '</a>';
    }
    echo '</div>';
}

function empty_state(string $title, string $text = '', string $ic = 'inbox'): void
{
    echo '<div class="empty">' . icon($ic, 34) . '<h4>' . e($title) . '</h4>';
    if ($text) {
        echo '<p>' . e($text) . '</p>';
    }
    echo '</div>';
}
