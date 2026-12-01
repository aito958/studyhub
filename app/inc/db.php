<?php
declare(strict_types=1);

/**
 * Esquema de la base de datos + datos de demostracion de 2º de DAW.
 * Se ejecuta en cada peticion pero solo crea lo que falta (CREATE IF NOT EXISTS).
 */

function db_schema(): void
{
    $pdo = db();
    $pdo->exec(<<<SQL
CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL DEFAULT 'Estudiante',
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS settings (
    key TEXT PRIMARY KEY,
    value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS subjects (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    description TEXT NOT NULL DEFAULT '',
    color TEXT NOT NULL DEFAULT '#6c5ce7',
    teacher TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS tasks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    subject_id INTEGER REFERENCES subjects(id) ON DELETE SET NULL,
    title TEXT NOT NULL,
    description TEXT NOT NULL DEFAULT '',
    due_date TEXT,
    priority TEXT NOT NULL DEFAULT 'media',
    status TEXT NOT NULL DEFAULT 'pendiente',
    est_minutes INTEGER NOT NULL DEFAULT 0,
    notes TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL,
    completed_at TEXT
);

CREATE TABLE IF NOT EXISTS exams (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    subject_id INTEGER REFERENCES subjects(id) ON DELETE SET NULL,
    title TEXT NOT NULL,
    exam_date TEXT NOT NULL,
    exam_time TEXT NOT NULL DEFAULT '',
    description TEXT NOT NULL DEFAULT '',
    prep_status TEXT NOT NULL DEFAULT 'sin_empezar',
    priority TEXT NOT NULL DEFAULT 'media',
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS exam_topics (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    exam_id INTEGER NOT NULL REFERENCES exams(id) ON DELETE CASCADE,
    title TEXT NOT NULL,
    studied INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS notes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    subject_id INTEGER REFERENCES subjects(id) ON DELETE SET NULL,
    title TEXT NOT NULL,
    content TEXT NOT NULL DEFAULT '',
    tags TEXT NOT NULL DEFAULT '',
    language TEXT NOT NULL DEFAULT '',
    is_code INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    subject_id INTEGER REFERENCES subjects(id) ON DELETE SET NULL,
    title TEXT NOT NULL,
    event_date TEXT NOT NULL,
    event_time TEXT NOT NULL DEFAULT '',
    type TEXT NOT NULL DEFAULT 'otro',
    notes TEXT NOT NULL DEFAULT '',
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS study_sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    subject_id INTEGER REFERENCES subjects(id) ON DELETE SET NULL,
    minutes INTEGER NOT NULL,
    kind TEXT NOT NULL DEFAULT 'focus',
    started_at TEXT NOT NULL,
    note TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS schedule (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    subject_id INTEGER REFERENCES subjects(id) ON DELETE CASCADE,
    weekday INTEGER NOT NULL,
    start_time TEXT NOT NULL,
    end_time TEXT NOT NULL,
    room TEXT NOT NULL DEFAULT ''
);

CREATE INDEX IF NOT EXISTS idx_tasks_status ON tasks(status);
CREATE INDEX IF NOT EXISTS idx_tasks_due ON tasks(due_date);
CREATE INDEX IF NOT EXISTS idx_sessions_date ON study_sessions(started_at);
SQL);

    $now = date('Y-m-d H:i:s');

    if ((int) qv('SELECT COUNT(*) FROM users') === 0) {
        run('INSERT INTO users (name, created_at) VALUES (?, ?)', ['Estudiante', $now]);
    }

    foreach ([
        'theme'            => 'dark',
        'pomodoro_focus'   => '25',
        'pomodoro_break'   => '5',
        'pomodoro_long'    => '15',
        'pomodoro_rounds'  => '4',
        'sidebar_collapsed'=> '0',
    ] as $k => $v) {
        if (setting($k) === null) {
            set_setting($k, $v);
        }
    }

    if ((int) qv('SELECT COUNT(*) FROM subjects') === 0) {
        db_seed();
    }
}

function db_seed(): void
{
    $today = date('Y-m-d');
    $now = date('Y-m-d H:i:s');

    $subjects = [
        ['Desarrollo web en entorno servidor', 'PHP, PDO, sesiones y APIs. Proyecto final con MVC basico.', '#6c5ce7', 'Marta Ruiz'],
        ['Desarrollo web en entorno cliente', 'JavaScript, DOM, eventos, fetch y validacion de formularios.', '#4f7cff', 'Javier Peña'],
        ['Diseño de interfaces web', 'HTML semantico, CSS moderno, responsive y accesibilidad.', '#e056fd', 'Lucia Gomez'],
        ['Despliegue de aplicaciones web', 'Apache, Nginx, Docker, CI/CD y administracion de servidores.', '#22c55e', 'Andres Vidal'],
        ['Empresa e iniciativa emprendedora', 'Modelo de negocio, plan economico y presentacion del proyecto.', '#f59e0b', 'Rosa Marin'],
        ['Ingles tecnico', 'Documentacion, presentaciones y vocabulario profesional.', '#38bdf8', 'Peter Clark'],
    ];

    $ids = [];
    $st = db()->prepare('INSERT INTO subjects (name, description, color, teacher, created_at) VALUES (?, ?, ?, ?, ?)');
    foreach ($subjects as $s) {
        $st->execute([$s[0], $s[1], $s[2], $s[3], $now]);
        $ids[] = last_id();
    }
    [$servidor, $cliente, $interfaces, $despliegue, $empresa, $ingles] = $ids;

    // ---------------------------------------------------------------- tareas
    $tasks = [
        [$servidor, 'Practica 3: CRUD con PDO', 'Crear un CRUD de libros con consultas preparadas y validacion.', date('Y-m-d', strtotime('+1 day')), 'alta', 'en_progreso', 120, 'Revisar el ejemplo de clase de sesiones.'],
        [$servidor, 'Proyecto final: entrega del codigo', 'Subir el repositorio con el proyecto y el README.', date('Y-m-d', strtotime('+6 days')), 'urgente', 'pendiente', 300, ''],
        [$cliente, 'Ejercicio fetch + JSON', 'Consumir la API de ejemplo y pintar la tabla con filtros.', date('Y-m-d', strtotime('+2 days')), 'media', 'pendiente', 90, ''],
        [$cliente, 'Practica de eventos del DOM', 'Delegacion de eventos y formularios dinamicos.', date('Y-m-d', strtotime('-2 days')), 'alta', 'pendiente', 60, 'Se me paso la fecha, entregar cuanto antes.'],
        [$interfaces, 'Maqueta responsive del portfolio', 'Version movil, tablet y escritorio con grid.', date('Y-m-d', strtotime('+4 days')), 'media', 'en_progreso', 150, ''],
        [$interfaces, 'Auditoria de accesibilidad', 'Contraste, etiquetas y navegacion por teclado en la practica 2.', date('Y-m-d', strtotime('-5 days')), 'baja', 'completada', 45, ''],
        [$despliegue, 'Virtualhost con Apache', 'Configurar dos dominios locales y HTTPS autofirmado.', $today, 'alta', 'pendiente', 60, 'Entregar capturas.'],
        [$despliegue, 'Docker: levantar LAMP', 'docker-compose con php, mysql y phpmyadmin.', date('Y-m-d', strtotime('+8 days')), 'media', 'pendiente', 120, ''],
        [$empresa, 'Resumen del modelo Canvas', 'Una pagina con las nueve areas del modelo.', date('Y-m-d', strtotime('-1 day')), 'media', 'pendiente', 40, ''],
        [$ingles, 'Presentacion oral: my project', 'Cinco minutos sobre el proyecto final de DAW.', date('Y-m-d', strtotime('+10 days')), 'alta', 'pendiente', 90, ''],
        [$ingles, 'Vocabulary unit 5', 'Ejercicios del cuadernillo.', date('Y-m-d', strtotime('-8 days')), 'baja', 'completada', 30, ''],
        [$servidor, 'Resumen tema 4: sesiones y cookies', 'Esquema propio con ejemplos de codigo.', $today, 'media', 'pendiente', 50, ''],
    ];
    $st = db()->prepare('INSERT INTO tasks (subject_id, title, description, due_date, priority, status, est_minutes, notes, created_at, completed_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($tasks as $t) {
        $completed = $t[5] === 'completada' ? date('Y-m-d H:i:s', strtotime('-3 days')) : null;
        $st->execute([$t[0], $t[1], $t[2], $t[3], $t[4], $t[5], $t[6], $t[7], $now, $completed]);
    }

    // ---------------------------------------------------------------- examenes
    $exams = [
        [$servidor, 'Examen parcial: PHP y PDO', date('Y-m-d', strtotime('+5 days')), '09:30', 'Temas 1 a 4: sintaxis, arrays, funciones, PDO y sesiones.', 'estudiando', 'alta'],
        [$cliente, 'Examen de JavaScript', date('Y-m-d', strtotime('+12 days')), '11:00', 'DOM, eventos, fetch, asincronia y validacion.', 'sin_empezar', 'media'],
        [$despliegue, 'Practica evaluable: despliegue completo', date('Y-m-d', strtotime('+2 days')), '18:00', 'Entrega del entorno dockerizado funcionando.', 'estudiando', 'urgente'],
        [$interfaces, 'Examen de CSS avanzado', date('Y-m-d', strtotime('-6 days')), '10:00', 'Grid, flexbox, variables y accesibilidad.', 'preparado', 'media'],
    ];
    $st = db()->prepare('INSERT INTO exams (subject_id, title, exam_date, exam_time, description, prep_status, priority, created_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $topicSt = db()->prepare('INSERT INTO exam_topics (exam_id, title, studied) VALUES (?, ?, ?)');
    $topicsPerExam = [
        [['Variables y tipos', 1], ['Funciones y arrays', 1], ['Formularios y validacion', 0], ['PDO y consultas preparadas', 0], ['Sesiones y cookies', 0]],
        [['Seleccion del DOM', 0], ['Eventos y delegacion', 0], ['fetch y promesas', 0], ['JSON', 0]],
        [['Dockerfile', 1], ['docker-compose', 0], ['Variables de entorno', 0], ['Certificado HTTPS', 0]],
        [['Grid', 1], ['Flexbox', 1], ['Custom properties', 1]],
    ];
    foreach ($exams as $i => $x) {
        $st->execute([$x[0], $x[1], $x[2], $x[3], $x[4], $x[5], $x[6], $now]);
        $examId = last_id();
        foreach ($topicsPerExam[$i] ?? [] as $topic) {
            $topicSt->execute([$examId, $topic[0], $topic[1]]);
        }
    }

    // ---------------------------------------------------------------- apuntes
    $notes = [
        [$servidor, 'PDO: conexion y consultas preparadas', "## Conexion\n\n```php\n\$pdo = new PDO('mysql:host=localhost;dbname=escuela;charset=utf8mb4', 'root', '');\n\$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);\n```\n\n## Consulta preparada\n\n- Nunca concatenar variables en el SQL.\n- Usar marcadores `?` o nombres `:id`.\n- `bindValue` cuando el tipo importa.\n\n```php\n\$st = \$pdo->prepare('SELECT * FROM libros WHERE autor = ?');\n\$st->execute([\$autor]);\n\$libros = \$st->fetchAll(PDO::FETCH_ASSOC);\n```", 'pdo,php,sql', 'php', 1],
        [$servidor, 'Sesiones frente a cookies', "## Sesion\nEl identificador viaja en una cookie, los datos se guardan en el servidor.\n\n## Cookie\nSe guarda en el cliente, hay que firmarla o cifrarla si lleva algo sensible.\n\n### Buenas practicas\n- `session_regenerate_id(true)` al iniciar sesion.\n- `httponly` y `samesite=Lax`.\n- Caducidad corta para datos sensibles.", 'sesiones,seguridad,php', '', 0],
        [$cliente, 'Delegacion de eventos', "Un solo listener en el contenedor resuelve todos los hijos.\n\n```js\ndocument.querySelector('#lista').addEventListener('click', (ev) => {\n  const btn = ev.target.closest('button[data-id]');\n  if (!btn) return;\n  borrar(btn.dataset.id);\n});\n```", 'dom,eventos,js', 'javascript', 1],
        [$interfaces, 'Grid responsive en 3 lineas', "```css\n.grid {\n  display: grid;\n  grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));\n  gap: 1rem;\n}\n```\n\nSin media queries para lo basico, el propio grid se adapta.", 'css,grid,responsive', 'css', 1],
        [$despliegue, 'Comandos de Docker utiles', "- `docker compose up -d`\n- `docker compose logs -f web`\n- `docker compose exec web bash`\n- `docker system prune -a` (cuidado)\n\nRecordar mapear puertos `8080:80` y volumenes para el codigo.", 'docker,deploy', '', 0],
        [$ingles, 'Vocabulary for presentations', "- **First of all** ...\n- **As you can see** ...\n- **To sum up** ...\n- **Any questions?**\n\nUseful verbs: develop, deploy, design, deliver.", 'english,vocabulary', '', 0],
    ];
    $st = db()->prepare('INSERT INTO notes (subject_id, title, content, tags, language, is_code, created_at, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($notes as $i => $n) {
        $when = date('Y-m-d H:i:s', strtotime('-' . ($i + 1) . ' days'));
        $st->execute([$n[0], $n[1], $n[2], $n[3], $n[4], $n[5], $when, $when]);
    }

    // ---------------------------------------------------------------- eventos
    $ev = db()->prepare('INSERT INTO events (subject_id, title, event_date, event_time, type, notes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
    $ev->execute([$despliegue, 'Entrega del entorno dockerizado', date('Y-m-d', strtotime('+2 days')), '23:59', 'entrega', 'Subir .zip y capturas al aula virtual.', $now]);
    $ev->execute([$servidor, 'Tutoria con Marta', date('Y-m-d', strtotime('+3 days')), '12:30', 'otro', 'Dudas del proyecto final.', $now]);
    $ev->execute([$servidor, 'Examen parcial PHP', date('Y-m-d', strtotime('+5 days')), '09:30', 'examen', 'Aula 2.4', $now]);
    $ev->execute([$servidor, 'Sesion de repaso', date('Y-m-d'), '19:00', 'estudio', 'Repasar PDO una hora.', $now]);

    // ---------------------------------------------------------------- horario
    $sched = [
        [$servidor, 1, '08:30', '10:20', 'Aula 2.4'],
        [$cliente, 1, '10:30', '12:20', 'Laboratorio 1'],
        [$interfaces, 2, '08:30', '10:20', 'Aula 1.2'],
        [$despliegue, 2, '12:30', '14:20', 'Laboratorio 2'],
        [$empresa, 3, '10:30', '12:20', 'Aula 3.1'],
        [$servidor, 3, '12:30', '14:20', 'Aula 2.4'],
        [$ingles, 4, '08:30', '10:20', 'Aula 0.3'],
        [$cliente, 4, '10:30', '12:20', 'Laboratorio 1'],
        [$interfaces, 5, '08:30', '10:20', 'Aula 1.2'],
        [$despliegue, 5, '10:30', '12:20', 'Laboratorio 2'],
    ];
    $st = db()->prepare('INSERT INTO schedule (subject_id, weekday, start_time, end_time, room) VALUES (?, ?, ?, ?, ?)');
    foreach ($sched as $s) {
        $st->execute($s);
    }

    // ---------------------------------------------------------------- sesiones de estudio
    $st = db()->prepare('INSERT INTO study_sessions (subject_id, minutes, kind, started_at, note) VALUES (?, ?, ?, ?, ?)');
    $plan = [
        [0 => 2, 1 => 120], [0 => 1, 1 => 90], [0 => 0, 1 => 75], [0 => 4, 1 => 45],
        [0 => 2, 1 => 60], [0 => 0, 1 => 100], [0 => 3, 1 => 30], [0 => 1, 1 => 50],
    ];
    foreach ($plan as $i => $p) {
        $when = date('Y-m-d H:i:s', strtotime('-' . $i . ' days 18:00'));
        $subject = [$servidor, $cliente, $interfaces, $despliegue, $empresa][$p[0]] ?? $servidor;
        $st->execute([$subject, $p[1], 'focus', $when, 'Sesion de ejemplo']);
    }
}
