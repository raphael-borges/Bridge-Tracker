<?php

/**
 * Plugin Name:       Bridge Tracker
 * Description:       Gerenciador de pixels e APIs de conversão (GTM, Meta CAPI e GA4 Measurement Protocol) com rastreamento de formulários e UTMs.
 * Version:           1.3.0
 * Requires at least: 5.7
 * Requires PHP:      7.4
 * Author:            Raphael
 * Text Domain:       bridge-tracker
 */

if (!defined('ABSPATH')) exit;

define('BRIDGE_TRACKER_VERSION', '1.3.0');
define('BRIDGE_TRACKER_FILE', __FILE__);
define('BRIDGE_TRACKER_DIR', plugin_dir_path(__FILE__));
define('BRIDGE_TRACKER_URL', plugin_dir_url(__FILE__));

require_once BRIDGE_TRACKER_DIR . 'includes/core.php';
require_once BRIDGE_TRACKER_DIR . 'modulo-gtm.php';
require_once BRIDGE_TRACKER_DIR . 'modulo-cf7-fallback.php';
require_once BRIDGE_TRACKER_DIR . 'modulo-facebook.php';
require_once BRIDGE_TRACKER_DIR . 'modulo-google-analytics.php';

if (is_admin()) {
    require_once BRIDGE_TRACKER_DIR . 'includes/settings.php';
    require_once BRIDGE_TRACKER_DIR . 'includes/admin.php';
}

// ============================================================
// AUTO-DETECÇÃO DE FORMULÁRIOS ATIVOS
// ------------------------------------------------------------
// Na ativação (e uma vez após atualizar), marca os plugins de
// formulário instalados. O usuário pode desmarcar depois.
// ============================================================
function bridge_autodetect_active_forms()
{
    $active = bridge_get_active_forms();
    $before = $active;

    if (!in_array('generic', $active, true)) $active[] = 'generic';
    foreach (['wpforms', 'cf7', 'elementor'] as $key) {
        if (bridge_form_plugin_detected($key) && !in_array($key, $active, true)) $active[] = $key;
    }

    if ($active !== $before) update_option('bridge_active_forms', $active);
    update_option('bridge_autodetect_v1_done', '1');
}
register_activation_hook(__FILE__, 'bridge_autodetect_active_forms');

add_action('admin_init', function () {
    if (get_option('bridge_autodetect_v1_done') !== '1') bridge_autodetect_active_forms();
}, 1);

// Os logs de diagnóstico não precisam ser carregados em toda requisição
add_action('admin_init', function () {
    if (get_option('bridge_db_version') === BRIDGE_TRACKER_VERSION) return;

    global $wpdb;
    $wpdb->query("UPDATE {$wpdb->options} SET autoload = 'no' WHERE option_name IN ('fb_capi_last_debug', 'ga_mp_last_debug')");
    wp_cache_delete('alloptions', 'options');
    update_option('bridge_db_version', BRIDGE_TRACKER_VERSION);
});
