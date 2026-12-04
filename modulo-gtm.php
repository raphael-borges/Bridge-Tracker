<?php

/**
 * Módulo GTM: Configurações, Injeção de Scripts e Ouvintes de Eventos (AJAX)
 * Integrado ao Bridge Tracker - com opção unificada bridge_active_forms
 *
 * v1.2.2 — Suporte nativo ao Google Tag Gateway (First-Party Mode / Cloudflare)
 */

if (!defined('ABSPATH')) exit;

// ============================================================
// 1. REGISTRA AS CONFIGURAÇÕES (usando a opção unificada)
// ============================================================
function gtm_register_settings()
{
    register_setting('gtm_options_group', 'gtm_container_id', [
        'type'              => 'string',
        'sanitize_callback' => 'sanitize_text_field',
        'default'           => ''
    ]);
    register_setting('gtm_options_group', 'gtm_gateway_enabled', [
        'type'              => 'string',
        'sanitize_callback' => function ($val) {
            return $val === '1' ? '1' : '0';
        },
        'default'           => '0'
    ]);
    register_setting('gtm_options_group', 'gtm_gateway_path', [
        'type'              => 'string',
        'sanitize_callback' => function ($val) {
            $clean = trim(sanitize_text_field($val));
            if (empty($clean)) return '/metrics';
            return '/' . trim($clean, '/');
        },
        'default'           => '/metrics'
    ]);
    register_setting('gtm_options_group', 'bridge_active_forms', [
        'type'    => 'array',
        'default' => []
    ]);
    register_setting('gtm_options_group', 'gtm_disable_hash', [
        'type'    => 'string',
        'default' => '0'
    ]);
    register_setting('gtm_options_group', 'gtm_default_ddi', [
        'type'              => 'string',
        'sanitize_callback' => 'sanitize_text_field',
        'default'           => '55'
    ]);
    // Campo de JS Customizado (sem sanitize para preservar o código intacto)
    register_setting('gtm_options_group', 'gtm_custom_js_code', [
        'type'    => 'string',
        'default' => ''
    ]);
}
add_action('admin_init', 'gtm_register_settings');

// ============================================================
// 1.1 LÊ O CONTEÚDO DO gtm-events.js COMO TEMPLATE PADRÃO
// ============================================================
function gtm_get_generic_js_template()
{
    $path = plugin_dir_path(__FILE__) . 'js/gtm-events.js';
    if (!file_exists($path)) {
        return "// Arquivo js/gtm-events.js não encontrado.\n// Escreva seu código aqui.";
    }
    return file_get_contents($path);
}

// ============================================================
// 1.2 RETORNA A URL BASE DO GTM (PADRÃO OU GATEWAY FIRST-PARTY)
// ============================================================
function gtm_get_base_url()
{
    $enabled = get_option('gtm_gateway_enabled', '0') === '1';
    if (!$enabled) {
        return 'https://www.googletagmanager.com';
    }

    $path = get_option('gtm_gateway_path', '/metrics');
    $path = '/' . trim($path, '/');

    return ($path === '/') ? '/metrics' : $path;
}

// ============================================================
// 2. ADICIONA OS CAMPOS NA PÁGINA DE CONFIGURAÇÃO (via hook)
// ============================================================
function gtm_settings_page_html_fields()
{
    $gtm_id          = get_option('gtm_container_id', '');
    $gateway_enabled = get_option('gtm_gateway_enabled', '0');
    $gateway_path    = get_option('gtm_gateway_path', '/metrics');
    $active_forms    = get_option('bridge_active_forms', []);
    $disable_hash    = get_option('gtm_disable_hash', '0');
    $default_ddi     = get_option('gtm_default_ddi', '55');
    $custom_js       = get_option('gtm_custom_js_code', '');

    if (!is_array($active_forms)) $active_forms = [];

    // Se ainda não houver nada salvo, mostra o genérico como template inicial
    if (empty(trim($custom_js))) {
        $custom_js = gtm_get_generic_js_template();
    }

    $generic_on = in_array('generic', $active_forms, true);
    $custom_on  = in_array('custom',  $active_forms, true);
?>
    <h2>Google Tag Manager (GTM)</h2>
    <table class="form-table">
        <tr valign="top">
            <th scope="row"><label for="gtm_container_id">ID do Contêiner GTM</label></th>
            <td>
                <input type="text" id="gtm_container_id" name="gtm_container_id"
                    value="<?php echo esc_attr($gtm_id); ?>"
                    placeholder="GTM-XXXXXXX" class="regular-text" />
                <p class="description">Insira o ID do seu contêiner do Google Tag Manager.</p>
            </td>
        </tr>

        <tr valign="top">
            <th scope="row">Google Tag Gateway</th>
            <td>
                <label>
                    <input type="checkbox" id="gtm_gateway_enabled" name="gtm_gateway_enabled" value="1"
                        <?php checked($gateway_enabled, '1'); ?> />
                    <strong>Ativar modo First-Party (Cloudflare / CDN)</strong>
                </label>
                <div style="margin-top: 8px;">
                    <label for="gtm_gateway_path">Caminho (path) do Gateway:</label><br>
                    <input type="text" id="gtm_gateway_path" name="gtm_gateway_path"
                        value="<?php echo esc_attr($gateway_path); ?>"
                        placeholder="/metrics" class="regular-text" style="max-width: 220px;" />
                    <p class="description">Roteia <code>gtm.js</code> e <code>ns.html</code> pelo seu próprio domínio (padrão: <code>/metrics</code>).</p>
                </div>
            </td>
        </tr>

        <tr valign="top">
            <th scope="row">Quais formulários rastrear?</th>
            <td>
                <label>
                    <input type="checkbox" name="bridge_active_forms[]" value="generic"
                        <?php checked($generic_on); ?> />
                    <strong>Formulários Genéricos (HTML)</strong>
                </label><br>
                <label>
                    <input type="checkbox" name="bridge_active_forms[]" value="wpforms"
                        <?php checked(in_array('wpforms', $active_forms, true)); ?> />
                    <strong>WPForms</strong>
                </label><br>
                <label>
                    <input type="checkbox" name="bridge_active_forms[]" value="cf7"
                        <?php checked(in_array('cf7', $active_forms, true)); ?> />
                    <strong>Contact Form 7</strong>
                </label><br>
                <label>
                    <input type="checkbox" name="bridge_active_forms[]" value="elementor"
                        <?php checked(in_array('elementor', $active_forms, true)); ?> />
                    <strong>Elementor Pro Forms</strong>
                </label><br>
                <label>
                    <input type="checkbox" name="bridge_active_forms[]" value="custom"
                        <?php checked($custom_on); ?> />
                    <strong>JS Customizado</strong>
                    <em>(usa apenas o código abaixo — não carrega o genérico automaticamente)</em>
                </label>
                <p class="description">Selecione os tipos de formulário que deseja rastrear no GTM, Facebook (CAPI) e Google Analytics (MP).</p>
            </td>
        </tr>
    </table>

    <?php if ($generic_on && $custom_on): ?>
        <div class="notice notice-warning inline" style="margin: 10px 0;">
            <p><strong>Atenção:</strong> "Formulários Genéricos" e "JS Customizado" estão ambos marcados.
                Se o seu JS customizado já contém a lógica do genérico (por exemplo, foi pré-preenchido com o template),
                você terá <strong>eventos duplicados no dataLayer</strong>. Desmarque "Genérico" ou remova
                a parte duplicada do seu JS.</p>
        </div>
    <?php endif; ?>

    <h2>JS Customizado</h2>
    <table class="form-table">
        <tr valign="top">
            <th scope="row"><label for="gtm_custom_js_code">Seu código JavaScript</label></th>
            <td>
                <textarea id="gtm_custom_js_code" name="gtm_custom_js_code" rows="18"
                    style="width:100%;font-family:monospace;font-size:13px;background:#f6f7f7;"
                    placeholder="// Escreva seu código aqui. Ex.:&#10;document.addEventListener('meuEventoCustom', function (e) {&#10;    bridgeBuildEventData({&#10;        email: e.detail.email,&#10;        phone: e.detail.phone,&#10;        form_name: 'Meu Form Personalizado',&#10;        form_id: 'custom-form-1'&#10;    });&#10;});"><?php echo esc_textarea($custom_js); ?></textarea>

                <p class="description">
                    Este código roda <strong>depois</strong> do helpers/genérico, então você tem acesso a:<br>
                    <code>bridgeBuildEventData(options)</code> — empurra o evento completo no dataLayer (GTM + Meta + Google Ads)<br>
                    <code>getSha256(str)</code> — gera hash SHA-256<br>
                    <code>formatPhoneE164(raw)</code> — normaliza telefone para E.164<br>
                    <code>phoneForHash(raw)</code> — telefone pronto para hash (sem <code>+</code>)<br>
                    <code>bridgeGenerateEventId(prefix)</code> — gera <code>event_id</code> único
                </p>

                <textarea id="bridge-template-src" style="display:none;"><?php echo esc_textarea(gtm_get_generic_js_template()); ?></textarea>
                <button type="button" class="button button-secondary" id="bridge-restore-template" style="margin-top:8px;">
                    ↩ Restaurar template genérico
                </button>
            </td>
        </tr>
    </table>

    <script>
        (function() {
            var btn = document.getElementById('bridge-restore-template');
            var src = document.getElementById('bridge-template-src');
            if (!btn || !src) return;
            btn.addEventListener('click', function() {
                if (!confirm('Substituir o código atual pelo template do genérico? (não salva até você clicar em Salvar Alterações)')) return;
                document.getElementById('gtm_custom_js_code').value = src.value;
            });
        })();
    </script>
<?php
}
add_action('gtm_settings_page_after_fields', 'gtm_settings_page_html_fields');

// ============================================================
// 3. AVISO DE HTTPS (opcional)
// ============================================================
function gtm_https_notice()
{
    if (!is_ssl()) {
        echo '<div class="notice notice-warning"><p><strong>Atenção:</strong> Seu site está em <strong>HTTP</strong>. O hash SHA-256 do e‑mail (usado para rastreamento) só é gerado em conexões HTTPS. Ative SSL para garantir o funcionamento.</p></div>';
    }
}
add_action('gtm_settings_page_after_fields', 'gtm_https_notice', 5);

// ============================================================
// 4. INJEÇÃO DOS SCRIPTS DO GTM NO HEAD E BODY
// ============================================================
function gtm_add_head_script()
{
    $gtm_id = get_option('gtm_container_id');
    if (empty($gtm_id)) return;

    $base_url = gtm_get_base_url();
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
            j.src = '<?php echo esc_js($base_url); ?>/gtm.js?id=' + i + dl;
            f.parentNode.insertBefore(j, f);
        })(window, document, 'script', 'dataLayer', '<?php echo esc_js($gtm_id); ?>');
    </script>
    <!-- End Google Tag Manager -->
<?php
}
add_action('wp_head', 'gtm_add_head_script', 0);

function gtm_add_body_script()
{
    $gtm_id = get_option('gtm_container_id');
    if (empty($gtm_id)) return;

    $base_url = gtm_get_base_url();
?>
    <!-- Google Tag Manager (noscript) -->
    <noscript><iframe src="<?php echo esc_attr($base_url); ?>/ns.html?id=<?php echo esc_attr($gtm_id); ?>"
            height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>
    <!-- End Google Tag Manager (noscript) -->
<?php
}
if (function_exists('wp_body_open')) {
    add_action('wp_body_open', 'gtm_add_body_script', 0);
} else {
    add_action('wp_footer', 'gtm_add_body_script', 0);
}

// ============================================================
// 5. ENFILEIRAMENTO DOS SCRIPTS DE EVENTOS
// ------------------------------------------------------------
// O enfileiramento NÃO depende do GTM container ID.
// Os helpers carregam sempre que houver algum formulário marcado.
// ============================================================
function gtm_enqueue_event_scripts()
{
    $active_forms = get_option('bridge_active_forms', []);
    if (!is_array($active_forms)) $active_forms = [];

    // Nada marcado → nada para rastrear
    if (empty($active_forms)) return;

    $module_url = plugin_dir_url(__FILE__);

    // 1. Helpers — dependência de TODOS os módulos (GTM, Meta, GA4, custom)
    wp_register_script('gtm-helpers', $module_url . 'js/gtm-helpers.js', [], '3', true);
    wp_localize_script('gtm-helpers', 'bridge_settings', [
        'default_ddi'  => get_option('gtm_default_ddi', '55'),
        'disable_hash' => get_option('gtm_disable_hash', '0')
    ]);
    wp_enqueue_script('gtm-helpers');

    // 2. Genérico (só quando "generic" estiver marcado)
    if (in_array('generic', $active_forms, true)) {
        wp_enqueue_script('gtm-events', $module_url . 'js/gtm-events.js', ['gtm-helpers'], '3', true);
    }

    // 3. Contact Form 7 — usa WPCF7_VERSION como detecção canônica
    if (in_array('cf7', $active_forms, true) && defined('WPCF7_VERSION')) {
        wp_enqueue_script('gtm-cf7', $module_url . 'js/gtm-cf7.js', ['gtm-helpers'], '3', true);
    }

    // 4. WPForms — detecção por constante (mais confiável que class_exists)
    if (in_array('wpforms', $active_forms, true) && (defined('WPFORMS_VERSION') || class_exists('WPForms'))) {
        wp_enqueue_script('gtm-wpforms', $module_url . 'js/gtm-wpforms.js', ['gtm-helpers'], '3', true);
    }

    // 5. Elementor Pro
    if (in_array('elementor', $active_forms, true) && defined('ELEMENTOR_PRO_VERSION')) {
        wp_enqueue_script('gtm-elementor', $module_url . 'js/gtm-elementor.js', ['gtm-helpers'], '3', true);
    }
}
add_action('wp_enqueue_scripts', 'gtm_enqueue_event_scripts');

// ============================================================
// 5.1 INJEÇÃO DO JS CUSTOMIZADO (rodapé, depois do gtm-events)
// ============================================================
function gtm_output_custom_js()
{
    $active_forms = get_option('bridge_active_forms', []);
    if (!is_array($active_forms) || !in_array('custom', $active_forms, true)) return;

    $code = get_option('gtm_custom_js_code', '');
    if (empty(trim($code))) return;

    // Evita quebra prematura do <script> caso o usuário cole "</script>" no código
    $code = str_replace('</script>', '<\/script>', $code);
?>
    <!-- Bridge Tracker - Custom JS -->
    <script>
        <?php echo $code; ?>
    </script>
    <!-- /Bridge Tracker - Custom JS -->
<?php
}
add_action('wp_footer', 'gtm_output_custom_js', 25);

// ============================================================
// 6. PONTE DE COMPATIBILIDADE JQUERY -> NATIVO
// ------------------------------------------------------------
// WPForms 1.8+ NÃO usa mais jQuery events. Dispara CustomEvent
// nativo em document e/ou no form. Cobre os dois + o legado jQuery.
// ============================================================
function gtm_add_events_compatibility()
{
    $active_forms = get_option('bridge_active_forms', []);
    if (!is_array($active_forms)) $active_forms = [];

    $wpforms_on   = in_array('wpforms', $active_forms, true);
    $elementor_on = in_array('elementor', $active_forms, true);

    if (!$wpforms_on && !$elementor_on) return;
?>
    <script>
        (function() {
            // ---------- WPForms (1.8+ nativo + 1.7 jQuery legado) ----------
            <?php if ($wpforms_on) : ?>
                    (function() {
                        var fired = new WeakSet();

                        function fireFromForm(formEl, response) {
                            if (!formEl || formEl.tagName !== 'FORM') return;
                            if (fired.has(formEl)) return;
                            fired.add(formEl);
                            document.dispatchEvent(new CustomEvent('wpformsAjaxSubmitSuccess_native', {
                                detail: {
                                    form: formEl,
                                    response: response || null
                                }
                            }));
                        }

                        // 1. CustomEvent nativo disparado em DOCUMENT (WPForms 1.8.x)
                        document.addEventListener('wpformsAjaxSubmitSuccess', function(e) {
                            var formEl = (e.target && e.target.tagName === 'FORM') ? e.target : null;
                            if (!formEl) {
                                var id = e.detail && (e.detail.formId || e.detail.form_id);
                                if (id) formEl = document.querySelector('form[data-formid="' + id + '"]');
                            }
                            fireFromForm(formEl, e.detail);
                        }, true); // capture — pega antes de qualquer stopPropagation

                        // 2. CustomEvent nativo disparado no PRÓPRIO FORM (algumas versões)
                        document.addEventListener('wpformsAjaxSubmitSuccess', function(e) {
                            if (e.target && e.target.tagName === 'FORM') {
                                fireFromForm(e.target, e.detail);
                            }
                        }, false);

                        // 3. Fallback: também escuta o evento do jQuery (1.7 e anteriores)
                        if (typeof jQuery !== 'undefined') {
                            jQuery(document).on('wpformsAjaxSubmitSuccess', function(e, response, $form) {
                                var formEl = ($form && $form[0]) ? $form[0] : (e.target && e.target.tagName === 'FORM' ? e.target : null);
                                fireFromForm(formEl, response);
                            });
                        }
                    })();
            <?php endif; ?>

            // ---------- Elementor Pro ----------
            <?php if ($elementor_on) : ?>
                if (typeof jQuery !== 'undefined') {
                    jQuery(document).on('submit_success', function(e, response) {
                        var formEl = e.target;
                        document.dispatchEvent(new CustomEvent('elementorSubmitSuccess_native', {
                            detail: {
                                form: formEl,
                                response: response
                            }
                        }));
                    });
                }
            <?php endif; ?>
        })();
    </script>
<?php
}
add_action('wp_footer', 'gtm_add_events_compatibility', 20);
