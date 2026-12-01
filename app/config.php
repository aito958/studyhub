<?php
declare(strict_types=1);

/**
 * StudyHub - configuracion y utilidades compartidas.
 * Persistencia: SQLite (PDO). Sin dependencias externas, funciona offline.
 */

define('APP_NAME', 'StudyHub');
define('APP_VERSION', '1.0.0');

$dataDir = getenv('STUDYHUB_DATA_DIR') ?: __DIR__ . '/data';
if (!is_dir($dataDir)) {
    @mkdir($dataDir, 0777, true);
}
define('DATA_DIR', $dataDir);
define('DB_PATH', getenv('STUDYHUB_DB') ?: DATA_DIR . '/studyhub.sqlite');

date_default_timezone_set('Europe/Madrid');

/* ------------------------------------------------------------------ base de datos */

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . DB_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
    }
    return $pdo;
}

/** Ejecuta una consulta preparada y devuelve todas las filas. */
function q(string $sql, array $params = []): array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** Devuelve la primera fila o null. */
function q1(string $sql, array $params = []): ?array
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

/** Devuelve una sola columna. */
function qv(string $sql, array $params = [], $default = 0)
{
    $st = db()->prepare($sql);
    $st->execute($params);
    $v = $st->fetchColumn();
    return $v === false ? $default : $v;
}

/** Ejecuta una sentencia de escritura; devuelve el numero de filas. */
function run(string $sql, array $params = []): int
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->rowCount();
}

function last_id(): int
{
    return (int) db()->lastInsertId();
}

/* ------------------------------------------------------------------ helpers */

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function setting(string $key, ?string $default = null): ?string
{
    $row = q1('SELECT value FROM settings WHERE key = ?', [$key]);
    return $row === null ? $default : $row['value'];
}

function set_setting(string $key, string $value): void
{
    run('INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value', [$key, $value]);
}

function current_user(): array
{
    $u = q1('SELECT * FROM users ORDER BY id LIMIT 1');
    return $u ?? ['id' => 1, 'name' => 'Estudiante'];
}

/* ------------------------------------------------------------------ sesion / csrf */

function boot_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    @session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_ok(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf']) && hash_equals($_SESSION['csrf'], (string) $_POST['csrf']);
}

function flash(string $message, string $type = 'ok'): void
{
    $_SESSION['flash'][] = ['msg' => $message, 'type' => $type];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/** Redirige conservando la seccion actual. */
function back(string $page = 'dashboard', array $extra = []): void
{
    $qs = array_merge(['p' => $page], $extra);
    redirect('index.php?' . http_build_query($qs));
}

/* ------------------------------------------------------------------ formato */

const PRIORITIES = [
    'baja'    => 'Baja',
    'media'   => 'Media',
    'alta'    => 'Alta',
    'urgente' => 'Urgente',
];

const STATUSES = [
    'pendiente'   => 'Pendiente',
    'en_progreso' => 'En progreso',
    'completada'  => 'Completada',
];

const PREP_STATUSES = [
    'sin_empezar' => 'Sin empezar',
    'estudiando'  => 'Estudiando',
    'preparado'   => 'Preparado',
];

const EVENT_TYPES = [
    'tarea'    => 'Tarea',
    'examen'   => 'Examen',
    'entrega'  => 'Entrega',
    'estudio'  => 'Sesion de estudio',
    'otro'     => 'Otro',
];

const WEEKDAYS = [
    1 => 'Lunes',
    2 => 'Martes',
    3 => 'Miercoles',
    4 => 'Jueves',
    5 => 'Viernes',
    6 => 'Sabado',
    7 => 'Domingo',
];

function nice_date(?string $date): string
{
    if (!$date) {
        return 'Sin fecha';
    }
    $ts = strtotime($date);
    return $ts ? date('d/m/Y', $ts) : e($date);
}

function nice_datetime(?string $date, ?string $time = null): string
{
    $out = nice_date($date);
    if ($time) {
        $out .= ' ' . substr($time, 0, 5);
    }
    return $out;
}

function human_minutes(int $minutes): string
{
    if ($minutes < 60) {
        return $minutes . ' min';
    }
    $h = intdiv($minutes, 60);
    $m = $minutes % 60;
    return $m ? "{$h} h {$m} min" : "{$h} h";
}

/** Dias que faltan (negativo si ya paso). */
function days_left(?string $date): ?int
{
    if (!$date) {
        return null;
    }
    $ts = strtotime(substr($date, 0, 10) . ' 12:00:00');
    if (!$ts) {
        return null;
    }
    $today = strtotime(date('Y-m-d') . ' 12:00:00');
    return (int) round(($ts - $today) / 86400);
}

function days_label(?int $days): string
{
    if ($days === null) {
        return '';
    }
    if ($days === 0) {
        return 'hoy';
    }
    if ($days === 1) {
        return 'manana';
    }
    if ($days === -1) {
        return 'ayer';
    }
    return $days > 0 ? "en {$days} dias" : 'hace ' . abs($days) . ' dias';
}

function is_overdue(?string $due, string $status): bool
{
    if (!$due || $status === 'completada') {
        return false;
    }
    return substr($due, 0, 10) < date('Y-m-d');
}

function priority_class(string $priority): string
{
    return 'prio-' . preg_replace('/[^a-z_]/', '', $priority);
}

function status_class(string $status): string
{
    return 'st-' . preg_replace('/[^a-z_]/', '', $status);
}

/** Color de un tipo de evento / prioridad. */
function event_color(string $type): string
{
    return [
        'tarea'   => 'var(--accent)',
        'examen'  => 'var(--red)',
        'entrega' => 'var(--amber)',
        'estudio' => 'var(--green)',
        'otro'    => 'var(--muted)',
    ][$type] ?? 'var(--muted)';
}
