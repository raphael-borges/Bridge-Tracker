# Bridge Tracker

Plugin WordPress para rastreamento de conversões via **Google Tag Manager**, **Meta (Pixel + Conversions API)** e **Google Analytics 4 (gtag + Measurement Protocol)**, com captura de leads de formulários e persistência de UTMs.

---

## Funcionalidades

### Google Tag Manager
- Contêiner no `<head>` e `<noscript>` no `<body>` (com fallback no rodapé se o tema não chamar `wp_body_open`).
- **Código no site** (liga/desliga): desligado, o plugin não insere o contêiner, mas os eventos continuam indo para o `dataLayer`. Útil se o GTM já é instalado pelo tema ou por outro plugin.
- **Google Tag Gateway** opcional: carrega `gtm.js` pelo seu domínio (first-party via Cloudflare/CDN).

### Formulários
Cada envio concluído gera `generate_lead` no dataLayer e, se configurados, Lead na Meta CAPI e `generate_lead` no GA4 pelo servidor.

| Integração | Navegador | Servidor (CAPI / MP) |
| --- | --- | --- |
| Formulários HTML genéricos | evento `submit` | — |
| Contact Form 7 | `wpcf7mailsent` + fallback sem JS | `wpcf7_submit` (só `mail_sent`) |
| WPForms | `wpformsAjaxSubmitSuccess` | `wpforms_process_complete` |
| Elementor Pro | `submit_success` | `elementor_pro/forms/new_record` |
| JS customizado | seu código | — |

O genérico ignora busca, login, comentários e WooCommerce. Use `data-bridge-ignore` para excluir um form ou `data-bridge-track` para forçar o rastreio.

### Deduplicação Meta (navegador × servidor)
No submit, o JS injeta um campo oculto `bridge_event_id` no formulário. O mesmo ID vai para o dataLayer **e** para a CAPI, e a Meta conta o Lead uma vez só. Para isso, use `{{event_id}}` como *Event ID* na tag da Meta dentro do GTM.

### Privacidade
- E-mail e telefone em **SHA-256** no navegador (Web Crypto, com fallback em JS para HTTP) e no servidor.
- Telefone normalizado com DDI e hasheado **sem `+`**. Números digitados com `+` mantêm o DDI informado.
- Modo debug opcional para enviar também os dados sem hash (só para testes).
- A página que faz o replay do fallback do CF7 é marcada como **não-cacheável**, para dados do lead não irem para o cache.

### Navegador e servidor (liga/desliga)
As abas Meta e GA4 têm duas chaves independentes:

| Chave | Controla |
| --- | --- |
| **Código no site** | Se o Pixel (`fbevents.js`) / `gtag.js` é inserido nas páginas |
| **Envio pelo servidor** | Se Leads (e PageView, se ligado) vão pela CAPI / Measurement Protocol |

Com o código desligado e o servidor ligado você tem o **modo só servidor**, útil quando o Pixel ou o GA4 já são carregados pelo GTM. Desligar o envio pelo servidor pausa a CAPI / MP sem apagar o token ou o API Secret.

### UTMs e identificadores
- `utm_*`, `fbclid` e `gclid` salvos em cookies por 30 dias, no servidor **e** no navegador (funciona com cache de página).
- `_fbc` gerado a partir do `fbclid` quando o Pixel ainda não o criou. `external_id` persistente por visitante.
- GA4 MP recebe `client_id` e `session_id` dos cookies do GA, para atribuir o evento à sessão.

---

## Instalação

1. Copie a pasta para `/wp-content/plugins/` e ative o plugin.
2. Acesse **Configurações → Bridge Tracker** (ou o link *Configurações* na lista de plugins).
3. Os plugins de formulário instalados são marcados automaticamente na ativação.

---

## Painel

| Aba | Conteúdo |
| --- | --- |
| Visão geral | Status de cada integração e verificações (formulário detectado mas não rastreado, HTTP, cache, GA4 duplicado) |
| Google Tag Manager | ID do contêiner, código no site (liga/desliga), Tag Gateway |
| Formulários | Integrações (com selo "plugin detectado"), DDI padrão, modo debug |
| Meta (Facebook) | Pixel, código no site e envio pelo servidor (liga/desliga), token CAPI, código de teste, PageView server-side, **botão de Lead de teste** e log |
| Google Analytics 4 | Measurement ID, código no site e envio pelo servidor (liga/desliga), API Secret, page_view server-side, **validação + evento de teste** e log |
| JS customizado | Editor com destaque de sintaxe e exemplo pronto |

IDs são validados ao salvar (`GTM-…`, `G-…`, Pixel numérico). Um valor inválido é recusado e o anterior é mantido.

---

## JS customizado

O código roda logo depois do script do plugin, com acesso a:

| Função | Descrição |
| --- | --- |
| `bridgeBuildEventData(options)` | Envia o evento ao dataLayer. Retorna `Promise<event_id>` |
| `BridgeTracker.extractFromForm(form)` | Encontra `{ email, phone }` num formulário |
| `getSha256(str)` | `Promise` com o hash SHA-256 |
| `formatPhoneE164(raw)` / `phoneForHash(raw)` | Normalizam telefone |
| `bridgeGenerateEventId(prefix)` | Gera um `event_id` único |

Opções de `bridgeBuildEventData`: `email`, `phone`, `form_name`, `form_id`, `event` (padrão `generate_lead`), `event_id`, `form` (elemento, reaproveita o `event_id` do campo oculto) e `wait` (resolve só depois que o GTM processar).

```js
// Clique no WhatsApp
document.addEventListener('click', function (e) {
  if (e.target.closest('a[href*="wa.me"]')) {
    bridgeBuildEventData({ event: 'contact', form_name: 'WhatsApp', form_id: 'cta-whatsapp' });
  }
});
```

---

## Formato do dataLayer

```js
{
  event: 'generate_lead',
  event_id: 'lead_1737517200000_a1b2c3d4',
  form_name: 'Contact Form 7',
  form_id: '42',
  form_destination: 'website',
  user_data: {
    sha256_email_address: '9b3f1b…',
    sha256_phone_number: 'c1e0d7…',
    // com o modo debug ativo:
    // email: 'joao@exemplo.com',
    // phone_number: '+5511987654321'
  }
}
```

---

## Estrutura

```
bridge-tracker/
├── bridge-tracker.php            # Bootstrap, constantes, auto-detecção de formulários
├── uninstall.php                 # Remove as opções ao excluir o plugin
├── includes/
│   ├── core.php                  # Cookies, UTMs, extração de contato, HTTP, helpers
│   ├── settings.php              # Registro e validação das opções
│   └── admin.php                 # Painel com abas + testes via AJAX
├── modulo-gtm.php                # Contêiner GTM, resource hints, script do front
├── modulo-facebook.php           # Pixel + Conversions API
├── modulo-google-analytics.php   # gtag + Measurement Protocol
├── modulo-cf7-fallback.php       # Replay de leads do CF7 quando o JS dele não roda
├── assets/                       # CSS/JS do painel
└── js/
    ├── bridge-tracker.js         # Script único do front (helpers + integrações)
    └── custom-template.js        # Exemplo do "Inserir exemplo" no JS customizado
```

### Filtros

| Filtro | Uso |
| --- | --- |
| `bridge_meta_graph_version` | Versão da Graph API (padrão `v23.0`) |
| `bridge_meta_capi_payload` | Alterar o payload enviado à CAPI |
| `bridge_ga4_mp_payload` | Alterar o payload enviado ao MP |
| `bridge_is_trackable_pageview` | Impedir PageView server-side em certas requisições |

---

## Como testar

1. **Console**: `typeof bridgeBuildEventData` deve retornar `"function"` numa página com formulário rastreado.
2. **GTM Preview** ([tagassistant.google.com](https://tagassistant.google.com)): envie um formulário e confira `generate_lead` com `event_id` e `user_data`.
3. **Meta**: preencha o código de teste, salve e use **Enviar Lead de teste**. Confira em *Gerenciador de Eventos → Testar eventos*. **Apague o código depois.**
4. **GA4**: use **Validar e enviar teste** e confira em *Administrador → DebugView*.

---

## Requisitos

- WordPress 5.7+
- PHP 7.4+
- HTTPS recomendado em produção

## Licença

GPL v2 ou superior. **Raphael** — Bridge Tracker
