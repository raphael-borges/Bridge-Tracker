// Exemplo: rastrear um formulário que não é coberto pelas integrações prontas.
// Troque o seletor e o evento conforme o seu caso.

document.addEventListener('submit', function (event) {
    var form = event.target.closest('#meu-formulario');
    if (!form) return;

    var contato = BridgeTracker.extractFromForm(form);

    bridgeBuildEventData({
        email: contato.email,
        phone: contato.phone,
        form_name: 'Meu formulário',
        form_id: form.id,
        form: form // reaproveita o event_id do campo oculto (deduplicação com a CAPI)
    });
});

// Exemplo: evento disparado por outro script (popup, chat, quiz...)
// document.addEventListener('meuLeadCustom', function (e) {
//     bridgeBuildEventData({
//         email: e.detail.email,
//         phone: e.detail.phone,
//         form_name: 'Popup',
//         form_id: 'popup-1'
//     });
// });
