<?php

/**
 * Painel administrativo: Configurações → Bridge Tracker.
 *
 * Todas as abas ficam dentro de UM único <form>: o options.php salva todas as opções
 * do grupo de uma vez, e um campo ausente no POST seria apagado.
 */

if (!defined('ABSPATH')) exit;

// ============================================================
// 1. MENU, LINK NA LISTA DE PLUGINS E ASSETS
// ============================================================
function bridge_add_admin_menu()
{
    $hook = add_options_page('Bridge Tracker', 'Bridge Tracker', 'manage_options', 'bridge-tracker', 'bridge_options_page_html');
    add_action('admin_enqueue_scripts', function ($current) use ($hook) {
        if ($current === $hook) bridge_admin_assets();
    });
}
add_action('admin_menu', 'bridge_add_admin_menu');

function bridge_settings_url()
{
    return admin_url('options-general.php?page=bridge-tracker');
}

add_filter('plugin_action_links_' . plugin_basename(BRIDGE_TRACKER_FILE), function ($links) {
    array_unshift($links, '<a href="' . esc_url(bridge_settings_url()) . '">Configurações</a>');
    return $links;
});

function bridge_admin_assets()
{
    $ver = BRIDGE_TRACKER_VERSION;
    wp_enqueue_style('bridge-admin', BRIDGE_TRACKER_URL . 'assets/admin.css', [], $ver . '.' . (int) @filemtime(BRIDGE_TRACKER_DIR . 'assets/admin.css'));
    wp_enqueue_script('bridge-admin', BRIDGE_TRACKER_URL . 'assets/admin.js', [], $ver . '.' . (int) @filemtime(BRIDGE_TRACKER_DIR . 'assets/admin.js'), true);

    // Editor com destaque de sintaxe para o JS customizado (respeita a preferência do usuário)
    $editor = current_user_can('unfiltered_html') ? wp_enqueue_code_editor(['type' => 'text/javascript']) : false;

    wp_localize_script('bridge-admin', 'bridgeAdmin', [
        'ajaxUrl'  => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('bridge_admin'),
        'editor'   => $editor ?: null,
        'template' => gtm_get_custom_js_template(),
    ]);
}

// ============================================================
// 2. STATUS (usado na visão geral e nos selos das abas)
// ============================================================
function bridge_get_status()
{
    $forms    = bridge_get_active_forms();
    $detected = array_filter(['cf7', 'wpforms', 'elementor'], 'bridge_form_plugin_detected');

    return [
        'gtm'       => (bool) gtm_container_injected(),
        'gtm_id'    => (bool) get_option('gtm_container_id'),
        'pixel'     => (bool) get_option('fb_pixel_id'),
        'pixel_on'  => (bool) fb_pixel_injected(),
        'gtag_on'   => (bool) ga_gtag_injected(),
        'capi'      => fb_capi_enabled(),
        'capi_keys' => (bool) fb_capi_is_configured(),
        'ga4'       => (bool) get_option('ga_measurement_id'),
        'mp'        => ga_mp_enabled(),
        'mp_keys'   => (bool) ga_mp_is_configured(),
        'forms'     => $forms,
        'detected'  => $detected,
        'untracked' => array_values(array_diff($detected, $forms)),
        'missing'   => array_values(array_filter($forms, function ($f) {
            return !bridge_form_plugin_detected($f);
        })),
        'https'     => is_ssl(),
        'cache'     => defined('WP_CACHE') && WP_CACHE,
    ];
}

/** Selo de status (verde/cinza/amarelo). */
function bridge_badge($state, $on = 'Ativo', $off = 'Desativado')
{
    $class = $state === 'warn' ? 'is-warn' : ($state ? 'is-on' : 'is-off');
    $text  = $state === 'warn' ? $on : ($state ? $on : $off);
    return '<span class="bt-badge ' . $class . '">' . esc_html($text) . '</span>';
}

// ============================================================
// 3. PÁGINA
// ============================================================
function bridge_options_page_html()
{
    if (!current_user_can('manage_options')) return;

    $s     = bridge_get_status();
    $tabs  = [
        'overview' => 'Visão geral',
        'gtm'      => 'Google Tag Manager',
        'forms'    => 'Formulários',
        'meta'     => 'Meta (Facebook)',
        'ga4'      => 'Google Analytics 4',
        'custom'   => 'JS customizado',
    ];
?>
    <div class="wrap bt-wrap">
        <div class="bt-header">
            <h1>Bridge Tracker <span class="bt-version">v<?php echo esc_html(BRIDGE_TRACKER_VERSION); ?></span></h1>
            <p>Rastreamento de conversões para Google Tag Manager, Meta (Pixel + CAPI) e Google Analytics 4.</p>
        </div>
        <hr class="wp-header-end">

        <nav class="nav-tab-wrapper bt-tabs" role="tablist">
            <?php foreach ($tabs as $id => $label) : ?>
                <a href="#<?php echo esc_attr($id); ?>" class="nav-tab" role="tab" data-tab="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></a>
            <?php endforeach; ?>
        </nav>

        <form action="options.php" method="post" id="bt-form">
            <?php settings_fields('gtm_options_group'); ?>

            <?php
            bridge_tab_overview($s);
            bridge_tab_gtm();
            bridge_tab_forms($s);
            bridge_tab_meta($s);
            bridge_tab_ga4($s);
            bridge_tab_custom();
            ?>

            <div class="bt-savebar">
                <?php submit_button('Salvar alterações', 'primary', 'submit', false); ?>
                <span class="bt-dirty" hidden>Há alterações não salvas.</span>
            </div>
        </form>
    </div>
<?php
}

// ------------------------------------------------------------
// Aba: Visão geral
// ------------------------------------------------------------
function bridge_tab_overview($s)
{
    $labels = bridge_form_integrations();
?>
    <section class="bt-panel" data-panel="overview">
        <div class="bt-cards">
            <div class="bt-card">
                <?php
                if ($s['gtm'])        [$st, $lb, $tx] = [true, 'Ativo', 'Contêiner <code>' . esc_html(get_option('gtm_container_id')) . '</code> instalado em todas as páginas.'];
                elseif ($s['gtm_id']) [$st, $lb, $tx] = ['warn', 'Código desligado', 'O plugin não insere o contêiner. Os eventos dos formulários continuam indo para o <code>dataLayer</code>, para um GTM instalado por outro meio.'];
                else                  [$st, $lb, $tx] = [false, '', 'Informe o ID do contêiner para instalar o GTM.'];
                ?>
                <h3>Google Tag Manager <?php echo bridge_badge($st, $lb, 'Não configurado'); ?></h3>
                <p><?php echo $tx; // phpcs:ignore -- texto fixo, ID escapado acima ?></p>
                <a href="#gtm" class="bt-link" data-goto="gtm">Configurar →</a>
            </div>
            <div class="bt-card">
                <?php
                if ($s['pixel_on'] && $s['capi'])  [$st, $lb, $tx] = [true, 'Pixel + CAPI', 'Pixel no site e Leads também pelo servidor, com deduplicação.'];
                elseif ($s['capi'])                [$st, $lb, $tx] = [true, 'Só servidor', 'Código do Pixel não é inserido no site; eventos enviados apenas pela CAPI.'];
                elseif ($s['pixel_on'])            [$st, $lb, $tx] = ['warn', 'Só Pixel', $s['capi_keys'] ? 'Envio pelo servidor desligado: os Leads vão só pelo navegador.' : 'Adicione o token da CAPI para enviar Leads também pelo servidor.'];
                elseif ($s['pixel'])               [$st, $lb, $tx] = ['warn', 'Inativo', $s['capi_keys'] ? 'Código do Pixel e envio pelo servidor estão desligados: nada é enviado.' : 'O código do Pixel está desligado e falta o token da CAPI: nada é enviado.'];
                else                               [$st, $lb, $tx] = [false, '', 'Informe o ID do Pixel para começar.'];
                ?>
                <h3>Meta <?php echo bridge_badge($st, $lb, 'Não configurado'); ?></h3>
                <p><?php echo esc_html($tx); ?></p>
                <a href="#meta" class="bt-link" data-goto="meta">Configurar →</a>
            </div>
            <div class="bt-card">
                <?php
                if ($s['gtag_on'] && $s['mp'])  [$st, $lb, $tx] = [true, 'gtag + MP', 'gtag no site e Leads também pelo servidor (Measurement Protocol).'];
                elseif ($s['mp'])               [$st, $lb, $tx] = [true, 'Só servidor', 'gtag.js não é inserido no site; eventos enviados apenas pelo Measurement Protocol.'];
                elseif ($s['gtag_on'])          [$st, $lb, $tx] = ['warn', 'Só gtag', $s['mp_keys'] ? 'Envio pelo servidor desligado: os Leads vão só pelo navegador.' : 'Adicione o API Secret para enviar Leads também pelo servidor.'];
                elseif ($s['ga4'])              [$st, $lb, $tx] = ['warn', 'Inativo', $s['mp_keys'] ? 'gtag e envio pelo servidor estão desligados: nada é enviado.' : 'O gtag está desligado e falta o API Secret: nada é enviado.'];
                else                            [$st, $lb, $tx] = [false, '', 'Opcional se o GA4 já estiver configurado dentro do GTM.'];
                ?>
                <h3>Google Analytics 4 <?php echo bridge_badge($st, $lb, 'Não configurado'); ?></h3>
                <p><?php echo esc_html($tx); ?></p>
                <a href="#ga4" class="bt-link" data-goto="ga4">Configurar →</a>
            </div>
            <div class="bt-card">
                <h3>Formulários <?php echo bridge_badge(!empty($s['forms']), count($s['forms']) . ' ativo(s)', 'Nenhum'); ?></h3>
                <p>
                    <?php if ($s['forms']) : ?>
                        <?php echo esc_html(implode(', ', array_map(function ($f) use ($labels) {
                            return $labels[$f] ?? $f;
                        }, $s['forms']))); ?>
                    <?php else : ?>
                        Nenhum formulário está sendo rastreado.
                    <?php endif; ?>
                </p>
                <a href="#forms" class="bt-link" data-goto="forms">Configurar →</a>
            </div>
        </div>

        <h2>Verificações</h2>
        <ul class="bt-checks">
            <?php if ($s['untracked']) : ?>
                <li class="is-warn">Detectado mas <strong>não rastreado</strong>: <?php echo esc_html(implode(', ', array_map(function ($f) use ($labels) {
                                                                                        return $labels[$f];
                                                                                    }, $s['untracked']))); ?>. <a href="#forms" data-goto="forms">Ativar</a></li>
            <?php endif; ?>
            <?php if ($s['missing']) : ?>
                <li class="is-warn">Marcado mas o plugin <strong>não está ativo</strong>: <?php echo esc_html(implode(', ', array_map(function ($f) use ($labels) {
                                                                                            return $labels[$f];
                                                                                        }, $s['missing']))); ?>. Nada é carregado para ele.</li>
            <?php endif; ?>
            <?php if (!$s['https']) : ?>
                <li class="is-warn">O site está em <strong>HTTP</strong>. O hash SHA-256 continua funcionando (fallback em JS), mas Meta e Google recomendam HTTPS.</li>
            <?php endif; ?>
            <?php if ($s['cache'] && (get_option('fb_enable_pageview_capi') === '1' || get_option('ga_enable_pageview_mp') === '1')) : ?>
                <li class="is-warn">Cache de página detectado: páginas servidas do cache <strong>não disparam o PageView server-side</strong>. O PageView do navegador continua normal.</li>
            <?php endif; ?>
            <?php if ($s['gtm'] && $s['gtag_on']) : ?>
                <li class="is-info">GTM e gtag do GA4 estão ambos ativos. Se o GA4 também estiver configurado dentro do GTM, os eventos serão contados em dobro. <a href="#ga4" data-goto="ga4">Desligar o gtag</a></li>
            <?php endif; ?>
            <?php if ($s['gtm'] && $s['pixel_on']) : ?>
                <li class="is-info">GTM e Meta Pixel estão ambos ativos. Se o Pixel também estiver no GTM, ele carrega duas vezes. <a href="#meta" data-goto="meta">Desligar o código do Pixel</a></li>
            <?php endif; ?>
            <?php if (!$s['untracked'] && !$s['missing'] && $s['https'] && ($s['gtm_id'] || $s['pixel'] || $s['ga4'])) : ?>
                <li class="is-ok">Tudo certo com as integrações configuradas.</li>
            <?php endif; ?>
        </ul>
    </section>
<?php
}

// ------------------------------------------------------------
// Aba: GTM
// ------------------------------------------------------------
function bridge_tab_gtm()
{
    $gateway = get_option('gtm_gateway_enabled', '0');
?>
    <section class="bt-panel" data-panel="gtm">
        <table class="form-table" role="presentation">
        <tbody>
            <tr>
                <th scope="row"><label for="gtm_container_id">ID do contêiner</label></th>
                <td>
                    <input type="text" id="gtm_container_id" name="gtm_container_id" value="<?php echo esc_attr(get_option('gtm_container_id', '')); ?>"
                        placeholder="GTM-XXXXXXX" class="regular-text code" pattern="[Gg][Tt][Mm]-[A-Za-z0-9]{4,12}" autocomplete="off" />
                    <p class="description">Em <em>tagmanager.google.com</em>, no topo do contêiner. Deixe vazio para não instalar o GTM.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">Código no site</th>
                <td>
                    <label class="bt-toggle">
                        <input type="checkbox" name="gtm_inject" value="1" <?php checked(get_option('gtm_inject', '1'), '1'); ?> data-controls="bt-gtm-code" />
                        Inserir o contêiner do GTM nas páginas
                    </label>
                    <p class="description">Desmarque se o GTM já é instalado pelo tema ou por outro plugin. Os eventos dos formulários (<code>generate_lead</code>) continuam sendo enviados ao <code>dataLayer</code>.</p>
                </td>
            </tr>
        </tbody>
        <tbody id="bt-gtm-code">
            <tr>
                <th scope="row">Google Tag Gateway</th>
                <td>
                    <label class="bt-toggle">
                        <input type="checkbox" id="gtm_gateway_enabled" name="gtm_gateway_enabled" value="1" <?php checked($gateway, '1'); ?> data-controls="bt-gateway-path" />
                        Carregar o GTM pelo meu próprio domínio (first-party via Cloudflare/CDN)
                    </label>
                    <div id="bt-gateway-path" class="bt-sub">
                        <label for="gtm_gateway_path">Caminho do gateway</label><br>
                        <input type="text" id="gtm_gateway_path" name="gtm_gateway_path" value="<?php echo esc_attr(get_option('gtm_gateway_path', '/metrics')); ?>"
                            placeholder="/metrics" class="regular-text code" style="max-width:220px" />
                        <p class="description">Só ative depois de configurar o gateway na CDN. Caso contrário o GTM deixa de carregar.</p>
                    </div>
                </td>
            </tr>
        </tbody>
        </table>
    </section>
<?php
}

// ------------------------------------------------------------
// Aba: Formulários
// ------------------------------------------------------------
function bridge_tab_forms($s)
{
    $active = $s['forms'];
    $desc   = [
        'generic'   => 'Qualquer &lt;form&gt; comum (exceto busca, login, comentários e WooCommerce). Para ignorar um form, adicione <code>data-bridge-ignore</code>.',
        'cf7'       => 'Evento <code>wpcf7mailsent</code> + fallback quando o JS do CF7 não carrega.',
        'wpforms'   => 'Envios via AJAX do WPForms (Lite e Pro).',
        'elementor' => 'Formulários do Elementor Pro.',
        'custom'    => 'Carrega o código da aba <a href="#custom" data-goto="custom">JS customizado</a>.',
    ];
?>
    <section class="bt-panel" data-panel="forms">
        <p>Os formulários marcados enviam <code>generate_lead</code> ao dataLayer (GTM) e, se configurados, Lead à Meta CAPI e ao GA4 pelo servidor.</p>
        <div class="bt-forms">
            <?php foreach (bridge_form_integrations() as $key => $label) :
                $detected = bridge_form_plugin_detected($key);
                $needs_plugin = in_array($key, ['cf7', 'wpforms', 'elementor'], true);
            ?>
                <label class="bt-form-item<?php echo $detected ? '' : ' is-missing'; ?>">
                    <input type="checkbox" name="bridge_active_forms[]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, $active, true)); ?> />
                    <span>
                        <strong><?php echo esc_html($label); ?></strong>
                        <?php if ($needs_plugin) echo bridge_badge($detected, 'Plugin detectado', 'Plugin não instalado'); ?>
                        <small><?php echo wp_kses($desc[$key], ['code' => [], 'a' => ['href' => [], 'data-goto' => []]]); ?></small>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>

        <p class="bt-notice-inline is-warn" data-show-when="generic+custom" hidden>
            "Formulários genéricos" e "JS customizado" estão marcados juntos. Se o seu código também escuta o <code>submit</code> dos forms, haverá eventos duplicados.
        </p>

        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="gtm_default_ddi">DDI padrão</label></th>
                <td>
                    <input type="text" id="gtm_default_ddi" name="gtm_default_ddi" value="<?php echo esc_attr(get_option('gtm_default_ddi') ?: '55'); ?>"
                        class="small-text code" inputmode="numeric" maxlength="4" />
                    <p class="description">Adicionado a telefones digitados sem código do país (55 = Brasil). Números iniciados com <code>+</code> são mantidos.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">Modo debug</th>
                <td>
                    <label class="bt-toggle">
                        <input type="checkbox" name="gtm_disable_hash" value="1" <?php checked(get_option('gtm_disable_hash', '0'), '1'); ?> />
                        Enviar também e-mail e telefone <strong>sem hash</strong> no dataLayer
                    </label>
                    <p class="description">Use apenas para testes: expõe dados pessoais no navegador. Desative em produção.</p>
                </td>
            </tr>
        </table>
    </section>
<?php
}

// ------------------------------------------------------------
// Componentes reutilizáveis
// ------------------------------------------------------------
function bridge_secret_field($name, $placeholder = '')
{
?>
    <span class="bt-secret">
        <input type="password" id="<?php echo esc_attr($name); ?>" name="<?php echo esc_attr($name); ?>" value="<?php echo esc_attr(get_option($name, '')); ?>"
            class="regular-text code" autocomplete="new-password" spellcheck="false" placeholder="<?php echo esc_attr($placeholder); ?>" />
        <button type="button" class="button bt-reveal" aria-controls="<?php echo esc_attr($name); ?>">Mostrar</button>
    </span>
<?php
}

function bridge_diagnostic_box($option, $test_action, $test_label, $test_help)
{
    $log = get_option($option, '');
?>
    <div class="bt-diagnostic" data-log="<?php echo esc_attr($option); ?>">
        <div class="bt-diagnostic-actions">
            <button type="button" class="button button-secondary" data-test="<?php echo esc_attr($test_action); ?>"><?php echo esc_html($test_label); ?></button>
            <button type="button" class="button-link bt-clear-log" data-option="<?php echo esc_attr($option); ?>">Limpar log</button>
            <span class="bt-test-result" aria-live="polite"></span>
        </div>
        <p class="description"><?php echo wp_kses_post($test_help); ?></p>
        <pre class="bt-log"><?php echo $log ? esc_html($log) : 'Nenhum envio registrado ainda.'; ?></pre>
    </div>
<?php
}

// ------------------------------------------------------------
// Aba: Meta
// ------------------------------------------------------------
function bridge_tab_meta($s)
{
?>
    <section class="bt-panel" data-panel="meta">
        <table class="form-table" role="presentation">
        <tbody>
            <tr>
                <th scope="row"><label for="fb_pixel_id">ID do Pixel</label></th>
                <td>
                    <input type="text" id="fb_pixel_id" name="fb_pixel_id" value="<?php echo esc_attr(get_option('fb_pixel_id', '')); ?>"
                        placeholder="1234567890123456" class="regular-text code" inputmode="numeric" pattern="\d{6,20}" autocomplete="off" />
                    <p class="description">Gerenciador de Eventos → Fontes de dados. Usado pelo código do Pixel e pela Conversions API.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">Código no site</th>
                <td>
                    <label class="bt-toggle">
                        <input type="checkbox" name="fb_inject_pixel" value="1" <?php checked(get_option('fb_inject_pixel', '1'), '1'); ?> />
                        Inserir o código do Meta Pixel nas páginas
                    </label>
                    <p class="description">Desmarque para usar <strong>apenas os eventos de servidor</strong> (CAPI), por exemplo quando o Pixel já é instalado pelo GTM. Nesse caso, use <code>{{event_id}}</code> como Event ID na tag do GTM para deduplicar os Leads.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">Envio pelo servidor</th>
                <td>
                    <label class="bt-toggle">
                        <input type="checkbox" name="fb_server_events" value="1" <?php checked(get_option('fb_server_events', '1'), '1'); ?> data-controls="bt-fb-server" />
                        Enviar eventos pela Conversions API (CAPI)
                    </label>
                    <p class="description">Envia os Leads dos formulários (e o PageView, se ligado) direto do servidor para a Meta. Desmarque para pausar o envio sem apagar o token.</p>
                </td>
            </tr>
        </tbody>
        <tbody id="bt-fb-server">
            <tr>
                <th scope="row"><label for="fb_capi_token">Token da Conversions API</label></th>
                <td>
                    <?php bridge_secret_field('fb_capi_token'); ?>
                    <p class="description">Gerenciador de Eventos → Configurações → <em>Gerar token de acesso</em>. Ativa o envio de Leads pelo servidor.</p>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="fb_test_event_code">Código de teste</label></th>
                <td>
                    <input type="text" id="fb_test_event_code" name="fb_test_event_code" value="<?php echo esc_attr(get_option('fb_test_event_code', '')); ?>"
                        placeholder="TEST12345" class="regular-text code" autocomplete="off" />
                    <p class="description">Aba <em>Testar eventos</em> do Gerenciador. <strong>Apague depois dos testes</strong>: com ele preenchido, os eventos do servidor não contam como conversões reais.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">PageView pelo servidor</th>
                <td>
                    <label class="bt-toggle">
                        <input type="checkbox" name="fb_enable_pageview_capi" value="1" <?php checked(get_option('fb_enable_pageview_capi', '0'), '1'); ?> />
                        Enviar PageView também pela CAPI (deduplicado com o Pixel)
                    </label>
                    <p class="description">Requer ID e token. O envio é assíncrono e não atrasa a página. Com o código acima ligado, o PageView é deduplicado com o Pixel; se o Pixel estiver no GTM, deixe esta opção desligada para não contar em dobro.</p>
                </td>
            </tr>
        </tbody>
        <tbody>
            <tr>
                <th scope="row">Diagnóstico</th>
                <td><?php bridge_diagnostic_box(
                        'fb_capi_last_debug',
                        'bridge_test_meta',
                        'Enviar Lead de teste',
                        'Usa as configurações <strong>salvas</strong> e exige o código de teste, para não gerar conversão real. O evento aparece em <em>Testar eventos</em>.'
                    ); ?></td>
            </tr>
        </tbody>
        </table>
    </section>
<?php
}

// ------------------------------------------------------------
// Aba: GA4
// ------------------------------------------------------------
function bridge_tab_ga4($s)
{
?>
    <section class="bt-panel" data-panel="ga4">
        <table class="form-table" role="presentation">
        <tbody>
            <tr>
                <th scope="row"><label for="ga_measurement_id">Measurement ID</label></th>
                <td>
                    <input type="text" id="ga_measurement_id" name="ga_measurement_id" value="<?php echo esc_attr(get_option('ga_measurement_id', '')); ?>"
                        placeholder="G-XXXXXXXXXX" class="regular-text code" pattern="[Gg]-[A-Za-z0-9]{4,15}" autocomplete="off" />
                    <p class="description">Administrador → Fluxos de dados → Web. Usado pelo gtag.js e pelo Measurement Protocol.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">Código no site</th>
                <td>
                    <label class="bt-toggle">
                        <input type="checkbox" name="ga_inject_gtag" value="1" <?php checked(get_option('ga_inject_gtag', '1'), '1'); ?> />
                        Inserir o código do GA4 (gtag.js) nas páginas
                    </label>
                    <p class="description">Desmarque para usar <strong>apenas os eventos de servidor</strong> (Measurement Protocol), por exemplo quando o GA4 já está configurado no GTM.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">Envio pelo servidor</th>
                <td>
                    <label class="bt-toggle">
                        <input type="checkbox" name="ga_server_events" value="1" <?php checked(get_option('ga_server_events', '1'), '1'); ?> data-controls="bt-ga-server" />
                        Enviar eventos pelo Measurement Protocol
                    </label>
                    <p class="description">Envia o <code>generate_lead</code> dos formulários (e o page_view, se ligado) direto do servidor para o GA4. Desmarque para pausar o envio sem apagar o API Secret.</p>
                </td>
            </tr>
        </tbody>
        <tbody id="bt-ga-server">
            <tr>
                <th scope="row"><label for="ga_api_secret">API Secret (Measurement Protocol)</label></th>
                <td>
                    <?php bridge_secret_field('ga_api_secret'); ?>
                    <p class="description">Fluxo de dados → <em>Chaves secretas da API do Measurement Protocol</em>. Ativa o envio de <code>generate_lead</code> pelo servidor.</p>
                </td>
            </tr>
            <tr>
                <th scope="row">page_view pelo servidor</th>
                <td>
                    <label class="bt-toggle">
                        <input type="checkbox" name="ga_enable_pageview_mp" value="1" <?php checked(get_option('ga_enable_pageview_mp', '0'), '1'); ?> />
                        Enviar page_view também pelo Measurement Protocol
                    </label>
                    <p class="description"><strong>Atenção:</strong> o GA4 não deduplica eventos. Se o gtag (acima) ou o GTM também enviam page_view, cada visita é contada duas vezes. Ideal no modo só servidor.</p>
                </td>
            </tr>
        </tbody>
        <tbody>
            <tr>
                <th scope="row">Diagnóstico</th>
                <td><?php bridge_diagnostic_box(
                        'ga_mp_last_debug',
                        'bridge_test_ga4',
                        'Validar e enviar teste',
                        'Valida o payload no endpoint de debug do Google e envia o evento <code>bridge_test</code> com <code>debug_mode</code>. Ele aparece em <em>Administrador → DebugView</em>.'
                    ); ?></td>
            </tr>
        </tbody>
        </table>
    </section>
<?php
}

// ------------------------------------------------------------
// Aba: JS customizado
// ------------------------------------------------------------
function bridge_tab_custom()
{
    $code     = get_option('gtm_custom_js_code', '');
    $can_edit = current_user_can('unfiltered_html');
?>
    <section class="bt-panel" data-panel="custom">
        <p class="bt-notice-inline is-info" data-show-when="!custom" hidden>
            O código abaixo só é carregado quando <strong>JS customizado</strong> está marcado na aba <a href="#forms" data-goto="forms">Formulários</a>.
        </p>
        <?php if (!$can_edit) : ?>
            <p class="bt-notice-inline is-warn">Seu usuário não tem permissão para editar JavaScript (<code>unfiltered_html</code>).</p>
        <?php endif; ?>

        <textarea id="gtm_custom_js_code" name="gtm_custom_js_code" rows="18" class="large-text code bt-code" spellcheck="false" <?php echo $can_edit ? '' : 'readonly'; ?>
            placeholder="// Seu código aqui"><?php echo esc_textarea($code); ?></textarea>

        <p>
            <button type="button" class="button" id="bt-insert-template" <?php disabled(!$can_edit); ?>>Inserir exemplo</button>
        </p>

        <details class="bt-help">
            <summary>Funções disponíveis</summary>
            <p>O código roda <strong>depois</strong> do script do plugin, no rodapé:</p>
            <ul>
                <li><code>bridgeBuildEventData({ email, phone, form_name, form_id, event_id?, event? })</code> — envia o evento (padrão <code>generate_lead</code>) ao dataLayer, com e-mail/telefone em SHA-256. Retorna uma Promise com o <code>event_id</code>.</li>
                <li><code>BridgeTracker.extractFromForm(formEl)</code> — encontra e-mail e telefone num formulário.</li>
                <li><code>getSha256(str)</code> — Promise com o hash SHA-256.</li>
                <li><code>formatPhoneE164(raw)</code> / <code>phoneForHash(raw)</code> — normalizam telefone.</li>
                <li><code>bridgeGenerateEventId(prefix)</code> — gera um <code>event_id</code> único.</li>
            </ul>
        </details>
    </section>
<?php
}

// ============================================================
// 4. AJAX: TESTES E LIMPEZA DE LOG
// ============================================================
function bridge_ajax_guard()
{
    if (!current_user_can('manage_options') || !check_ajax_referer('bridge_admin', 'nonce', false)) {
        wp_send_json_error(['message' => 'Permissão negada. Recarregue a página.'], 403);
    }
}

function bridge_ajax_result($result, $option)
{
    $data = [
        'ok'      => $result['ok'],
        'message' => $result['ok'] ? 'Enviado com sucesso (HTTP ' . $result['status'] . ').' : ($result['error'] ?: 'Falhou (HTTP ' . $result['status'] . '). Veja o log.'),
        'log'     => get_option($option, ''),
    ];
    $result['ok'] ? wp_send_json_success($data) : wp_send_json_error($data);
}

add_action('wp_ajax_bridge_test_meta', function () {
    bridge_ajax_guard();

    if (!get_option('fb_test_event_code')) {
        wp_send_json_error(['message' => 'Preencha e salve o "Código de teste" antes (evita registrar uma conversão real).']);
    }

    $result = fb_send_capi_event('Lead', 'teste@example.com', home_url('/'), 'test_' . time(), ['phone' => '11999999999']);
    bridge_ajax_result($result, 'fb_capi_last_debug');
});

add_action('wp_ajax_bridge_test_ga4', function () {
    bridge_ajax_guard();

    $params = ['debug_mode' => true, 'page_location' => home_url('/')];

    // 1) Validação no endpoint de debug (não grava dados)
    $check = ga_send_mp_event('bridge_test', $params, ['debug' => true, 'log' => false]);
    if (!$check['ok']) {
        bridge_ajax_result(ga_send_mp_event('bridge_test', $params), 'ga_mp_last_debug');
    }
    $body = json_decode($check['body'], true);
    if (!empty($body['validationMessages'])) {
        $msgs = array_map(function ($m) {
            return $m['description'] ?? '';
        }, $body['validationMessages']);
        bridge_log_debug('ga_mp_last_debug', "VALIDAÇÃO FALHOU:\n" . implode("\n", $msgs) . "\n\nPAYLOAD:\n" . bridge_pretty_json($check['payload']));
        wp_send_json_error(['message' => 'O Google recusou o payload: ' . implode(' ', $msgs), 'log' => get_option('ga_mp_last_debug')]);
    }

    // 2) Envio real (aparece no DebugView)
    bridge_ajax_result(ga_send_mp_event('bridge_test', $params), 'ga_mp_last_debug');
});

add_action('wp_ajax_bridge_clear_log', function () {
    bridge_ajax_guard();
    $option = isset($_POST['option']) ? sanitize_key(wp_unslash($_POST['option'])) : '';
    if (!in_array($option, ['fb_capi_last_debug', 'ga_mp_last_debug'], true)) {
        wp_send_json_error(['message' => 'Log inválido.']);
    }
    delete_option($option);
    wp_send_json_success(['message' => 'Log limpo.']);
});
