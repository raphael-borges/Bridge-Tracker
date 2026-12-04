// ficheiro: js/gtm-wpforms.js
// v1.2.1 — Extração de campos tolerante para WPForms (nomes/ids/classes)

(function () {
    function extractContact(form) {
        var rawEmail = '';
        var rawPhone = '';

        form.querySelectorAll('input, textarea, select').forEach(function (field) {
            var type = (field.type || '').toLowerCase();
            var name = (field.name || '').toLowerCase();
            var id = (field.id || '').toLowerCase();
            var cls = (field.className || '').toLowerCase();
            var val = field.value || '';
            if (!val) return;

            var haystack = name + ' ' + id + ' ' + cls;

            // E-mail: type=email OU nome/id/classe contendo email/mail
            if (!rawEmail && (
                type === 'email' ||
                /email|mail/.test(haystack) ||
                (field.classList && field.classList.contains('wpforms-field-email'))
            )) {
                if (val.indexOf('@') !== -1) {
                    rawEmail = val;
                    return;
                }
            }

            // Telefone: type=tel OU nome/id/classe contendo phone/tel/celular/whatsapp/fone
            if (!rawPhone && (
                type === 'tel' ||
                /phone|tel|celular|whatsapp|fone/.test(haystack) ||
                (field.classList && field.classList.contains('wpforms-field-phone'))
            )) {
                rawPhone = val;
                return;
            }
        });

        return { email: rawEmail, phone: rawPhone };
    }

    function handle(event) {
        var form = event.detail && event.detail.form;
        if (!form || form.tagName !== 'FORM') {
            console.warn('Bridge Tracker: evento WPForms sem referência de form.', event.detail);
            return;
        }

        var formId = form.getAttribute('data-formid') ||
            form.getAttribute('data-form-id') ||
            form.getAttribute('id') ||
            '';

        var formName = form.getAttribute('data-form-name') ||
            (document.title ? document.title + ' (WPForms)' : 'WPForms');

        var data = extractContact(form);

        if (typeof window.bridgeBuildEventData !== 'function') {
            console.warn('Bridge Tracker: bridgeBuildEventData indisponível ao processar WPForms.');
            return;
        }

        window.bridgeBuildEventData({
            email: data.email,
            phone: data.phone,
            form_name: formName,
            form_id: formId
        }).catch(function (err) {
            console.error('Bridge Tracker: erro ao registrar evento do WPForms.', err);
        });
    }

    // Escuta o evento normalizado disparado pela ponte em modulo-gtm.php
    document.addEventListener('wpformsAjaxSubmitSuccess_native', handle, false);
})();