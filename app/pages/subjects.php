<?php
declare(strict_types=1);

$subjects = subject_progress();
$totalMinutes = array_sum(array_column($subjects, 'minutes'));

$GLOBALS['page_actions'] = '<button class="btn btn-primary" type="button" onclick="openSubject(null)">'
    . icon('plus', 16) . ' Nueva asignatura</button>';

render_head('subjects', 'Mis asignaturas', count($subjects) . ' modulos · ' . human_minutes((int) $totalMinutes) . ' de estudio registrado');
?>

<?php if (!$subjects): ?>
    <div class="card"><?= empty_state('Todavia no hay asignaturas', 'Crea tu primer modulo para empezar a organizar tareas y examenes.', 'book') ?></div>
<?php else: ?>
    <div class="grid cols-3">
        <?php foreach ($subjects as $s):
            $pct = ((int) $s['task_total'] > 0) ? (int) round($s['task_done'] * 100 / $s['task_total']) : 0;
            $json = e(json_encode([
                'id' => (int) $s['id'],
                'name' => $s['name'],
                'description' => $s['description'],
                'color' => $s['color'],
                'teacher' => $s['teacher'],
            ], JSON_UNESCAPED_UNICODE));
        ?>
        <section class="card" style="border-top:3px solid <?= e($s['color']) ?>">
            <div class="flex" style="align-items:flex-start">
                <div class="grow">
                    <h3 style="font-size:15.5px"><?= e($s['name']) ?></h3>
                    <p class="muted small" style="margin:3px 0 0">
                        <?= $s['teacher'] !== '' ? e($s['teacher']) . ' · ' : '' ?>creada <?= e(nice_date($s['created_at'])) ?>
                    </p>
                </div>
                <div class="flex" style="gap:4px">
                    <button class="btn btn-sm btn-ghost" type="button" data-json="<?= $json ?>" onclick="openSubject(this)" title="Editar"><?= icon('edit', 14) ?></button>
                    <form method="post" action="index.php?p=subjects" class="inline-form"
                          data-confirm="¿Eliminar &quot;<?= e($s['name']) ?>&quot;? Las tareas, examenes y apuntes se conservaran sin asignatura.">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="subject_delete">
                        <input type="hidden" name="page" value="subjects">
                        <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                        <button class="btn btn-sm btn-ghost" type="submit" title="Eliminar"><?= icon('trash', 14) ?></button>
                    </form>
                </div>
            </div>

            <?php if ($s['description'] !== ''): ?>
                <p class="dim small" style="margin:8px 0 0"><?= e($s['description']) ?></p>
            <?php endif; ?>

            <div class="flex mt" style="gap:6px;flex-wrap:wrap">
                <span class="badge muted"><?= (int) $s['task_total'] ?> tareas</span>
                <span class="badge muted"><?= (int) $s['exam_total'] ?> examenes</span>
                <span class="badge muted"><?= (int) $s['note_total'] ?> apuntes</span>
            </div>

            <div class="mt">
                <div class="flex" style="justify-content:space-between;font-size:12.5px">
                    <span class="muted">Progreso de tareas</span>
                    <span class="dim"><?= (int) $s['task_done'] ?>/<?= (int) $s['task_total'] ?> · <?= $pct ?>%</span>
                </div>
                <div class="progress" style="margin-top:5px"><span style="width:<?= $pct ?>%"></span></div>
            </div>

            <div class="flex mt" style="gap:6px;flex-wrap:wrap">
                <a class="btn btn-sm" href="index.php?p=tasks&asignatura=<?= (int) $s['id'] ?>">Tareas</a>
                <a class="btn btn-sm" href="index.php?p=exams&asignatura=<?= (int) $s['id'] ?>">Examenes</a>
                <a class="btn btn-sm" href="index.php?p=notes&asignatura=<?= (int) $s['id'] ?>">Apuntes</a>
                <span class="muted small" style="margin-left:auto"><?= e(human_minutes((int) $s['minutes'])) ?> estudiadas</span>
            </div>
        </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<dialog class="modal" id="subjectModal">
    <form method="post" action="index.php?p=subjects">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="subject_save">
        <input type="hidden" name="page" value="subjects">
        <input type="hidden" name="id" value="">
        <div class="modal-head">
            <h3 id="subjectModalTitle">Nueva asignatura</h3>
            <button class="icon-btn x" type="button" data-close aria-label="Cerrar"><?= icon('x', 16) ?></button>
        </div>
        <div class="modal-body">
            <div class="field">
                <label for="s-name">Nombre *</label>
                <input id="s-name" type="text" name="name" required maxlength="120" placeholder="Ej. Desarrollo web en entorno servidor">
            </div>
            <div class="row">
                <div class="field">
                    <label for="s-teacher">Profesor</label>
                    <input id="s-teacher" type="text" name="teacher" maxlength="80" placeholder="Opcional">
                </div>
                <div class="field" style="max-width:120px">
                    <label for="s-color">Color</label>
                    <input id="s-color" type="color" name="color" value="#6c5ce7">
                </div>
            </div>
            <div class="field">
                <label for="s-desc">Descripcion</label>
                <textarea id="s-desc" name="description" rows="3" placeholder="Temario, proyecto, observaciones..."></textarea>
            </div>
        </div>
        <div class="modal-foot">
            <button class="btn" type="button" data-close>Cancelar</button>
            <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Guardar</button>
        </div>
    </form>
</dialog>

<script>
function openSubject(btn) {
    var form = document.querySelector('#subjectModal form');
    form.reset();
    form.elements['id'].value = '';
    form.elements['color'].value = '#6c5ce7';
    document.getElementById('subjectModalTitle').textContent = 'Nueva asignatura';
    if (btn && btn.dataset.json) {
        var data = JSON.parse(btn.dataset.json);
        SH.fillForm(form, data);
        form.elements['id'].value = data.id;
        document.getElementById('subjectModalTitle').textContent = 'Editar asignatura';
    }
    SH.openModal('subjectModal');
}
</script>

<?php render_foot(); ?>
