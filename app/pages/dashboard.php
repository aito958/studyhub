<?php
declare(strict_types=1);

$user = current_user();
$counts = task_counts();
$exams = exam_counts();
$today = today_tasks();
$upcoming = upcoming_tasks(6);
$nextExams = upcoming_exams(3);
$week = study_by_day(7);
$weekTotal = array_sum($week);
$progress = subject_progress();
$bySubject = study_by_subject(7);
$topSubject = $bySubject[0] ?? null;

$hour = (int) date('G');
$greeting = $hour < 6 ? 'Buenas noches' : ($hour < 13 ? 'Buenos dias' : ($hour < 21 ? 'Buenas tardes' : 'Buenas noches'));

$GLOBALS['page_actions'] = '<a class="btn btn-primary" href="index.php?p=tasks&nueva=1">'
    . icon('plus', 16) . ' Nueva tarea</a>';

render_head('dashboard', 'Inicio', $greeting . ', ' . $user['name'] . ' · ' . date('d/m/Y'));
?>

<div class="grid cols-5">
    <?= stat_card('Tareas pendientes', (string) ($counts['pendiente'] + $counts['en_progreso']), 'check', '', $counts['vencidas'] ? $counts['vencidas'] . ' vencidas' : '') ?>
    <?= stat_card('Completadas', (string) $counts['completada'], 'target', 'green', $counts['pct'] . '% del total') ?>
    <?= stat_card('Proximos examenes', (string) $exams['proximos'], 'clipboard', 'red') ?>
    <?= stat_card('Entregas esta semana', (string) $counts['proximas'], 'calendar', 'amber') ?>
    <?= stat_card('Estudiado esta semana', human_minutes($weekTotal), 'timer', '') ?>
</div>

<div class="grid side mt">
    <div class="grid" style="gap:14px">
        <section class="card">
            <?php panel_head('Tareas de hoy', 'index.php?p=tasks', 'Ver todas'); ?>
            <?php if (!$today): ?>
                <?= empty_state('Nada para hoy', 'No tienes tareas con vencimiento hoy. Aprovecha para repasar.', 'check') ?>
            <?php else: ?>
                <div class="task-list">
                    <?php foreach ($today as $t): ?><?= task_row($t, 'dashboard') ?><?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <?php panel_head('Proximas entregas', 'index.php?p=tasks', 'Ver todas'); ?>
            <?php if (!$upcoming): ?>
                <?= empty_state('Sin entregas proximas', 'Crea una tarea con fecha limite para verla aqui.', 'inbox') ?>
            <?php else: ?>
                <div class="task-list">
                    <?php foreach ($upcoming as $t): ?><?= task_row($t, 'dashboard') ?><?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <div class="grid" style="gap:14px">
        <section class="card">
            <?php panel_head('Proximos examenes', 'index.php?p=exams'); ?>
            <?php if (!$nextExams): ?>
                <?= empty_state('No hay examenes programados', 'Añade uno desde la seccion Examenes.', 'clipboard') ?>
            <?php else: ?>
                <?php foreach ($nextExams as $x): $d = days_left($x['exam_date']); ?>
                    <div class="task" style="margin-bottom:9px">
                        <div class="stat-icon red" style="width:46px;height:46px;flex-direction:column;display:grid">
                            <strong style="font-size:15px;line-height:1"><?= $d !== null && $d >= 0 ? $d : 0 ?></strong>
                            <span style="font-size:9.5px;letter-spacing:.04em">DIAS</span>
                        </div>
                        <div class="task-body">
                            <div class="task-title"><?= e($x['title']) ?></div>
                            <div class="task-meta">
                                <span class="flex" style="gap:5px"><i class="subject-dot" style="background:<?= e($x['subject_color'] ?? '#7d8798') ?>"></i><?= e($x['subject_name'] ?? 'Sin asignatura') ?></span>
                                <span class="badge muted"><?= e(nice_datetime($x['exam_date'], $x['exam_time'])) ?></span>
                            </div>
                            <?php if ((int) $x['topics'] > 0): ?>
                                <div class="progress mt" style="margin-top:7px"><span style="width:<?= (int) round(((int) $x['studied'] * 100) / max(1, (int) $x['topics'])) ?>%"></span></div>
                                <div class="muted small" style="margin-top:4px">Temario: <?= (int) $x['studied'] ?>/<?= (int) $x['topics'] ?> temas estudiados</div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                <a class="btn btn-sm btn-ghost" href="index.php?p=exams">Preparar examenes <?= icon('right', 14) ?></a>
            <?php endif; ?>
        </section>

        <section class="card">
            <?php panel_head('Productividad (7 dias)', 'index.php?p=stats', 'Estadisticas'); ?>
            <?php
            $labels = day_labels($week);
            $values = array_values($week);
            ?>
            <?= chart_bars($labels, $values, 'min', 150) ?>
            <div class="flex" style="justify-content:space-between;margin-top:6px">
                <span class="muted small">Total: <?= e(human_minutes($weekTotal)) ?></span>
                <?php if ($topSubject): ?>
                    <span class="muted small">Mas tiempo: <strong class="dim"><?= e($topSubject['name']) ?></strong></span>
                <?php endif; ?>
            </div>
        </section>

        <section class="card">
            <?php panel_head('Progreso academico', 'index.php?p=stats', 'Detalle'); ?>
            <div class="donut">
                <?= donut($counts['pct']) ?>
                <div class="legend">
                    <div><span class="badge ok"><?= $counts['completada'] ?></span> completadas</div>
                    <div><span class="badge muted"><?= $counts['pendiente'] + $counts['en_progreso'] ?></span> pendientes</div>
                    <div><span class="badge danger"><?= $counts['vencidas'] ?></span> vencidas</div>
                </div>
            </div>
            <hr class="sep">
            <?php foreach (array_slice($progress, 0, 5) as $s): $pct = ((int) $s['task_total'] > 0) ? (int) round($s['task_done'] * 100 / $s['task_total']) : 0; ?>
                <div style="margin-bottom:10px">
                    <div class="flex" style="justify-content:space-between;font-size:12.5px">
                        <span class="flex" style="gap:6px"><i class="subject-dot" style="background:<?= e($s['color']) ?>"></i><?= e($s['name']) ?></span>
                        <span class="muted"><?= $pct ?>%</span>
                    </div>
                    <div class="progress" style="margin-top:5px"><span style="width:<?= $pct ?>%"></span></div>
                </div>
            <?php endforeach; ?>
        </section>
    </div>
</div>

<?php render_foot(); ?>
