<?php

/**
 * Módulo Meta: Pixel (client-side) + Conversions API (server-side).
 */

if (!defined('ABSPATH')) exit;

/** Versão da Graph API usada na CAPI (filtrável). */
function fb_graph_version()
{
    return apply_filters('bridge_meta_graph_version', 'v23.0');
}

function fb_capi_is_configured()
{
    return get_option('fb_pixel_id') && get_option('fb_capi_token');
}

/** Envio pela CAPI ligado no painel E com ID + token preenchidos. */
function fb_capi_enabled()
{
    return fb_capi_is_configured() && get_option('fb_server_events', '1') === '1';
}

/** O código do Pixel (fbevents.js) deve ser inserido nas páginas? Desligado = só servidor (CAPI). */
function fb_pixel_injected()
{
    return get_option('fb_pixel_id') && get_option('fb_inject_pixel', '1') === '1';
}

// -----------------------------------------------------------------------------
// 1. PIXEL BASE NO FRONTEND
// -----------------------------------------------------------------------------
function fb_add_pixel_head()
{
    if (!fb_pixel_injected()) return;

    $fb_pixel    = get_option('fb_pixel_id');
    $pageview_id = fb_get_pageview_event_id();
?>
    <!-- Meta Pixel Code -->
    <script>
        ! function(f, b, e, v, n, t, s) {
            if (f.fbq) return;
            n = f.fbq = function() {
                n.callMethod ?
                    n.callMethod.apply(n, arguments) : n.queue.push(arguments)
            };
            if (!f._fbq) f._fbq = n;
            n.push = n;
            n.loaded = !0;
            n.version = '2.0';
            n.queue = [];
            t = b.createElement(e);
            t.async = !0;
            t.src = v;
            s = b.getElementsByTagName(e)[0];
            s.parentNode.insertBefore(t, s)
        }(window, document, 'script', 'https://connect.facebook.net/en_US/fbevents.js');
        fbq('init', '<?php echo esc_js($fb_pixel); ?>');
        <?php if ($pageview_id) : ?>
            fbq('track', 'PageView', {}, {
                eventID: '<?php echo esc_js($pageview_id); ?>'
            });
        <?php else : ?>
            fbq('track', 'PageView');
        <?php endif; ?>
    </script>
    <!-- End Meta Pixel Code -->
<?php
}
add_action('wp_head', 'fb_add_pixel_head', 2);

// -----------------------------------------------------------------------------
// 2. FUNÇÃO CORE: ENVIA EVENTO PARA A CONVERSIONS API
// -----------------------------------------------------------------------------
/**
 * @param string $event_name       Ex.: Lead, PageView.
 * @param string $email_raw        E-mail em texto puro (é normalizado e hasheado aqui).
 * @param string $event_source_url URL onde o evento aconteceu.
 * @param string $event_id         ID para deduplicação com o Pixel/GTM.
 * @param array  $args             phone, blocking (bool), log (bool), test_event_code.
 * @return array Resultado de bridge_http_post_json() + payload.
 */
function fb_send_capi_event($event_name, $email_raw = '', $event_source_url = '', $event_id = null, $args = [])
{
    $args = wp_parse_args($args, [
        'phone'           => '',
        'blocking'        => true,
        'log'             => true,
        'test_event_code' => get_option('fb_test_event_code'),
    ]);

    $fb_pixel = preg_replace('/\D/', '', (string) get_option('fb_pixel_id'));
    $fb_token = (string) get_option('fb_capi_token');

    if ($fb_pixel === '' || $fb_token === '') {
        $result = ['ok' => false, 'status' => 0, 'body' => '', 'error' => 'Pixel ID ou Token da CAPI estão vazios.'];
        if ($args['log']) bridge_log_debug('fb_capi_last_debug', 'Erro: ' . $result['error']);
        return $result;
    }

    $user_data = [
        'client_ip_address' => bridge_get_client_ip(),
        'client_user_agent' => bridge_get_user_agent(),
    ];

    $email = bridge_normalize_email($email_raw);
    if ($email !== '') {
        $user_data['em'] = [hash('sha256', $email)];
    }
    $phone = bridge_normalize_phone($args['phone']);
    if ($phone !== '') {
        $user_data['ph'] = [hash('sha256', $phone)];
    }

    $fbp = bridge_get_cookie('_fbp');
    if ($fbp !== '') $user_data['fbp'] = $fbp;

    $fbc = bridge_get_cookie('_fbc') ?: bridge_get_cookie('bridge_fbc');
    if ($fbc !== '') $user_data['fbc'] = $fbc;

    $ext_id = bridge_get_cookie('bridge_ext_id');
    if ($ext_id !== '') $user_data['external_id'] = [hash('sha256', $ext_id)];

    $event = [
        'event_name'       => $event_name,
        'event_time'       => time(),
        'action_source'    => 'website',
        'event_source_url' => $event_source_url ?: bridge_get_current_url(),
        'user_data'        => $user_data,
    ];
    if (!empty($event_id)) {
        $event['event_id'] = (string) $event_id;
    }

    $custom_data = bridge_get_utms();
    if ($custom_data) {
        $event['custom_data'] = $custom_data;
    }

    $data = ['data' => [$event]];
    if (!empty($args['test_event_code'])) {
        $data['test_event_code'] = sanitize_text_field($args['test_event_code']);
    }

    $data = apply_filters('bridge_meta_capi_payload', $data, $event_name);

    // Token no corpo (e não na URL) para não aparecer em logs de proxy/servidor
    $url    = sprintf('https://graph.facebook.com/%s/%s/events', fb_graph_version(), $fb_pixel);
    $result = bridge_http_post_json($url, $data + ['access_token' => $fb_token], $args['blocking']);
    $result['payload'] = $data;

    if ($args['log']) {
        $log = $result['error'] !== ''
            ? 'Erro de conexão: ' . $result['error']
            : sprintf("STATUS HTTP: %d %s", $result['status'], $result['ok'] ? '(OK)' : '(FALHA)');
        $log .= "\n\nPAYLOAD ENVIADO:\n" . bridge_pretty_json($data);
        if ($result['body'] !== '') $log .= "\n\nRESPOSTA DA META:\n" . $result['body'];
        bridge_log_debug('fb_capi_last_debug', $log);
    }

    return $result;
}

/** Envia um Lead para a CAPI a partir dos dados de contato extraídos de um formulário. */
function fb_send_lead(array $contact, $source_url = '')
{
    if (!fb_capi_enabled()) return;
    if (empty($contact['email']) && empty($contact['phone'])) return;

    fb_send_capi_event('Lead', $contact['email'], $source_url ?: bridge_get_source_url(), bridge_get_request_event_id() ?: null, [
        'phone' => $contact['phone'],
    ]);
}

// -----------------------------------------------------------------------------
// 3. PAGEVIEW SERVER-SIDE (deduplicado com o Pixel pelo mesmo eventID)
// -----------------------------------------------------------------------------
/** event_id do PageView da requisição atual (vazio se o recurso estiver desligado). */
function fb_get_pageview_event_id()
{
    static $id = null;
    if ($id !== null) return $id;

    $id = '';
    if (get_option('fb_enable_pageview_capi', '0') === '1' && fb_capi_enabled() && bridge_is_trackable_pageview()) {
        $id = 'pv_' . str_replace('-', '', wp_generate_uuid4());
    }
    return $id;
}

function fb_handle_pageview_capi()
{
    $event_id = fb_get_pageview_event_id();
    if ($event_id === '') return;

    // Não bloqueante: não atrasa o carregamento da página nem grava log a cada visita
    fb_send_capi_event('PageView', '', bridge_get_current_url(), $event_id, ['blocking' => false, 'log' => false]);
}
add_action('template_redirect', 'fb_handle_pageview_capi', 99);

// -----------------------------------------------------------------------------
// 4. LEADS DOS FORMULÁRIOS
// -----------------------------------------------------------------------------
function fb_capi_wpforms_handler($fields, $entry, $form_data, $entry_id)
{
    if (!bridge_is_form_active('wpforms')) return;

    $values = [];
    $types  = [];
    foreach ((array) $fields as $id => $field) {
        $key          = ($field['name'] ?? '') . '_' . $id;
        $values[$key] = $field['value'] ?? '';
        $types[$key]  = $field['type'] ?? '';
    }
    fb_send_lead(bridge_extract_contact($values, $types));
}
add_action('wpforms_process_complete', 'fb_capi_wpforms_handler', 10, 4);

function fb_capi_cf7_handler($contact_form, $result)
{
    if (!bridge_is_form_active('cf7') || !bridge_cf7_status_ok($result)) return;

    $submission = class_exists('WPCF7_Submission') ? WPCF7_Submission::get_instance() : null;
    if (!$submission) return;

    fb_send_lead(bridge_extract_contact((array) $submission->get_posted_data()));
}
add_action('wpcf7_submit', 'fb_capi_cf7_handler', 10, 2);

function fb_capi_elementor_handler($record, $handler)
{
    if (!bridge_is_form_active('elementor')) return;

    $values = [];
    $types  = [];
    foreach ((array) $record->get('fields') as $id => $field) {
        $values[$id] = $field['value'] ?? '';
        $types[$id]  = $field['type'] ?? '';
    }
    fb_send_lead(bridge_extract_contact($values, $types));
}
add_action('elementor_pro/forms/new_record', 'fb_capi_elementor_handler', 10, 2);
