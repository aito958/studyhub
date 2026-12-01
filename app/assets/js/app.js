/* ==========================================================================
   StudyHub - JavaScript del cliente
   ========================================================================== */
(function () {
    'use strict';

    /* ---------------------------------------------------------------- utilidades */

    function $(sel, root) { return (root || document).querySelector(sel); }
    function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

    window.shToast = function (message, type) {
        var wrap = $('.toasts');
        if (!wrap) {
            wrap = document.createElement('div');
            wrap.className = 'toasts';
            document.body.appendChild(wrap);
        }
        var el = document.createElement('div');
        el.className = 'toast ' + (type || 'ok');
        el.textContent = message;
        wrap.appendChild(el);
        setTimeout(function () {
            el.classList.add('hide');
            setTimeout(function () { el.remove(); }, 260);
        }, 3200);
    };

    /* --------------------------------------------------------------- sidebar */

    var body = document.body;
    var stored = null;
    try { stored = localStorage.getItem('sh-collapsed'); } catch (e) {}
    if (stored === '1') { body.classList.add('sidebar-collapsed'); }
    if (stored === '0') { body.classList.remove('sidebar-collapsed'); }

    var collapseBtn = $('#collapseBtn');
    if (collapseBtn) {
        collapseBtn.addEventListener('click', function () {
            body.classList.toggle('sidebar-collapsed');
            try {
                localStorage.setItem('sh-collapsed', body.classList.contains('sidebar-collapsed') ? '1' : '0');
            } catch (e) {}
        });
    }

    /* --------------------------------------------------------------- tema */

    window.setTheme = function (theme) {
        document.documentElement.dataset.theme = theme;
        try { localStorage.setItem('sh-theme', theme); } catch (e) {}
        $$('[data-theme-choice]').forEach(function (b) {
            b.classList.toggle('active', b.dataset.themeChoice === theme);
        });
        var hidden = $('input[name="theme"]');
        if (hidden && theme) { hidden.value = theme; }
    };

    $$('[data-theme-choice]').forEach(function (btn) {
        btn.addEventListener('click', function () { window.setTheme(btn.dataset.themeChoice); });
    });

    /* --------------------------------------------------------------- notificaciones */

    var notifBtn = $('#notifBtn');
    var notifPanel = $('#notifPanel');
    if (notifBtn && notifPanel) {
        notifBtn.addEventListener('click', function (ev) {
            ev.stopPropagation();
            notifPanel.classList.toggle('open');
        });
        document.addEventListener('click', function (ev) {
            if (!notifPanel.contains(ev.target)) { notifPanel.classList.remove('open'); }
        });
    }

    /* --------------------------------------------------------------- modales */

    window.openModal = function (id) {
        var dlg = document.getElementById(id);
        if (!dlg) { return; }
        if (typeof dlg.showModal === 'function') { dlg.showModal(); } else { dlg.setAttribute('open', ''); }
        var first = dlg.querySelector('input:not([type=hidden]), select, textarea');
        if (first) { setTimeout(function () { first.focus(); }, 60); }
    };

    window.closeModal = function (id) {
        var dlg = document.getElementById(id);
        if (!dlg) { return; }
        if (typeof dlg.close === 'function') { dlg.close(); } else { dlg.removeAttribute('open'); }
    };

    $$('dialog.modal').forEach(function (dlg) {
        dlg.addEventListener('click', function (ev) {
            // Cerrar al pulsar fuera de la caja.
            var box = dlg.getBoundingClientRect();
            var inside = ev.clientX >= box.left && ev.clientX <= box.right && ev.clientY >= box.top && ev.clientY <= box.bottom;
            if (!inside) { dlg.close(); }
        });
        $$('[data-close]', dlg).forEach(function (b) {
            b.addEventListener('click', function () { dlg.close(); });
        });
    });

    /** Rellena un formulario a partir de un objeto. */
    window.fillForm = function (form, data) {
        if (!form) { return; }
        Object.keys(data || {}).forEach(function (k) {
            var field = form.elements[k];
            if (!field) { return; }
            if (field.type === 'checkbox') { field.checked = !!data[k]; }
            else { field.value = data[k] === null || data[k] === undefined ? '' : data[k]; }
        });
    };

    /* --------------------------------------------------------------- confirmaciones */

    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        if (form.matches('[data-confirm]')) {
            if (!window.confirm(form.dataset.confirm)) { ev.preventDefault(); }
        }
    });

    $$('a[data-confirm]').forEach(function (a) {
        a.addEventListener('click', function (ev) {
            if (!window.confirm(a.dataset.confirm)) { ev.preventDefault(); }
        });
    });

    /* --------------------------------------------------------------- toasts iniciales */

    $$('[data-flash] .toast').forEach(function (t) {
        setTimeout(function () {
            t.classList.add('hide');
            setTimeout(function () { if (t.parentNode) { t.parentNode.remove(); } }, 260);
        }, 3600);
    });

    /* --------------------------------------------------------------- kanban */

    var dragged = null;

    $$('.kanban-card').forEach(function (card) {
        card.addEventListener('dragstart', function (ev) {
            dragged = card;
            card.classList.add('dragging');
            ev.dataTransfer.effectAllowed = 'move';
            try { ev.dataTransfer.setData('text/plain', card.dataset.taskId); } catch (e) {}
        });
        card.addEventListener('dragend', function () {
            card.classList.remove('dragging');
            dragged = null;
        });
    });

    $$('.kanban-col').forEach(function (col) {
        col.addEventListener('dragover', function (ev) {
            ev.preventDefault();
            col.classList.add('drag-over');
        });
        col.addEventListener('dragleave', function () { col.classList.remove('drag-over'); });
        col.addEventListener('drop', function (ev) {
            ev.preventDefault();
            col.classList.remove('drag-over');
            if (!dragged) { return; }
            var status = col.dataset.status;
            var id = dragged.dataset.taskId;
            var list = col.querySelector('.kanban-list');
            if (!list || !status || !id) { return; }
            list.appendChild(dragged);
            updateKanbanCounts();

            var data = new FormData();
            data.append('action', 'task_status');
            data.append('ajax', '1');
            data.append('task_id', id);
            data.append('status', status);
            data.append('page', 'tasks');
            data.append('csrf', window.SH_CSRF || ($('input[name="csrf"]') ? $('input[name="csrf"]').value : ''));

            fetch('index.php?p=tasks', { method: 'POST', body: data, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res.ok) { throw new Error(res.error || 'Error'); }
                    window.shToast('Estado actualizado a "' + status.replace('_', ' ') + '"');
                })
                .catch(function () {
                    window.shToast('No se pudo guardar el cambio', 'err');
                    setTimeout(function () { location.reload(); }, 900);
                });
        });
    });

    function updateKanbanCounts() {
        $$('.kanban-col').forEach(function (col) {
            var c = col.querySelectorAll('.kanban-card').length;
            var badge = col.querySelector('.count');
            if (badge) { badge.textContent = c; }
        });
    }

    /* --------------------------------------------------------------- pomodoro */

    var timer = $('#timerCard');
    if (timer) {
        var cfg = {
            focus: parseInt(timer.dataset.focus, 10) || 25,
            brk: parseInt(timer.dataset.brk, 10) || 5,
            long: parseInt(timer.dataset.long, 10) || 15,
            rounds: parseInt(timer.dataset.rounds, 10) || 4
        };
        var phase = 'focus';
        var remaining = cfg.focus * 60;
        var total = remaining;
        var tick = null;
        var round = 0;

        var timeEl = $('#timerTime');
        var phaseEl = $('#timerPhase');
        var ring = $('#timerRing');
        var startBtn = $('#timerStart');
        var resetBtn = $('#timerReset');
        var subjectSel = $('#timerSubject');
        var CIRC = 2 * Math.PI * 108;

        function paint() {
            var m = Math.floor(remaining / 60);
            var s = remaining % 60;
            timeEl.textContent = (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
            phaseEl.textContent = phase === 'focus' ? 'Enfocado' : (phase === 'long' ? 'Descanso largo' : 'Descanso');
            if (ring) {
                var pct = total > 0 ? remaining / total : 0;
                ring.style.strokeDasharray = CIRC;
                ring.style.strokeDashoffset = String(CIRC * (1 - pct));
                ring.style.stroke = phase === 'focus' ? 'var(--accent)' : 'var(--green)';
            }
            document.title = (remaining !== total || tick ? timeEl.textContent + ' · ' : '') + 'StudyHub';
            if (startBtn) {
                startBtn.innerHTML = tick
                    ? '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="7" y="4" width="4" height="16" rx="1"/><rect x="13" y="4" width="4" height="16" rx="1"/></svg> Pausar'
                    : '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M7 4l13 8-13 8z"/></svg> Iniciar';
            }
        }

        function stop() {
            if (tick) { clearInterval(tick); tick = null; }
        }

        function switchPhase(next) {
            phase = next;
            total = (next === 'focus' ? cfg.focus : next === 'long' ? cfg.long : cfg.brk) * 60;
            remaining = total;
            paint();
        }

        function complete() {
            stop();
            if (phase === 'focus') {
                round += 1;
                registerSession(cfg.focus);
                var next = (round % cfg.rounds === 0) ? 'long' : 'brk';
                switchPhase(next);
                window.shToast('Sesion completada. Descanso de ' + (next === 'long' ? cfg.long : cfg.brk) + ' min', 'ok');
            } else {
                switchPhase('focus');
                window.shToast('Descanso terminado. A por otra sesion.', 'ok');
            }
        }

        function registerSession(minutes) {
            var data = new FormData();
            data.append('action', 'session_add');
            data.append('ajax', '1');
            data.append('minutes', String(minutes));
            if (subjectSel && subjectSel.value) { data.append('subject_id', subjectSel.value); }
            data.append('page', 'focus');
            data.append('csrf', document.querySelector('input[name="csrf"]') ? document.querySelector('input[name="csrf"]').value : '');
            fetch('index.php?p=focus', { method: 'POST', body: data, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res.ok) { throw new Error(res.error || 'Error'); }
                    var list = $('#sessionList');
                    if (list) {
                        var row = document.createElement('div');
                        row.className = 'session-item';
                        row.innerHTML = '<span class="subject-dot" style="background:var(--accent)"></span>' +
                            '<span>' + res.subject + '</span>' +
                            '<span class="muted small">' + res.time + '</span>' +
                            '<span class="m">' + res.human + '</span>';
                        list.insertBefore(row, list.firstChild);
                    }
                    var todayEl = $('#todayTotal');
                    if (todayEl) { todayEl.textContent = res.today; }
                })
                .catch(function () { window.shToast('No se pudo registrar la sesion', 'err'); });
        }

        if (startBtn) {
            startBtn.addEventListener('click', function () {
                if (tick) { stop(); paint(); return; }
                tick = setInterval(function () {
                    remaining -= 1;
                    if (remaining <= 0) { remaining = 0; paint(); complete(); return; }
                    paint();
                }, 1000);
                paint();
            });
        }

        if (resetBtn) {
            resetBtn.addEventListener('click', function () {
                stop();
                switchPhase('focus');
                window.shToast('Temporizador reiniciado');
            });
        }

        $$('[data-phase]').forEach(function (b) {
            b.addEventListener('click', function () {
                stop();
                switchPhase(b.dataset.phase);
            });
        });

        paint();
    }

    /* --------------------------------------------------------------- resaltado de codigo */

    function escapeHtml(s) {
        return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function highlight(code, lang) {
        var out = escapeHtml(code);
        var kw = {
            php: /\b(function|return|if|else|elseif|foreach|for|while|class|new|echo|require|include|public|private|protected|static|const|try|catch|throw|extends|implements|namespace|use|null|true|false|array|as|match|fn)\b/g,
            javascript: /\b(function|return|if|else|for|while|const|let|var|class|new|await|async|try|catch|throw|null|undefined|true|false|import|export|from|of|in|typeof)\b/g,
            css: /\b(display|grid|flex|color|background|margin|padding|border|font|width|height|position|top|left|right|bottom|transform|transition|gap)\b/g,
            sql: /\b(SELECT|FROM|WHERE|INSERT|INTO|VALUES|UPDATE|SET|DELETE|JOIN|LEFT|RIGHT|ON|GROUP|BY|ORDER|LIMIT|CREATE|TABLE|PRIMARY|KEY|FOREIGN|REFERENCES|NOT|NULL)\b/g
        };
        var pattern = kw[lang] || kw.php;
        // textos y comentarios primero (marcadores para no tocarlos despues)
        out = out.replace(/(\/\/[^\n]*|#[^\n]*|\/\*[\s\S]*?\*\/)/g, '<span class="tok-com">$1</span>');
        out = out.replace(/(&quot;|&#039;|'|")([^'"\n]*?)\1/g, function (m) { return '<span class="tok-str">' + m + '</span>'; });
        out = out.replace(/\b(\d+(?:\.\d+)?)\b/g, '<span class="tok-num">$1</span>');
        out = out.replace(/(?<!tok-)(\b[a-zA-Z_$][\w$]*\b)(?=\s*\()/g, '<span class="tok-fn">$1</span>');
        out = out.replace(pattern, '<span class="tok-kw">$&</span>');
        return out;
    }

    $$('.code-view[data-lang], code[data-lang]').forEach(function (el) {
        var raw = el.textContent;
        el.innerHTML = highlight(raw, el.dataset.lang || 'php');
    });

    $$('[data-highlight]').forEach(function (el) {
        el.innerHTML = highlight(el.textContent, el.dataset.highlight);
    });

    /* --------------------------------------------------------------- apuntes: vista/edicion */

    $$('[data-toggle-note]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var target = document.getElementById(btn.dataset.toggleNote);
            if (target) { target.hidden = !target.hidden; }
        });
    });

    /* --------------------------------------------------------------- filtros de tareas */

    var filterForm = $('#taskFilters');
    if (filterForm) {
        $$('select, input[type=search]', filterForm).forEach(function (f) {
            f.addEventListener('change', function () { filterForm.requestSubmit ? filterForm.requestSubmit() : filterForm.submit(); });
        });
    }

    /* --------------------------------------------------------------- atajos */

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') {
            $$('dialog.modal[open]').forEach(function (d) { d.close(); });
            if (notifPanel) { notifPanel.classList.remove('open'); }
        }
        // "/" enfoca el buscador
        if (ev.key === '/' && !/input|textarea|select/i.test(document.activeElement.tagName)) {
            var search = $('.topbar-search input');
            if (search) { ev.preventDefault(); search.focus(); }
        }
    });

    /* --------------------------------------------------------------- exposicion para inline scripts */

    window.SH = { toast: window.shToast, openModal: window.openModal, closeModal: window.closeModal, fillForm: window.fillForm };
})();
