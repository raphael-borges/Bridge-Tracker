<?php

/**
 * Módulo GTM: injeção do contêiner, script de rastreio de formulários e JS customizado.
 *
 * O front carrega UM único arquivo (js/bridge-tracker.js) com helpers + integrações.
 * Cada integração só é ativada se estiver marcada no painel (bridge_settings.forms).
 */

if (!defined('ABSPATH')) exit;

// ============================================================
// 1. URL BASE DO GTM (PADRÃO OU GATEWAY FIRST-PARTY)
// ============================================================
function gtm_get_base_url()
{
    if (get_option('gtm_gateway_enabled', '0') !== '1') {
        return 'https://www.googletagmanager.com';
    }
    $path = '/' . trim((string) get_option('gtm_gateway_path', '/metrics'), '/');
    return ($path === '/') ? '/metrics' : $path;
}

/** O contêiner GTM deve ser inserido nas páginas? Desligado = o dataLayer continua recebendo os eventos. */
function gtm_container_injected()
{
    return get_option('gtm_container_id') && get_option('gtm_inject', '1') === '1';
}

/** Exemplo exibido no campo "JS Customizado" e no botão "Restaurar exemplo". */
function gtm_get_custom_js_template()
{
    $path = BRIDGE_TRACKER_DIR . 'js/custom-template.js';
    return file_exists($path) ? (string) file_get_contents($path) : '';
}

// ============================================================
// 2. CONTÊINER GTM NO HEAD E BODY
// ============================================================
function gtm_add_head_script()
{
    if (!gtm_container_injected()) return;
    $gtm_id = get_option('gtm_container_id');
?>
    <!-- Google Tag Manager -->
    <script>
        (function(w, d, s, l, i) {
            w[l] = w[l] || [];
            w[l].push({
                'gtm.start': new Date().getTime(),
                event: 'gtm.js'
            });
            var f = d.getElementsByTagName(s)[0],
                j = d.createElement(s),
                dl = l != 'dataLayer' ? '&l=' + l : '';
            j.async = true;
            j.src = '<?php echo esc_js(gtm_get_base_url()); ?>/gtm.js?id=' + i + dl;
            f.parentNode.insertBefore(j, f);
        })(window, document, 'script', 'dataLayer', '<?php echo esc_js($gtm_id); ?>');
    </script>
    <!-- End Google Tag Manager -->
<?php
}
add_action('wp_head', 'gtm_add_head_script', 0);

function gtm_add_body_script()
{
    static $done = false;
    if ($done || !gtm_container_injected()) return;
    $gtm_id = get_option('gtm_container_id');
    $done = true;
?>
    <!-- Google Tag Manager (noscript) -->
    <noscript><iframe src="<?php echo esc_url(gtm_get_base_url() . '/ns.html?id=' . rawurlencode($gtm_id)); ?>"
            height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    <!-- End Google Tag Manager (noscript) -->
<?php
}
// wp_body_open existe desde o WP 5.2, mas depende do tema chamá-lo; o rodapé é a rede de segurança.
add_action('wp_body_open', 'gtm_add_body_script', 0);
add_action('wp_footer', 'gtm_add_body_script', 0);

// ============================================================
// 3. RESOURCE HINTS (conexão antecipada com os domínios de tags)
// ============================================================
function bridge_resource_hints($urls, $relation)
{
    if ($relation !== 'preconnect') return $urls;

    $uses_google_cdn = (gtm_container_injected() && get_option('gtm_gateway_enabled', '0') !== '1') || ga_gtag_injected();
    if ($uses_google_cdn) {
        $urls[] = 'https://www.googletagmanager.com';
    }
    if (fb_pixel_injected()) {
        $urls[] = 'https://connect.facebook.net';
    }
    return $urls;
}
add_filter('wp_resource_hints', 'bridge_resource_hints', 10, 2);

// ============================================================
// 4. SCRIPT DE RASTREIO DE FORMULÁRIOS (arquivo único)
// ============================================================
function gtm_enqueue_event_scripts()
{
    $active = bridge_get_active_forms();
    if (empty($active)) return;

    // Só ativa integrações cujo plugin está realmente instalado
    $forms = array_values(array_filter($active, 'bridge_form_plugin_detected'));
    if (empty($forms)) return;

    $file = 'js/bridge-tracker.js';
    $ver  = BRIDGE_TRACKER_VERSION . '.' . (int) @filemtime(BRIDGE_TRACKER_DIR . $file);

    wp_register_script('bridge-tracker', BRIDGE_TRACKER_URL . $file, [], $ver, true);

    $settings = [
        'forms'        => $forms,
        'default_ddi'  => get_option('gtm_default_ddi', '55'),
        'disable_hash' => get_option('gtm_disable_hash', '0'),
    ];
    wp_add_inline_script(
        'bridge-tracker',
        'window.bridge_settings = ' . wp_json_encode($settings, JSON_HEX_TAG | JSON_HEX_AMP) . ';',
        'before'
    );

    // JS customizado roda logo DEPOIS do bundle, com acesso a todas as funções
    if (in_array('custom', $forms, true)) {
        $code = trim((string) get_option('gtm_custom_js_code', ''));
        if ($code !== '') {
            // Evita fechar a tag <script> prematuramente
            $code = preg_replace('#</(script)#i', '<\/$1', $code);
            wp_add_inline_script('bridge-tracker', "/* Bridge Tracker - JS Customizado */\n" . $code, 'after');
        }
    }

    wp_enqueue_script('bridge-tracker');
}
add_action('wp_enqueue_scripts', 'gtm_enqueue_event_scripts');
