<?php

/**
 * Módulo Fallback do Contact Form 7
 *
 * PROBLEMA: quando o CF7 perde o JS (otimizadores, tema sem wp_footer etc.) ele cai
 * no submit TRADICIONAL e o evento `wpcf7mailsent` nunca dispara no navegador.
 *
 * SOLUÇÃO: no submit server-side (wpcf7_submit) guardamos o lead num transient por 60s,
 * chaveado pelo visitante. Na próxima página, um <script> chama bridgeBuildEventData()
 * com esses dados, como se o listener client-side tivesse disparado.
 *
 * DEDUPLICAÇÃO: em modo AJAX, o bridge-tracker.js marca sessionStorage['bridge_cf7_ajax_ok'];
 * o replay lê essa flag e não reenvia. O event_id também é o mesmo do servidor (campo oculto),
 * então a Meta deduplica com a CAPI.
 *
 * CACHE: a página que faz o replay contém dados do lead, então ela é marcada como não-cacheável.
 */

if (!defined('ABSPATH')) exit;

function bridge_cf7_transient_key()
{
    return 'bridge_cf7_lead_' . md5(bridge_get_visitor_key());
}

// ============================================================
// 1. CAPTURA DO LEAD NO SUBMIT (server-side)
// ============================================================
function bridge_cf7_mark_lead($contact_form, $result)
{
    if (!bridge_is_form_active('cf7') || !bridge_cf7_status_ok($result)) return;

    $submission = class_exists('WPCF7_Submission') ? WPCF7_Submission::get_instance() : null;
    if (!$submission) return;

    $contact = bridge_extract_contact((array) $submission->get_posted_data());

    set_transient(bridge_cf7_transient_key(), [
        'email'     => $contact['email'],
        'phone'     => $contact['phone'],
        'form_id'   => $contact_form->id(),
        'form_name' => $contact_form->title(),
        'event_id'  => bridge_get_request_event_id(),
        'ts'        => time(),
    ], 60);

    // Sinaliza ao próximo carregamento que há lead pendente (evita consultar o banco em toda página)
    bridge_set_cookie('bridge_cf7_pending', '1', 1);
}
add_action('wpcf7_submit', 'bridge_cf7_mark_lead', 5, 2);

// ============================================================
// 2. PREPARA O REPLAY (antes de qualquer saída)
// ============================================================
function bridge_cf7_prepare_replay()
{
    if (is_admin() || empty($_COOKIE['bridge_cf7_pending']) || !bridge_is_form_active('cf7')) return;

    bridge_set_cookie('bridge_cf7_pending', '', -1);
    $lead = get_transient(bridge_cf7_transient_key());
    if (!$lead || !is_array($lead)) return;

    delete_transient(bridge_cf7_transient_key());
    $GLOBALS['bridge_cf7_pending_lead'] = $lead;

    // Esta resposta contém dados pessoais: impede cache de página e de proxy
    if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
    nocache_headers();

    // Garante que o bundle esteja na página mesmo que não haja formulário nela
    add_action('wp_enqueue_scripts', function () {
        if (!wp_script_is('bridge-tracker', 'enqueued') && wp_script_is('bridge-tracker', 'registered')) {
            wp_enqueue_script('bridge-tracker');
        }
    }, 20);
}
add_action('template_redirect', 'bridge_cf7_prepare_replay', 1);

// ============================================================
// 3. REPLAY NO FRONTEND
// ============================================================
function bridge_cf7_replay_lead()
{
    if (empty($GLOBALS['bridge_cf7_pending_lead'])) return;
    $lead = $GLOBALS['bridge_cf7_pending_lead'];

    $payload = wp_json_encode([
        'email'     => $lead['email'],
        'phone'     => $lead['phone'],
        'form_name' => $lead['form_name'],
        'form_id'   => $lead['form_id'],
        'event_id'  => $lead['event_id'] ?? '',
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
    <!-- Bridge Tracker - CF7 Fallback (submit tradicional) -->
    <script>
        (function() {
            var leadTs = <?php echo (int) $lead['ts'] * 1000; ?>;
            try {
                var ajaxOk = parseInt(sessionStorage.getItem('bridge_cf7_ajax_ok') || '0', 10);
                if (ajaxOk && Math.abs(ajaxOk - leadTs) < 60000) {
                    sessionStorage.removeItem('bridge_cf7_ajax_ok');
                    return; // o listener AJAX já registrou este lead
                }
            } catch (e) {}

            var lead = <?php echo $payload; ?>;

            function fire(attempt) {
                if (typeof window.bridgeBuildEventData !== 'function') {
                    if (attempt < 50) return setTimeout(function() {
                        fire(attempt + 1);
                    }, 100);
                    return console.warn('Bridge Tracker: bridgeBuildEventData indisponível — fallback do CF7 abortado.');
                }
                window.bridgeBuildEventData(lead).catch(function(err) {
                    console.error('Bridge Tracker: erro no fallback do CF7', err);
                });
            }
            fire(0);
        })();
    </script>
    <!-- /Bridge Tracker - CF7 Fallback -->
<?php
}
add_action('wp_footer', 'bridge_cf7_replay_lead', 30);
