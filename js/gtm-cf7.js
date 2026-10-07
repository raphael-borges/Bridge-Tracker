// ficheiro: js/gtm-cf7.js

(function () {
    function initCF7Listener() {
        document.addEventListener('wpcf7mailsent', function (event) {
            var inputs = (event.detail && event.detail.inputs) ? event.detail.inputs : [];
            var rawEmail = '';
            var rawPhone = '';

            inputs.forEach(function (input) {
                var name = (input.name || '').toLowerCase();
                var val = input.value || '';
                if (!val) return;

                if (!rawEmail && (name.indexOf('email') !== -1 || name.indexOf('mail') !== -1)) {
                    rawEmail = val;
                    return;
                }
                if (!rawPhone && (
                    name.indexOf('tel') !== -1 ||
                    name.indexOf('phone') !== -1 ||
                    name.indexOf('celular') !== -1 ||
                    name.indexOf('whatsapp') !== -1
                )) {
                    rawPhone = val;
                    return;
                }
            });

            var formId = (event.detail && event.detail.contactFormId) ? event.detail.contactFormId : 'unknown';

            if (typeof bridgeBuildEventData === 'function') {
                bridgeBuildEventData({
                    email: rawEmail,
                    phone: rawPhone,
                    form_name: 'Contact Form 7',
                    form_id: formId
                }).catch(function (err) {
                    console.error('Bridge Tracker: Erro ao registrar evento do CF7.', err);
                });

                // Marca que o AJAX tratou o envio para o fallback server-side
                // (modulo-cf7-fallback.php) não disparar um evento duplicado
                // quando a próxima página carregar.
                try {
                    sessionStorage.setItem('bridge_cf7_ajax_ok', String(Date.now()));
                } catch (e) { /* sessionStorage indisponível */ }
            } else {
                console.warn('Bridge Tracker: A função bridgeBuildEventData não foi encontrada no escopo global.');
            }
        }, false);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initCF7Listener);
    } else {
        initCF7Listener();
    }
})();