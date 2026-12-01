<?php
declare(strict_types=1);

$counts = task_counts();
$today = study_minutes(date('Y-m-d'), date('Y-m-d'));
$week = study_this_week();
$month = study_minutes(date('Y-m-01'), date('Y-m-d'));
$total = (int) qv('SELECT COALESCE(SUM(minutes),0) FROM study_sessions');

$last14 = study_by_day(14);
$labels14 = [];
foreach ($last14 as $d => $m) {
    $labels14[$d] = date('d/m', strtotime($d));
}
$bySubject = study_by_subject(30);
$topSubject = $bySubject[0] ?? null;

$progress = subject_progress();
$exams = q('SELECT e.*, s.name AS subject_name FROM exams e LEFT JOIN subjects s ON s.id = e.subject_id
            ORDER BY (e.exam_date < ?), e.exam_date ASC LIMIT 6', [date('Y-m-d')]);

$avgDay = $last14 ? (int) round(array_sum($last14) / count($last14)) : 0;

render_head('stats', 'Estadisticas', 'Tu evolucion academica');
?>

<div class="grid cols-4">
    <?= stat_card('Estudiado hoy', human_minutes($today), 'clock') ?>
    <?= stat_card('Esta semana', human_minutes($week), 'chart', 'green') ?>
    <?= stat_card('Este mes', human_minutes($month), 'timer', 'amber') ?>
    <?= stat_card('Total historico', human_minutes($total), 'target', '') ?>
</div>

<div class="grid side mt">
    <div class="grid" style="gap:14px">
        <section class="card">
            <?php panel_head('Evolucion de productividad (14 dias)'); ?>
            <?= chart_line($labels14, array_values($last14), 170) ?>
            <div class="flex" style="justify-content:space-between;margin-top:6px">
                <span class="muted small">Media diaria: <?= e(human_minutes($avgDay)) ?></span>
                <span class="muted small">Mejor dia: <?= e(human_minutes(max(array_values($last14) ?: [0]))) ?></span>
            </div>
        </section>

        <section class="card">
            <?php panel_head('Tiempo por asignatura (30 dias)'); ?>
            <?php if (!$bySubject): ?>
                <?= empty_state('Sin datos de estudio', 'Registra sesiones con el temporizador.', 'timer') ?>
            <?php else: ?>
                <?php
                $labelsB = [];
                $valuesB = [];
                foreach ($bySubject as $b) {
                    $labelsB[] = mb_substr($b['name'], 0, 6);
                    $valuesB[] = (int) $b['minutes'];
                }
                ?>
                <?= chart_bars($labelsB, $valuesB, 'min', 160) ?>
                <div class="legend mt" style="flex-direction:row;flex-wrap:wrap;gap:12px">
                    <?php foreach ($bySubject as $b): ?>
                        <div><i class="subject-dot" style="background:<?= e($b['color']) ?>"></i><?= e($b['name']) ?>: <strong><?= e(human_minutes((int) $b['minutes'])) ?></strong></div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <?php panel_head('Progreso por asignatura'); ?>
            <div class="table-wrap">
                <table class="data">
                    <thead><tr><th>Asignatura</th><th>Tareas</th><th>Examenes</th><th>Apuntes</th><th>Estudio</th><th style="width:150px">Progreso</th></tr></thead>
                    <tbody>
                    <?php foreach ($progress as $s):
                        $pct = ((int) $s['task_total'] > 0) ? (int) round($s['task_done'] * 100 / $s['task_total']) : 0;
                    ?>
                        <tr>
                            <td><span class="flex" style="gap:6px"><i class="subject-dot" style="background:<?= e($s['color']) ?>"></i><?= e($s['name']) ?></span></td>
                            <td><?= (int) $s['task_done'] ?>/<?= (int) $s['task_total'] ?></td>
                            <td><?= (int) $s['exam_total'] ?></td>
                            <td><?= (int) $s['note_total'] ?></td>
                            <td class="nowrap"><?= e(human_minutes((int) $s['minutes'])) ?></td>
                            <td>
                                <div class="progress"><span style="width:<?= $pct ?>%"></span></div>
                                <span class="muted small"><?= $pct ?>%</span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <div class="grid" style="gap:14px;align-content:start">
        <section class="card center">
            <?php panel_head('Tareas completadas'); ?>
            <div style="display:flex;justify-content:center"><?= donut($counts['pct'], 140) ?></div>
            <div class="legend mt" style="align-items:center">
                <div><span class="badge ok"><?= $counts['completada'] ?></span> completadas</div>
                <div><span class="badge muted"><?= $counts['pendiente'] + $counts['en_progreso'] ?></span> abiertas</div>
                <div><span class="badge danger"><?= $counts['vencidas'] ?></span> vencidas</div>
            </div>
        </section>

        <section class="card">
            <?php panel_head('Asignatura con mas estudio'); ?>
            <?php if ($topSubject): ?>
                <div class="flex" style="gap:10px">
                    <div class="stat-icon" style="background:<?= e($topSubject['color']) ?>22;color:<?= e($topSubject['color']) ?>"><?= icon('book', 20) ?></div>
                    <div>
                        <div class="stat-value" style="font-size:16px"><?= e($topSubject['name']) ?></div>
                        <div class="stat-label"><?= e(human_minutes((int) $topSubject['minutes'])) ?> en 30 dias</div>
                    </div>
                </div>
            <?php else: ?>
                <p class="muted small">Todavia no hay sesiones registradas.</p>
            <?php endif; ?>
        </section>

        <section class="card">
            <?php panel_head('Examenes', 'index.php?p=exams'); ?>
            <?php if (!$exams): ?>
                <p class="muted small">Sin examenes registrados.</p>
            <?php else: ?>
                <?php foreach ($exams as $x): $d = days_left($x['exam_date']); ?>
                    <div class="session-item">
                        <span class="badge <?= $d !== null && $d >= 0 ? ($d <= 3 ? 'danger' : 'warn') : 'muted' ?>"><?= $d !== null && $d >= 0 ? $d . 'd' : '—' ?></span>
                        <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($x['title']) ?></span>
                        <span class="m"><?= e(date('d/m', strtotime($x['exam_date']))) ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </div>
</div>

<?php render_foot(); ?>
