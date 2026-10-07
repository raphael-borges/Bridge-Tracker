// ficheiro: js/gtm-wpforms.js

document.addEventListener('wpformsAjaxSubmitSuccess_native', function (event) {
    var form = event.detail.form;

    var formId = form.getAttribute('data-formid') || form.getAttribute('id') || '';

    var rawEmail = '';
    var rawPhone = '';

    form.querySelectorAll('input, textarea, select').forEach(function (field) {
        var type = (field.type || '').toLowerCase();
        var name = (field.name || '').toLowerCase();
        var val = field.value || '';
        if (!val) return;

        if (!rawEmail && (type === 'email' || name.indexOf('email') !== -1)) {
            rawEmail = val;
            return;
        }
        if (!rawPhone && (
            type === 'tel' ||
            name.indexOf('phone') !== -1 ||
            name.indexOf('tel') !== -1
        )) {
            rawPhone = val;
            return;
        }
    });

    bridgeBuildEventData({
        email: rawEmail,
        phone: rawPhone,
        form_name: 'WPForms',
        form_id: formId
    });
});