<?php
declare(strict_types=1);

$subjects = q('SELECT * FROM subjects ORDER BY name');
$viewInput = (string) ($_GET['vista'] ?? 'mes');
$view = in_array($viewInput, ['mes', 'semana', 'dia'], true) ? $viewInput : 'mes';
$refInput = (string) ($_GET['fecha'] ?? ($_GET['mes'] ?? ''));
$refTs = $refInput ? strtotime(strlen($refInput) === 7 ? $refInput . '-01' : $refInput) : strtotime('today');
if (!$refTs) {
    $refTs = strtotime('today');
}
$ref = date('Y-m-d', $refTs);

/* rango visible */
if ($view === 'mes') {
    $firstTs = strtotime(date('Y-m-01', $refTs));
    $gridStart = strtotime('monday this week', $firstTs);
    $lastTs = strtotime(date('Y-m-t', $refTs));
    $gridEnd = strtotime('sunday this week', $lastTs);
    $from = date('Y-m-d', $gridStart);
    $to = date('Y-m-d', $gridEnd);
    $title = date('F Y', $firstTs);
    $title = translate_month($title);
} elseif ($view === 'semana') {
    $gridStart = strtotime('monday this week', $refTs);
    $gridEnd = strtotime('+6 days', $gridStart);
    $from = date('Y-m-d', $gridStart);
    $to = date('Y-m-d', $gridEnd);
    $title = 'Semana del ' . date('d/m/Y', $gridStart) . ' al ' . date('d/m/Y', $gridEnd);
} else {
    $from = $to = $ref;
    $title = ucfirst(date('l', $refTs)) . ' ' . date('d/m/Y', $refTs);
    $title = translate_day($title);
}

$events = calendar_events($from, $to);
$byDate = [];
foreach ($events as $ev) {
    $byDate[$ev['date']][] = $ev;
}

$prev = match ($view) {
    'mes' => date('Y-m', strtotime('-1 month', $refTs)),
    'semana' => date('Y-m-d', strtotime('-7 days', $refTs)),
    default => date('Y-m-d', strtotime('-1 day', $refTs)),
};
$next = match ($view) {
    'mes' => date('Y-m', strtotime('+1 month', $refTs)),
    'semana' => date('Y-m-d', strtotime('+7 days', $refTs)),
    default => date('Y-m-d', strtotime('+1 day', $refTs)),
};
$link = fn(string $v, string $f) => 'index.php?p=calendar&vista=' . $v . '&fecha=' . $f;

$GLOBALS['page_actions'] = '<button class="btn btn-primary" type="button" onclick="openEvent(null)">'
    . icon('plus', 16) . ' Nuevo evento</button>';

render_head('calendar', 'Calendario', $title);
?>

<div class="toolbar">
    <div class="section-tabs">
        <a class="<?= $view === 'mes' ? 'active' : '' ?>" href="<?= e($link('mes', $ref)) ?>">Mes</a>
        <a class="<?= $view === 'semana' ? 'active' : '' ?>" href="<?= e($link('semana', $ref)) ?>">Semana</a>
        <a class="<?= $view === 'dia' ? 'active' : '' ?>" href="<?= e($link('dia', $ref)) ?>">Dia</a>
    </div>
    <div class="flex" style="gap:6px">
        <a class="btn btn-sm btn-icon" href="<?= e($link($view, $prev)) ?>" title="Anterior"><?= icon('left', 15) ?></a>
        <a class="btn btn-sm" href="<?= e($link($view, date('Y-m-d'))) ?>">Hoy</a>
        <a class="btn btn-sm btn-icon" href="<?= e($link($view, $next)) ?>" title="Siguiente"><?= icon('right', 15) ?></a>
    </div>
    <div class="grow"></div>
    <div class="flex small muted" style="gap:10px;flex-wrap:wrap">
        <span class="flex" style="gap:4px"><i class="subject-dot" style="background:var(--accent)"></i>tareas</span>
        <span class="flex" style="gap:4px"><i class="subject-dot" style="background:var(--red)"></i>examenes</span>
        <span class="flex" style="gap:4px"><i class="subject-dot" style="background:var(--amber)"></i>entregas</span>
        <span class="flex" style="gap:4px"><i class="subject-dot" style="background:var(--green)"></i>estudio</span>
    </div>
</div>

<?php if ($view === 'mes'): ?>
    <div class="cal">
        <?php foreach (WEEKDAYS as $n => $label): ?>
            <div class="cal-dow"><?= e(substr($label, 0, 3)) ?></div>
        <?php endforeach; ?>
        <?php
        $cursor = $gridStart;
        while ($cursor <= $gridEnd):
            $d = date('Y-m-d', $cursor);
            $out = date('m', $cursor) !== date('m', $firstTs);
            $isToday = $d === date('Y-m-d');
        ?>
            <div class="cal-day <?= $out ? 'out' : '' ?> <?= $isToday ? 'today' : '' ?>">
                <span class="num"><?= date('j', $cursor) ?></span>
                <?php foreach (array_slice($byDate[$d] ?? [], 0, 4) as $ev): ?>
                    <button class="cal-ev" type="button" style="border-left-color:<?= e($ev['color']) ?>;background:color-mix(in srgb,<?= e($ev['color']) ?> 16%,transparent);color:var(--text)"
                            data-json="<?= e(json_encode($ev, JSON_UNESCAPED_UNICODE)) ?>" onclick="showEvent(this)">
                        <?= e(($ev['time'] ? substr($ev['time'], 0, 5) . ' ' : '') . $ev['title']) ?>
                    </button>
                <?php endforeach; ?>
                <?php if (count($byDate[$d] ?? []) > 4): ?>
                    <span class="muted" style="font-size:10.5px">+<?= count($byDate[$d]) - 4 ?> mas</span>
                <?php endif; ?>
            </div>
        <?php
            $cursor = strtotime('+1 day', $cursor);
        endwhile;
        ?>
    </div>
<?php elseif ($view === 'semana'): ?>
    <div class="cal-week">
        <?php for ($i = 0; $i < 7; $i++):
            $d = date('Y-m-d', strtotime("+{$i} days", $gridStart));
            $isToday = $d === date('Y-m-d');
        ?>
            <div class="cal-day <?= $isToday ? 'today' : '' ?>">
                <div class="cal-day-head"><?= e(WEEKDAYS[$i + 1] ?? '') ?> <?= date('d/m', strtotime($d)) ?></div>
                <?php foreach ($byDate[$d] ?? [] as $ev): ?>
                    <button class="cal-ev" type="button" style="border-left-color:<?= e($ev['color']) ?>;background:color-mix(in srgb,<?= e($ev['color']) ?> 16%,transparent);color:var(--text)"
                            data-json="<?= e(json_encode($ev, JSON_UNESCAPED_UNICODE)) ?>" onclick="showEvent(this)">
                        <?= e(($ev['time'] ? substr($ev['time'], 0, 5) . ' ' : '') . $ev['title']) ?>
                    </button>
                <?php endforeach; ?>
                <?php if (!isset($byDate[$d])): ?><span class="muted" style="font-size:11px">—</span><?php endif; ?>
            </div>
        <?php endfor; ?>
    </div>
<?php else: ?>
    <?php
    $sched = q('SELECT sc.*, s.name, s.color FROM schedule sc JOIN subjects s ON s.id = sc.subject_id
                WHERE sc.weekday = ? ORDER BY sc.start_time', [(int) date('N', $refTs)]);
    ?>
    <div class="grid side">
        <section class="card">
            <?php panel_head('Eventos del dia'); ?>
            <?php if (empty($byDate[$from])): ?>
                <?= empty_state('Sin eventos', 'Este dia esta libre. Puedes aprovechar para estudiar.', 'calendar') ?>
            <?php else: ?>
                <div class="cal-dayview">
                    <?php foreach ($byDate[$from] as $ev): ?>
                        <div class="cal-slot">
                            <span class="h"><?= $ev['time'] ? e(substr($ev['time'], 0, 5)) : 'todo el dia' ?></span>
                            <button class="cal-ev" type="button" style="border-left-color:<?= e($ev['color']) ?>;background:color-mix(in srgb,<?= e($ev['color']) ?> 16%,transparent);color:var(--text);font-size:12.5px;padding:6px 9px;white-space:normal"
                                    data-json="<?= e(json_encode($ev, JSON_UNESCAPED_UNICODE)) ?>" onclick="showEvent(this)">
                                <strong><?= e($ev['title']) ?></strong> · <?= e($ev['subject']) ?>
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <section class="card">
            <?php panel_head('Clases de este dia'); ?>
            <?php if (!$sched): ?>
                <p class="muted small">No hay clases en el horario para este dia.</p>
            <?php else: ?>
                <?php foreach ($sched as $c): ?>
                    <div class="session-item">
                        <i class="subject-dot" style="background:<?= e($c['color']) ?>"></i>
                        <span><?= e($c['name']) ?></span>
                        <span class="m"><?= e(substr($c['start_time'], 0, 5)) ?>–<?= e(substr($c['end_time'], 0, 5)) ?></span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    </div>
<?php endif; ?>

<!-- Detalle de evento -->
<dialog class="modal" id="eventDetail">
    <div class="modal-head">
        <h3 id="evTitle">Evento</h3>
        <button class="icon-btn x" type="button" onclick="closeModal('eventDetail')" aria-label="Cerrar"><?= icon('x', 16) ?></button>
    </div>
    <div class="modal-body">
        <div class="small dim" style="display:grid;gap:9px">
            <div class="flex" style="justify-content:space-between"><span class="muted">Asignatura</span><span id="evSubject">—</span></div>
            <div class="flex" style="justify-content:space-between"><span class="muted">Fecha</span><span id="evDate">—</span></div>
            <div class="flex" style="justify-content:space-between"><span class="muted">Hora</span><span id="evTime">—</span></div>
            <div class="flex" style="justify-content:space-between"><span class="muted">Tipo</span><span id="evKind">—</span></div>
        </div>
        <p class="dim mt" id="evDetail"></p>
    </div>
    <div class="modal-foot">
        <button class="btn" type="button" onclick="closeModal('eventDetail')">Cerrar</button>
        <a class="btn btn-primary" id="evGo" href="index.php?p=tasks">Ver detalle</a>
    </div>
</dialog>

<!-- Crear/editar evento -->
<dialog class="modal" id="eventModal">
    <form method="post" action="index.php?p=calendar">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="event_save">
        <input type="hidden" name="page" value="calendar">
        <input type="hidden" name="id" value="">
        <div class="modal-head">
            <h3 id="eventModalTitle">Nuevo evento</h3>
            <button class="icon-btn x" type="button" data-close aria-label="Cerrar"><?= icon('x', 16) ?></button>
        </div>
        <div class="modal-body">
            <div class="field">
                <label for="ev-title">Titulo *</label>
                <input id="ev-title" type="text" name="title" required maxlength="160" placeholder="Ej. Entrega practica 3">
            </div>
            <div class="row">
                <div class="field">
                    <label for="ev-date">Fecha *</label>
                    <input id="ev-date" type="date" name="event_date" required value="<?= e($from) ?>">
                </div>
                <div class="field">
                    <label for="ev-time">Hora</label>
                    <input id="ev-time" type="time" name="event_time">
                </div>
            </div>
            <div class="row">
                <div class="field">
                    <label for="ev-type">Tipo</label>
                    <select id="ev-type" name="type"><?= options_from(EVENT_TYPES, 'entrega') ?></select>
                </div>
                <div class="field">
                    <label for="ev-subject">Asignatura</label>
                    <select id="ev-subject" name="subject_id"><?= subject_options($subjects) ?></select>
                </div>
            </div>
            <div class="field">
                <label for="ev-notes">Notas</label>
                <textarea id="ev-notes" name="notes" rows="2" placeholder="Detalles, aula, enlaces..."></textarea>
            </div>
        </div>
        <div class="modal-foot">
            <button class="btn" type="button" data-close>Cancelar</button>
            <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Guardar evento</button>
        </div>
    </form>
</dialog>

<script>
function showEvent(btn) {
    var ev = JSON.parse(btn.dataset.json);
    document.getElementById('evTitle').textContent = ev.title;
    document.getElementById('evSubject').textContent = ev.subject || '—';
    document.getElementById('evDate').textContent = ev.date;
    document.getElementById('evTime').textContent = ev.time ? ev.time.substring(0, 5) : 'Todo el dia';
    document.getElementById('evKind').textContent = ev.kind;
    document.getElementById('evDetail').textContent = ev.detail || '';
    var go = document.getElementById('evGo');
    if (ev.kind === 'tarea') { go.href = 'index.php?p=tasks'; go.textContent = 'Ir a tareas'; }
    else if (ev.kind === 'examen') { go.href = 'index.php?p=exams&exam=' + ev.ref; go.textContent = 'Ver examen'; }
    else if (ev.kind === 'estudio') { go.href = 'index.php?p=focus'; go.textContent = 'Ir a estudio'; }
    else { go.href = 'index.php?p=calendar&fecha=' + ev.date; go.textContent = 'Cerrar detalle'; }
    SH.openModal('eventDetail');
}

function openEvent(btn) {
    var form = document.querySelector('#eventModal form');
    form.reset();
    form.elements['id'].value = '';
    form.elements['event_date'].value = '<?= e($from === $to ? $from : date('Y-m-d')) ?>';
    document.getElementById('eventModalTitle').textContent = 'Nuevo evento';
    if (btn && btn.dataset.json) {
        var d = JSON.parse(btn.dataset.json);
        SH.fillForm(form, d);
        form.elements['id'].value = d.id;
        document.getElementById('eventModalTitle').textContent = 'Editar evento';
    }
    SH.openModal('eventModal');
}
</script>

<?php
render_foot();

function translate_month(string $s): string
{
    return strtr($s, [
        'January' => 'Enero', 'February' => 'Febrero', 'March' => 'Marzo', 'April' => 'Abril',
        'May' => 'Mayo', 'June' => 'Junio', 'July' => 'Julio', 'August' => 'Agosto',
        'September' => 'Septiembre', 'October' => 'Octubre', 'November' => 'Noviembre', 'December' => 'Diciembre',
    ]);
}

function translate_day(string $s): string
{
    return strtr($s, [
        'Monday' => 'Lunes', 'Tuesday' => 'Martes', 'Wednesday' => 'Miercoles', 'Thursday' => 'Jueves',
        'Friday' => 'Viernes', 'Saturday' => 'Sabado', 'Sunday' => 'Domingo',
    ]);
}
