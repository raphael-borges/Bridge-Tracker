// ficheiro: js/gtm-helpers.js

/* ============================================================
 * 1. NORMALIZAÇÃO DE TELEFONE
 * ============================================================ */
function formatPhoneE164(rawPhone) {
    if (!rawPhone) return '';
    var digits = String(rawPhone).replace(/\D/g, '');
    if (!digits) return '';

    var ddi = (typeof bridge_settings !== 'undefined' && bridge_settings.default_ddi)
        ? bridge_settings.default_ddi : '55';

    if (digits.length >= 10 && digits.length <= 11) {
        return '+' + ddi + digits;
    }
    return '+' + digits;
}

// Telefone pronto para hash (SEM o "+", como Google/Meta exigem)
function phoneForHash(rawPhone) {
    return formatPhoneE164(rawPhone).replace(/^\+/, '');
}

/* ============================================================
 * 2. SHA-256 (Web Crypto com fallback puro JS para HTTP)
 * ============================================================ */
async function getSha256(str) {
    if (!str) return '';

    // Se Web Crypto API estiver disponível (HTTPS ou localhost)
    if (typeof crypto !== 'undefined' && crypto.subtle && typeof crypto.subtle.digest === 'function') {
        var buffer = new TextEncoder().encode(str);
        var hashBuffer = await crypto.subtle.digest('SHA-256', buffer);
        var hashArray = Array.from(new Uint8Array(hashBuffer));
        return hashArray.map(function (b) { return b.toString(16).padStart(2, '0'); }).join('');
    }

    // Fallback leve em JS para HTTP (ex: http://teste.local)
    return sha256Fallback(str);
}

function sha256Fallback(ascii) {
    function rightRotate(value, amount) {
        return (value >>> amount) | (value << (32 - amount));
    }

    var mathPow = Math.pow;
    var maxWord = mathPow(2, 32);
    var i, j;
    var result = '';

    var words = [];
    var asciiLength = ascii.length * 8;

    var hash = sha256Fallback.h = sha256Fallback.h || [];
    var k = sha256Fallback.k = sha256Fallback.k || [];
    var primeCounter = k.length;

    var isComposite = {};
    for (var candidate = 2; primeCounter < 64; candidate++) {
        if (!isComposite[candidate]) {
            for (i = 0; i < 300; i += candidate) {
                isComposite[i] = true;
            }
            hash[primeCounter] = (mathPow(candidate, 0.5) * maxWord) | 0;
            k[primeCounter] = (mathPow(candidate, 1 / 3) * maxWord) | 0;
            primeCounter++;
        }
    }

    ascii += '\x80';
    while (ascii.length % 64 !== 56) ascii += '\x00';
    for (i = 0; i < ascii.length; i++) {
        j = ascii.charCodeAt(i);
        if (j >> 8) return '';
        words[i >> 2] |= j << ((3 - i % 4) * 8);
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

        for (i = 0; i < 8; i++) {
            hash[i] = (hash[i] + oldHash[i]) | 0;
        }
    }

    for (i = 0; i < 8; i++) {
        for (j = 3; j >= 0; j--) {
            var b = (hash[i] >> (j * 8)) & 255;
            result += (b < 16 ? '0' : '') + b.toString(16);
        }
    }
    return result;
}

/* ============================================================
 * 3. EVENT ID
 * ============================================================ */
function bridgeGenerateEventId(prefix) {
    prefix = prefix || 'evt';
    return prefix + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
}

/* ============================================================
 * 4. CONSTRÓI O EVENTO (COM BLINDAAGEM DE EXECUÇÃO)
 * ============================================================ */
async function bridgeBuildEventData(options) {
    options = options || {};

    var rawEmail = options.email || '';
    var rawPhone = options.phone || '';
    var formName = options.form_name || 'Formulário';
    var formId = options.form_id || '';

    // Normalização
    var cleanEmail = rawEmail ? String(rawEmail).trim().toLowerCase() : '';
    var cleanPhone = formatPhoneE164(rawPhone);
    var phoneHashIn = phoneForHash(rawPhone);

    var hashedEmail = '';
    var hashedPhone = '';

    // Tenta gerar os hashes com fallback seguro
    try {
        hashedEmail = await getSha256(cleanEmail);
        hashedPhone = await getSha256(phoneHashIn);
    } catch (err) {
        console.warn('Bridge Tracker: Falha ao gerar hash SHA-256.', err);
    }

    var sendRaw = (typeof bridge_settings !== 'undefined' && bridge_settings.disable_hash === '1');
    var eventId = bridgeGenerateEventId('lead');

    var userData = {};

    if (hashedEmail) userData.sha256_email_address = hashedEmail;
    if (hashedPhone) userData.sha256_phone_number = hashedPhone;

    if (sendRaw) {
        if (cleanEmail) userData.email = cleanEmail;
        if (cleanPhone) userData.phone_number = cleanPhone;
    }

    /* PUSH GARANTIDO NO DATALAYER */
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({
        event: 'generate_lead',
        event_id: eventId,
        form_name: formName,
        form_id: formId,
        form_destination: options.form_destination || 'website',
        user_data: userData
    });

    return eventId;
}