<?php
declare(strict_types=1);

$q = trim((string) ($_GET['q'] ?? ''));

render_head('search', 'Buscar', $q !== '' ? 'Resultados para "' . $q . '"' : 'Busca en toda tu academia');

if ($q === '') {
    echo '<div class="card">' . empty_state('Escribe algo para buscar', 'Tareas, examenes, apuntes y asignaturas.', 'search') . '</div>';
    render_foot();
    return;
}

$like = '%' . $q . '%';

$tasks = q("SELECT t.*, s.name AS subject_name, s.color AS subject_color
            FROM tasks t LEFT JOIN subjects s ON s.id = t.subject_id
            WHERE t.title LIKE ? OR t.description LIKE ? OR t.notes LIKE ?
            ORDER BY (t.status = 'completada'), t.due_date LIMIT 30", [$like, $like, $like]);

$exams = q("SELECT e.*, s.name AS subject_name FROM exams e LEFT JOIN subjects s ON s.id = e.subject_id
            WHERE e.title LIKE ? OR e.description LIKE ? ORDER BY e.exam_date LIMIT 20", [$like, $like]);

$notes = q("SELECT n.*, s.name AS subject_name FROM notes n LEFT JOIN subjects s ON s.id = n.subject_id
            WHERE n.title LIKE ? OR n.content LIKE ? OR n.tags LIKE ? ORDER BY n.updated_at DESC LIMIT 20", [$like, $like, $like]);

$subjects = q('SELECT * FROM subjects WHERE name LIKE ? OR description LIKE ? OR teacher LIKE ? ORDER BY name', [$like, $like, $like]);

$total = count($tasks) + count($exams) + count($notes) + count($subjects);
?>

<p class="muted small"><?= $total ?> resultados</p>

<?php if ($subjects): ?>
    <section class="card mb">
        <?php panel_head('Asignaturas (' . count($subjects) . ')'); ?>
        <div class="flex flex-wrap" style="gap:8px">
            <?php foreach ($subjects as $s): ?>
                <a class="btn btn-sm" href="index.php?p=tasks&asignatura=<?= (int) $s['id'] ?>">
                    <i class="subject-dot" style="background:<?= e($s['color']) ?>"></i><?= e($s['name']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($tasks): ?>
    <section class="card mb">
        <?php panel_head('Tareas (' . count($tasks) . ')', 'index.php?p=tasks'); ?>
        <div class="task-list">
            <?php foreach ($tasks as $t): ?><?= task_row($t, 'search') ?><?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($exams): ?>
    <section class="card mb">
        <?php panel_head('Examenes (' . count($exams) . ')', 'index.php?p=exams'); ?>
        <?php foreach ($exams as $x): $d = days_left($x['exam_date']); ?>
            <div class="session-item">
                <span class="badge <?= $d !== null && $d >= 0 ? 'warn' : 'muted' ?>"><?= e(date('d/m/Y', strtotime($x['exam_date']))) ?></span>
                <a href="index.php?p=exams&exam=<?= (int) $x['id'] ?>"><?= e($x['title']) ?></a>
                <span class="m"><?= e($x['subject_name'] ?? 'Sin asignatura') ?></span>
            </div>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php if ($notes): ?>
    <section class="card mb">
        <?php panel_head('Apuntes (' . count($notes) . ')', 'index.php?p=notes'); ?>
        <?php foreach ($notes as $n): ?>
            <div class="session-item">
                <span class="badge muted"><?= e(nice_date($n['updated_at'])) ?></span>
                <a href="index.php?p=notes&note=<?= (int) $n['id'] ?>"><?= e($n['title']) ?></a>
                <span class="m"><?= e($n['subject_name'] ?? 'Sin asignatura') ?></span>
            </div>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php if ($total === 0): ?>
    <div class="card"><?= empty_state('Sin resultados', 'Prueba con otra palabra o revisa la ortografia.', 'search') ?></div>
<?php endif; ?>

<?php render_foot(); ?>
