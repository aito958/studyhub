# StudyHub

**Centro de control académico personal** para un estudiante de 2º de DAW: asignaturas, tareas, exámenes con su temario, apuntes, horario, Pomodoro y estadísticas, en una app de escritorio portable para Windows.

PHP 8 + SQLite (PDO) dentro de un contenedor Electron. Sin frameworks, sin CDN, sin conexión a internet: todo funciona en local.

```
Estudiante → StudyHub.exe → PHP embebido (127.0.0.1:8765) → SQLite (resources/app/data/studyhub.sqlite)
```

---

## Características

| Sección | Qué hace |
|---|---|
| **Inicio** | Tarjetas de resumen (pendientes, completadas, exámenes, entregas de la semana, horas estudiadas), tareas de hoy, próximas entregas, exámenes con cuenta atrás y progreso del temario, gráfico de los últimos 7 días, donut de progreso y progreso por asignatura |
| **Calendario** | Vista **mes**, **semana** y **día** con navegación y botón "Hoy"; mezcla tareas, exámenes, entregas y sesiones de estudio con colores; detalle al pulsar un evento; creación de eventos |
| **Mis asignaturas** | Módulos con color, profesor, descripción, nº de tareas/exámenes/apuntes, progreso y horas; crear, editar, eliminar y saltar a tareas, exámenes o apuntes filtrados |
| **Tareas** | CRUD completo con título, descripción, asignatura, fechas, prioridad (baja/media/alta/urgente), estado (pendiente/en progreso/completada), tiempo estimado y observaciones. Filtros por asignatura, prioridad, estado, texto y vencimiento; orden por fecha límite; marca de vencidas y **vista Kanban** con arrastrar y soltar |
| **Exámenes** | Fecha y hora, asignatura, prioridad, estado de preparación (sin empezar/estudiando/preparado), cuenta atrás y **temario** con temas marcables como estudiados y su porcentaje |
| **Apuntes** | Notas con asignatura, etiquetas y lenguaje; Markdown ligero (encabezados, listas, negrita) y bloques de código con resaltado propio; buscador, filtro por asignatura y por etiqueta; modo "solo código" |
| **Horario** | Rejilla semanal de lunes a domingo con asignatura, aula y horas, con validación de rangos |
| **Tiempo de estudio** | Pomodoro configurable (enfoque, descanso, descanso largo y sesiones por ciclo), anillo de progreso, elección de asignatura y **registro automático** de cada sesión completada; historial de sesiones y tiempo por asignatura |
| **Estadísticas** | Hoy / semana / mes / total, evolución de 14 días, tiempo por asignatura, tabla de progreso por módulo, donut de tareas completadas y próximos exámenes |
| **Configuración** | Tema oscuro/claro, nombre de usuario, duraciones del Pomodoro, **exportación a JSON**, reinicio de datos de demostración y borrado total |

Además: barra lateral contraíble, buscador global, panel de notificaciones (vencidas, exámenes próximos, para hoy), perfil, avisos tipo *toast*, modales, atajos de teclado (`/` busca, `Esc` cierra) y diseño responsive (escritorio, tablet y móvil).

---

## Stack

- **Backend:** PHP 8.3 (NTS, x64) con PDO y SQLite. Servidor embebido de PHP (`php -S`), sin Apache ni Nginx.
- **Base de datos:** SQLite en modo WAL, con claves foráneas y borrado en cascada del temario.
- **Frontend:** HTML5 semántico, CSS3 (variables, grid, `color-mix`) y JavaScript vanilla. Sin dependencias, sin CDN.
- **Escritorio:** Electron 45 como contenedor; arranca PHP en `127.0.0.1:8765`, abre la ventana y mata el proceso al cerrar.

---

## Estructura

```
app/                     aplicación PHP (raíz web y de datos)
  index.php              front controller: enrutado ?p=<seccion> y despacho de POST
  router.php             router del servidor embebido (estáticos + fallback a index.php)
  config.php             PDO SQLite, helpers, CSRF, formato de fechas/prioridades
  inc/
    db.php               esquema SQLite + datos de demostración
    actions.php          todas las escrituras (POST) con validación
    queries.php          consultas del dashboard, estadísticas y calendario
    charts.php           gráficos SVG generados en el servidor
    layout.php           cabecera, barra lateral, topbar y notificaciones
    partials.php         piezas reutilizables (fila de tarea, tarjetas, selects)
    icons.php            iconos SVG en línea
  pages/                 una página por sección + search.php
  assets/css/app.css     tema oscuro/claro, componentes y responsive
  assets/js/app.js       sidebar, modales, kanban, Pomodoro, toasts, resaltado
  data/                  base de datos (fuera del control de versiones)

desktop/                 contenedor Electron
  main.js                arranca/para PHP, espera al puerto y abre la ventana
  package.json           Electron 45.5.0 (desde el mirror, no GitHub)

assets/icon.ico|png      icono de la app y del exe

instalar.ps1 / .bat      instalador portable (respaldo y restauración de datos)
empaquetar-desde-portatil.ps1 / .bat   empaqueta app + icono + BD en un ZIP
tools/php.ini.template   configuración del PHP embebido (se genera en cada build)
```

---

## Uso en desarrollo

Requisitos: **PHP 8.1 o superior con `pdo_sqlite` y `mbstring`**.

```bash
php -S 127.0.0.1:8765 -t app app/router.php
```

Abre <http://127.0.0.1:8765>. La base de datos se crea sola en `app/data/studyhub.sqlite` con los datos de demostración de 2º de DAW la primera vez.

Si quieres la ventana de escritorio en modo desarrollo:

```bash
cd desktop
npm install          # con ELECTRON_MIRROR=https://npmmirror.com/mirrors/electron/ si GitHub está bloqueado
npm start            # usa tools/php/php.exe y app/
```

---

## Instalación portable (Windows)

```bat
instalar.bat
```

El instalador:

1. Comprueba que existen `app\`, `desktop\` y el runtime de PHP.
2. **Respalda la base de datos** actual de `dist\...\resources\app\data\` (incluidos `*.sqlite-wal` y `*.sqlite-shm`) en `backups\data-<fecha>\`.
3. Copia **el paquete completo de Electron** desde `desktop\node_modules\electron\dist` (o lo descarga de `https://npmmirror.com/mirrors/electron` si falta) — nunca desde GitHub.
4. Renombra `electron.exe` a `StudyHub.exe`, le aplica el icono y la versión con `rcedit`, y elimina `default_app.asar`.
5. Copia la app a `resources\app`, PHP a `resources\php` y genera su `php.ini`.
6. Restaura la base de datos respaldada.
7. Crea el acceso directo **StudyHub** en el escritorio apuntando a `StudyHub.exe` (no a `node_modules`).

Resultado: `dist\StudyHub-win32-x64\`, autocontenido (unos 446 MB, casi todo Electron).

Opciones:

```powershell
.\instalar.ps1 -ResetDatos          # instala sin restaurar la BD (empezar de cero; el respaldo se guarda igual)
.\instalar.ps1 -SinAccesoDirecto    # no crea el acceso directo
.\instalar.ps1 -PhpDir "C:\laragon\bin\php\php-8.3"   # usar otro PHP en vez de tools\php
.\instalar.ps1 -ElectronZip "D:\electron-v45.5.0-win32-x64.zip"
```

### Dónde están tus datos

```
dist\StudyHub-win32-x64\resources\app\data\studyhub.sqlite      (+ -wal y -shm)
```

Se respaldan automáticamente en `backups\` en cada reinstalación. `Configuración → Exportar datos` descarga además un JSON con todo.

---

## Base de datos

| Tabla | Contenido |
|---|---|
| `users` | perfil local (nombre) |
| `settings` | tema y duraciones del Pomodoro |
| `subjects` | asignaturas (nombre, descripción, color, profesor) |
| `tasks` | tareas con `subject_id`, prioridad, estado, fechas y tiempo estimado |
| `exams` | exámenes con fecha, hora y estado de preparación |
| `exam_topics` | temario de cada examen (`ON DELETE CASCADE`) |
| `notes` | apuntes con etiquetas, lenguaje y marca de código |
| `events` | eventos del calendario (tarea, examen, entrega, estudio, otro) |
| `schedule` | clases del horario semanal |
| `study_sessions` | sesiones de estudio registradas |

Todas las relaciones usan claves foráneas con `PRAGMA foreign_keys = ON`; las escrituras van con **consultas preparadas**.

---

## Seguridad y modelo de uso

- Todas las escrituras son `POST` con **token CSRF** de sesión.
- Consultas siempre preparadas (sin concatenar SQL) y escape de salida con `htmlspecialchars` en cada dato mostrado.
- La app escucha solo en `127.0.0.1`, dentro de la ventana de Electron.
- Es **monousuario local**: no hay login porque el acceso ya está limitado al equipo del usuario. Si se expone en red, habría que añadir autenticación.

---

## Datos de demostración

La primera vez se crean 6 módulos de 2º de DAW, 12 tareas, 4 exámenes con 16 temas, 6 apuntes, 10 clases, 4 eventos y 8 sesiones de estudio. Se pueden borrar desde **Configuración → Borrar todos los datos** o volver a generar con **Reiniciar datos de demo**.

---

## Roadmap

- [ ] Login opcional con contraseña hasheada si se despliega fuera de un equipo personal
- [ ] Adjuntos en apuntes (PDF, imágenes)
- [ ] Repaso espaciado con tarjetas
- [ ] Migración de SQLite a MySQL/MariaDB para la versión web (PDO ya está abstraído)
- [ ] Tests automatizados del controlador de acciones

---

## Notas

- El icono (`assets/icon.ico`, `assets/icon.png`) es un recurso generado; puedes sustituirlo y volver a ejecutar `instalar.bat`.
- `dist\`, `backups\`, `desktop\node_modules\`, `tools\php\` y las bases de datos **no se versionan** (ver `.gitignore`): se reconstruyen con `instalar.bat`.
- El instalador está pensado para equipos donde **GitHub está bloqueado**: usa el mirror `npmmirror.com` para Electron y `rcedit` desde `node_modules`.

## Licencia

Uso personal / educativo. Sin licencia explícita por ahora: si vas a reutilizarlo, abre un issue.
