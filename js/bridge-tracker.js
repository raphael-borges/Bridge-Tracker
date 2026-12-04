/*!
 * Bridge Tracker — rastreio de formulários para GTM / Meta / GA4.
 * Arquivo único: helpers + integrações (genérico, CF7, WPForms, Elementor).
 * Cada integração só liga se estiver em window.bridge_settings.forms.
 */
(function (window, document) {
    'use strict';

    var settings = window.bridge_settings || {};
    var forms = settings.forms || [];
    var EVENT_FIELD = 'bridge_event_id';
    var INTEGRATION_FORM = '.wpcf7-form, .wpforms-form, .elementor-form';

    function isOn(key) {
        return forms.indexOf(key) !== -1;
    }

    function warn(msg, err) {
        if (window.console) console.warn('Bridge Tracker: ' + msg, err || '');
    }

    /* ============================================================
     * 1. NORMALIZAÇÃO
     * ============================================================ */
    function formatPhoneE164(rawPhone) {
        if (!rawPhone) return '';
        var raw = String(rawPhone).trim();
        var international = raw.charAt(0) === '+' || raw.indexOf('00') === 0; // já tem DDI
        var digits = raw.replace(/\D/g, '').replace(/^0+/, '');
        if (!digits) return '';
        var ddi = String(settings.default_ddi || '55').replace(/\D/g, '') || '55';
        if (!international && digits.length >= 10 && digits.length <= 11) return '+' + ddi + digits;
        return '+' + digits;
    }

    // Telefone pronto para hash (sem "+", como Google/Meta exigem)
    function phoneForHash(rawPhone) {
        return formatPhoneE164(rawPhone).replace(/^\+/, '');
    }

    function normalizeEmail(raw) {
        return raw ? String(raw).trim().toLowerCase() : '';
    }

    /* ============================================================
     * 2. SHA-256 (Web Crypto; fallback em JS puro para HTTP)
     * ============================================================ */
    function getSha256(str) {
        if (!str) return Promise.resolve('');
        if (window.crypto && crypto.subtle && typeof crypto.subtle.digest === 'function' && window.TextEncoder) {
            return crypto.subtle.digest('SHA-256', new TextEncoder().encode(str)).then(function (buf) {
                return Array.prototype.map.call(new Uint8Array(buf), function (b) {
                    return ('0' + b.toString(16)).slice(-2);
                }).join('');
            });
        }
        return Promise.resolve(sha256Fallback(str));
    }

    function sha256Fallback(input) {
        // Converte para bytes UTF-8 (o algoritmo abaixo só aceita caracteres de 1 byte)
        var ascii = unescape(encodeURIComponent(input));

        function rightRotate(value, amount) {
            return (value >>> amount) | (value << (32 - amount));
        }

        var maxWord = Math.pow(2, 32);
        var i, j, result = '';
        var words = [];
        var asciiLength = ascii.length * 8;
        var hash = [], k = [];
        var primeCounter = 0;
        var isComposite = {};

        for (var candidate = 2; primeCounter < 64; candidate++) {
            if (!isComposite[candidate]) {
                for (i = 0; i < 313; i += candidate) isComposite[i] = candidate;
                hash[primeCounter] = (Math.pow(candidate, 0.5) * maxWord) | 0;
                k[primeCounter++] = (Math.pow(candidate, 1 / 3) * maxWord) | 0;
            }
        }

        ascii += '\x80';
        while (ascii.length % 64 - 56) ascii += '\x00';
        for (i = 0; i < ascii.length; i++) {
            j = ascii.charCodeAt(i);
            words[i >> 2] |= j << ((3 - i) % 4) * 8;
        }
        words[words.length] = ((asciiLength / maxWord) | 0);
        words[words.length] = (asciiLength);

        for (j = 0; j < words.length;) {
            var w = words.slice(j, j += 16);
            var oldHash = hash;
            hash = hash.slice(0, 8);

            for (i = 0; i < 64; i++) {
                var w15 = w[i - 15], w2 = w[i - 2];
                var a = hash[0], e = hash[4];
                var temp1 = hash[7]
                    + (rightRotate(e, 6) ^ rightRotate(e, 11) ^ rightRotate(e, 25))
                    + ((e & hash[5]) ^ ((~e) & hash[6]))
                    + k[i]
                    + (w[i] = (i < 16) ? w[i] : (
                        w[i - 16]
                        + (rightRotate(w15, 7) ^ rightRotate(w15, 18) ^ (w15 >>> 3))
                        + w[i - 7]
                        + (rightRotate(w2, 17) ^ rightRotate(w2, 19) ^ (w2 >>> 10))
                    ) | 0);
                var temp2 = (rightRotate(a, 2) ^ rightRotate(a, 13) ^ rightRotate(a, 22))
                    + ((a & hash[1]) ^ (a & hash[2]) ^ (hash[1] & hash[2]));

                hash = [(temp1 + temp2) | 0].concat(hash);
                hash[4] = (hash[4] + temp1) | 0;
            }
            for (i = 0; i < 8; i++) hash[i] = (hash[i] + oldHash[i]) | 0;
        }

        for (i = 0; i < 8; i++) {
            for (j = 3; j + 1; j--) {
                var b = (hash[i] >> (j * 8)) & 255;
                result += ((b < 16) ? 0 : '') + b.toString(16);
            }
        }
        return result;
    }

    /* ============================================================
     * 3. EVENT ID (compartilhado entre navegador e servidor)
     * ------------------------------------------------------------
     * No submit, um campo oculto "bridge_event_id" é injetado no form.
     * O servidor (Meta CAPI) lê esse campo e usa o MESMO event_id do
     * dataLayer, permitindo à Meta deduplicar o Lead.
     * ============================================================ */
    function bridgeGenerateEventId(prefix) {
        return (prefix || 'evt') + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
    }

    function isIgnoredForm(form) {
        if (form.hasAttribute('data-bridge-ignore')) return true;
        if (form.hasAttribute('data-bridge-track')) return false;
        if (form.closest && form.closest('#wpadminbar')) return true;
        if (form.matches('[role="search"], .search-form, .searchform, .woocommerce-product-search')) return true;
        if (form.matches('#commentform, .comment-form, #loginform, #registerform, #lostpasswordform')) return true;
        if (form.matches('.woocommerce-cart-form, form.checkout, form.cart, .woocommerce-form-login, .woocommerce-form-register')) return true;
        if ((form.getAttribute('action') || '').indexOf('wp-login.php') !== -1) return true;
        // Formulário GET sem campo de contato = busca/filtro, não é lead
        if ((form.getAttribute('method') || 'get').toLowerCase() === 'get' &&
            !form.querySelector('input[type="email"], input[type="tel"]')) return true;
        return false;
    }

    function getFormEventId(form) {
        var input = form && form.querySelector && form.querySelector('input[name="' + EVENT_FIELD + '"]');
        return input ? input.value : '';
    }

    function stampEventId(form) {
        var input = form.querySelector('input[name="' + EVENT_FIELD + '"]');
        if (!input) {
            input = document.createElement('input');
            input.type = 'hidden';
            input.name = EVENT_FIELD;
            form.appendChild(input);
        }
        input.value = bridgeGenerateEventId('lead');
        return input.value;
    }

    // Fase de captura: roda antes dos handlers do CF7/WPForms/Elementor montarem o FormData
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || form.tagName !== 'FORM') return;
        if (!form.matches(INTEGRATION_FORM) && isIgnoredForm(form)) return;
        stampEventId(form);
    }, true);

    /* ============================================================
     * 4. EXTRAÇÃO DE CONTATO
     * ============================================================ */
    var EMAIL_RE = /mail/;
    var PHONE_RE = /tel|phone|fone|celular|whatsapp/;

    // fields: lista de {name, value, type?, id?, className?}
    function extractContact(fields) {
        var email = '', phone = '';
        for (var i = 0; i < fields.length; i++) {
            var f = fields[i];
            var val = f.value ? String(f.value).trim() : '';
            if (!val || f.name === EVENT_FIELD) continue;

            var type = (f.type || '').toLowerCase();
            var hay = ((f.name || '') + ' ' + (f.id || '') + ' ' + (f.className || '')).toLowerCase();

            if (!email && (type === 'email' || EMAIL_RE.test(hay)) && val.indexOf('@') > 0) {
                email = val;
                continue;
            }
            if (!phone && (type === 'tel' || PHONE_RE.test(hay)) && /\d{6,}/.test(val.replace(/\D/g, ''))) {
                phone = val;
            }
        }
        return { email: email, phone: phone };
    }

    function extractFromForm(form) {
        var fields = [];
        var els = form.querySelectorAll('input, textarea, select');
        for (var i = 0; i < els.length; i++) {
            var el = els[i];
            if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) continue;
            fields.push({ name: el.name, value: el.value, type: el.type, id: el.id, className: el.className });
        }
        return extractContact(fields);
    }

    /* ============================================================
     * 5. CONSTRÓI E ENVIA O EVENTO PARA O DATALAYER
     * ------------------------------------------------------------
     * options: email, phone, form_name, form_id, form_destination,
     *          event_id, event (padrão generate_lead), form (elemento),
     *          wait (true = resolve só depois que o GTM processar)
     * Retorna Promise<event_id>.
     * ============================================================ */
    var pushedIds = {};

    function bridgeBuildEventData(options) {
        options = options || {};

        var eventId = options.event_id || getFormEventId(options.form) || bridgeGenerateEventId('lead');
        if (pushedIds[eventId]) return Promise.resolve(eventId); // já enviado (evita duplicidade)
        pushedIds[eventId] = true;

        var cleanEmail = normalizeEmail(options.email);
        var cleanPhone = formatPhoneE164(options.phone);

        return Promise.all([
            getSha256(cleanEmail),
            getSha256(phoneForHash(options.phone))
        ]).catch(function (err) {
            warn('falha ao gerar hash SHA-256.', err);
            return ['', ''];
        }).then(function (hashes) {
            var userData = {};
            if (hashes[0]) userData.sha256_email_address = hashes[0];
            if (hashes[1]) userData.sha256_phone_number = hashes[1];
            if (settings.disable_hash === '1') {
                if (cleanEmail) userData.email = cleanEmail;
                if (cleanPhone) userData.phone_number = cleanPhone;
            }

            var payload = {
                event: options.event || 'generate_lead',
                event_id: eventId,
                form_name: options.form_name || 'Formulário',
                form_id: options.form_id ? String(options.form_id) : '',
                form_destination: options.form_destination || 'website',
                user_data: userData
            };

            window.dataLayer = window.dataLayer || [];

            if (!options.wait || !window.google_tag_manager) {
                window.dataLayer.push(payload);
                return eventId;
            }

            // Espera o GTM disparar as tags (útil antes de navegar para outra página)
            return new Promise(function (resolve) {
                var done = false;
                function finish() {
                    if (done) return;
                    done = true;
                    resolve(eventId);
                }
                payload.eventCallback = finish;
                payload.eventTimeout = 1000;
                window.dataLayer.push(payload);
                setTimeout(finish, 1200);
            });
        });
    }

    /* ============================================================
     * 6. INTEGRAÇÕES
     * ============================================================ */
    function onjQuery(cb) {
        if (window.jQuery) return cb(window.jQuery);
        var tries = 0;
        var timer = setInterval(function () {
            if (window.jQuery || ++tries > 40) {
                clearInterval(timer);
                if (window.jQuery) cb(window.jQuery);
            }
        }, 250);
    }

    function report(promise, name) {
        promise.catch(function (err) {
            warn('erro ao registrar evento (' + name + ').', err);
        });
    }

    // ---------- Formulários HTML genéricos ----------
    // Escuta em WINDOW (fim da propagação): assim sabemos se algum outro script
    // (inclusive handlers delegados em document) já cancelou o envio para tratá-lo via AJAX.
    if (isOn('generic')) {
        window.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form || form.tagName !== 'FORM') return;
            if (form.matches(INTEGRATION_FORM) || isIgnoredForm(form)) return;

            var contact = extractFromForm(form);
            var data = {
                email: contact.email,
                phone: contact.phone,
                form_name: form.getAttribute('name') || form.getAttribute('id') || 'Generic Form',
                form_id: form.getAttribute('id') || '',
                form: form
            };

            // Outro script já cuida do envio (AJAX): só registra, sem interferir
            if (event.defaultPrevented || form.getAttribute('target') === '_blank') {
                report(bridgeBuildEventData(data), 'genérico');
                return;
            }

            // Envio tradicional: segura a navegação até o GTM processar (máx. ~1,2s)
            event.preventDefault();

            var submitter = event.submitter;
            var released = false;
            function release() {
                if (released) return;
                released = true;
                if (submitter && submitter.name) {
                    var hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = submitter.name;
                    hidden.value = submitter.value;
                    form.appendChild(hidden);
                }
                // Usa o método nativo: funciona mesmo com um campo chamado "submit" no form
                HTMLFormElement.prototype.submit.call(form);
            }

            data.wait = true;
            bridgeBuildEventData(data).then(release, release);
            setTimeout(release, 1500); // rede de segurança: nunca trava o envio
        }, false);
    }

    // ---------- Contact Form 7 ----------
    if (isOn('cf7')) {
        document.addEventListener('wpcf7mailsent', function (event) {
            var detail = event.detail || {};
            var inputs = detail.inputs || [];
            var eventId = '';
            for (var i = 0; i < inputs.length; i++) {
                if (inputs[i].name === EVENT_FIELD) eventId = inputs[i].value;
            }
            var contact = extractContact(inputs);

            report(bridgeBuildEventData({
                email: contact.email,
                phone: contact.phone,
                form_name: 'Contact Form 7',
                form_id: detail.contactFormId || 'unknown',
                event_id: eventId
            }), 'CF7');

            // Avisa o fallback server-side (modulo-cf7-fallback.php) que o AJAX já registrou o lead
            try {
                sessionStorage.setItem('bridge_cf7_ajax_ok', String(Date.now()));
            } catch (e) { /* sessionStorage indisponível */ }
        }, false);
    }

    // ---------- WPForms (dispara evento jQuery no próprio form) ----------
    if (isOn('wpforms')) {
        var handleWPForms = function (form) {
            if (!form || form.tagName !== 'FORM') return;
            var contact = extractFromForm(form);
            report(bridgeBuildEventData({
                email: contact.email,
                phone: contact.phone,
                form_name: form.getAttribute('data-form-name') || (document.title ? document.title + ' (WPForms)' : 'WPForms'),
                form_id: form.getAttribute('data-formid') || form.getAttribute('data-form-id') || form.id || '',
                form: form
            }), 'WPForms');
        };

        onjQuery(function ($) {
            $(document).on('wpformsAjaxSubmitSuccess', function (e) {
                handleWPForms(e.target);
            });
        });
        // Versões que disparam CustomEvent nativo
        document.addEventListener('wpformsAjaxSubmitSuccess', function (e) {
            handleWPForms(e.target);
        }, false);
    }

    // ---------- Elementor Pro Forms ----------
    if (isOn('elementor')) {
        onjQuery(function ($) {
            $(document).on('submit_success', function (e) {
                var form = e.target;
                if (!form || form.tagName !== 'FORM') return;
                var contact = extractFromForm(form);
                report(bridgeBuildEventData({
                    email: contact.email,
                    phone: contact.phone,
                    form_name: form.getAttribute('name') || form.getAttribute('data-form-name') || 'Elementor Form',
                    form_id: form.getAttribute('data-id') || form.getAttribute('data-form-id') || form.id || '',
                    form: form
                }), 'Elementor');
            });
        });
    }

    /* ============================================================
     * 7. API PÚBLICA (usada pelo JS customizado e pelo fallback do CF7)
     * ============================================================ */
    window.formatPhoneE164 = formatPhoneE164;
    window.phoneForHash = phoneForHash;
    window.getSha256 = getSha256;
    window.sha256Fallback = sha256Fallback;
    window.bridgeGenerateEventId = bridgeGenerateEventId;
    window.bridgeBuildEventData = bridgeBuildEventData;
    window.BridgeTracker = {
        buildEventData: bridgeBuildEventData,
        extractContact: extractContact,
        extractFromForm: extractFromForm,
        sha256: getSha256,
        formatPhoneE164: formatPhoneE164,
        phoneForHash: phoneForHash,
        generateEventId: bridgeGenerateEventId
    };
})(window, document);
