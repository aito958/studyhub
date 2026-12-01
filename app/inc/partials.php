<?php
declare(strict_types=1);

function subject_options(array $subjects, $selected = null, string $emptyLabel = 'Sin asignatura'): string
{
    $out = '<option value="">' . e($emptyLabel) . '</option>';
    foreach ($subjects as $s) {
        $sel = ((string) $selected === (string) $s['id']) ? ' selected' : '';
        $out .= '<option value="' . (int) $s['id'] . '"' . $sel . '>' . e($s['name']) . '</option>';
    }
    return $out;
}

function options_from(array $map, $selected = null): string
{
    $out = '';
    foreach ($map as $value => $label) {
        $sel = ((string) $selected === (string) $value) ? ' selected' : '';
        $out .= '<option value="' . e($value) . '"' . $sel . '>' . e($label) . '</option>';
    }
    return $out;
}

function weekday_options($selected = 1): string
{
    return options_from(WEEKDAYS, $selected);
}

/**
 * Fila de tarea.
 * $page: seccion desde la que se marca (para volver).
 * $actions: muestra editar/eliminar (requiere JS con openTask/onEdit en la pagina).
 */
function task_row(array $t, string $page = 'tasks', bool $actions = false): string
{
    $done = $t['status'] === 'completada';
    $overdue = is_overdue($t['due_date'] ?? null, $t['status']);
    $days = days_left($t['due_date'] ?? null);
    $color = $t['subject_color'] ?? '#7d8798';
    $subject = $t['subject_name'] ?? 'Sin asignatura';

    $out = '<article class="task' . ($done ? ' done' : '') . ($overdue ? ' overdue' : '') . '">';
    $out .= '<form method="post" action="index.php?p=' . e($page) . '" class="inline-form">'
        . csrf_field()
        . '<input type="hidden" name="action" value="task_status">'
        . '<input type="hidden" name="task_id" value="' . (int) $t['id'] . '">'
        . '<input type="hidden" name="page" value="' . e($page) . '">'
        . '<input type="hidden" name="status" value="' . ($done ? 'pendiente' : 'completada') . '">'
        . '<button class="task-check" type="submit" title="' . ($done ? 'Marcar como pendiente' : 'Marcar como completada') . '">✓</button>'
        . '</form>';

    $out .= '<div class="task-body"><div class="task-title">' . e($t['title']) . '</div><div class="task-meta">';
    $out .= '<span class="flex" style="gap:5px"><i class="subject-dot" style="background:' . e($color) . '"></i>' . e($subject) . '</span>';
    $out .= '<span class="badge ' . priority_class($t['priority']) . '">' . e(PRIORITIES[$t['priority']] ?? $t['priority']) . '</span>';
    if (!empty($t['due_date'])) {
        $badgeClass = $overdue ? 'danger' : ($days !== null && $days <= 2 ? 'warn' : 'muted');
        $out .= '<span class="badge ' . $badgeClass . '">' . e(nice_date($t['due_date'])) . '</span>';
        $out .= '<span class="muted small">' . e(days_label($days)) . '</span>';
    }
    if (!empty($t['est_minutes'])) {
        $out .= '<span class="muted small">' . icon('clock', 13) . ' ' . e(human_minutes((int) $t['est_minutes'])) . '</span>';
    }
    $out .= '</div>';
    if (!empty($t['description'])) {
        $out .= '<div class="task-notes">' . e($t['description']) . '</div>';
    }
    $out .= '</div>';

    if ($actions) {
        $json = e(json_encode([
            'id' => (int) $t['id'],
            'title' => $t['title'],
            'subject_id' => $t['subject_id'],
            'description' => $t['description'],
            'due_date' => $t['due_date'],
            'priority' => $t['priority'],
            'status' => $t['status'],
            'est_minutes' => $t['est_minutes'],
            'notes' => $t['notes'],
        ], JSON_UNESCAPED_UNICODE));
        $out .= '<div class="task-actions">'
            . '<button class="btn btn-sm btn-ghost" type="button" data-json="' . $json . '" onclick="openTask(this)" title="Editar">' . icon('edit', 14) . '</button>'
            . '<form method="post" action="index.php?p=' . e($page) . '" class="inline-form" data-confirm="¿Eliminar la tarea &quot;' . e($t['title']) . '&quot;?">'
            . csrf_field()
            . '<input type="hidden" name="action" value="task_delete">'
            . '<input type="hidden" name="page" value="' . e($page) . '">'
            . '<input type="hidden" name="id" value="' . (int) $t['id'] . '">'
            . '<button class="btn btn-sm btn-ghost" type="submit" title="Eliminar">' . icon('trash', 14) . '</button>'
            . '</form></div>';
    }

    return $out . '</article>';
}

/** Tarjeta de estadistica del dashboard. */
function stat_card(string $label, string $value, string $iconName, string $tone = '', string $note = ''): string
{
    return '<div class="stat"><div class="stat-icon ' . e($tone) . '">' . icon($iconName, 20) . '</div>'
        . '<div><div class="stat-value">' . e($value) . '</div>'
        . '<div class="stat-label">' . e($label) . ($note ? ' · ' . e($note) : '') . '</div></div></div>';
}
