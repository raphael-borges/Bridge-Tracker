<?php

/**
 * Módulo Google Analytics 4: gtag.js (client-side) + Measurement Protocol (server-side).
 */

if (!defined('ABSPATH')) exit;

function ga_mp_is_configured()
{
    return get_option('ga_measurement_id') && get_option('ga_api_secret');
}

/** Envio pelo Measurement Protocol ligado no painel E com ID + API Secret preenchidos. */
function ga_mp_enabled()
{
    return ga_mp_is_configured() && get_option('ga_server_events', '1') === '1';
}

/** O gtag.js deve ser inserido nas páginas? Desligado = só servidor (Measurement Protocol). */
function ga_gtag_injected()
{
    return get_option('ga_measurement_id') && get_option('ga_inject_gtag', '1') === '1';
}

// -----------------------------------------------------------------------------
// 1. TAG GLOBAL DO GA4 NO FRONTEND
// -----------------------------------------------------------------------------
function ga_add_gtag_head()
{
    if (!ga_gtag_injected()) return;

    $ga_id = get_option('ga_measurement_id');
?>
    <!-- Google tag (gtag.js) -->
    <script async src="<?php echo esc_url('https://www.googletagmanager.com/gtag/js?id=' . rawurlencode($ga_id)); ?>"></script>
    <script>
        window.dataLayer = window.dataLayer || [];

        function gtag() {
            dataLayer.push(arguments);
        }
        gtag('js', new Date());
        gtag('config', '<?php echo esc_js($ga_id); ?>');
    </script>
<?php
}
add_action('wp_head', 'ga_add_gtag_head', 1);

// -----------------------------------------------------------------------------
// 2. IDENTIFICADORES DO GA4 (client_id e session_id)
// -----------------------------------------------------------------------------
function ga_get_client_id()
{
    $ga = bridge_get_cookie('_ga');
    if ($ga !== '') {
        $parts = explode('.', $ga);
        if (count($parts) >= 4) {
            return $parts[2] . '.' . $parts[3];
        }
    }

    $fallback = bridge_get_cookie('bridge_ga_client_fallback');
    if ($fallback === '') {
        $fallback = wp_rand(100000000, 2147483647) . '.' . time();
        bridge_set_cookie('bridge_ga_client_fallback', $fallback, 365);
    }
    return $fallback;
}

/** Lê o session_id do cookie _ga_<ID> (formatos GS1 e GS2), para atribuir o evento à sessão. */
function ga_get_session_id()
{
    $ga_id = (string) get_option('ga_measurement_id');
    if (strpos($ga_id, 'G-') !== 0) return '';

    $cookie = bridge_get_cookie('_ga_' . substr($ga_id, 2));
    if ($cookie === '') return '';

    if (strpos($cookie, 'GS1.') === 0) {
        $parts = explode('.', $cookie);
        return isset($parts[2]) && ctype_digit($parts[2]) ? $parts[2] : '';
    }
    if (strpos($cookie, 'GS2.') === 0 && preg_match('/(?:^GS2\.\d+\.|\$)s(\d+)/', $cookie, $m)) {
        return $m[1];
    }
    return '';
}

// -----------------------------------------------------------------------------
// 3. FUNÇÃO CORE: ENVIA EVENTO PARA O MEASUREMENT PROTOCOL
// -----------------------------------------------------------------------------
/**
 * @param string $event_name   Ex.: generate_lead, page_view.
 * @param array  $event_params Parâmetros do evento.
 * @param array  $args         blocking (bool), log (bool), debug (bool = endpoint de validação).
 * @return array Resultado de bridge_http_post_json() + payload.
 */
function ga_send_mp_event($event_name, $event_params = [], $args = [])
{
    $args = wp_parse_args($args, ['blocking' => true, 'log' => true, 'debug' => false]);

    $ga_id     = (string) get_option('ga_measurement_id');
    $ga_secret = (string) get_option('ga_api_secret');

    if ($ga_id === '' || $ga_secret === '') {
        $result = ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'Measurement ID ou API Secret estão vazios.'];
        if ($args['log']) bridge_log_debug('ga_mp_last_debug', 'Erro: ' . $result['error']);
        return $result;
    }

    // UTMs viram source/medium/campaign/term/content
    foreach (bridge_get_utms(['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content']) as $key => $value) {
        $param = substr($key, 4);
        if (!isset($event_params[$param])) $event_params[$param] = $value;
    }

    $session_id = ga_get_session_id();
    if ($session_id !== '' && !isset($event_params['session_id'])) {
        $event_params['session_id'] = $session_id;
    }
    if (!isset($event_params['engagement_time_msec'])) {
        $event_params['engagement_time_msec'] = 100;
    }

    $payload = [
        'client_id' => ga_get_client_id(),
        'events'    => [['name' => $event_name, 'params' => $event_params]],
    ];
    $payload = apply_filters('bridge_ga4_mp_payload', $payload, $event_name);

    $endpoint = $args['debug'] ? 'https://www.google-analytics.com/debug/mp/collect' : 'https://www.google-analytics.com/mp/collect';
    $url      = add_query_arg(['measurement_id' => rawurlencode($ga_id), 'api_secret' => rawurlencode($ga_secret)], $endpoint);

    $result = bridge_http_post_json($url, $payload, $args['blocking']);
    $result['payload'] = $payload;

    if ($args['log']) {
        $log = $result['error'] !== ''
            ? 'Erro de conexão: ' . $result['error']
            : sprintf('STATUS HTTP: %d %s', $result['status'], $result['ok'] ? '(OK — o GA4 responde 204 em caso de sucesso)' : '(FALHA)');
        $log .= "\n\nPAYLOAD ENVIADO:\n" . bridge_pretty_json($payload);
        if ($result['body'] !== '') $log .= "\n\nRESPOSTA:\n" . $result['body'];
        bridge_log_debug('ga_mp_last_debug', $log);
    }

    return $result;
}

// -----------------------------------------------------------------------------
// 4. PAGE_VIEW SERVER-SIDE
// -----------------------------------------------------------------------------
function ga_handle_pageview_mp()
{
    if (get_option('ga_enable_pageview_mp', '0') !== '1' || !ga_mp_enabled() || !bridge_is_trackable_pageview()) return;

    // Não bloqueante e sem log: não atrasa a página nem escreve no banco a cada visita
    ga_send_mp_event('page_view', [
        'page_title'    => wp_get_document_title(),
        'page_location' => bridge_get_current_url(),
    ], ['blocking' => false, 'log' => false]);
}
add_action('template_redirect', 'ga_handle_pageview_mp', 99);

// -----------------------------------------------------------------------------
// 5. LEADS DOS FORMULÁRIOS
// -----------------------------------------------------------------------------
function ga_send_lead($form_id, $form_name)
{
    if (!ga_mp_enabled()) return;

    ga_send_mp_event('generate_lead', [
        'form_id'       => (string) $form_id,
        'form_name'     => (string) $form_name,
        'page_location' => bridge_get_source_url(),
    ]);
}

function ga_mp_wpforms_handler($fields, $entry, $form_data, $entry_id)
{
    if (!bridge_is_form_active('wpforms')) return;
    ga_send_lead($form_data['id'] ?? 'wpforms', $form_data['settings']['form_title'] ?? 'WPForms');
}
add_action('wpforms_process_complete', 'ga_mp_wpforms_handler', 10, 4);

function ga_mp_cf7_handler($contact_form, $result)
{
    if (!bridge_is_form_active('cf7') || !bridge_cf7_status_ok($result)) return;
    ga_send_lead($contact_form->id(), $contact_form->title());
}
add_action('wpcf7_submit', 'ga_mp_cf7_handler', 10, 2);

function ga_mp_elementor_handler($record, $handler)
{
    if (!bridge_is_form_active('elementor')) return;

    $form_name = $record->get_form_settings('form_name');
    $form_id   = $record->get_form_settings('id');
    ga_send_lead($form_id ?: 'elementor_form', $form_name ?: 'Formulário Elementor');
}
add_action('elementor_pro/forms/new_record', 'ga_mp_elementor_handler', 10, 2);
