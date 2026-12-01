<?php
declare(strict_types=1);

/** Consultas reutilizables del dashboard y las estadisticas. */

function task_counts(): array
{
    $rows = q('SELECT status, COUNT(*) AS n FROM tasks GROUP BY status');
    $out = ['pendiente' => 0, 'en_progreso' => 0, 'completada' => 0, 'vencidas' => 0, 'total' => 0];
    foreach ($rows as $r) {
        $out[$r['status']] = (int) $r['n'];
        $out['total'] += (int) $r['n'];
    }
    $out['vencidas'] = (int) qv(
        "SELECT COUNT(*) FROM tasks WHERE status <> 'completada' AND due_date IS NOT NULL AND substr(due_date,1,10) < ?",
        [date('Y-m-d')]
    );
    $out['proximas'] = (int) qv(
        "SELECT COUNT(*) FROM tasks WHERE status <> 'completada' AND due_date IS NOT NULL
         AND substr(due_date,1,10) BETWEEN ? AND ?",
        [date('Y-m-d'), date('Y-m-d', strtotime('+7 days'))]
    );
    $out['pct'] = $out['total'] > 0 ? (int) round($out['completada'] * 100 / $out['total']) : 0;
    return $out;
}

function exam_counts(): array
{
    $hoy = date('Y-m-d');
    return [
        'proximos' => (int) qv('SELECT COUNT(*) FROM exams WHERE exam_date >= ?', [$hoy]),
        'total'    => (int) qv('SELECT COUNT(*) FROM exams'),
    ];
}

function today_tasks(): array
{
    return q(
        "SELECT t.*, s.name AS subject_name, s.color AS subject_color
         FROM tasks t LEFT JOIN subjects s ON s.id = t.subject_id
         WHERE t.due_date IS NOT NULL AND substr(t.due_date,1,10) = ?
         ORDER BY (t.status = 'completada'), t.priority DESC, t.title",
        [date('Y-m-d')]
    );
}

function upcoming_tasks(int $limit = 6): array
{
    return q(
        "SELECT t.*, s.name AS subject_name, s.color AS subject_color
         FROM tasks t LEFT JOIN subjects s ON s.id = t.subject_id
         WHERE t.status <> 'completada' AND t.due_date IS NOT NULL AND substr(t.due_date,1,10) >= ?
         ORDER BY t.due_date ASC, t.priority DESC
         LIMIT ?",
        [date('Y-m-d'), $limit]
    );
}

function upcoming_exams(int $limit = 4): array
{
    return q(
        "SELECT e.*, s.name AS subject_name, s.color AS subject_color,
                (SELECT COUNT(*) FROM exam_topics t WHERE t.exam_id = e.id) AS topics,
                (SELECT COUNT(*) FROM exam_topics t WHERE t.exam_id = e.id AND t.studied = 1) AS studied
         FROM exams e LEFT JOIN subjects s ON s.id = e.subject_id
         WHERE e.exam_date >= ?
         ORDER BY e.exam_date ASC
         LIMIT ?",
        [date('Y-m-d'), $limit]
    );
}

/** Minutos por dia en los ultimos N dias (incluye hoy). */
function study_by_day(int $days = 7): array
{
    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $d = date('Y-m-d', strtotime("-{$i} days"));
        $out[$d] = 0;
    }
    $rows = q(
        'SELECT substr(started_at,1,10) AS d, SUM(minutes) AS m FROM study_sessions
         WHERE substr(started_at,1,10) >= ? GROUP BY d',
        [date('Y-m-d', strtotime('-' . ($days - 1) . ' days'))]
    );
    foreach ($rows as $r) {
        if (isset($out[$r['d']])) {
            $out[$r['d']] = (int) $r['m'];
        }
    }
    return $out;
}

function study_minutes(string $from, string $to): int
{
    return (int) qv(
        'SELECT COALESCE(SUM(minutes),0) FROM study_sessions WHERE substr(started_at,1,10) BETWEEN ? AND ?',
        [$from, $to]
    );
}

function study_this_week(): int
{
    $monday = date('Y-m-d', strtotime('monday this week'));
    return study_minutes($monday, date('Y-m-d'));
}

function study_by_subject(int $days = 30): array
{
    return q(
        'SELECT s.name, s.color, COALESCE(SUM(ss.minutes),0) AS minutes
         FROM study_sessions ss JOIN subjects s ON s.id = ss.subject_id
         WHERE substr(ss.started_at,1,10) >= ?
         GROUP BY s.id ORDER BY minutes DESC',
        [date('Y-m-d', strtotime('-' . ($days - 1) . ' days'))]
    );
}

function subject_progress(): array
{
    return q(
        "SELECT s.*,
                (SELECT COUNT(*) FROM tasks t WHERE t.subject_id = s.id) AS task_total,
                (SELECT COUNT(*) FROM tasks t WHERE t.subject_id = s.id AND t.status = 'completada') AS task_done,
                (SELECT COUNT(*) FROM exams e WHERE e.subject_id = s.id) AS exam_total,
                (SELECT COUNT(*) FROM notes n WHERE n.subject_id = s.id) AS note_total,
                (SELECT COALESCE(SUM(ss.minutes),0) FROM study_sessions ss WHERE ss.subject_id = s.id) AS minutes
         FROM subjects s ORDER BY s.name"
    );
}

function notes_excerpt(string $content, int $len = 150): string
{
    $plain = preg_replace('/```.*?```/s', ' ', $content);
    $plain = preg_replace('/[#*`>\-]+/', ' ', (string) $plain);
    $plain = trim(preg_replace('/\s+/', ' ', (string) $plain));
    if (function_exists('mb_strlen') && mb_strlen($plain) > $len) {
        return mb_substr($plain, 0, $len) . '...';
    }
    return strlen($plain) > $len ? substr($plain, 0, $len) . '...' : $plain;
}

/** Avisos del panel de notificaciones. */
function notifications(): array
{
    $out = [];
    foreach (q(
        "SELECT title, due_date FROM tasks
         WHERE status <> 'completada' AND due_date IS NOT NULL AND substr(due_date,1,10) < ?
         ORDER BY due_date LIMIT 5",
        [date('Y-m-d')]
    ) as $t) {
        $out[] = ['type' => 'err', 'title' => 'Tarea vencida: ' . $t['title'], 'detail' => nice_date($t['due_date'])];
    }
    foreach (q(
        "SELECT title, exam_date FROM exams WHERE exam_date BETWEEN ? AND ? ORDER BY exam_date LIMIT 5",
        [date('Y-m-d'), date('Y-m-d', strtotime('+7 days'))]
    ) as $e) {
        $out[] = ['type' => 'warn', 'title' => 'Examen: ' . $e['title'], 'detail' => nice_date($e['exam_date']) . ' (' . days_label(days_left($e['exam_date'])) . ')'];
    }
    foreach (q(
        "SELECT title, due_date FROM tasks
         WHERE status <> 'completada' AND due_date IS NOT NULL AND substr(due_date,1,10) = ?
         ORDER BY priority DESC LIMIT 5",
        [date('Y-m-d')]
    ) as $t) {
        $out[] = ['type' => 'ok', 'title' => 'Para hoy: ' . $t['title'], 'detail' => 'Vence hoy'];
    }
    return $out;
}

/** Todos los eventos (tareas, examenes, entregas y sesiones) de un rango. */
function calendar_events(string $from, string $to): array
{
    $out = [];
    foreach (q(
        'SELECT t.id, t.title, substr(t.due_date,1,10) AS d, t.priority, s.name AS subject, s.color
         FROM tasks t LEFT JOIN subjects s ON s.id = t.subject_id
         WHERE t.due_date IS NOT NULL AND substr(t.due_date,1,10) BETWEEN ? AND ?',
        [$from, $to]
    ) as $r) {
        $out[] = [
            'id' => 'task-' . $r['id'], 'ref' => (int) $r['id'], 'kind' => 'tarea',
            'title' => $r['title'], 'date' => $r['d'], 'time' => '',
            'color' => $r['priority'] === 'urgente' || $r['priority'] === 'alta' ? 'var(--red)' : 'var(--accent)',
            'subject' => $r['subject'] ?? 'Sin asignatura',
            'detail' => 'Tarea · prioridad ' . (PRIORITIES[$r['priority']] ?? $r['priority']),
        ];
    }
    foreach (q(
        'SELECT e.id, e.title, e.exam_date AS d, e.exam_time AS t, e.description, s.name AS subject, s.color
         FROM exams e LEFT JOIN subjects s ON s.id = e.subject_id
         WHERE e.exam_date BETWEEN ? AND ?',
        [$from, $to]
    ) as $r) {
        $out[] = [
            'id' => 'exam-' . $r['id'], 'ref' => (int) $r['id'], 'kind' => 'examen',
            'title' => $r['title'], 'date' => $r['d'], 'time' => $r['t'],
            'color' => 'var(--red)', 'subject' => $r['subject'] ?? 'Sin asignatura',
            'detail' => 'Examen' . ($r['description'] ? ' · ' . $r['description'] : ''),
        ];
    }
    foreach (q(
        'SELECT e.id, e.title, e.event_date AS d, e.event_time AS t, e.type, e.notes, s.name AS subject
         FROM events e LEFT JOIN subjects s ON s.id = e.subject_id
         WHERE e.event_date BETWEEN ? AND ?',
        [$from, $to]
    ) as $r) {
        $out[] = [
            'id' => 'event-' . $r['id'], 'ref' => (int) $r['id'], 'kind' => $r['type'],
            'title' => $r['title'], 'date' => $r['d'], 'time' => $r['t'],
            'color' => event_color($r['type']), 'subject' => $r['subject'] ?? 'General',
            'detail' => (EVENT_TYPES[$r['type']] ?? 'Evento') . ($r['notes'] ? ' · ' . $r['notes'] : ''),
        ];
    }
    foreach (q(
        'SELECT ss.id, ss.minutes, ss.started_at, s.name AS subject
         FROM study_sessions ss LEFT JOIN subjects s ON s.id = ss.subject_id
         WHERE substr(ss.started_at,1,10) BETWEEN ? AND ?',
        [$from, $to]
    ) as $r) {
        $out[] = [
            'id' => 'session-' . $r['id'], 'ref' => (int) $r['id'], 'kind' => 'estudio',
            'title' => 'Estudio: ' . ($r['subject'] ?? 'General'), 'date' => substr($r['started_at'], 0, 10),
            'time' => substr($r['started_at'], 11, 5), 'color' => 'var(--green)',
            'subject' => $r['subject'] ?? 'General', 'detail' => 'Sesion de ' . human_minutes((int) $r['minutes']),
        ];
    }

    usort($out, fn($a, $b) => [$a['date'], $a['time']] <=> [$b['date'], $b['time']]);
    return $out;
}
