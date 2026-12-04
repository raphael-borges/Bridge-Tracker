/* Bridge Tracker — painel */
(function () {
    'use strict';

    var cfg = window.bridgeAdmin || {};
    var form = document.getElementById('bt-form');
    if (!form) return;

    document.documentElement.classList.add('js');
    document.body.classList.add('js');

    var $$ = function (sel, root) {
        return Array.prototype.slice.call((root || document).querySelectorAll(sel));
    };

    /* ---------- Abas (só visual: tudo continua no mesmo form) ---------- */
    var tabs = $$('.bt-tabs .nav-tab');
    var panels = $$('.bt-panel');
    var editor = null;

    function showTab(id) {
        if (!panels.some(function (p) { return p.dataset.panel === id; })) id = 'overview';
        tabs.forEach(function (t) { t.classList.toggle('nav-tab-active', t.dataset.tab === id); });
        panels.forEach(function (p) { p.classList.toggle('is-active', p.dataset.panel === id); });
        try { localStorage.setItem('bridgeTrackerTab', id); } catch (e) {}
        if (history.replaceState) history.replaceState(null, '', '#' + id);
        if (id === 'custom' && editor) editor.codemirror.refresh();
    }

    document.addEventListener('click', function (e) {
        var link = e.target.closest('[data-tab], [data-goto]');
        if (!link) return;
        e.preventDefault();
        showTab(link.dataset.tab || link.dataset.goto);
        window.scrollTo(0, 0);
    });

    var initial = (location.hash || '').slice(1);
    if (!initial) { try { initial = localStorage.getItem('bridgeTrackerTab'); } catch (e) {} }
    showTab(initial || 'overview');
    window.addEventListener('hashchange', function () { showTab(location.hash.slice(1)); });

    // Campo inválido numa aba oculta: abre a aba para o navegador mostrar o erro
    form.addEventListener('invalid', function (e) {
        var panel = e.target.closest('.bt-panel');
        if (panel && !panel.classList.contains('is-active')) showTab(panel.dataset.panel);
    }, true);

    /* ---------- Campos dependentes ---------- */
    $$('[data-controls]').forEach(function (input) {
        var target = document.getElementById(input.dataset.controls);
        var sync = function () { if (target) target.hidden = !input.checked; };
        input.addEventListener('change', sync);
        sync();
    });

    function activeForms() {
        return $$('input[name="bridge_active_forms[]"]:checked').map(function (i) { return i.value; });
    }

    function syncConditionalNotices() {
        var forms = activeForms();
        $$('[data-show-when]').forEach(function (el) {
            var rule = el.dataset.showWhen;
            var show = rule.charAt(0) === '!'
                ? forms.indexOf(rule.slice(1)) === -1
                : rule.split('+').every(function (k) { return forms.indexOf(k) !== -1; });
            el.hidden = !show;
        });
    }
    form.addEventListener('change', syncConditionalNotices);
    syncConditionalNotices();

    /* ---------- Mostrar/ocultar segredos ---------- */
    $$('.bt-reveal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.getAttribute('aria-controls'));
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.textContent = show ? 'Ocultar' : 'Mostrar';
        });
    });

    /* ---------- IDs em maiúsculas ---------- */
    ['gtm_container_id', 'ga_measurement_id', 'fb_test_event_code'].forEach(function (id) {
        var el = document.getElementById(id);
        if (el) el.addEventListener('blur', function () { el.value = el.value.trim().toUpperCase(); });
    });

    /* ---------- Editor de código ---------- */
    var textarea = document.getElementById('gtm_custom_js_code');
    function initEditor() {
        if (!textarea || !cfg.editor || !window.wp || !wp.codeEditor || textarea.readOnly) return;
        editor = wp.codeEditor.initialize(textarea, cfg.editor);
        editor.codemirror.on('change', function () {
            editor.codemirror.save();
            markDirty();
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initEditor);
    else initEditor();

    var insertBtn = document.getElementById('bt-insert-template');
    if (insertBtn && textarea) {
        insertBtn.addEventListener('click', function () {
            var current = editor ? editor.codemirror.getValue() : textarea.value;
            if (current.trim() && !confirm('Substituir o código atual pelo exemplo? (só é salvo ao clicar em Salvar alterações)')) return;
            if (editor) editor.codemirror.setValue(cfg.template || '');
            else textarea.value = cfg.template || '';
            markDirty();
        });
    }

    /* ---------- Alterações não salvas ---------- */
    var dirty = false;
    var dirtyLabel = document.querySelector('.bt-dirty');
    function markDirty() {
        dirty = true;
        if (dirtyLabel) dirtyLabel.hidden = false;
    }
    form.addEventListener('input', markDirty);
    form.addEventListener('change', markDirty);
    form.addEventListener('submit', function () { dirty = false; });
    window.addEventListener('beforeunload', function (e) {
        if (!dirty) return;
        e.preventDefault();
        e.returnValue = '';
    });

    /* ---------- AJAX: testes e limpeza de log ---------- */
    function post(action, data) {
        var body = new URLSearchParams(Object.assign({ action: action, nonce: cfg.nonce }, data || {}));
        return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (r) { return r.json(); });
    }

    $$('[data-test]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var box = btn.closest('.bt-diagnostic');
            var out = box.querySelector('.bt-test-result');
            var log = box.querySelector('.bt-log');

            if (dirty && !confirm('Há alterações não salvas. O teste usa as configurações salvas. Continuar mesmo assim?')) return;

            btn.disabled = true;
            out.className = 'bt-test-result';
            out.textContent = 'Enviando…';

            post(btn.dataset.test).then(function (res) {
                var d = res.data || {};
                out.className = 'bt-test-result ' + (res.success ? 'is-ok' : 'is-error');
                out.textContent = d.message || (res.success ? 'OK' : 'Falhou');
                if (d.log) log.textContent = d.log;
            }).catch(function () {
                out.className = 'bt-test-result is-error';
                out.textContent = 'Erro de rede. Tente novamente.';
            }).then(function () {
                btn.disabled = false;
            });
        });
    });

    $$('.bt-clear-log').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var box = btn.closest('.bt-diagnostic');
            post('bridge_clear_log', { option: btn.dataset.option }).then(function (res) {
                if (res.success) box.querySelector('.bt-log').textContent = 'Nenhum envio registrado ainda.';
            });
        });
    });
})();
