<?php

namespace App\Http\Controllers\Api\Esign;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Serves the partner e-sign OpenAPI contract and a CDN-backed Swagger UI.
 * No authentication — documentation only (no secrets).
 */
class EsignDocsController extends Controller
{
    public function openapi(Request $request): Response
    {
        $path = base_path('docs/openapi/esign-v1.yaml');

        abort_unless(is_file($path), 404, 'OpenAPI specification not found.');

        $yaml = (string) file_get_contents($path);
        $mode = $this->docsMode($request->query('mode'));
        // Canonical (no mode) stays full for machine clients; docs UI passes mode=.
        if ($request->query->has('mode') && $mode === 'live') {
            $yaml = $this->openapiYamlForLive($yaml);
        }

        return response($yaml, 200, [
            'Content-Type' => 'application/yaml; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function swagger(Request $request): Response
    {
        $mode = $this->docsMode($request->query('mode', 'live'));
        $specUrl = url('/api/esign/v1/openapi.yaml').'?mode='.$mode;
        $docsUrl = url('/api/esign/v1/docs');
        $setupUrl = url('/api/esign/v1/sandbox/setup');
        $modeUrl = url('/api/esign/v1/sandbox/testing-mode');
        $generateUrl = url('/api/esign/v1/sandbox/generate-key');
        $statusUrl = url('/api/esign/v1/sandbox/status');
        $sendUrl = url('/api/esign/v1/send');
        $specJs = $this->jsString($specUrl);
        $docsJs = $this->jsString($docsUrl);
        $setupJs = $this->jsString($setupUrl);
        $modeJs = $this->jsString($modeUrl);
        $generateJs = $this->jsString($generateUrl);
        $statusJs = $this->jsString($statusUrl);
        $sendJs = $this->jsString($sendUrl);
        $docsModeJs = $this->jsString($mode);
        $bodyClass = $mode === 'sandbox' ? 'vc-mode-sandbox' : 'vc-mode-live';
        $liveSelected = $mode === 'live' ? ' selected' : '';
        $sandboxSelected = $mode === 'sandbox' ? ' selected' : '';
        $heroBlurb = $mode === 'sandbox'
            ? 'Sandbox tools to generate a key, create fixtures, and send a test e-sign email.'
            : 'Live partner endpoints for send, library send, status, and resend.';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Serenity Cares Partner E-Sign API</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://unpkg.com/swagger-ui-dist@5.17.14/swagger-ui.css">
  <style>
    :root {
      --ink: #0f1c2e;
      --ink-muted: #5a6a7d;
      --line: #e2e8f0;
      --surface: #ffffff;
      --page: #f4f6f9;
      --accent: #0d6e6e;
      --accent-soft: #e6f4f4;
      --get: #1b6b93;
      --post: #0d6e6e;
      --warn: #9a6b16;
      --warn-bg: #fff8e8;
    }
    * { box-sizing: border-box; }
    body {
      margin: 0;
      background: var(--page);
      color: var(--ink);
      font-family: "DM Sans", system-ui, sans-serif;
      -webkit-font-smoothing: antialiased;
    }
    .vc-shell { min-height: 100vh; }
    .vc-hero {
      background:
        radial-gradient(1200px 400px at 10% -20%, rgba(13, 110, 110, 0.18), transparent 55%),
        linear-gradient(165deg, #0f1c2e 0%, #16324a 55%, #0d4a4a 100%);
      color: #f7fafc;
      padding: 2.25rem 1.5rem 2rem;
    }
    .vc-hero-inner { max-width: 960px; margin: 0 auto; }
    .vc-brand {
      font-size: 0.75rem; font-weight: 600; letter-spacing: 0.14em;
      text-transform: uppercase; color: rgba(230, 244, 244, 0.85); margin: 0 0 0.65rem;
    }
    .vc-hero h1 {
      margin: 0 0 0.5rem; font-size: clamp(1.55rem, 2.5vw, 2rem);
      font-weight: 700; letter-spacing: -0.02em; line-height: 1.2;
    }
    .vc-hero p {
      margin: 0; max-width: 40rem; font-size: 1rem; line-height: 1.55;
      color: rgba(247, 250, 252, 0.82);
    }
    .vc-meta { display: flex; flex-wrap: wrap; gap: 0.5rem; align-items: center; margin-top: 1.15rem; }
    .vc-pill {
      display: inline-flex; align-items: center; gap: 0.35rem;
      padding: 0.28rem 0.7rem; border-radius: 999px; font-size: 0.75rem; font-weight: 600;
      background: rgba(255,255,255,0.1); border: 1px solid rgba(255,255,255,0.14); color: #eef6f6;
    }
    .vc-pill code {
      font-family: "JetBrains Mono", ui-monospace, monospace; font-size: 0.72rem; font-weight: 500;
    }
    .vc-mode-field {
      display: inline-flex; align-items: center; gap: 0.45rem;
      margin-left: auto; padding: 0.2rem 0.35rem 0.2rem 0.7rem;
      border-radius: 999px; background: rgba(255,255,255,0.12);
      border: 1px solid rgba(255,255,255,0.2);
    }
    .vc-mode-field label {
      font-size: 0.72rem; font-weight: 600; letter-spacing: 0.04em;
      text-transform: uppercase; color: rgba(230, 244, 244, 0.9);
    }
    .vc-mode-field select {
      appearance: none; border: none; background: transparent;
      color: #fff; font: inherit; font-size: 0.9rem; font-weight: 650;
      padding: 0.35rem 1.4rem 0.35rem 0.25rem; cursor: pointer;
      background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath fill='%23eef6f6' d='M1 1l5 5 5-5'/%3E%3C/svg%3E");
      background-repeat: no-repeat; background-position: right 0.15rem center;
    }
    .vc-mode-field select option { color: var(--ink); }
    body.vc-mode-live #vc-quick-test { display: none; }
    body.vc-mode-live .swagger-ui .opblock-tag-section:has(h3[data-tag="Sandbox"]) {
      display: none !important;
    }
    .vc-main { max-width: 960px; margin: -1.25rem auto 3rem; padding: 0 1.25rem; }
    .vc-panel {
      background: var(--surface); border: 1px solid var(--line); border-radius: 12px;
      box-shadow: 0 12px 40px rgba(15, 28, 46, 0.06); overflow: hidden; margin-bottom: 1rem;
    }
    .vc-lab { padding: 1.25rem 1.35rem 1.4rem; }
    .vc-lab h2 {
      margin: 0 0 0.35rem; font-size: 1.05rem; font-weight: 700; letter-spacing: -0.01em;
    }
    .vc-lab > p {
      margin: 0 0 1rem; font-size: 0.9rem; color: var(--ink-muted); line-height: 1.45;
    }
    .vc-grid {
      display: grid; gap: 0.85rem;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    }
    .vc-field label {
      display: block; font-size: 0.75rem; font-weight: 600; color: var(--ink-muted);
      margin-bottom: 0.3rem; letter-spacing: 0.02em;
    }
    .vc-field input, .vc-field select {
      width: 100%; padding: 0.55rem 0.7rem; border: 1px solid var(--line); border-radius: 8px;
      font: inherit; font-size: 0.9rem; background: #fff; color: var(--ink);
    }
    .vc-field input:focus, .vc-field select:focus {
      outline: 2px solid rgba(13, 110, 110, 0.25); border-color: var(--accent);
    }
    .vc-key-row { display: flex; gap: 0.5rem; align-items: stretch; }
    .vc-key-row input { flex: 1; min-width: 0; }
    .vc-key-row .vc-btn { white-space: nowrap; flex-shrink: 0; }
    .vc-actions { display: flex; flex-wrap: wrap; gap: 0.55rem; margin-top: 1rem; }
    .vc-btn {
      appearance: none; border: none; border-radius: 8px; padding: 0.55rem 0.95rem;
      font: inherit; font-size: 0.875rem; font-weight: 600; cursor: pointer;
    }
    .vc-btn:disabled { opacity: 0.55; cursor: not-allowed; }
    .vc-btn-primary { background: var(--accent); color: #fff; }
    .vc-btn-secondary {
      background: #fff; color: var(--ink); border: 1px solid var(--line);
    }
    .vc-btn-ghost {
      background: var(--accent-soft); color: var(--accent); border: 1px solid #b9d9d9;
    }
    .vc-status {
      margin-top: 0.85rem; font-size: 0.85rem; color: var(--ink-muted); min-height: 1.2em;
    }
    .vc-status.ok { color: var(--accent); }
    .vc-status.err { color: #b42318; }
    .vc-note {
      margin-top: 0.9rem; padding: 0.7rem 0.85rem; border-radius: 8px;
      background: var(--warn-bg); color: var(--warn); font-size: 0.8rem; line-height: 1.4;
    }
    .vc-results { display: none; margin-top: 1.15rem; border-top: 1px solid var(--line); padding-top: 1rem; }
    .vc-results.show { display: block; }
    .vc-tabs { display: flex; flex-wrap: wrap; gap: 0.4rem; margin-bottom: 0.75rem; }
    .vc-tab {
      border: 1px solid var(--line); background: #fff; border-radius: 999px;
      padding: 0.3rem 0.75rem; font: inherit; font-size: 0.78rem; font-weight: 600;
      color: var(--ink-muted); cursor: pointer;
    }
    .vc-tab.active { background: var(--accent); border-color: var(--accent); color: #fff; }
    .vc-prewrap {
      position: relative; background: #0f1c2e; color: #e8eef5; border-radius: 10px;
      padding: 0.9rem 1rem; overflow: auto;
    }
    .vc-prewrap pre {
      margin: 0; font-family: "JetBrains Mono", ui-monospace, monospace;
      font-size: 0.75rem; line-height: 1.5; white-space: pre-wrap; word-break: break-word;
    }
    .vc-copy {
      position: absolute; top: 0.55rem; right: 0.55rem;
      background: rgba(255,255,255,0.12); color: #fff; border: 1px solid rgba(255,255,255,0.18);
      border-radius: 6px; padding: 0.25rem 0.55rem; font: inherit; font-size: 0.72rem;
      font-weight: 600; cursor: pointer;
    }
    .vc-expect {
      margin-top: 0.75rem; font-size: 0.82rem; color: var(--ink-muted); line-height: 1.45;
    }
    .vc-expect strong { color: var(--ink); font-weight: 600; }
    .topbar, .information-container, .models, .models-control, section.models { display: none !important; }
    .swagger-ui { font-family: "DM Sans", system-ui, sans-serif; }
    .swagger-ui .wrapper { padding: 0; max-width: none; }
    .swagger-ui .info { display: none; }
    .swagger-ui .scheme-container {
      background: #fafbfc; border-bottom: 1px solid var(--line); box-shadow: none;
      padding: 1rem 1.25rem; margin: 0;
    }
    .swagger-ui .btn.authorize {
      background: var(--accent); border-color: var(--accent); color: #fff;
      border-radius: 8px; font-family: inherit; box-shadow: none;
    }
    .swagger-ui .btn.authorize svg { fill: #fff; }
    .swagger-ui .opblock-tag {
      border-bottom: 1px solid var(--line); font-family: inherit; font-size: 1.05rem;
      font-weight: 650; color: var(--ink); padding: 1rem 1.25rem; margin: 0;
    }
    .swagger-ui .opblock-tag small {
      font-size: 0.85rem; font-weight: 400; color: var(--ink-muted);
    }
    .swagger-ui .opblock {
      border-radius: 8px; box-shadow: none; margin: 0.65rem 1.25rem; border: 1px solid var(--line);
    }
    .swagger-ui .opblock .opblock-summary { border: none; padding: 0.65rem 0.85rem; }
    .swagger-ui .opblock .opblock-summary-method {
      font-family: "JetBrains Mono", ui-monospace, monospace; font-weight: 600;
      min-width: 4.5rem; border-radius: 6px;
    }
    .swagger-ui .opblock.opblock-post { background: var(--accent-soft); border-color: #b9d9d9; }
    .swagger-ui .opblock.opblock-post .opblock-summary-method { background: var(--post); }
    .swagger-ui .opblock.opblock-get { background: #eef6fb; border-color: #c5dce9; }
    .swagger-ui .opblock.opblock-get .opblock-summary-method { background: var(--get); }
    .swagger-ui .opblock .opblock-summary-path,
    .swagger-ui .opblock .opblock-summary-path__deprecated {
      font-family: "JetBrains Mono", ui-monospace, monospace; font-size: 0.9rem;
      font-weight: 500; color: var(--ink);
    }
    .swagger-ui .opblock .opblock-summary-description {
      font-family: inherit; color: var(--ink-muted); font-size: 0.9rem;
    }
    .swagger-ui .opblock-body pre.microlight,
    .swagger-ui .highlight-code, .swagger-ui .microlight {
      font-family: "JetBrains Mono", ui-monospace, monospace !important; border-radius: 8px;
    }
    .swagger-ui .btn.execute { background: var(--accent); border-color: var(--accent); }
    .swagger-ui .btn, .swagger-ui select, .swagger-ui input[type=text], .swagger-ui textarea {
      font-family: inherit; border-radius: 8px;
    }
    .swagger-ui section.models { margin: 0 !important; padding: 0 !important; }
    .vc-footer {
      max-width: 960px; margin: 0 auto; padding: 0 1.25rem 2.5rem;
      font-size: 0.8rem; color: var(--ink-muted);
    }
  </style>
</head>
<body class="{$bodyClass}">
  <div class="vc-shell">
    <header class="vc-hero">
      <div class="vc-hero-inner">
        <p class="vc-brand">Serenity Cares</p>
        <h1>Partner E-Sign API</h1>
        <p id="vc-hero-blurb">{$heroBlurb}</p>
        <div class="vc-meta">
          <span class="vc-pill">v1.0.0</span>
          <span class="vc-pill">OpenAPI 3.0</span>
          <span class="vc-pill">Auth <code>Bearer</code> / <code>X-Api-Key</code></span>
          <div class="vc-mode-field">
            <label for="vc-docs-mode">Mode</label>
            <select id="vc-docs-mode" aria-label="Docs mode">
              <option value="live"{$liveSelected}>Live</option>
              <option value="sandbox"{$sandboxSelected}>Sandbox</option>
            </select>
          </div>
        </div>
      </div>
    </header>
    <main class="vc-main">
      <section class="vc-panel" id="vc-quick-test">
        <div class="vc-lab">
          <h2>Quick test</h2>
          <p>Sandbox only — no login. Enable testing mode in Settings → Security, then Generate a key, enter your email, pick Serenity Cares or DocuSign, and <strong>Send test</strong> (creates fixtures and sends the e-sign email).</p>
          <div class="vc-grid">
            <div class="vc-field" style="grid-column: 1 / -1">
              <label for="vc-key">API key</label>
              <div class="vc-key-row">
                <input id="vc-key" type="text" autocomplete="off" spellcheck="false" placeholder="Click Generate, or paste an existing key">
                <button type="button" class="vc-btn vc-btn-ghost" id="vc-generate">Generate</button>
                <button type="button" class="vc-btn vc-btn-secondary" id="vc-copy-key">Copy</button>
              </div>
            </div>
            <div class="vc-field">
              <label for="vc-email">Your test email</label>
              <input id="vc-email" type="email" placeholder="you@example.com">
            </div>
            <div class="vc-field">
              <label for="vc-provider">Provider</label>
              <select id="vc-provider">
                <option value="serenitycaresmi">Serenity Cares (email link)</option>
                <option value="docusign">DocuSign</option>
              </select>
            </div>
          </div>
          <div class="vc-actions">
            <button type="button" class="vc-btn vc-btn-primary" id="vc-go">Send test</button>
            <button type="button" class="vc-btn vc-btn-secondary" id="vc-copy" style="display:none">Copy response</button>
          </div>
          <div class="vc-status" id="vc-status"></div>
          <div class="vc-note">Generate works without login when testing mode is Enabled. Live partner keys: <strong>Settings → Partner e-sign API</strong>.</div>
          <div class="vc-results" id="vc-results">
            <div class="vc-prewrap">
              <pre id="vc-json"></pre>
            </div>
            <div class="vc-expect" id="vc-expect"></div>
          </div>
        </div>
      </section>
      <div class="vc-panel">
        <div id="swagger-ui"></div>
      </div>
    </main>
    <p class="vc-footer">Provider examples live under each operation’s Examples dropdown. Schemas stay in the YAML for machine clients.</p>
  </div>
  <script src="https://unpkg.com/swagger-ui-dist@5.17.14/swagger-ui-bundle.js" crossorigin></script>
  <script>
    const DOCS_URL = {$docsJs};
    const DOCS_MODE = {$docsModeJs};
    const SETUP_URL = {$setupJs};
    const MODE_URL = {$modeJs};
    const GENERATE_URL = {$generateJs};
    const STATUS_URL = {$statusJs};
    const SEND_URL = {$sendJs};
    const STORAGE_KEY = 'serenitycaresmi_esign_api_key';
    const MODE_STORAGE_KEY = 'serenitycaresmi_esign_docs_mode';
    const FORCE_REAUTH_KEY = 'serenitycaresmi_esign_force_reauth';
    const LEGACY_STORAGE_KEY = 'valora_esign_api_key';
    const LEGACY_MODE_STORAGE_KEY = 'valora_esign_docs_mode';
    const LEGACY_FORCE_REAUTH_KEY = 'valora_esign_force_reauth';
    let swaggerUi = null;
    let lastPayload = null;

    function clearPersistedSwaggerAuth() {
      try {
        localStorage.removeItem('authorized');
        localStorage.setItem(FORCE_REAUTH_KEY, '1');
      } catch (e) {}
    }

    function logoutSwaggerAuth() {
      if (!swaggerUi || !swaggerUi.authActions) return;
      try {
        swaggerUi.authActions.logout(['BearerAuth', 'ApiKeyAuth']);
      } catch (e) {}
    }

    function navigateDocsMode(mode) {
      const next = mode === 'sandbox' ? 'sandbox' : 'live';
      try { localStorage.setItem(MODE_STORAGE_KEY, next); } catch (e) {}
      clearPersistedSwaggerAuth();
      const url = new URL(DOCS_URL, window.location.origin);
      url.searchParams.set('mode', next);
      window.location.assign(url.toString());
    }

    function setStatus(msg, kind) {
      const el = document.getElementById('vc-status');
      el.textContent = msg || '';
      el.className = 'vc-status' + (kind ? ' ' + kind : '');
    }

    function getKey() {
      return (document.getElementById('vc-key').value || '').trim();
    }

    function setKey(value) {
      document.getElementById('vc-key').value = value || '';
      if (value) localStorage.setItem(STORAGE_KEY, value);
      authorizeSwagger(value);
    }

    function authHeaders(key) {
      return {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-Api-Key': key,
        'Authorization': 'Bearer ' + key
      };
    }

    function authorizeSwagger(key) {
      if (!swaggerUi || !key) return;
      try {
        swaggerUi.authActions.authorize({
          BearerAuth: {
            name: 'BearerAuth',
            schema: { type: 'http', scheme: 'bearer' },
            value: key
          },
          ApiKeyAuth: {
            name: 'ApiKeyAuth',
            schema: { type: 'apiKey', in: 'header', name: 'X-Api-Key' },
            value: key
          }
        });
      } catch (e) {}
    }

    function showResult(payload, tip) {
      lastPayload = payload;
      document.getElementById('vc-json').textContent = JSON.stringify(payload, null, 2);
      document.getElementById('vc-results').classList.add('show');
      document.getElementById('vc-copy').style.display = '';
      document.getElementById('vc-expect').textContent = tip || '';
    }

    async function copyText(text, okMsg) {
      try {
        await navigator.clipboard.writeText(text);
        setStatus(okMsg, 'ok');
      } catch (e) {
        setStatus('Copy failed — select the text manually.', 'err');
      }
    }

    window.onload = function () {
      try { localStorage.setItem(MODE_STORAGE_KEY, DOCS_MODE); } catch (e) {}

      let requireAuthorize = false;
      try {
        requireAuthorize = localStorage.getItem(FORCE_REAUTH_KEY) === '1';
        if (requireAuthorize) {
          localStorage.removeItem(FORCE_REAUTH_KEY);
          localStorage.removeItem('authorized');
        }
      } catch (e) {}

      document.getElementById('vc-docs-mode').addEventListener('change', function (e) {
        if (e.target.value === DOCS_MODE) return;
        navigateDocsMode(e.target.value);
      });

      let saved = null;
      try {
        saved = localStorage.getItem(STORAGE_KEY) || localStorage.getItem(LEGACY_STORAGE_KEY);
        if (saved && !localStorage.getItem(STORAGE_KEY)) {
          localStorage.setItem(STORAGE_KEY, saved);
        }
      } catch (e) {}
      if (saved) document.getElementById('vc-key').value = saved;

      swaggerUi = SwaggerUIBundle({
        url: {$specJs},
        dom_id: '#swagger-ui',
        deepLinking: true,
        presets: [SwaggerUIBundle.presets.apis],
        layout: 'BaseLayout',
        tryItOutEnabled: true,
        // Persist within a mode; mode switches clear auth and require Authorize again.
        persistAuthorization: true,
        docExpansion: 'list',
        defaultModelsExpandDepth: -1,
        defaultModelExpandDepth: -1,
        displayRequestDuration: true,
        filter: false,
        tagsSorter: 'alpha',
        operationsSorter: 'alpha',
        onComplete: function () {
          if (requireAuthorize) {
            logoutSwaggerAuth();
            try { localStorage.removeItem('authorized'); } catch (e) {}
          }
        }
      });

      document.getElementById('vc-copy-key').addEventListener('click', function () {
        const key = getKey();
        if (!key) { setStatus('Nothing to copy yet.', 'err'); return; }
        copyText(key, 'API key copied.');
      });

      document.getElementById('vc-copy').addEventListener('click', function () {
        copyText(document.getElementById('vc-json').textContent, 'Response copied.');
      });

      document.getElementById('vc-generate').addEventListener('click', async function () {
        const btn = document.getElementById('vc-generate');
        btn.disabled = true;
        setStatus('Generating sandbox key…');
        try {
          const statusRes = await fetch(STATUS_URL, { headers: { 'Accept': 'application/json' } });
          const statusData = await statusRes.json().catch(function () { return {}; });
          if (!statusData.enabled) {
            setStatus('Turn on E-sign API testing mode in Settings → Security, then click Generate again.', 'err');
            btn.disabled = false;
            return;
          }
          const res = await fetch(GENERATE_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: '{}'
          });
          const data = await res.json().catch(function () { return null; });
          if (!data || !data.ok) {
            setStatus((data && data.message) || ('Generate failed (' + res.status + ')'), 'err');
            btn.disabled = false;
            return;
          }
          setKey(data.key);
          setStatus('Sandbox key ready. Click Send test to email the signer.', 'ok');
        } catch (e) {
          setStatus('Network error generating key.', 'err');
        }
        btn.disabled = false;
      });

      document.getElementById('vc-go').addEventListener('click', async function () {
        const key = getKey();
        const email = (document.getElementById('vc-email').value || '').trim();
        const provider = document.getElementById('vc-provider').value;
        if (!key) { setStatus('Generate or paste an API key first.', 'err'); return; }
        if (!email) { setStatus('Enter your test email.', 'err'); return; }

        localStorage.setItem(STORAGE_KEY, key);
        authorizeSwagger(key);
        const btn = document.getElementById('vc-go');
        btn.disabled = true;
        setStatus('Creating fixtures and sending…');

        try {
          const modeRes = await fetch(MODE_URL, {
            method: 'POST',
            headers: authHeaders(key),
            body: JSON.stringify({ enabled: true })
          });
          const modeData = await modeRes.json();
          if (!modeRes.ok || !modeData.ok) {
            setStatus((modeData && modeData.message) || 'Could not enable testing mode.', 'err');
            btn.disabled = false;
            return;
          }

          const setupRes = await fetch(SETUP_URL, {
            method: 'POST',
            headers: authHeaders(key),
            body: JSON.stringify({
              email: email,
              subject_type: 'client',
              full_name: 'API Test Signer',
              provider: provider
            })
          });
          const setup = await setupRes.json();
          if (!setupRes.ok || !setup.ok) {
            setStatus((setup && setup.message) || ('Setup failed (' + setupRes.status + ')'), 'err');
            btn.disabled = false;
            return;
          }

          const body = (setup.sample_requests && setup.sample_requests[provider])
            ? setup.sample_requests[provider]
            : null;
          if (!body) {
            setStatus('Setup OK but no sample body for ' + provider + '.', 'err');
            btn.disabled = false;
            return;
          }

          const sendRes = await fetch(SEND_URL, {
            method: 'POST',
            headers: authHeaders(key),
            body: JSON.stringify(body)
          });
          const send = await sendRes.json();
          if (!sendRes.ok || !send.ok) {
            showResult(send, 'Send failed — see response.');
            setStatus((send && send.message) || ('Send failed (' + sendRes.status + ')'), 'err');
            btn.disabled = false;
            return;
          }

          const sub = send.submission || {};
          const tip = provider === 'docusign'
            ? (sub.esign_channel === 'docusign'
              ? 'DocuSign envelope created. Check the DocuSign inbox for ' + email + '.'
              : 'DocuSign path returned success — check esign_channel in the response.')
            : ('Serenity Cares email sent to ' + email + '. Open signing_url below (or check inbox / MAIL_MAILER=log).');

          showResult(send, tip);
          if (sub.signing_url) {
            setStatus('Sent. Open the signing link to complete: ' + sub.signing_url, 'ok');
          } else {
            setStatus('Sent via ' + (sub.esign_channel || provider) + '. Check ' + email + '.', 'ok');
          }
        } catch (e) {
          setStatus('Network error. Check the key and try again.', 'err');
        }
        btn.disabled = false;
      });
    };
  </script>
</body>
</html>
HTML;

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function docsMode(mixed $mode): string
    {
        return $mode === 'sandbox' ? 'sandbox' : 'live';
    }

    /**
     * Strip sandbox tag + /sandbox/* paths for the Live docs view.
     * Canonical YAML without ?mode= is unchanged for machine clients.
     */
    private function openapiYamlForLive(string $yaml): string
    {
        $lines = preg_split("/\r\n|\n|\r/", $yaml) ?: [];
        $out = [];
        $skippingSandboxPath = false;
        $skippingQuickTest = false;
        $dropSandboxTagDescription = false;

        foreach ($lines as $line) {
            if (preg_match('/^  - name: Sandbox\s*$/', $line)) {
                $dropSandboxTagDescription = true;
                continue;
            }

            if ($dropSandboxTagDescription) {
                $dropSandboxTagDescription = false;
                if (preg_match('/^    description:/', $line)) {
                    continue;
                }
            }

            if (str_contains($line, '**Quick test path**')) {
                $skippingQuickTest = true;
                continue;
            }

            if ($skippingQuickTest) {
                if (preg_match('/^    Keys:/', $line)) {
                    $skippingQuickTest = false;
                } else {
                    continue;
                }
            }

            if (preg_match('/^  \/sandbox\//', $line)) {
                $skippingSandboxPath = true;
                continue;
            }

            if ($skippingSandboxPath) {
                if (preg_match('/^  \//', $line) || preg_match('/^components:/', $line)) {
                    $skippingSandboxPath = false;
                } else {
                    continue;
                }
            }

            if (str_contains($line, 'POST /sandbox/setup')) {
                $line = '        Use real subject and form_template IDs from your organization.';
            }

            $out[] = $line;
        }

        return implode("\n", $out);
    }

    private function jsString(string $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
