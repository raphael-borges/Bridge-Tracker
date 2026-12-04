<?php

/**
 * Núcleo compartilhado: opções, cookies, UTMs, extração de contato e HTTP.
 * Usado por todos os módulos (GTM, Meta, GA4, fallback do CF7).
 */

if (!defined('ABSPATH')) exit;

// ============================================================
// 1. FORMULÁRIOS
// ============================================================

/** Integrações de formulário suportadas (chave => rótulo). */
function bridge_form_integrations()
{
    return [
        'generic'   => 'Formulários HTML genéricos',
        'cf7'       => 'Contact Form 7',
        'wpforms'   => 'WPForms',
        'elementor' => 'Elementor Pro Forms',
        'custom'    => 'JS Customizado',
    ];
}

/** Lista de formulários marcados no painel (sempre um array). */
function bridge_get_active_forms()
{
    $active = get_option('bridge_active_forms', []);
    return is_array($active) ? array_values($active) : [];
}

function bridge_is_form_active($key)
{
    return in_array($key, bridge_get_active_forms(), true);
}

/** O plugin de formulário está instalado e ativo? */
function bridge_form_plugin_detected($key)
{
    switch ($key) {
        case 'cf7':
            return defined('WPCF7_VERSION');
        case 'wpforms':
            return defined('WPFORMS_VERSION') || class_exists('WPForms');
        case 'elementor':
            return defined('ELEMENTOR_PRO_VERSION');
        default:
            return true; // generic / custom não dependem de plugin
    }
}

/** Status do CF7 que representam um envio realmente concluído. */
function bridge_cf7_status_ok($result)
{
    return is_array($result) && isset($result['status']) && $result['status'] === 'mail_sent';
}

// ============================================================
// 2. COOKIES, UTMs E IDENTIFICADORES
// ============================================================

function bridge_tracked_params()
{
    return ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id', 'fbclid', 'gclid'];
}

function bridge_set_cookie($name, $value, $days)
{
    if (headers_sent()) return;

    $expires = time() + DAY_IN_SECONDS * $days;
    setcookie($name, $value, [
        'expires'  => $expires,
        'path'     => COOKIEPATH ?: '/',
        'domain'   => COOKIE_DOMAIN ?: '',
        'secure'   => is_ssl(),
        'httponly' => false, // o JS do front precisa ler (_fbc, UTMs)
        'samesite' => 'Lax',
    ]);
    $_COOKIE[$name] = $value;
}

function bridge_get_cookie($name)
{
    return isset($_COOKIE[$name]) ? sanitize_text_field(wp_unslash($_COOKIE[$name])) : '';
}

/**
 * Captura UTMs/click IDs da URL e garante o external_id do visitante.
 * Também é feito no navegador (bridge_print_utm_capture), para funcionar com cache de página.
 */
function bridge_capture_utms()
{
    if (is_admin() || wp_doing_cron() || wp_doing_ajax()) return;

    foreach (bridge_tracked_params() as $param) {
        if (empty($_GET[$param])) continue;

        $value = substr(sanitize_text_field(wp_unslash($_GET[$param])), 0, 255);
        if ($value === '' || bridge_get_cookie('gtm_' . $param) === $value) continue;

        bridge_set_cookie('gtm_' . $param, $value, 30);

        // _fbc no formato que a Meta espera, caso o Pixel ainda não o tenha criado
        if ($param === 'fbclid') {
            bridge_set_cookie('bridge_fbc', 'fb.1.' . round(microtime(true) * 1000) . '.' . $value, 90);
        }
    }

    if (bridge_get_cookie('bridge_ext_id') === '') {
        bridge_set_cookie('bridge_ext_id', wp_generate_uuid4(), 180);
    }
}
add_action('init', 'bridge_capture_utms');

/** UTMs salvas em cookie (chave => valor). */
function bridge_get_utms($keys = null)
{
    $keys = $keys ?: bridge_tracked_params();
    $out  = [];
    foreach ($keys as $key) {
        $val = bridge_get_cookie('gtm_' . $key);
        if ($val !== '') $out[$key] = $val;
    }
    return $out;
}

/** Algum recurso que dependa das UTMs no servidor está ligado? */
function bridge_needs_utm_capture()
{
    return get_option('fb_pixel_id') || get_option('ga_measurement_id') || bridge_get_active_forms();
}

/**
 * Script mínimo no <head> que replica a captura de UTMs no navegador.
 * Necessário quando o HTML vem de cache (o PHP não roda e o cookie não seria criado).
 */
function bridge_print_utm_capture()
{
    if (!bridge_needs_utm_capture()) return;

    $params = wp_json_encode(bridge_tracked_params());
    $secure = is_ssl() ? ';secure' : '';
?>
    <script id="bridge-utm-capture">
        (function(p, s) {
            try {
                var q = new URLSearchParams(location.search),
                    ck = function(n, v, d) {
                        document.cookie = n + '=' + encodeURIComponent(v) + ';path=/;max-age=' + (d * 86400) + ';samesite=lax' + s;
                    },
                    has = function(n) {
                        return document.cookie.indexOf(n + '=') !== -1;
                    };
                p.forEach(function(k) {
                    var v = q.get(k);
                    if (!v) return;
                    v = v.slice(0, 255);
                    ck('gtm_' + k, v, 30);
                    if (k === 'fbclid') ck('bridge_fbc', 'fb.1.' + Date.now() + '.' + v, 90);
                });
                if (!has('bridge_ext_id') && window.crypto && crypto.randomUUID) ck('bridge_ext_id', crypto.randomUUID(), 180);
            } catch (e) {}
        })(<?php echo $params; ?>, '<?php echo esc_js($secure); ?>');
    </script>
<?php
}
add_action('wp_head', 'bridge_print_utm_capture', 1);

/** Chave estável do visitante (usada pelo fallback do CF7). */
function bridge_get_visitor_key()
{
    $ext = bridge_get_cookie('bridge_ext_id');
    if ($ext !== '') return $ext;

    $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
    return md5($ip . '|' . $ua);
}

/**
 * event_id enviado pelo navegador (campo oculto "bridge_event_id" que o JS injeta no form).
 * Permite à Meta deduplicar o Lead do Pixel/GTM com o Lead da CAPI.
 */
function bridge_get_request_event_id()
{
    if (empty($_POST['bridge_event_id'])) return '';
    $id = preg_replace('/[^A-Za-z0-9_\-]/', '', wp_unslash($_POST['bridge_event_id']));
    return substr($id, 0, 64);
}

/** URL da página onde o formulário foi enviado. */
function bridge_get_source_url()
{
    if (!empty($_SERVER['HTTP_REFERER'])) {
        return esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER']));
    }
    return bridge_get_current_url();
}

function bridge_get_current_url()
{
    $host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : wp_parse_url(home_url(), PHP_URL_HOST);
    $uri  = isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '/';
    return esc_url_raw((is_ssl() ? 'https://' : 'http://') . $host . $uri);
}

function bridge_get_client_ip()
{
    return isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
}

function bridge_get_user_agent()
{
    return isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
}

// ============================================================
// 3. EXTRAÇÃO E NORMALIZAÇÃO DE CONTATO
// ============================================================

/**
 * Encontra e-mail e telefone num array campo => valor (CF7, Elementor, etc.).
 * $types (opcional) mapeia campo => tipo declarado pelo plugin (email, tel, phone).
 */
function bridge_extract_contact(array $fields, array $types = [])
{
    $email = '';
    $phone = '';

    foreach ($fields as $key => $value) {
        $val = is_array($value) ? reset($value) : $value;
        if (!is_scalar($val)) continue;
        $val = trim((string) $val);
        if ($val === '') continue;

        $k    = strtolower((string) $key);
        $type = isset($types[$key]) ? strtolower($types[$key]) : '';

        if ($email === '' && ($type === 'email' || strpos($k, 'mail') !== false) && is_email($val)) {
            $email = sanitize_email($val);
            continue;
        }
        if ($phone === '' && ($type === 'tel' || $type === 'phone' || preg_match('/tel|phone|fone|celular|whatsapp/', $k))) {
            $phone = sanitize_text_field($val);
        }
    }

    // Último recurso: qualquer valor que seja um e-mail válido
    if ($email === '') {
        foreach ($fields as $value) {
            $val = is_array($value) ? reset($value) : $value;
            if (is_scalar($val) && is_email(trim((string) $val))) {
                $email = sanitize_email(trim((string) $val));
                break;
            }
        }
    }

    return ['email' => $email, 'phone' => $phone];
}

function bridge_normalize_email($email)
{
    return strtolower(trim((string) $email));
}

/** Telefone só com dígitos e DDI (sem "+"), formato exigido pela Meta/Google para hash. */
function bridge_normalize_phone($phone)
{
    $raw           = trim((string) $phone);
    $international = strpos($raw, '+') === 0 || strpos($raw, '00') === 0; // já tem DDI
    $digits        = ltrim(preg_replace('/\D/', '', $raw), '0');
    if ($digits === '') return '';

    if (!$international && strlen($digits) >= 10 && strlen($digits) <= 11) {
        $ddi    = preg_replace('/\D/', '', get_option('gtm_default_ddi', '55')) ?: '55';
        $digits = $ddi . $digits;
    }
    return $digits;
}

// ============================================================
// 4. HTTP E DIAGNÓSTICO
// ============================================================

/** POST JSON com SSL verificado. Retorna ['ok', 'status', 'body', 'error']. */
function bridge_http_post_json($url, array $payload, $blocking = true)
{
    $response = wp_remote_post($url, [
        'headers'  => ['Content-Type' => 'application/json'],
        'body'     => wp_json_encode($payload),
        'timeout'  => $blocking ? 10 : 2,
        'blocking' => $blocking,
    ]);

    if (is_wp_error($response)) {
        return ['ok' => false, 'status' => 0, 'body' => '', 'error' => $response->get_error_message()];
    }
    if (!$blocking) {
        return ['ok' => true, 'status' => 0, 'body' => '', 'error' => ''];
    }

    $status = (int) wp_remote_retrieve_response_code($response);
    return [
        'ok'     => $status >= 200 && $status < 300,
        'status' => $status,
        'body'   => wp_remote_retrieve_body($response),
        'error'  => '',
    ];
}

/** Grava o último envio para o painel de diagnóstico (sem autoload). */
function bridge_log_debug($option, $text)
{
    $stamp = wp_date('d/m/Y H:i:s');
    update_option($option, "[{$stamp}]\n{$text}", false);
}

function bridge_pretty_json($data)
{
    return wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

/**
 * A requisição atual é uma visualização de página "real"?
 * Evita disparar PageView server-side em feeds, prefetch, HEAD, preview, robots etc.
 */
function bridge_is_trackable_pageview()
{
    if (is_admin() || wp_doing_ajax() || wp_doing_cron()) return false;
    if (defined('REST_REQUEST') && REST_REQUEST) return false;
    if (is_feed() || is_robots() || is_trackback() || is_preview() || is_customize_preview()) return false;
    if (function_exists('is_favicon') && is_favicon()) return false;

    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
    if ($method !== 'GET') return false;

    $purpose = strtolower(($_SERVER['HTTP_SEC_PURPOSE'] ?? '') . ($_SERVER['HTTP_PURPOSE'] ?? '') . ($_SERVER['HTTP_X_MOZ'] ?? ''));
    if (strpos($purpose, 'prefetch') !== false || strpos($purpose, 'prerender') !== false) return false;

    return (bool) apply_filters('bridge_is_trackable_pageview', true);
}
