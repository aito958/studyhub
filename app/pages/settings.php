<?php
declare(strict_types=1);

$user = current_user();
$theme = setting('theme', 'dark');

render_head('settings', 'Configuracion', 'Personaliza StudyHub a tu manera');
?>

<div class="grid side">
    <div class="grid" style="gap:14px">
        <section class="card">
            <?php panel_head('Perfil y apariencia'); ?>
            <form method="post" action="index.php?p=settings">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="settings_save">
                <input type="hidden" name="page" value="settings">
                <input type="hidden" name="theme" value="<?= e($theme) ?>">

                <div class="field">
                    <label for="set-name">Nombre de usuario</label>
                    <input id="set-name" type="text" name="name" value="<?= e($user['name']) ?>" maxlength="60">
                </div>

                <div class="field">
                    <label>Tema</label>
                    <div class="flex" style="gap:8px">
                        <button class="btn <?= $theme === 'dark' ? 'btn-primary' : '' ?>" type="button" data-theme-choice="dark"><?= icon('moon', 15) ?> Oscuro</button>
                        <button class="btn <?= $theme === 'light' ? 'btn-primary' : '' ?>" type="button" data-theme-choice="light"><?= icon('sun', 15) ?> Claro</button>
                    </div>
                    <span class="hint">El cambio se guarda al pulsar "Guardar ajustes" (y se previsualiza al instante).</span>
                </div>

                <hr class="sep">

                <div class="row">
                    <div class="field">
                        <label for="set-focus">Pomodoro: enfoque (min)</label>
                        <input id="set-focus" type="number" name="pomodoro_focus" min="1" max="120" value="<?= (int) setting('pomodoro_focus', '25') ?>">
                    </div>
                    <div class="field">
                        <label for="set-break">Descanso corto (min)</label>
                        <input id="set-break" type="number" name="pomodoro_break" min="1" max="60" value="<?= (int) setting('pomodoro_break', '5') ?>">
                    </div>
                    <div class="field">
                        <label for="set-long">Descanso largo (min)</label>
                        <input id="set-long" type="number" name="pomodoro_long" min="1" max="90" value="<?= (int) setting('pomodoro_long', '15') ?>">
                    </div>
                    <div class="field">
                        <label for="set-rounds">Sesiones por ciclo</label>
                        <input id="set-rounds" type="number" name="pomodoro_rounds" min="1" max="10" value="<?= (int) setting('pomodoro_rounds', '4') ?>">
                    </div>
                </div>

                <div class="flex" style="justify-content:flex-end">
                    <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Guardar ajustes</button>
                </div>
            </form>
        </section>

        <section class="card">
            <?php panel_head('Datos'); ?>
            <p class="dim small">Exporta una copia en JSON de todas tus asignaturas, tareas, examenes, apuntes, horario y sesiones.</p>
            <div class="flex" style="gap:8px;flex-wrap:wrap">
                <form method="post" action="index.php?p=settings" class="inline-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="data_export">
                    <button class="btn" type="submit"><?= icon('download', 15) ?> Exportar datos (JSON)</button>
                </form>
                <form method="post" action="index.php?p=settings" class="inline-form"
                      data-confirm="¿Reiniciar con los datos de demostracion? Se borrará lo que hayas creado.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="data_reset">
                    <button class="btn" type="submit"><?= icon('reset', 15) ?> Reiniciar datos de demo</button>
                </form>
                <form method="post" action="index.php?p=settings" class="inline-form"
                      data-confirm="¿Borrar TODOS los datos academicos? Esta accion no se puede deshacer.">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="data_wipe">
                    <button class="btn btn-danger" type="submit"><?= icon('trash', 15) ?> Borrar todos los datos</button>
                </form>
            </div>
        </section>
    </div>

    <div class="grid" style="gap:14px;align-content:start">
        <section class="card">
            <?php panel_head('Acerca de'); ?>
            <div class="small dim" style="display:grid;gap:8px">
                <div class="flex" style="justify-content:space-between"><span class="muted">Version</span><span><?= APP_VERSION ?></span></div>
                <div class="flex" style="justify-content:space-between"><span class="muted">PHP</span><span><?= PHP_VERSION ?></span></div>
                <div class="flex" style="justify-content:space-between"><span class="muted">SQLite</span><span><?= e(db()->query('SELECT sqlite_version()')->fetchColumn()) ?></span></div>
                <div class="flex" style="justify-content:space-between"><span class="muted">PDO SQLite</span><span><?= extension_loaded('pdo_sqlite') ? 'activo' : 'no disponible' ?></span></div>
                <div class="flex" style="justify-content:space-between"><span class="muted">Zona horaria</span><span><?= e(date_default_timezone_get()) ?></span></div>
                <div style="margin-top:4px"><span class="muted">Base de datos</span><div class="small" style="word-break:break-all"><?= e(DB_PATH) ?></div></div>
            </div>
        </section>

        <section class="card">
            <?php panel_head('Resumen'); ?>
            <?php $c = task_counts(); ?>
            <div class="small dim" style="display:grid;gap:7px">
                <div class="flex" style="justify-content:space-between"><span class="muted">Asignaturas</span><span><?= (int) qv('SELECT COUNT(*) FROM subjects') ?></span></div>
                <div class="flex" style="justify-content:space-between"><span class="muted">Tareas</span><span><?= $c['total'] ?></span></div>
                <div class="flex" style="justify-content:space-between"><span class="muted">Examenes</span><span><?= (int) qv('SELECT COUNT(*) FROM exams') ?></span></div>
                <div class="flex" style="justify-content:space-between"><span class="muted">Apuntes</span><span><?= (int) qv('SELECT COUNT(*) FROM notes') ?></span></div>
                <div class="flex" style="justify-content:space-between"><span class="muted">Sesiones</span><span><?= (int) qv('SELECT COUNT(*) FROM study_sessions') ?></span></div>
            </div>
            <hr class="sep">
            <p class="muted small" style="margin:0">Los datos se guardan en archivos <code>.sqlite</code>. El instalador hace un respaldo automatico antes de reconstruir el paquete.</p>
        </section>
    </div>
</div>

<?php render_foot(); ?>
