<?php

/**
 * Registro centralizado de todas as opções do plugin, com validação.
 * Todas ficam no grupo "gtm_options_group" (mantido por compatibilidade).
 */

if (!defined('ABSPATH')) exit;

/** Mostra um erro de validação uma única vez (o WP pode sanitizar duas vezes). */
function bridge_settings_error($code, $message)
{
    static $shown = [];
    if (isset($shown[$code])) return;
    $shown[$code] = true;
    add_settings_error('bridge_tracker', $code, $message, 'error');
}

function bridge_sanitize_bool($val)
{
    return ($val === '1' || $val === 1 || $val === true) ? '1' : '0';
}

/** Valida contra uma regex; se inválido, mantém o valor anterior e mostra erro. */
function bridge_sanitize_pattern($option, $pattern, $label, $example, $transform = 'strtoupper')
{
    return function ($val) use ($option, $pattern, $label, $example, $transform) {
        $val = trim(sanitize_text_field((string) $val));
        if ($transform) $val = $transform($val);
        if ($val === '' || preg_match($pattern, $val)) return $val;

        bridge_settings_error($option, sprintf('%s inválido: "%s". Formato esperado: %s. O valor anterior foi mantido.', $label, esc_html($val), $example));
        return get_option($option, '');
    };
}

function bridge_register_settings()
{
    $group = 'gtm_options_group';

    // ---------------- GTM ----------------
    register_setting($group, 'gtm_container_id', [
        'type'              => 'string',
        'default'           => '',
        'sanitize_callback' => bridge_sanitize_pattern('gtm_container_id', '/^GTM-[A-Z0-9]{4,12}$/', 'ID do GTM', 'GTM-XXXXXXX'),
    ]);
    register_setting($group, 'gtm_inject', [
        'type' => 'string', 'default' => '1', 'sanitize_callback' => 'bridge_sanitize_bool',
    ]);
    register_setting($group, 'gtm_gateway_enabled', [
        'type' => 'string', 'default' => '0', 'sanitize_callback' => 'bridge_sanitize_bool',
    ]);
    register_setting($group, 'gtm_gateway_path', [
        'type'              => 'string',
        'default'           => '/metrics',
        'sanitize_callback' => function ($val) {
            $clean = trim(preg_replace('#[^A-Za-z0-9_\-/]#', '', (string) $val), '/');
            return $clean === '' ? '/metrics' : '/' . $clean;
        },
    ]);

    // ---------------- Formulários ----------------
    register_setting($group, 'bridge_active_forms', [
        'type'              => 'array',
        'default'           => [],
        'sanitize_callback' => function ($val) {
            if (!is_array($val)) return [];
            return array_values(array_intersect(array_keys(bridge_form_integrations()), array_map('strval', $val)));
        },
    ]);
    register_setting($group, 'gtm_disable_hash', [
        'type' => 'string', 'default' => '0', 'sanitize_callback' => 'bridge_sanitize_bool',
    ]);
    register_setting($group, 'gtm_default_ddi', [
        'type'              => 'string',
        'default'           => '55',
        'sanitize_callback' => function ($val) {
            $digits = substr(preg_replace('/\D/', '', (string) $val), 0, 4);
            return $digits === '' ? '55' : $digits;
        },
    ]);
    register_setting($group, 'gtm_custom_js_code', [
        'type'              => 'string',
        'default'           => '',
        'sanitize_callback' => function ($val) {
            // Só quem pode publicar HTML/JS sem filtro (admin de site único ou super admin) altera o código.
            if (!current_user_can('unfiltered_html')) {
                if ((string) $val !== (string) get_option('gtm_custom_js_code', '')) bridge_settings_error('gtm_custom_js_code', 'Seu usuário não tem permissão para salvar JavaScript (unfiltered_html). O código anterior foi mantido.');
                return get_option('gtm_custom_js_code', '');
            }
            return (string) $val; // options.php já aplica wp_unslash
        },
    ]);

    // ---------------- Meta ----------------
    register_setting($group, 'fb_pixel_id', [
        'type'              => 'string',
        'default'           => '',
        'sanitize_callback' => bridge_sanitize_pattern('fb_pixel_id', '/^\d{6,20}$/', 'ID do Pixel', 'somente números (ex.: 1234567890123456)', null),
    ]);
    register_setting($group, 'fb_inject_pixel', [
        'type' => 'string', 'default' => '1', 'sanitize_callback' => 'bridge_sanitize_bool',
    ]);
    register_setting($group, 'fb_server_events', [
        'type' => 'string', 'default' => '1', 'sanitize_callback' => 'bridge_sanitize_bool',
    ]);
    register_setting($group, 'fb_capi_token', [
        'type' => 'string', 'default' => '', 'sanitize_callback' => function ($val) {
            return preg_replace('/\s+/', '', sanitize_text_field((string) $val));
        },
    ]);
    register_setting($group, 'fb_test_event_code', [
        'type' => 'string', 'default' => '', 'sanitize_callback' => function ($val) {
            return strtoupper(trim(sanitize_text_field((string) $val)));
        },
    ]);
    register_setting($group, 'fb_enable_pageview_capi', [
        'type' => 'string', 'default' => '0', 'sanitize_callback' => 'bridge_sanitize_bool',
    ]);

    // ---------------- GA4 ----------------
    register_setting($group, 'ga_measurement_id', [
        'type'              => 'string',
        'default'           => '',
        'sanitize_callback' => bridge_sanitize_pattern('ga_measurement_id', '/^G-[A-Z0-9]{4,15}$/', 'Measurement ID do GA4', 'G-XXXXXXXXXX'),
    ]);
    register_setting($group, 'ga_inject_gtag', [
        'type' => 'string', 'default' => '1', 'sanitize_callback' => 'bridge_sanitize_bool',
    ]);
    register_setting($group, 'ga_server_events', [
        'type' => 'string', 'default' => '1', 'sanitize_callback' => 'bridge_sanitize_bool',
    ]);
    register_setting($group, 'ga_api_secret', [
        'type' => 'string', 'default' => '', 'sanitize_callback' => function ($val) {
            return trim(sanitize_text_field((string) $val));
        },
    ]);
    register_setting($group, 'ga_enable_pageview_mp', [
        'type' => 'string', 'default' => '0', 'sanitize_callback' => 'bridge_sanitize_bool',
    ]);
}
add_action('admin_init', 'bridge_register_settings');
