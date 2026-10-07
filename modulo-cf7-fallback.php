<?php

/**
 * Módulo Fallback do Contact Form 7
 *
 * PROBLEMA: quando o CF7 perde o JS (otimizadores, tema sem wp_footer, etc.)
 * ele cai no modo de submit TRADICIONAL. Nesse modo o evento JS `wpcf7mailsent`
 * NUNCA dispara — a página apenas recarrega e nenhum listener client-side roda.
 *
 * SOLUÇÃO: quando o CF7 processa o submit no servidor (wpcf7_submit), guardamos
 * os dados do lead em um transient por 60s, chaveado pelo visitante. Na próxima
 * página carregada, injetamos um <script> no wp_footer que chama
 * bridgeBuildEventData() com esses dados — exatamente como se o listener
 * client-side tivesse disparado.
 *
 * DEDUPLICAÇÃO: se o CF7 estiver em modo AJAX normal, o gtm-cf7.js já terá
 * marcado sessionStorage['bridge_cf7_ajax_ok'] com um timestamp. O replay
 * lê essa flag e ignora o disparo, evitando evento duplicado.
 */

if (!defined('ABSPATH')) exit;

// ============================================================
// 1. IDENTIFICADOR ESTÁVEL DO VISITANTE
// ============================================================
if (!function_exists('bridge_get_visitor_key')) {
    function bridge_get_visitor_key()
    {
        // Reutiliza o external_id já criado pelo módulo Meta
        if (!empty($_COOKIE['bridge_ext_id'])) {
            return sanitize_text_field($_COOKIE['bridge_ext_id']);
        }
        // Fallback: hash de IP + User-Agent (estável por ~60s)
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        return md5($ip . '|' . $ua);
    }
}

// ============================================================
// 2. CAPTURA DO LEAD NO SUBMIT (server-side)
// ============================================================
function bridge_cf7_mark_lead($contact_form, $result)
{
    $active_forms = get_option('bridge_active_forms', []);
    if (!is_array($active_forms) || !in_array('cf7', $active_forms, true)) return;

    // Só processa envios bem-sucedidos
    if (empty($result['status']) || in_array($result['status'], ['validation_failed', 'acceptance_missing', 'spam'], true)) {
        return;
    }

    $submission = WPCF7_Submission::get_instance();
    if (!$submission) return;

    $data  = $submission->get_posted_data();
    $email = '';
    $phone = '';

    foreach ($data as $key => $value) {
        $val = is_array($value) ? reset($value) : $value;
        if (!$val) continue;

        $k = strtolower((string) $key);

        if (!$email && (strpos($k, 'email') !== false || strpos($k, 'mail') !== false)) {
            $email = sanitize_email($val);
            continue;
        }
        if (!$phone && (
            strpos($k, 'tel') !== false ||
            strpos($k, 'phone') !== false ||
            strpos($k, 'celular') !== false ||
            strpos($k, 'whatsapp') !== false
        )) {
            $phone = sanitize_text_field($val);
            continue;
        }
    }

    set_transient('bridge_cf7_lead_' . bridge_get_visitor_key(), [
        'email'     => $email,
        'phone'     => $phone,
        'form_id'   => $contact_form->id(),
        'form_name' => $contact_form->title(),
        'ts'        => time(),
    ], 60);
}
// Prioridade 5 → roda ANTES dos handlers que enviam CAPI/MP (que usam 10)
add_action('wpcf7_submit', 'bridge_cf7_mark_lead', 5, 2);

// ============================================================
// 3. REPLAY NO FRONTEND (na próxima página carregada)
// ============================================================
function bridge_cf7_replay_lead()
{
    if (is_admin()) return;

    // Só faz sentido se o CF7 está marcado
    $active_forms = get_option('bridge_active_forms', []);
    if (!is_array($active_forms) || !in_array('cf7', $active_forms, true)) return;

    $key  = bridge_get_visitor_key();
    $lead = get_transient('bridge_cf7_lead_' . $key);
    if (!$lead) return;

    // Consome o transient
    delete_transient('bridge_cf7_lead_' . $key);

    $payload = wp_json_encode([
        'email'     => $lead['email'],
        'phone'     => $lead['phone'],
        'form_name' => $lead['form_name'],
        'form_id'   => $lead['form_id'],
    ]);
    $lead_ts_ms = (int) $lead['ts'] * 1000;
?>
    <!-- Bridge Tracker - CF7 Fallback (submit tradicional) -->
    <script>
        (function() {
            var AJAX_WINDOW_MS = 60000;
            var leadTs = <?php echo (int) $lead_ts_ms; ?>;

            // Se o CF7 rodou em AJAX, o gtm-cf7.js marcou sessionStorage.
            // Nesse caso o listener client-side JÁ disparou — não reenvia.
            try {
                var ajaxOk = parseInt(sessionStorage.getItem('bridge_cf7_ajax_ok') || '0', 10);
                if (ajaxOk && Math.abs(ajaxOk - leadTs) < AJAX_WINDOW_MS) {
                    sessionStorage.removeItem('bridge_cf7_ajax_ok');
                    return;
                }
            } catch (e) {
                /* sessionStorage indisponível — segue o jogo */ }

            var lead = <?php echo $payload; ?>;

            function fire(attempt) {
                attempt = attempt || 0;
                if (typeof window.bridgeBuildEventData !== 'function') {
                    if (attempt < 50) { // ~5s de retry
                        return setTimeout(function() {
                            fire(attempt + 1);
                        }, 100);
                    }
                    return console.warn('Bridge Tracker: bridgeBuildEventData indisponível — fallback do CF7 abortado.');
                }
                window.bridgeBuildEventData(lead).catch(function(err) {
                    console.error('Bridge Tracker: erro no fallback do CF7', err);
                });
            }

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', function() {
                    fire(0);
                });
            } else {
                fire(0);
            }
        })();
    </script>
    <!-- /Bridge Tracker - CF7 Fallback -->
<?php
}
add_action('wp_footer', 'bridge_cf7_replay_lead', 30);
