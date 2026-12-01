<?php
declare(strict_types=1);

$subjects = q('SELECT * FROM subjects ORDER BY name');
$focus = (int) setting('pomodoro_focus', '25');
$brk = (int) setting('pomodoro_break', '5');
$long = (int) setting('pomodoro_long', '15');
$rounds = (int) setting('pomodoro_rounds', '4');

$today = study_minutes(date('Y-m-d'), date('Y-m-d'));
$weekMinutes = study_this_week();
$monthMinutes = study_minutes(date('Y-m-01'), date('Y-m-d'));

$recent = q('SELECT ss.*, s.name AS subject_name, s.color FROM study_sessions ss
             LEFT JOIN subjects s ON s.id = ss.subject_id
             ORDER BY ss.started_at DESC LIMIT 12');

$bySubject = study_by_subject(30);

$GLOBALS['page_actions'] = '<a class="btn" href="index.php?p=settings">' . icon('gear', 15) . ' Duraciones</a>';

render_head('focus', 'Tiempo de estudio', 'Pomodoro de ' . $focus . '/' . $brk . ' min · descanso largo ' . $long . ' min cada ' . $rounds . ' sesiones');
?>

<div class="timer-wrap">
    <section class="card timer-card" id="timerCard"
             data-focus="<?= $focus ?>" data-brk="<?= $brk ?>" data-long="<?= $long ?>" data-rounds="<?= $rounds ?>">
        <div class="timer-ring">
            <svg width="250" height="250" viewBox="0 0 250 250">
                <circle cx="125" cy="125" r="108" fill="none" stroke="var(--card-3)" stroke-width="10"/>
                <circle id="timerRing" cx="125" cy="125" r="108" fill="none" stroke="var(--accent)" stroke-width="10"
                        stroke-linecap="round" transform="rotate(-90 125 125)"/>
            </svg>
            <div class="timer-time" id="timerTime"><?= sprintf('%02d:00', $focus) ?></div>
        </div>

        <div class="timer-phase" id="timerPhase">Enfocado</div>

        <div class="flex" style="gap:6px">
            <button class="btn btn-sm" type="button" data-phase="focus">Enfoque</button>
            <button class="btn btn-sm" type="button" data-phase="brk">Descanso</button>
            <button class="btn btn-sm" type="button" data-phase="long">Largo</button>
        </div>

        <div class="timer-controls">
            <button class="btn btn-primary" type="button" id="timerStart">Iniciar</button>
            <button class="btn" type="button" id="timerReset"><?= icon('reset', 15) ?> Reiniciar</button>
        </div>

        <div class="field" style="width:min(320px,100%);margin:0">
            <label for="timerSubject">Asignatura de esta sesion</label>
            <select id="timerSubject"><?= subject_options($subjects, null, 'General / sin asignatura') ?></select>
        </div>

        <p class="muted small center" style="margin:0">Al terminar la sesion se registra automaticamente el tiempo.</p>
    </section>

    <div class="grid" style="gap:14px;align-content:start">
        <div class="grid cols-3">
            <?= stat_card('Hoy', human_minutes($today), 'clock') ?>
            <?= stat_card('Esta semana', human_minutes($weekMinutes), 'chart', 'green') ?>
            <?= stat_card('Este mes', human_minutes($monthMinutes), 'timer', 'amber') ?>
        </div>

        <section class="card">
            <div class="card-head"><h3>Sesiones recientes</h3><div class="spacer"></div>
                <span class="muted small" id="todayTotal"><?= e(human_minutes($today)) ?> hoy</span>
            </div>
            <?php if (!$recent): ?>
                <?= empty_state('Sin sesiones', 'Arranca el temporizador para registrar tu primera sesion.', 'timer') ?>
            <?php else: ?>
                <div id="sessionList">
                    <?php foreach ($recent as $s): ?>
                        <div class="session-item">
                            <span class="subject-dot" style="background:<?= e($s['color'] ?? '#7d8798') ?>"></span>
                            <span><?= e($s['subject_name'] ?? 'General') ?></span>
                            <span class="muted small"><?= e(date('d/m H:i', strtotime($s['started_at']))) ?></span>
                            <span class="m"><?= e(human_minutes((int) $s['minutes'])) ?></span>
                            <form method="post" action="index.php?p=focus" class="inline-form" data-confirm="¿Eliminar esta sesion del historial?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="session_delete">
                                <input type="hidden" name="page" value="focus">
                                <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                <button class="btn btn-sm btn-ghost" type="submit" title="Eliminar"><?= icon('x', 13) ?></button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($bySubject): ?>
            <section class="card">
                <?php panel_head('Tiempo por asignatura (30 dias)', 'index.php?p=stats'); ?>
                <?php foreach ($bySubject as $b):
                    $maxMin = max(1, (int) $bySubject[0]['minutes']);
                    $pct = (int) round(((int) $b['minutes']) * 100 / $maxMin);
                ?>
                    <div style="margin-bottom:9px">
                        <div class="flex" style="justify-content:space-between;font-size:12.5px">
                            <span class="flex" style="gap:6px"><i class="subject-dot" style="background:<?= e($b['color']) ?>"></i><?= e($b['name']) ?></span>
                            <span class="muted"><?= e(human_minutes((int) $b['minutes'])) ?></span>
                        </div>
                        <div class="progress" style="margin-top:5px"><span style="width:<?= $pct ?>%"></span></div>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </div>
</div>

<?php render_foot(); ?>
