<?php
declare(strict_types=1);

$subjects = q('SELECT * FROM subjects ORDER BY name');
$examId = isset($_GET['exam']) ? (int) $_GET['exam'] : 0;

/* ------------------------------------------------------------------ detalle */
if ($examId) {
    $exam = q1('SELECT e.*, s.name AS subject_name, s.color AS subject_color
                FROM exams e LEFT JOIN subjects s ON s.id = e.subject_id WHERE e.id = ?', [$examId]);
    if (!$exam) {
        flash('Ese examen ya no existe.', 'err');
        back('exams');
    }
    $topics = q('SELECT * FROM exam_topics WHERE exam_id = ? ORDER BY id', [$examId]);
    $studied = count(array_filter($topics, fn($t) => (int) $t['studied'] === 1));
    $pct = count($topics) ? (int) round($studied * 100 / count($topics)) : 0;
    $days = days_left($exam['exam_date']);

    $GLOBALS['page_actions'] = '<a class="btn" href="index.php?p=exams">' . icon('left', 15) . ' Volver</a>';
    render_head('exams', $exam['title'], ($exam['subject_name'] ?? 'Sin asignatura') . ' · ' . nice_datetime($exam['exam_date'], $exam['exam_time']));
    ?>
    <div class="grid side">
        <div class="grid" style="gap:14px">
            <section class="card">
                <?php panel_head('Temario'); ?>
                <?php if (!$topics): ?>
                    <?= empty_state('Sin temas todavia', 'Añade los temas que entran en el examen para seguirlos.', 'clipboard') ?>
                <?php else: ?>
                    <div class="flex" style="justify-content:space-between;font-size:12.5px">
                        <span class="muted"><?= $studied ?>/<?= count($topics) ?> temas estudiados</span>
                        <span class="dim"><?= $pct ?>%</span>
                    </div>
                    <div class="progress" style="margin:6px 0 14px"><span style="width:<?= $pct ?>%"></span></div>
                    <?php foreach ($topics as $t): ?>
                        <div class="task" style="margin-bottom:7px">
                            <form method="post" action="index.php?p=exams" class="inline-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="topic_toggle">
                                <input type="hidden" name="topic_id" value="<?= (int) $t['id'] ?>">
                                <button class="task-check <?= (int) $t['studied'] ? 'x' : '' ?>" type="submit"
                                        style="<?= (int) $t['studied'] ? 'background:var(--green);border-color:var(--green);color:#fff' : '' ?>">✓</button>
                            </form>
                            <div class="task-body">
                                <div class="task-title" style="<?= (int) $t['studied'] ? 'text-decoration:line-through;opacity:.6' : '' ?>"><?= e($t['title']) ?></div>
                            </div>
                            <form method="post" action="index.php?p=exams" class="inline-form" data-confirm="¿Eliminar este tema del temario?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="topic_delete">
                                <input type="hidden" name="topic_id" value="<?= (int) $t['id'] ?>">
                                <button class="btn btn-sm btn-ghost" type="submit" title="Eliminar"><?= icon('trash', 14) ?></button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <form method="post" action="index.php?p=exams" class="flex mt" style="gap:8px">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="topic_add">
                    <input type="hidden" name="exam_id" value="<?= $examId ?>">
                    <input type="text" name="title" placeholder="Nuevo tema (ej. Tema 5: sesiones)" required maxlength="140">
                    <button class="btn btn-primary" type="submit"><?= icon('plus', 15) ?> Añadir</button>
                </form>
            </section>

            <?php if ($exam['description'] !== ''): ?>
                <section class="card">
                    <?php panel_head('Descripcion'); ?>
                    <p class="dim" style="margin:0;white-space:pre-wrap"><?= e($exam['description']) ?></p>
                </section>
            <?php endif; ?>
        </div>

        <div class="grid" style="gap:14px;align-content:start">
            <section class="card center">
                <div class="muted small">Cuenta atras</div>
                <div style="font-size:44px;font-weight:750;line-height:1.1;margin:6px 0">
                    <?= $days !== null && $days >= 0 ? $days : '—' ?>
                </div>
                <div class="muted"><?= e($days !== null ? days_label($days) : '') ?></div>
                <div class="flex mt" style="justify-content:center;gap:6px;flex-wrap:wrap">
                    <span class="badge <?= $exam['prep_status'] === 'preparado' ? 'ok' : ($exam['prep_status'] === 'estudiando' ? 'warn' : 'muted') ?>">
                        <?= e(PREP_STATUSES[$exam['prep_status']] ?? $exam['prep_status']) ?>
                    </span>
                    <span class="badge <?= priority_class($exam['priority']) ?>"><?= e(PRIORITIES[$exam['priority']]) ?></span>
                </div>
            </section>

            <section class="card">
                <?php panel_head('Datos'); ?>
                <div class="small dim" style="display:grid;gap:8px">
                    <div class="flex" style="justify-content:space-between"><span class="muted">Asignatura</span><span><?= e($exam['subject_name'] ?? 'Sin asignatura') ?></span></div>
                    <div class="flex" style="justify-content:space-between"><span class="muted">Fecha</span><span><?= e(nice_date($exam['exam_date'])) ?></span></div>
                    <div class="flex" style="justify-content:space-between"><span class="muted">Hora</span><span><?= $exam['exam_time'] ? e(substr($exam['exam_time'], 0, 5)) : '—' ?></span></div>
                </div>
            </section>
        </div>
    </div>
    <?php
    render_foot();
    exit;
}

/* ------------------------------------------------------------------ listado */
$fSubject = isset($_GET['asignatura']) ? (int) $_GET['asignatura'] : 0;
$sql = 'SELECT e.*, s.name AS subject_name, s.color AS subject_color,
               (SELECT COUNT(*) FROM exam_topics t WHERE t.exam_id = e.id) AS topics,
               (SELECT COUNT(*) FROM exam_topics t WHERE t.exam_id = e.id AND t.studied = 1) AS studied
        FROM exams e LEFT JOIN subjects s ON s.id = e.subject_id';
$params = [];
if ($fSubject > 0) {
    $sql .= ' WHERE e.subject_id = ?';
    $params[] = $fSubject;
}
$sql .= ' ORDER BY (e.exam_date < ?), e.exam_date ASC';
$params[] = date('Y-m-d');
$exams = q($sql, $params);

$GLOBALS['page_actions'] = '<button class="btn btn-primary" type="button" onclick="openExam(null)">'
    . icon('plus', 16) . ' Nuevo examen</button>';

render_head('exams', 'Examenes', count($exams) . ' registrados');
?>

<?php if ($fSubject > 0): ?>
    <div class="toolbar"><a class="btn btn-sm btn-ghost" href="index.php?p=exams"><?= icon('left', 14) ?> Ver todos</a>
        <span class="muted small">Filtrando por asignatura</span></div>
<?php endif; ?>

<?php if (!$exams): ?>
    <div class="card"><?= empty_state('Sin examenes', 'Añade tus fechas de examen para no perder ninguna.', 'clipboard') ?></div>
<?php else: ?>
    <div class="grid cols-2">
        <?php foreach ($exams as $x):
            $days = days_left($x['exam_date']);
            $past = $days !== null && $days < 0;
            $topics = (int) $x['topics'];
            $studied = (int) $x['studied'];
            $pct = $topics ? (int) round($studied * 100 / $topics) : 0;
            $json = e(json_encode([
                'id' => (int) $x['id'], 'title' => $x['title'], 'subject_id' => $x['subject_id'],
                'exam_date' => $x['exam_date'], 'exam_time' => $x['exam_time'],
                'description' => $x['description'], 'prep_status' => $x['prep_status'], 'priority' => $x['priority'],
            ], JSON_UNESCAPED_UNICODE));
        ?>
        <section class="card" style="<?= $past ? 'opacity:.72' : '' ?>">
            <div class="flex" style="align-items:flex-start">
                <div class="stat-icon <?= $past ? '' : ($days !== null && $days <= 3 ? 'red' : 'amber') ?>" style="flex-direction:column;display:grid;width:52px;height:52px">
                    <strong style="font-size:16px;line-height:1"><?= $past ? '✓' : ($days ?? '—') ?></strong>
                    <span style="font-size:9px;letter-spacing:.05em"><?= $past ? 'HECHO' : 'DIAS' ?></span>
                </div>
                <div class="grow">
                    <h3 style="font-size:15px"><?= e($x['title']) ?></h3>
                    <p class="muted small" style="margin:3px 0 0">
                        <i class="subject-dot" style="background:<?= e($x['subject_color'] ?? '#7d8798') ?>"></i>
                        <?= e($x['subject_name'] ?? 'Sin asignatura') ?> ·
                        <?= e(nice_datetime($x['exam_date'], $x['exam_time'])) ?>
                    </p>
                </div>
                <div class="flex" style="gap:4px">
                    <button class="btn btn-sm btn-ghost" type="button" data-json="<?= $json ?>" onclick="openExam(this)" title="Editar"><?= icon('edit', 14) ?></button>
                    <form method="post" action="index.php?p=exams" class="inline-form" data-confirm="¿Eliminar el examen &quot;<?= e($x['title']) ?>&quot; y su temario?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="exam_delete">
                        <input type="hidden" name="page" value="exams">
                        <input type="hidden" name="id" value="<?= (int) $x['id'] ?>">
                        <button class="btn btn-sm btn-ghost" type="submit" title="Eliminar"><?= icon('trash', 14) ?></button>
                    </form>
                </div>
            </div>

            <div class="flex mt" style="gap:6px;flex-wrap:wrap">
                <span class="badge <?= $x['prep_status'] === 'preparado' ? 'ok' : ($x['prep_status'] === 'estudiando' ? 'warn' : 'muted') ?>">
                    <?= e(PREP_STATUSES[$x['prep_status']] ?? $x['prep_status']) ?>
                </span>
                <span class="badge <?= priority_class($x['priority']) ?>"><?= e(PRIORITIES[$x['priority']]) ?></span>
                <?php if ($topics): ?>
                    <span class="badge muted"><?= $studied ?>/<?= $topics ?> temas</span>
                <?php endif; ?>
            </div>

            <?php if ($topics): ?>
                <div class="progress mt"><span style="width:<?= $pct ?>%"></span></div>
            <?php endif; ?>

            <div class="flex mt" style="gap:6px">
                <a class="btn btn-sm" href="index.php?p=exams&exam=<?= (int) $x['id'] ?>"><?= icon('clipboard', 14) ?> Temario</a>
                <a class="btn btn-sm btn-ghost" href="index.php?p=focus">Estudiar</a>
            </div>
        </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<dialog class="modal" id="examModal">
    <form method="post" action="index.php?p=exams">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="exam_save">
        <input type="hidden" name="page" value="exams">
        <input type="hidden" name="id" value="">
        <div class="modal-head">
            <h3 id="examModalTitle">Nuevo examen</h3>
            <button class="icon-btn x" type="button" data-close aria-label="Cerrar"><?= icon('x', 16) ?></button>
        </div>
        <div class="modal-body">
            <div class="field">
                <label for="e-title">Nombre *</label>
                <input id="e-title" type="text" name="title" required maxlength="160" placeholder="Ej. Examen parcial: PHP y PDO">
            </div>
            <div class="field">
                <label for="e-subject">Asignatura</label>
                <select id="e-subject" name="subject_id"><?= subject_options($subjects) ?></select>
            </div>
            <div class="row">
                <div class="field">
                    <label for="e-date">Fecha *</label>
                    <input id="e-date" type="date" name="exam_date" required>
                </div>
                <div class="field">
                    <label for="e-time">Hora</label>
                    <input id="e-time" type="time" name="exam_time">
                </div>
            </div>
            <div class="row">
                <div class="field">
                    <label for="e-prep">Preparacion</label>
                    <select id="e-prep" name="prep_status"><?= options_from(PREP_STATUSES, 'sin_empezar') ?></select>
                </div>
                <div class="field">
                    <label for="e-priority">Prioridad</label>
                    <select id="e-priority" name="priority"><?= options_from(PRIORITIES, 'media') ?></select>
                </div>
            </div>
            <div class="field">
                <label for="e-desc">Descripcion / temario general</label>
                <textarea id="e-desc" name="description" rows="3" placeholder="Temas que entran, aula, condiciones..."></textarea>
            </div>
        </div>
        <div class="modal-foot">
            <button class="btn" type="button" data-close>Cancelar</button>
            <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Guardar examen</button>
        </div>
    </form>
</dialog>

<script>
function openExam(btn) {
    var form = document.querySelector('#examModal form');
    form.reset();
    form.elements['id'].value = '';
    document.getElementById('examModalTitle').textContent = 'Nuevo examen';
    if (btn && btn.dataset.json) {
        var data = JSON.parse(btn.dataset.json);
        SH.fillForm(form, data);
        form.elements['id'].value = data.id;
        document.getElementById('examModalTitle').textContent = 'Editar examen';
    }
    SH.openModal('examModal');
}
</script>

<?php render_foot(); ?>
