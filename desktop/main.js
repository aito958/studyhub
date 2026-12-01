'use strict';

/*
 * StudyHub - contenedor de escritorio.
 *
 * Arranca el servidor embebido de PHP en 127.0.0.1:8765 sirviendo la app PHP
 * (resources\app en el paquete, app\ en desarrollo), abre la ventana y se
 * asegura de matar el proceso de PHP al cerrar.
 */

const { app, BrowserWindow, Menu, shell, dialog } = require('electron');
const { spawn, spawnSync } = require('child_process');
const net = require('net');
const path = require('path');
const fs = require('fs');

const HOST = '127.0.0.1';
const PORT = 8765;
const START_TIMEOUT_MS = 30000;

const isPackaged = app.isPackaged;
const RESOURCES = isPackaged ? process.resourcesPath : path.resolve(__dirname, '..');
const WEB_ROOT = path.join(RESOURCES, 'app');
const PHP_ROOT = isPackaged ? path.join(RESOURCES, 'php') : path.join(RESOURCES, 'tools', 'php');
const PHP_EXE = path.join(PHP_ROOT, 'php.exe');
const PHP_INI = path.join(PHP_ROOT, 'php.ini');
const DATA_DIR = path.join(WEB_ROOT, 'data');
const DB_FILE = path.join(DATA_DIR, 'studyhub.sqlite');
const ROUTER = path.join(WEB_ROOT, 'router.php');

let phpProcess = null;
let stopping = false;
let mainWindow = null;
let quitting = false;

function logFile() {
  try {
    const dir = app.getPath('userData');
    fs.mkdirSync(dir, { recursive: true });
    return path.join(dir, 'studyhub-electron.log');
  } catch (_) {
    return path.join(DATA_DIR, 'studyhub-electron.log');
  }
}

function log(message) {
  const line = `[${new Date().toISOString()}] ${message}`;
  try {
    fs.appendFileSync(logFile(), line + '\r\n');
  } catch (_) {
    /* el log nunca debe romper la app */
  }
  if (!isPackaged) console.log(line);
}

function tailLog(lines = 25) {
  try {
    const raw = fs.readFileSync(logFile(), 'utf8').split(/\r?\n/).filter(Boolean);
    return raw.slice(-lines).join('\n');
  } catch (_) {
    return '(sin log)';
  }
}

function ensureRuntime() {
  const problems = [];

  if (!fs.existsSync(PHP_EXE)) {
    problems.push(`No se encuentra el intérprete de PHP:\n  ${PHP_EXE}`);
  }
  if (!fs.existsSync(path.join(WEB_ROOT, 'index.php'))) {
    problems.push(`No se encuentra la app PHP (index.php) en:\n  ${WEB_ROOT}`);
  }

  // Este es el motivo del error "Invalid file descriptor to ICU data received":
  // el exe de Electron debe ir acompañado de todo su paquete.
  const icu = path.join(path.dirname(process.execPath), 'icudtl.dat');
  if (!fs.existsSync(icu)) {
    problems.push(
      'Falta icudtl.dat junto a StudyHub.exe. El paquete Electron está incompleto ' +
        '(debe copiarse entero: icudtl.dat, resources.pak, *.dll, locales\\ ...).\n' +
        `  Esperado en: ${icu}`
    );
  }

  return problems;
}

function startPhp() {
  try {
    fs.mkdirSync(DATA_DIR, { recursive: true });
  } catch (err) {
    log(`No se pudo crear el directorio de datos ${DATA_DIR}: ${err.message}`);
  }

  const args = [];
  if (fs.existsSync(PHP_INI)) args.push('-c', PHP_INI);
  args.push('-S', `${HOST}:${PORT}`, '-t', WEB_ROOT);
  if (fs.existsSync(ROUTER)) args.push(ROUTER);

  const env = Object.assign({}, process.env, {
    STUDYHUB_DATA_DIR: DATA_DIR,
    STUDYHUB_DB: DB_FILE,
    STUDYHUB_DESKTOP: '1'
  });

  log(`Iniciando PHP: ${PHP_EXE} ${args.join(' ')}`);
  phpProcess = spawn(PHP_EXE, args, {
    cwd: WEB_ROOT,
    env,
    windowsHide: true,
    stdio: ['ignore', 'pipe', 'pipe']
  });

  phpProcess.stdout.on('data', (d) => log(`[php] ${String(d).trimEnd()}`));
  phpProcess.stderr.on('data', (d) => log(`[php] ${String(d).trimEnd()}`));

  phpProcess.on('error', (err) => {
    log(`Error al lanzar PHP: ${err.message}`);
  });

  phpProcess.on('exit', (code, signal) => {
    log(`PHP terminó (code=${code}, signal=${signal})`);
    phpProcess = null;
    if (stopping || quitting) return;
    dialog.showErrorBox(
      'StudyHub',
      `El servidor PHP se ha detenido inesperadamente (código ${code}).\n\nÚltimas líneas del registro:\n${tailLog()}`
    );
    quitApp();
  });
}

function portIsOpen() {
  return new Promise((resolve) => {
    const socket = net.connect({ host: HOST, port: PORT });
    const done = (value) => {
      socket.destroy();
      resolve(value);
    };
    socket.setTimeout(1000);
    socket.once('connect', () => done(true));
    socket.once('timeout', () => done(false));
    socket.once('error', () => done(false));
  });
}

async function waitForPort(timeoutMs) {
  const deadline = Date.now() + timeoutMs;
  while (Date.now() < deadline) {
    if (await portIsOpen()) return true;
    if (!phpProcess && !stopping) return false;
    await new Promise((r) => setTimeout(r, 250));
  }
  return false;
}

function stopPhp() {
  if (!phpProcess || !phpProcess.pid) return;
  stopping = true;
  const pid = phpProcess.pid;
  log(`Deteniendo PHP (pid ${pid})`);
  try {
    // /T mata también cualquier hijo que haya lanzado PHP.
    spawnSync('taskkill', ['/PID', String(pid), '/T', '/F'], { windowsHide: true });
  } catch (err) {
    log(`taskkill falló: ${err.message}`);
    try {
      phpProcess.kill('SIGKILL');
    } catch (_) {
      /* nada más que hacer */
    }
  }
  phpProcess = null;
}

function createWindow() {
  mainWindow = new BrowserWindow({
    width: 1280,
    height: 860,
    minWidth: 960,
    minHeight: 640,
    show: false,
    backgroundColor: '#ffffff',
    autoHideMenuBar: true,
    title: 'StudyHub',
    icon: path.join(path.dirname(process.execPath), 'resources', 'icon.png'),
    webPreferences: {
      contextIsolation: true,
      nodeIntegration: false,
      spellcheck: true
    }
  });

  mainWindow.once('ready-to-show', () => mainWindow.show());
  mainWindow.on('closed', () => {
    mainWindow = null;
  });

  // Enlaces externos, en el navegador del sistema.
  mainWindow.webContents.setWindowOpenHandler(({ url }) => {
    if (/^https?:/i.test(url) && !url.includes(`${HOST}:${PORT}`)) {
      shell.openExternal(url);
      return { action: 'deny' };
    }
    return { action: 'allow' };
  });

  mainWindow.loadURL(`http://${HOST}:${PORT}/`);
}

function quitApp() {
  quitting = true;
  stopPhp();
  app.quit();
}

const gotLock = app.requestSingleInstanceLock();
if (!gotLock) {
  app.quit();
} else {
  app.on('second-instance', () => {
    if (mainWindow) {
      if (mainWindow.isMinimized()) mainWindow.restore();
      mainWindow.focus();
    }
  });

  app.whenReady().then(async () => {
    Menu.setApplicationMenu(null);
    app.setAppUserModelId('com.studyhub.desktop');

    const problems = ensureRuntime();
    if (problems.length) {
      log(`Runtime incompleto:\n${problems.join('\n')}`);
      dialog.showErrorBox('StudyHub - instalación incompleta', problems.join('\n\n'));
      quitApp();
      return;
    }

    if (await portIsOpen()) {
      const answer = dialog.showMessageBoxSync({
        type: 'warning',
        title: 'StudyHub',
        message: `El puerto ${PORT} ya está ocupado.`,
        detail:
          'Puede que StudyHub ya esté abierto. Si no es así, cierra el proceso que usa ese puerto y vuelve a intentarlo.',
        buttons: ['Cerrar', 'Abrir de todos modos'],
        defaultId: 0,
        cancelId: 0
      });
      if (answer === 0) {
        quitApp();
        return;
      }
    } else {
      startPhp();
    }

    const ready = await waitForPort(START_TIMEOUT_MS);
    if (!ready) {
      dialog.showErrorBox(
        'StudyHub',
        `El servidor PHP no respondió en http://${HOST}:${PORT}/.\n\nÚltimas líneas del registro:\n${tailLog()}`
      );
      quitApp();
      return;
    }

    createWindow();
  });

  app.on('window-all-closed', () => quitApp());
  app.on('before-quit', () => {
    quitting = true;
    stopPhp();
  });
  app.on('will-quit', () => stopPhp());
  process.on('exit', () => stopPhp());
  process.on('SIGINT', () => quitApp());
  process.on('SIGTERM', () => quitApp());
}
