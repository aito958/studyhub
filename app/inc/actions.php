<?php
declare(strict_types=1);

/** Todas las escrituras pasan por aqui (POST + CSRF). */

function post_str(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function post_int(string $key, int $default = 0): int
{
    $v = $_POST[$key] ?? null;
    return is_numeric($v) ? (int) $v : $default;
}

function post_id(string $key = 'id'): ?int
{
    $v = $_POST[$key] ?? null;
    return (is_numeric($v) && (int) $v > 0) ? (int) $v : null;
}

function json_out(array $data): void
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function is_ajax(): bool
{
    return !empty($_POST['ajax']);
}

function handle_action(): void
{
    $action = post_str('action');
    $page = post_str('page', 'dashboard');

    if (!csrf_ok()) {
        if (is_ajax()) {
            json_out(['ok' => false, 'error' => 'Sesion caducada']);
        }
        flash('La sesion ha caducado. Vuelve a intentarlo.', 'err');
        back($page);
    }

    switch ($action) {

        /* ---------------------------------------------------------- asignaturas */
        case 'subject_save': {
            $name = post_str('name');
            if ($name === '') {
                flash('La asignatura necesita un nombre.', 'err');
                back('subjects');
            }
            $data = [
                $name,
                post_str('description'),
                post_str('color', '#6c5ce7'),
                post_str('teacher'),
            ];
            $id = post_id();
            if ($id) {
                run('UPDATE subjects SET name = ?, description = ?, color = ?, teacher = ? WHERE id = ?', [...$data, $id]);
                flash('Asignatura actualizada.');
            } else {
                run('INSERT INTO subjects (name, description, color, teacher, created_at) VALUES (?, ?, ?, ?, ?)', [...$data, date('Y-m-d H:i:s')]);
                flash('Asignatura creada.');
            }
            back('subjects');
        }

        case 'subject_delete': {
            $id = post_id();
            if ($id) {
                run('DELETE FROM subjects WHERE id = ?', [$id]);
                flash('Asignatura eliminada. Sus tareas y apuntes se conservan sin asignatura.', 'warn');
            }
            back('subjects');
        }

        /* ---------------------------------------------------------------- tareas */
        case 'task_save': {
            $title = post_str('title');
            if ($title === '') {
                flash('La tarea necesita un titulo.', 'err');
                back('tasks');
            }
            $priority = post_str('priority', 'media');
            $status = post_str('status', 'pendiente');
            $priority = isset(PRIORITIES[$priority]) ? $priority : 'media';
            $status = isset(STATUSES[$status]) ? $status : 'pendiente';
            $subjectId = post_id('subject_id');
            $due = post_str('due_date');
            $due = $due === '' ? null : $due;
            $est = max(0, post_int('est_minutes'));
            $completed = $status === 'completada' ? date('Y-m-d H:i:s') : null;

            $params = [
                $subjectId, $title, post_str('description'), $due, $priority,
                $status, $est, post_str('notes'),
            ];

            $id = post_id();
            if ($id) {
                run('UPDATE tasks SET subject_id = ?, title = ?, description = ?, due_date = ?, priority = ?,
                     status = ?, est_minutes = ?, notes = ? WHERE id = ?', [...$params, $id]);
                run('UPDATE tasks SET completed_at = ? WHERE id = ?', [$completed, $id]);
                flash('Tarea actualizada.');
            } else {
                run('INSERT INTO tasks (subject_id, title, description, due_date, priority, status, est_minutes, notes, created_at, completed_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$params, date('Y-m-d H:i:s'), $completed]);
                flash('Tarea creada.');
            }
            back('tasks');
        }

        case 'task_delete': {
            $id = post_id();
            if ($id) {
                run('DELETE FROM tasks WHERE id = ?', [$id]);
                flash('Tarea eliminada.', 'warn');
            }
            back($page ?: 'tasks');
        }

        case 'task_status': {
            $id = post_id('task_id');
            $status = post_str('status', 'pendiente');
            if (!$id || !isset(STATUSES[$status])) {
                if (is_ajax()) {
                    json_out(['ok' => false, 'error' => 'Datos no validos']);
                }
                back('tasks');
            }
            run('UPDATE tasks SET status = ?, completed_at = ? WHERE id = ?', [
                $status,
                $status === 'completada' ? date('Y-m-d H:i:s') : null,
                $id,
            ]);
            if (is_ajax()) {
                json_out(['ok' => true, 'status' => $status, 'counts' => task_counts()]);
            }
            back($page ?: 'tasks');
        }

        /* -------------------------------------------------------------- examenes */
        case 'exam_save': {
            $title = post_str('title');
            $date = post_str('exam_date');
            if ($title === '' || $date === '') {
                flash('El examen necesita nombre y fecha.', 'err');
                back('exams');
            }
            $prep = post_str('prep_status', 'sin_empezar');
            $prep = isset(PREP_STATUSES[$prep]) ? $prep : 'sin_empezar';
            $priority = post_str('priority', 'media');
            $priority = isset(PRIORITIES[$priority]) ? $priority : 'media';

            $params = [
                post_id('subject_id'), $title, $date, post_str('exam_time'),
                post_str('description'), $prep, $priority,
            ];
            $id = post_id();
            if ($id) {
                run('UPDATE exams SET subject_id = ?, title = ?, exam_date = ?, exam_time = ?, description = ?,
                     prep_status = ?, priority = ? WHERE id = ?', [...$params, $id]);
                flash('Examen actualizado.');
            } else {
                run('INSERT INTO exams (subject_id, title, exam_date, exam_time, description, prep_status, priority, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$params, date('Y-m-d H:i:s')]);
                flash('Examen creado.');
            }
            back('exams');
        }

        case 'exam_delete': {
            $id = post_id();
            if ($id) {
                run('DELETE FROM exams WHERE id = ?', [$id]);
                flash('Examen eliminado (con su temario).', 'warn');
            }
            back('exams');
        }

        case 'topic_add': {
            $examId = post_id('exam_id');
            $title = post_str('title');
            if ($examId && $title !== '') {
                run('INSERT INTO exam_topics (exam_id, title, studied) VALUES (?, ?, 0)', [$examId, $title]);
                flash('Tema añadido.');
            } else {
                flash('Escribe el nombre del tema.', 'err');
            }
            back('exams', ['exam' => $examId ?: 0]);
        }

        case 'topic_toggle': {
            $id = post_id('topic_id');
            if ($id) {
                run('UPDATE exam_topics SET studied = 1 - studied WHERE id = ?', [$id]);
                $row = q1('SELECT exam_id FROM exam_topics WHERE id = ?', [$id]);
                back('exams', ['exam' => $row['exam_id'] ?? 0]);
            }
            back('exams');
        }

        case 'topic_delete': {
            $id = post_id('topic_id');
            if ($id) {
                $row = q1('SELECT exam_id FROM exam_topics WHERE id = ?', [$id]);
                run('DELETE FROM exam_topics WHERE id = ?', [$id]);
                back('exams', ['exam' => $row['exam_id'] ?? 0]);
            }
            back('exams');
        }

        /* ---------------------------------------------------------------- apuntes */
        case 'note_save': {
            $title = post_str('title');
            if ($title === '') {
                flash('El apunte necesita un titulo.', 'err');
                back('notes');
            }
            $content = (string) ($_POST['content'] ?? '');
            $isCode = post_str('is_code') === '1' ? 1 : 0;
            $tags = implode(', ', array_filter(array_map('trim', explode(',', post_str('tags')))));
            $now = date('Y-m-d H:i:s');
            $params = [post_id('subject_id'), $title, $content, $tags, post_str('language'), $isCode];

            $id = post_id();
            if ($id) {
                run('UPDATE notes SET subject_id = ?, title = ?, content = ?, tags = ?, language = ?, is_code = ?, updated_at = ? WHERE id = ?',
                    [...$params, $now, $id]);
                flash('Apunte actualizado.');
                back('notes', ['note' => $id]);
            }
            run('INSERT INTO notes (subject_id, title, content, tags, language, is_code, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [...$params, $now, $now]);
            flash('Apunte creado.');
            back('notes', ['note' => last_id()]);
        }

        case 'note_delete': {
            $id = post_id();
            if ($id) {
                run('DELETE FROM notes WHERE id = ?', [$id]);
                flash('Apunte eliminado.', 'warn');
            }
            back('notes');
        }

        /* ---------------------------------------------------------------- eventos */
        case 'event_save': {
            $title = post_str('title');
            $date = post_str('event_date');
            if ($title === '' || $date === '') {
                flash('El evento necesita titulo y fecha.', 'err');
                back('calendar');
            }
            $type = post_str('type', 'otro');
            $type = isset(EVENT_TYPES[$type]) ? $type : 'otro';
            $params = [post_id('subject_id'), $title, $date, post_str('event_time'), $type, post_str('notes')];
            $id = post_id();
            if ($id) {
                run('UPDATE events SET subject_id = ?, title = ?, event_date = ?, event_time = ?, type = ?, notes = ? WHERE id = ?', [...$params, $id]);
                flash('Evento actualizado.');
            } else {
                run('INSERT INTO events (subject_id, title, event_date, event_time, type, notes, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?)', [...$params, date('Y-m-d H:i:s')]);
                flash('Evento creado.');
            }
            back('calendar', ['mes' => substr($date, 0, 7)]);
        }

        case 'event_delete': {
            $id = post_id();
            if ($id) {
                run('DELETE FROM events WHERE id = ?', [$id]);
                flash('Evento eliminado.', 'warn');
            }
            back('calendar');
        }

        /* ---------------------------------------------------------------- horario */
        case 'schedule_save': {
            $subjectId = post_id('subject_id');
            $weekday = post_int('weekday');
            $start = post_str('start_time');
            $end = post_str('end_time');
            if (!$subjectId || $weekday < 1 || $weekday > 7 || $start === '' || $end === '') {
                flash('Completa asignatura, dia y horas.', 'err');
                back('schedule');
            }
            if ($end <= $start) {
                flash('La hora de fin debe ser posterior al inicio.', 'err');
                back('schedule');
            }
            $params = [$subjectId, $weekday, $start, $end, post_str('room')];
            $id = post_id();
            if ($id) {
                run('UPDATE schedule SET subject_id = ?, weekday = ?, start_time = ?, end_time = ?, room = ? WHERE id = ?', [...$params, $id]);
                flash('Clase actualizada.');
            } else {
                run('INSERT INTO schedule (subject_id, weekday, start_time, end_time, room) VALUES (?, ?, ?, ?, ?)', $params);
                flash('Clase añadida al horario.');
            }
            back('schedule');
        }

        case 'schedule_delete': {
            $id = post_id();
            if ($id) {
                run('DELETE FROM schedule WHERE id = ?', [$id]);
                flash('Clase eliminada.', 'warn');
            }
            back('schedule');
        }

        /* ------------------------------------------------------- sesiones de estudio */
        case 'session_add': {
            $minutes = post_int('minutes');
            if ($minutes <= 0 || $minutes > 600) {
                if (is_ajax()) {
                    json_out(['ok' => false, 'error' => 'Duracion no valida']);
                }
                flash('Duracion no valida.', 'err');
                back('focus');
            }
            $subjectId = post_id('subject_id');
            run('INSERT INTO study_sessions (subject_id, minutes, kind, started_at, note) VALUES (?, ?, ?, ?, ?)', [
                $subjectId, $minutes, 'focus', date('Y-m-d H:i:s'), post_str('note'),
            ]);
            $subject = $subjectId ? q1('SELECT name FROM subjects WHERE id = ?', [$subjectId]) : null;
            if (is_ajax()) {
                json_out([
                    'ok' => true,
                    'minutes' => $minutes,
                    'subject' => $subject['name'] ?? 'General',
                    'human' => human_minutes($minutes),
                    'time' => date('H:i'),
                    'today' => human_minutes(study_minutes(date('Y-m-d'), date('Y-m-d'))),
                ]);
            }
            flash('Sesion de ' . human_minutes($minutes) . ' registrada.');
            back('focus');
        }

        case 'session_delete': {
            $id = post_id();
            if ($id) {
                run('DELETE FROM study_sessions WHERE id = ?', [$id]);
                flash('Sesion eliminada.', 'warn');
            }
            back('focus');
        }

        /* ------------------------------------------------------------ configuracion */
        case 'settings_save': {
            $name = post_str('name');
            if ($name !== '') {
                run('UPDATE users SET name = ? WHERE id = (SELECT id FROM users ORDER BY id LIMIT 1)', [$name]);
            }
            $theme = post_str('theme', 'dark');
            set_setting('theme', $theme === 'light' ? 'light' : 'dark');
            set_setting('pomodoro_focus', (string) max(1, min(120, post_int('pomodoro_focus', 25))));
            set_setting('pomodoro_break', (string) max(1, min(60, post_int('pomodoro_break', 5))));
            set_setting('pomodoro_long', (string) max(1, min(90, post_int('pomodoro_long', 15))));
            set_setting('pomodoro_rounds', (string) max(1, min(10, post_int('pomodoro_rounds', 4))));
            flash('Ajustes guardados.');
            back('settings');
        }

        case 'data_export': {
            $dump = [
                'exported_at' => date('c'),
                'version' => APP_VERSION,
                'subjects' => q('SELECT * FROM subjects'),
                'tasks' => q('SELECT * FROM tasks'),
                'exams' => q('SELECT * FROM exams'),
                'exam_topics' => q('SELECT * FROM exam_topics'),
                'notes' => q('SELECT * FROM notes'),
                'events' => q('SELECT * FROM events'),
                'schedule' => q('SELECT * FROM schedule'),
                'study_sessions' => q('SELECT * FROM study_sessions'),
            ];
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="studyhub-export-' . date('Ymd-His') . '.json"');
            echo json_encode($dump, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            exit;
        }

        case 'data_reset': {
            foreach (['study_sessions', 'schedule', 'exam_topics', 'exams', 'events', 'notes', 'tasks', 'subjects'] as $table) {
                db()->exec('DELETE FROM ' . $table);
            }
            db_seed();
            flash('Datos reiniciados con los ejemplos de DAW.');
            back('dashboard');
        }

        case 'data_wipe': {
            foreach (['study_sessions', 'schedule', 'exam_topics', 'exams', 'events', 'notes', 'tasks', 'subjects'] as $table) {
                db()->exec('DELETE FROM ' . $table);
            }
            flash('Todos los datos academicos han sido eliminados.', 'warn');
            back('dashboard');
        }

        default:
            flash('Accion no reconocida.', 'err');
            back($page);
    }
}
