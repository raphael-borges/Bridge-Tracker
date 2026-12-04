<?php

/**
 * Remove as opções do plugin ao excluí-lo pelo painel (não roda ao apenas desativar).
 */

if (!defined('WP_UNINSTALL_PLUGIN')) exit;

$options = [
    'gtm_container_id', 'gtm_inject', 'gtm_gateway_enabled', 'gtm_gateway_path', 'bridge_active_forms',
    'gtm_disable_hash', 'gtm_default_ddi', 'gtm_custom_js_code',
    'fb_pixel_id', 'fb_inject_pixel', 'fb_server_events', 'fb_capi_token', 'fb_test_event_code', 'fb_enable_pageview_capi', 'fb_capi_last_debug',
    'ga_measurement_id', 'ga_inject_gtag', 'ga_server_events', 'ga_api_secret', 'ga_enable_pageview_mp', 'ga_mp_last_debug',
    'bridge_autodetect_v1_done', 'bridge_db_version',
];

foreach ($options as $option) {
    delete_option($option);
}
