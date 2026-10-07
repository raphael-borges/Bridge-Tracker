// ficheiro: js/gtm-elementor.js

document.addEventListener('elementorSubmitSuccess_native', function (event) {
    var form = event.detail.form;

    var formName = form.getAttribute('name') ||
        form.getAttribute('data-form-name') ||
        'Elementor Form';

    var formId = form.getAttribute('data-id') ||
        form.getAttribute('data-form-id') ||
        form.getAttribute('id') ||
        '';

    var rawEmail = '';
    var rawPhone = '';

    // Itera por TODOS os campos e busca por tipo OU nome/id
    form.querySelectorAll('input, textarea, select').forEach(function (field) {
        var type = (field.type || '').toLowerCase();
        var name = (field.name || '').toLowerCase();
        var id = (field.id || '').toLowerCase();
        var val = field.value || '';
        if (!val) return;

        // E-mail
        if (!rawEmail && (
            type === 'email' ||
            name.indexOf('email') !== -1 || name.indexOf('mail') !== -1 ||
            id.indexOf('email') !== -1
        )) {
            rawEmail = val;
            return;
        }

        // Telefone
        if (!rawPhone && (
            type === 'tel' ||
            name.indexOf('tel') !== -1 ||
            name.indexOf('phone') !== -1 ||
            name.indexOf('celular') !== -1 ||
            name.indexOf('whatsapp') !== -1 ||
            id.indexOf('tel') !== -1 ||
            id.indexOf('phone') !== -1
        )) {
            rawPhone = val;
            return;
        }
    });

    bridgeBuildEventData({
        email: rawEmail,
        phone: rawPhone,
        form_name: formName,
        form_id: formId
    });
});