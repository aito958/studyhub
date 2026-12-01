<?php
declare(strict_types=1);

$subjects = q('SELECT * FROM subjects ORDER BY name');
$view = ($_GET['vista'] ?? 'lista') === 'kanban' ? 'kanban' : 'lista';

$fSubject = $_GET['asignatura'] ?? '';
$fPriority = $_GET['prioridad'] ?? '';
$fStatus = $_GET['estado'] ?? '';
$fSearch = trim((string) ($_GET['q'] ?? ''));
$fDue = $_GET['vencimiento'] ?? '';

$where = ['1=1'];
$params = [];
if ($fSubject !== '') {
    $where[] = 't.subject_id = ?';
    $params[] = (int) $fSubject;
}
if ($fPriority !== '' && isset(PRIORITIES[$fPriority])) {
    $where[] = 't.priority = ?';
    $params[] = $fPriority;
}
if ($fStatus !== '' && isset(STATUSES[$fStatus])) {
    $where[] = 't.status = ?';
    $params[] = $fStatus;
}
if ($fSearch !== '') {
    $where[] = '(t.title LIKE ? OR t.description LIKE ?)';
    $params[] = '%' . $fSearch . '%';
    $params[] = '%' . $fSearch . '%';
}
if ($fDue === 'vencidas') {
    $where[] = "t.status <> 'completada' AND t.due_date IS NOT NULL AND substr(t.due_date,1,10) < ?";
    $params[] = date('Y-m-d');
} elseif ($fDue === 'proximas') {
    $where[] = "t.status <> 'completada' AND t.due_date IS NOT NULL AND substr(t.due_date,1,10) BETWEEN ? AND ?";
    $params[] = date('Y-m-d');
    $params[] = date('Y-m-d', strtotime('+7 days'));
}

$tasks = q(
    'SELECT t.*, s.name AS subject_name, s.color AS subject_color
     FROM tasks t LEFT JOIN subjects s ON s.id = t.subject_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY (t.status = \'completada\'), (t.due_date IS NULL), t.due_date ASC, t.priority DESC',
    $params
);

$counts = task_counts();
$openNew = isset($_GET['nueva']);

$GLOBALS['page_actions'] = '<div class="flex">'
    . '<div class="section-tabs">'
    . '<a class="' . ($view === 'lista' ? 'active' : '') . '" href="index.php?p=tasks&vista=lista">Lista</a>'
    . '<a class="' . ($view === 'kanban' ? 'active' : '') . '" href="index.php?p=tasks&vista=kanban">Kanban</a>'
    . '</div>'
    . '<button class="btn btn-primary" type="button" onclick="openTask(null)">' . icon('plus', 16) . ' Nueva tarea</button>'
    . '</div>';

render_head('tasks', 'Tareas', $counts['pendiente'] + $counts['en_progreso'] . ' abiertas · ' . $counts['completada'] . ' completadas · ' . $counts['vencidas'] . ' vencidas');
?>

<form class="toolbar" method="get" action="index.php" id="taskFilters">
    <input type="hidden" name="p" value="tasks">
    <input type="hidden" name="vista" value="<?= e($view) ?>">
    <input type="search" name="q" placeholder="Buscar por titulo..." value="<?= e($fSearch) ?>">
    <select name="asignatura">
        <?= subject_options($subjects, $fSubject, 'Todas las asignaturas') ?>
    </select>
    <select name="prioridad"><?= options_from(['' => 'Todas las prioridades'] + PRIORITIES, $fPriority) ?></select>
    <select name="estado"><?= options_from(['' => 'Todos los estados'] + STATUSES, $fStatus) ?></select>
    <select name="vencimiento">
        <?= options_from(['' => 'Cualquier fecha', 'proximas' => 'Proximas (7 dias)', 'vencidas' => 'Vencidas'], $fDue) ?>
    </select>
    <button class="btn" type="submit"><?= icon('search', 15) ?> Filtrar</button>
    <?php if ($fSubject !== '' || $fPriority !== '' || $fStatus !== '' || $fSearch !== '' || $fDue !== ''): ?>
        <a class="btn btn-ghost" href="index.php?p=tasks&vista=<?= e($view) ?>">Limpiar</a>
    <?php endif; ?>
</form>

<?php if ($view === 'kanban'): ?>
    <div class="kanban">
        <?php foreach (STATUSES as $status => $label): ?>
            <?php $col = array_values(array_filter($tasks, fn($t) => $t['status'] === $status)); ?>
            <div class="kanban-col" data-status="<?= e($status) ?>">
                <div class="kanban-head">
                    <span class="badge <?= status_class($status) ?>"><?= e($label) ?></span>
                    <span class="count"><?= count($col) ?></span>
                </div>
                <div class="kanban-list" style="display:flex;flex-direction:column;gap:8px;min-height:60px">
                    <?php foreach ($col as $t): $overdue = is_overdue($t['due_date'], $t['status']); ?>
                        <div class="kanban-card" draggable="true" data-task-id="<?= (int) $t['id'] ?>"
                             data-json="<?= e(json_encode(['id' => (int) $t['id'], 'title' => $t['title'], 'subject_id' => $t['subject_id'], 'description' => $t['description'], 'due_date' => $t['due_date'], 'priority' => $t['priority'], 'status' => $t['status'], 'est_minutes' => $t['est_minutes'], 'notes' => $t['notes']], JSON_UNESCAPED_UNICODE)) ?>">
                            <div class="k-title"><?= e($t['title']) ?></div>
                            <div class="k-meta">
                                <span class="subject-dot" style="background:<?= e($t['subject_color'] ?? '#7d8798') ?>"></span>
                                <span><?= e($t['subject_name'] ?? 'Sin asignatura') ?></span>
                                <span class="badge <?= priority_class($t['priority']) ?>"><?= e(PRIORITIES[$t['priority']]) ?></span>
                                <?php if ($t['due_date']): ?>
                                    <span class="badge <?= $overdue ? 'danger' : 'muted' ?>"><?= e(nice_date($t['due_date'])) ?></span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!$col): ?>
                        <div class="muted small center" style="padding:14px 0">Arrastra tareas aqui</div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <p class="muted small mt">Puedes arrastrar las tarjetas entre columnas; el estado se guarda al soltar.</p>
<?php else: ?>
    <?php if (!$tasks): ?>
        <div class="card"><?= empty_state('No hay tareas con estos filtros', 'Prueba a limpiar los filtros o crea una tarea nueva.', 'inbox') ?></div>
    <?php else: ?>
        <div class="card">
            <div class="task-list">
                <?php foreach ($tasks as $t): ?><?= task_row($t, 'tasks', true) ?><?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<dialog class="modal" id="taskModal">
    <form method="post" action="index.php?p=tasks">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="task_save">
        <input type="hidden" name="page" value="tasks">
        <input type="hidden" name="id" value="">
        <div class="modal-head">
            <h3 id="taskModalTitle">Nueva tarea</h3>
            <button class="icon-btn x" type="button" data-close aria-label="Cerrar"><?= icon('x', 16) ?></button>
        </div>
        <div class="modal-body">
            <div class="field">
                <label for="t-title">Titulo *</label>
                <input id="t-title" type="text" name="title" required maxlength="160" placeholder="Ej. Practica 3: CRUD con PDO">
            </div>
            <div class="row">
                <div class="field">
                    <label for="t-subject">Asignatura</label>
                    <select id="t-subject" name="subject_id"><?= subject_options($subjects) ?></select>
                </div>
                <div class="field">
                    <label for="t-priority">Prioridad</label>
                    <select id="t-priority" name="priority"><?= options_from(PRIORITIES, 'media') ?></select>
                </div>
            </div>
            <div class="row">
                <div class="field">
                    <label for="t-due">Fecha limite</label>
                    <input id="t-due" type="date" name="due_date">
                </div>
                <div class="field">
                    <label for="t-status">Estado</label>
                    <select id="t-status" name="status"><?= options_from(STATUSES, 'pendiente') ?></select>
                </div>
                <div class="field">
                    <label for="t-est">Tiempo estimado (min)</label>
                    <input id="t-est" type="number" name="est_minutes" min="0" max="1200" step="5" value="0">
                </div>
            </div>
            <div class="field">
                <label for="t-desc">Descripcion</label>
                <textarea id="t-desc" name="description" rows="2" placeholder="Que hay que hacer"></textarea>
            </div>
            <div class="field">
                <label for="t-notes">Observaciones</label>
                <textarea id="t-notes" name="notes" rows="2" placeholder="Notas internas, enlaces..."></textarea>
            </div>
        </div>
        <div class="modal-foot">
            <button class="btn" type="button" data-close>Cancelar</button>
            <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Guardar tarea</button>
        </div>
    </form>
</dialog>

<script>
function openTask(btn) {
    var form = document.querySelector('#taskModal form');
    form.reset();
    form.elements['id'].value = '';
    document.getElementById('taskModalTitle').textContent = 'Nueva tarea';
    if (btn && btn.dataset.json) {
        var data = JSON.parse(btn.dataset.json);
        SH.fillForm(form, data);
        form.elements['id'].value = data.id;
        document.getElementById('taskModalTitle').textContent = 'Editar tarea';
    }
    SH.openModal('taskModal');
}
document.querySelectorAll('.kanban-card').forEach(function (card) {
    card.addEventListener('dblclick', function () { openTask(card); });
});
<?php if ($openNew): ?>
document.addEventListener('DOMContentLoaded', function () { openTask(null); });
<?php endif; ?>
</script>

<?php render_foot(); ?>
