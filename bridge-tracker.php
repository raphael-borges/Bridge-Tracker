<?php

/**
 * Plugin Name: Bridge Tracker
 * Description: Gerenciador de pixels e APIs de conversão (Meta e GA4) com rastreamento de UTMs.
 * Version: 1.2.2
 * Author: Raphael
 */

if (!defined('ABSPATH')) exit;

// Menu e Página de Configuração Geral do Painel
function bridge_add_admin_menu()
{
    add_options_page(
        'Bridge Tracker Configurações',
        'Bridge Tracker',
        'manage_options',
        'bridge-tracker',
        'bridge_options_page_html'
    );
}
add_action('admin_menu', 'bridge_add_admin_menu');

function bridge_options_page_html()
{
    if (!current_user_can('manage_options')) return;
?>
    <div class="wrap">
        <h1>Bridge Tracker - Configurações de Rastreamento</h1>
        <form action="options.php" method="post">
            <?php
            settings_fields('gtm_options_group');
            do_settings_sections('gtm_options_group');

            // Gancho para os módulos injetarem seus campos na tela
            do_action('gtm_settings_page_after_fields');

            submit_button('Salvar Alterações');
            ?>
        </form>
    </div>
<?php
}

// ============================================================
// AUTO-DETECÇÃO DE FORMULÁRIOS ATIVOS
// ------------------------------------------------------------
// Marca automaticamente os formulários que estiverem instalados
// e ativos. O usuário pode desmarcar depois se quiser opt-out.
// Roda: (1) na ativação do plugin; (2) uma vez após update,
// quando o admin abre qualquer página do painel.
// ============================================================
function bridge_autodetect_active_forms()
{
    $active = get_option('bridge_active_forms', []);
    if (!is_array($active)) $active = [];

    $changed = false;

    // Genérico sempre entra por padrão
    if (!in_array('generic', $active, true)) {
        $active[] = 'generic';
        $changed = true;
    }

    // WPForms (1.7 e 1.8+)
    if ((defined('WPFORMS_VERSION') || class_exists('WPForms')) && !in_array('wpforms', $active, true)) {
        $active[] = 'wpforms';
        $changed = true;
    }

    // Contact Form 7
    if (defined('WPCF7_VERSION') && !in_array('cf7', $active, true)) {
        $active[] = 'cf7';
        $changed = true;
    }

    // Elementor Pro Forms
    if (defined('ELEMENTOR_PRO_VERSION') && !in_array('elementor', $active, true)) {
        $active[] = 'elementor';
        $changed = true;
    }

    if ($changed) {
        update_option('bridge_active_forms', $active);
    }
}

// Roda na ativação do plugin
register_activation_hook(__FILE__, 'bridge_autodetect_active_forms');

// Roda uma vez após o update, na primeira visita ao admin
add_action('admin_init', function () {
    if (get_option('bridge_autodetect_v1_done') === '1') return;
    bridge_autodetect_active_forms();
    update_option('bridge_autodetect_v1_done', '1');
}, 1);

// Segurança: se por algum motivo a opção estiver vazia no frontend,
// também tenta popular na primeira requisição pública.
add_action('init', function () {
    if (get_option('bridge_autodetect_v1_done') === '1') return;
    bridge_autodetect_active_forms();
    update_option('bridge_autodetect_v1_done', '1');
}, 1);

// Carrega os módulos do plugin
require_once plugin_dir_path(__FILE__) . 'modulo-gtm.php';
require_once plugin_dir_path(__FILE__) . 'modulo-cf7-fallback.php';
require_once plugin_dir_path(__FILE__) . 'modulo-facebook.php';
require_once plugin_dir_path(__FILE__) . 'modulo-google-analytics.php';
