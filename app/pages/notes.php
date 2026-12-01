<?php
declare(strict_types=1);

/**
 * Renderiza el contenido de un apunte: subconjunto de Markdown
 * (encabezados, listas, negrita, codigo en linea y bloques ```).
 */
function render_note_content(string $content, string $language = ''): string
{
    $blocks = [];
    $content = preg_replace_callback('/```([a-zA-Z0-9#+-]*)\n(.*?)```/s', function ($m) use (&$blocks) {
        $lang = $m[1] !== '' ? $m[1] : 'php';
        $code = htmlspecialchars(rtrim($m[2]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $blocks[] = '<pre><code data-lang="' . htmlspecialchars($lang, ENT_QUOTES) . '">' . $code . '</code></pre>';
        return "\n@@BLOCK" . (count($blocks) - 1) . "@@\n";
    }, $content);

    $lines = explode("\n", $content);
    $html = '';
    $inList = false;
    foreach ($lines as $line) {
        $trim = trim($line);
        if (preg_match('/^@@BLOCK(\d+)@@$/', $trim, $m)) {
            if ($inList) { $html .= '</ul>'; $inList = false; }
            $html .= $blocks[(int) $m[1]] ?? '';
            continue;
        }
        if ($trim === '') {
            if ($inList) { $html .= '</ul>'; $inList = false; }
            continue;
        }
        if (str_starts_with($trim, '### ')) {
            if ($inList) { $html .= '</ul>'; $inList = false; }
            $html .= '<h3>' . e(substr($trim, 4)) . '</h3>';
            continue;
        }
        if (str_starts_with($trim, '## ')) {
            if ($inList) { $html .= '</ul>'; $inList = false; }
            $html .= '<h2>' . e(substr($trim, 3)) . '</h2>';
            continue;
        }
        if (preg_match('/^[-*] (.+)$/', $trim, $m)) {
            if (!$inList) { $html .= '<ul>'; $inList = true; }
            $html .= '<li>' . inline_md($m[1]) . '</li>';
            continue;
        }
        if ($inList) { $html .= '</ul>'; $inList = false; }
        $html .= '<p>' . inline_md($trim) . '</p>';
    }
    if ($inList) { $html .= '</ul>'; }

    return $html;
}

function inline_md(string $text): string
{
    $safe = e($text);
    $safe = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $safe);
    $safe = preg_replace('/`([^`]+)`/s', '<code>$1</code>', $safe);
    return $safe;
}

$subjects = q('SELECT * FROM subjects ORDER BY name');
$noteId = isset($_GET['note']) ? (int) $_GET['note'] : 0;
$fSubject = isset($_GET['asignatura']) ? (int) $_GET['asignatura'] : 0;
$fSearch = trim((string) ($_GET['q'] ?? ''));
$fTag = trim((string) ($_GET['tag'] ?? ''));

/* ------------------------------------------------------------------ detalle */
if ($noteId) {
    $note = q1('SELECT n.*, s.name AS subject_name, s.color AS subject_color
                FROM notes n LEFT JOIN subjects s ON s.id = n.subject_id WHERE n.id = ?', [$noteId]);
    if (!$note) {
        flash('Ese apunte ya no existe.', 'err');
        back('notes');
    }
    $tags = array_filter(array_map('trim', explode(',', $note['tags'])));

    $GLOBALS['page_actions'] = '<a class="btn" href="index.php?p=notes">' . icon('left', 15) . ' Volver</a>'
        . '<button class="btn btn-primary" type="button" onclick="openNote(null)">' . icon('plus', 15) . ' Nuevo apunte</button>';

    render_head('notes', $note['title'], ($note['subject_name'] ?? 'Sin asignatura') . ' · actualizado ' . nice_date($note['updated_at']));
    ?>
    <div class="grid side-l">
        <aside class="grid" style="gap:14px;align-content:start">
            <section class="card">
                <?php panel_head('Detalles'); ?>
                <div class="small dim" style="display:grid;gap:9px">
                    <div class="flex" style="justify-content:space-between"><span class="muted">Asignatura</span><span><?= e($note['subject_name'] ?? 'Sin asignatura') ?></span></div>
                    <div class="flex" style="justify-content:space-between"><span class="muted">Creado</span><span><?= e(nice_date($note['created_at'])) ?></span></div>
                    <div class="flex" style="justify-content:space-between"><span class="muted">Modificado</span><span><?= e(nice_date($note['updated_at'])) ?></span></div>
                    <?php if ($note['language'] !== ''): ?>
                        <div class="flex" style="justify-content:space-between"><span class="muted">Lenguaje</span><span><?= e($note['language']) ?></span></div>
                    <?php endif; ?>
                </div>
                <?php if ($tags): ?>
                    <hr class="sep">
                    <div><?php foreach ($tags as $t): ?><a class="chip" href="index.php?p=notes&tag=<?= urlencode($t) ?>">#<?= e($t) ?></a><?php endforeach; ?></div>
                <?php endif; ?>
                <hr class="sep">
                <div class="flex" style="gap:6px;flex-wrap:wrap">
                    <button class="btn btn-sm" type="button"
                            data-json="<?= e(json_encode(['id' => (int) $note['id'], 'title' => $note['title'], 'subject_id' => $note['subject_id'], 'content' => $note['content'], 'tags' => $note['tags'], 'language' => $note['language'], 'is_code' => $note['is_code']], JSON_UNESCAPED_UNICODE)) ?>"
                            onclick="openNote(this)"><?= icon('edit', 14) ?> Editar</button>
                    <form method="post" action="index.php?p=notes" class="inline-form" data-confirm="¿Eliminar este apunte?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="note_delete">
                        <input type="hidden" name="page" value="notes">
                        <input type="hidden" name="id" value="<?= (int) $note['id'] ?>">
                        <button class="btn btn-sm btn-danger" type="submit"><?= icon('trash', 14) ?> Eliminar</button>
                    </form>
                </div>
            </section>
        </aside>

        <section class="card">
            <?php if ((int) $note['is_code'] === 1): ?>
                <div class="code-view" data-lang="<?= e($note['language'] ?: 'php') ?>"><?= e($note['content']) ?></div>
            <?php else: ?>
                <div class="note-view"><?= render_note_content($note['content'], (string) $note['language']) ?></div>
            <?php endif; ?>
        </section>
    </div>
    <?php
    render_note_modal($subjects);
    render_foot();
    exit;
}

/* ------------------------------------------------------------------ listado */
$sql = 'SELECT n.*, s.name AS subject_name, s.color AS subject_color
        FROM notes n LEFT JOIN subjects s ON s.id = n.subject_id WHERE 1=1';
$params = [];
if ($fSubject > 0) {
    $sql .= ' AND n.subject_id = ?';
    $params[] = $fSubject;
}
if ($fSearch !== '') {
    $sql .= ' AND (n.title LIKE ? OR n.content LIKE ? OR n.tags LIKE ?)';
    array_push($params, "%$fSearch%", "%$fSearch%", "%$fSearch%");
}
if ($fTag !== '') {
    $sql .= ' AND n.tags LIKE ?';
    $params[] = "%$fTag%";
}
$sql .= ' ORDER BY n.updated_at DESC';
$notes = q($sql, $params);

$allTags = [];
foreach (q('SELECT tags FROM notes') as $row) {
    foreach (array_filter(array_map('trim', explode(',', (string) $row['tags']))) as $t) {
        $allTags[$t] = ($allTags[$t] ?? 0) + 1;
    }
}
arsort($allTags);

$GLOBALS['page_actions'] = '<button class="btn btn-primary" type="button" onclick="openNote(null)">'
    . icon('plus', 16) . ' Nuevo apunte</button>';

render_head('notes', 'Apuntes', count($notes) . ' apuntes guardados');
?>

<form class="toolbar" method="get" action="index.php">
    <input type="hidden" name="p" value="notes">
    <input type="search" name="q" placeholder="Buscar en apuntes..." value="<?= e($fSearch) ?>">
    <select name="asignatura"><?= subject_options($subjects, $fSubject, 'Todas las asignaturas') ?></select>
    <button class="btn" type="submit"><?= icon('search', 15) ?> Buscar</button>
    <?php if ($fSubject > 0 || $fSearch !== '' || $fTag !== ''): ?>
        <a class="btn btn-ghost" href="index.php?p=notes">Limpiar</a>
    <?php endif; ?>
</form>

<?php if ($allTags): ?>
    <div class="mb" style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
        <span class="muted small">Etiquetas:</span>
        <?php foreach (array_slice($allTags, 0, 14, true) as $tag => $n): ?>
            <a class="chip" href="index.php?p=notes&tag=<?= urlencode($tag) ?>" style="<?= $fTag === $tag ? 'background:var(--accent-soft);color:var(--text)' : '' ?>">#<?= e($tag) ?></a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (!$notes): ?>
    <div class="card"><?= empty_state('No hay apuntes', 'Crea tu primer apunte: admite encabezados, listas y bloques de codigo.', 'note') ?></div>
<?php else: ?>
    <div class="notes-grid">
        <?php foreach ($notes as $n): ?>
            <a class="note-card" href="index.php?p=notes&note=<?= (int) $n['id'] ?>">
                <div class="flex" style="gap:6px">
                    <i class="subject-dot" style="background:<?= e($n['subject_color'] ?? '#7d8798') ?>"></i>
                    <span class="muted small"><?= e($n['subject_name'] ?? 'Sin asignatura') ?></span>
                    <?php if ((int) $n['is_code'] === 1): ?>
                        <span class="badge muted" style="margin-left:auto"><?= e($n['language'] ?: 'codigo') ?></span>
                    <?php endif; ?>
                </div>
                <h4><?= e($n['title']) ?></h4>
                <p class="excerpt"><?= e(notes_excerpt($n['content'], 140)) ?></p>
                <div class="foot">
                    <?php foreach (array_slice(array_filter(array_map('trim', explode(',', (string) $n['tags']))), 0, 3) as $t): ?>
                        <span class="chip" style="margin:0">#<?= e($t) ?></span>
                    <?php endforeach; ?>
                    <span style="margin-left:auto"><?= e(nice_date($n['updated_at'])) ?></span>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php
render_note_modal($subjects);
render_foot();

function render_note_modal(array $subjects): void
{
    ?>
    <dialog class="modal" id="noteModal">
        <form method="post" action="index.php?p=notes">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="note_save">
            <input type="hidden" name="page" value="notes">
            <input type="hidden" name="id" value="">
            <div class="modal-head">
                <h3 id="noteModalTitle">Nuevo apunte</h3>
                <button class="icon-btn x" type="button" data-close aria-label="Cerrar"><?= icon('x', 16) ?></button>
            </div>
            <div class="modal-body">
                <div class="field">
                    <label for="n-title">Titulo *</label>
                    <input id="n-title" type="text" name="title" required maxlength="160" placeholder="Ej. PDO: consultas preparadas">
                </div>
                <div class="row">
                    <div class="field">
                        <label for="n-subject">Asignatura</label>
                        <select id="n-subject" name="subject_id"><?= subject_options($subjects) ?></select>
                    </div>
                    <div class="field">
                        <label for="n-lang">Lenguaje (si es codigo)</label>
                        <select id="n-lang" name="language">
                            <?= options_from(['' => 'Ninguno', 'php' => 'PHP', 'javascript' => 'JavaScript', 'css' => 'CSS', 'html' => 'HTML', 'sql' => 'SQL'], '') ?>
                        </select>
                    </div>
                </div>
                <div class="field">
                    <label for="n-content">Contenido</label>
                    <textarea id="n-content" name="content" rows="12"
                              placeholder="Admite Markdown: ## Titulo, - lista, ```php bloques de codigo```"></textarea>
                    <span class="hint">Puedes usar ## encabezados, - listas, **negrita** y bloques con ```php</span>
                </div>
                <div class="row">
                    <div class="field">
                        <label for="n-tags">Etiquetas</label>
                        <input id="n-tags" type="text" name="tags" placeholder="pdo, sql, examen" maxlength="200">
                        <span class="hint">Separadas por comas</span>
                    </div>
                    <div class="field" style="max-width:190px">
                        <label for="n-code">Tipo</label>
                        <select id="n-code" name="is_code">
                            <option value="0">Apunte normal</option>
                            <option value="1">Solo codigo (resaltado)</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <button class="btn" type="button" data-close>Cancelar</button>
                <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Guardar apunte</button>
            </div>
        </form>
    </dialog>

    <script>
    function openNote(btn) {
        var form = document.querySelector('#noteModal form');
        form.reset();
        form.elements['id'].value = '';
        document.getElementById('noteModalTitle').textContent = 'Nuevo apunte';
        if (btn && btn.dataset.json) {
            var data = JSON.parse(btn.dataset.json);
            SH.fillForm(form, data);
            form.elements['id'].value = data.id;
            document.getElementById('noteModalTitle').textContent = 'Editar apunte';
        }
        SH.openModal('noteModal');
    }
    </script>
    <?php
}
