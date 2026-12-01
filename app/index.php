<?php
declare(strict_types=1);

/**
 * StudyHub - front controller.
 * Todas las peticiones pasan por aqui: ?p=<pagina>.
 */

require __DIR__ . '/config.php';
require __DIR__ . '/inc/db.php';
require __DIR__ . '/inc/icons.php';
require __DIR__ . '/inc/queries.php';
require __DIR__ . '/inc/charts.php';
require __DIR__ . '/inc/partials.php';
require __DIR__ . '/inc/layout.php';
require __DIR__ . '/inc/actions.php';

boot_session();
db_schema();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    handle_action();
}

$pages = nav_pages();
$page = (string) ($_GET['p'] ?? 'dashboard');

if ($page === 'search' || !isset($pages[$page])) {
    $file = __DIR__ . '/pages/search.php';
    $label = 'Buscar';
} else {
    $file = __DIR__ . '/pages/' . $page . '.php';
    $label = $pages[$page][0];
}

if (!is_file($file)) {
    http_response_code(404);
    $file = __DIR__ . '/pages/dashboard.php';
    $label = 'Inicio';
}

require $file;
