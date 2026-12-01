<?php
declare(strict_types=1);

$subjects = q('SELECT * FROM subjects ORDER BY name');
$rows = q('SELECT sc.*, s.name AS subject_name, s.color AS subject_color
           FROM schedule sc JOIN subjects s ON s.id = sc.subject_id
           ORDER BY sc.weekday, sc.start_time');

$byDay = [];
foreach (WEEKDAYS as $n => $label) {
    $byDay[$n] = [];
}
foreach ($rows as $r) {
    $byDay[(int) $r['weekday']][] = $r;
}
$todayN = (int) date('N');
$totalHours = 0;
foreach ($rows as $r) {
    $totalHours += (strtotime($r['end_time']) - strtotime($r['start_time'])) / 3600;
}

$GLOBALS['page_actions'] = '<button class="btn btn-primary" type="button" onclick="openClass(null)">'
    . icon('plus', 16) . ' Añadir clase</button>';

render_head('schedule', 'Horario', count($rows) . ' clases semanales · ' . round($totalHours) . ' h por semana');
?>

<?php if (!$rows): ?>
    <div class="card"><?= empty_state('Horario vacio', 'Añade tus clases para ver tu semana de un vistazo.', 'grid') ?></div>
<?php else: ?>
    <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px">
        <?php foreach (WEEKDAYS as $n => $label): ?>
            <section class="card" style="<?= $n === $todayN ? 'border-color:var(--accent)' : '' ?>">
                <div class="card-head" style="margin-bottom:10px">
                    <h3 style="font-size:13.5px"><?= e($label) ?></h3>
                    <?php if ($n === $todayN): ?><span class="badge ok" style="margin-left:auto">hoy</span><?php endif; ?>
                </div>
                <?php if (!$byDay[$n]): ?>
                    <p class="muted small" style="margin:0">Sin clases</p>
                <?php else: ?>
                    <?php foreach ($byDay[$n] as $c): ?>
                        <div class="task" style="margin-bottom:8px;padding:9px 10px;border-left:3px solid <?= e($c['subject_color']) ?>">
                            <div class="task-body">
                                <div class="task-title" style="font-size:13px"><?= e($c['subject_name']) ?></div>
                                <div class="task-meta" style="margin-top:3px">
                                    <span class="muted small"><?= e(substr($c['start_time'], 0, 5)) ?>–<?= e(substr($c['end_time'], 0, 5)) ?></span>
                                    <?php if ($c['room'] !== ''): ?><span class="badge muted"><?= e($c['room']) ?></span><?php endif; ?>
                                </div>
                            </div>
                            <div style="display:flex;flex-direction:column;gap:2px">
                                <button class="btn btn-sm btn-ghost" type="button"
                                        data-json="<?= e(json_encode(['id' => (int) $c['id'], 'subject_id' => $c['subject_id'], 'weekday' => $c['weekday'], 'start_time' => $c['start_time'], 'end_time' => $c['end_time'], 'room' => $c['room']], JSON_UNESCAPED_UNICODE)) ?>"
                                        onclick="openClass(this)" title="Editar"><?= icon('edit', 13) ?></button>
                                <form method="post" action="index.php?p=schedule" class="inline-form" data-confirm="¿Quitar esta clase del horario?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="schedule_delete">
                                    <input type="hidden" name="page" value="schedule">
                                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                    <button class="btn btn-sm btn-ghost" type="submit" title="Eliminar"><?= icon('trash', 13) ?></button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<dialog class="modal" id="classModal">
    <form method="post" action="index.php?p=schedule">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="schedule_save">
        <input type="hidden" name="page" value="schedule">
        <input type="hidden" name="id" value="">
        <div class="modal-head">
            <h3 id="classModalTitle">Añadir clase</h3>
            <button class="icon-btn x" type="button" data-close aria-label="Cerrar"><?= icon('x', 16) ?></button>
        </div>
        <div class="modal-body">
            <div class="field">
                <label for="c-subject">Asignatura *</label>
                <select id="c-subject" name="subject_id" required>
                    <option value="">Selecciona una asignatura</option>
                    <?php foreach ($subjects as $s): ?>
                        <option value="<?= (int) $s['id'] ?>"><?= e($s['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="row">
                <div class="field">
                    <label for="c-weekday">Dia *</label>
                    <select id="c-weekday" name="weekday"><?= weekday_options($todayN) ?></select>
                </div>
                <div class="field">
                    <label for="c-room">Aula</label>
                    <input id="c-room" type="text" name="room" maxlength="40" placeholder="Aula 2.4">
                </div>
            </div>
            <div class="row">
                <div class="field">
                    <label for="c-start">Hora inicio *</label>
                    <input id="c-start" type="time" name="start_time" required value="08:30">
                </div>
                <div class="field">
                    <label for="c-end">Hora fin *</label>
                    <input id="c-end" type="time" name="end_time" required value="10:20">
                </div>
            </div>
        </div>
        <div class="modal-foot">
            <button class="btn" type="button" data-close>Cancelar</button>
            <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Guardar clase</button>
        </div>
    </form>
</dialog>

<script>
function openClass(btn) {
    var form = document.querySelector('#classModal form');
    form.reset();
    form.elements['id'].value = '';
    document.getElementById('classModalTitle').textContent = 'Añadir clase';
    if (btn && btn.dataset.json) {
        var d = JSON.parse(btn.dataset.json);
        SH.fillForm(form, d);
        form.elements['id'].value = d.id;
        document.getElementById('classModalTitle').textContent = 'Editar clase';
    }
    SH.openModal('classModal');
}
</script>

<?php render_foot(); ?>
