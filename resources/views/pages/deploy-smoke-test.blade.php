@extends('layouts.marketing-legal')

@section('content')
    @php
        $stamp = config('app.deploy_smoke_stamp', '2026-11-29-smoke');
    @endphp

    <style>
        .pipe-grid {
            display: grid;
            gap: 18px;
            margin: 28px 0 8px;
        }
        .pipe-flow {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 10px;
            align-items: stretch;
        }
        .pipe-step {
            position: relative;
            padding: 16px 14px;
            border-radius: 14px;
            background: linear-gradient(180deg, #ffffff 0%, #F8F9FB 100%);
            box-shadow: inset 0 1px 0 #fff, 0 0 0 1px rgba(15,23,42,.07), 0 10px 22px -16px rgba(15,23,42,.35);
        }
        .pipe-step .n {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            border-radius: 7px;
            font-size: 11px;
            font-weight: 700;
            color: #fff;
            background: linear-gradient(180deg, #0F172A 0%, #1e293b 100%);
            margin-bottom: 10px;
        }
        .pipe-step h3 {
            margin: 0 0 6px;
            font-size: 14px;
            font-weight: 700;
            letter-spacing: -0.01em;
        }
        .pipe-step p {
            margin: 0;
            font-size: 12.5px;
            line-height: 1.45;
            color: var(--fa);
        }
        .pipe-arrow {
            display: none;
        }
        .pipe-summary {
            padding: 18px 18px 6px;
            border-radius: 16px;
            background: var(--gl);
            box-shadow: inset 0 0 0 1px var(--glb);
        }
        .pipe-summary h2 {
            margin-top: 0;
        }
        .pipe-summary ul {
            margin: 0 0 14px;
            padding-left: 18px;
            color: var(--mu);
            font-size: 14.5px;
            line-height: 1.55;
        }
        .pipe-svg-wrap {
            overflow-x: auto;
            padding: 8px 2px 4px;
        }
        .pipe-svg-wrap svg {
            width: 100%;
            min-width: 640px;
            height: auto;
            display: block;
        }
        @media (max-width: 900px) {
            .pipe-flow {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <div class="mono" style="display:inline-flex;align-items:center;gap:10px;padding:9px 14px;border-radius:12px;font-size:12.5px;letter-spacing:0.06em;color:var(--chipTx);background:var(--gl);box-shadow:inset 0 0 0 1px var(--glb)">
        <span style="width:8px;height:8px;border-radius:4px;background:var(--g2);box-shadow:0 0 12px var(--g2)"></span>
        DEPLOY SMOKE TEST
    </div>

    <h1 style="margin-top:22px">Hostinger ↔ GitHub pipeline OK</h1>
    <p class="meta">Temporary verification page — same Serenity marketing theme</p>

    <div class="legal">
        <p>
            If this page opens on the live URL, the <strong>master</strong> push
            reached Hostinger through GitHub Actions.
        </p>

        <div class="pipe-summary">
            <h2>How GitHub Actions deploys this app</h2>
            <ul>
                <li>A push (or merged PR) to <strong>master</strong> starts the <span class="mono">Deploy Serenity Cares Mi</span> workflow.</li>
                <li>The runner checks out code, installs npm packages, and builds front-end assets.</li>
                <li>A deployment ZIP is created (excluding <span class="mono">.git</span>, <span class="mono">node_modules</span>, <span class="mono">vendor</span>, and <span class="mono">.env</span>).</li>
                <li>GitHub Secrets authenticate over SSH and upload the ZIP to Hostinger.</li>
                <li>Remote <span class="mono">deploy.sh</span> unpacks the release and applies it under the live app path.</li>
            </ul>
        </div>

        <h2>Pipeline diagram</h2>
        <div class="pipe-svg-wrap" aria-label="GitHub Actions to Hostinger deploy flow">
            <svg viewBox="0 0 920 220" role="img" xmlns="http://www.w3.org/2000/svg">
                <title>GitHub push to Hostinger live via GitHub Actions</title>
                <defs>
                    <linearGradient id="boxFill" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#FFFFFF"/>
                        <stop offset="100%" stop-color="#F8F9FB"/>
                    </linearGradient>
                    <linearGradient id="ink" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stop-color="#0F172A"/>
                        <stop offset="100%" stop-color="#1e293b"/>
                    </linearGradient>
                    <marker id="arr" markerWidth="8" markerHeight="8" refX="6" refY="4" orient="auto">
                        <path d="M0,0 L8,4 L0,8 Z" fill="#E569B6"/>
                    </marker>
                </defs>

                <rect x="12" y="48" width="150" height="88" rx="14" fill="url(#boxFill)" stroke="rgba(15,23,42,0.1)"/>
                <text x="87" y="82" text-anchor="middle" font-family="Onest, system-ui, sans-serif" font-size="13" font-weight="700" fill="#0F172A">GitHub</text>
                <text x="87" y="104" text-anchor="middle" font-family="JetBrains Mono, monospace" font-size="11" fill="#64748b">master push</text>

                <line x1="162" y1="92" x2="198" y2="92" stroke="#E569B6" stroke-width="2" marker-end="url(#arr)"/>

                <rect x="206" y="36" width="170" height="112" rx="14" fill="url(#boxFill)" stroke="rgba(15,23,42,0.1)"/>
                <text x="291" y="68" text-anchor="middle" font-family="Onest, system-ui, sans-serif" font-size="13" font-weight="700" fill="#0F172A">GitHub Actions</text>
                <text x="291" y="90" text-anchor="middle" font-family="JetBrains Mono, monospace" font-size="10.5" fill="#64748b">checkout · npm ci</text>
                <text x="291" y="108" text-anchor="middle" font-family="JetBrains Mono, monospace" font-size="10.5" fill="#64748b">build · zip</text>
                <rect x="246" y="120" width="90" height="18" rx="6" fill="url(#ink)"/>
                <text x="291" y="133" text-anchor="middle" font-family="Onest, system-ui, sans-serif" font-size="10" font-weight="600" fill="#fff">workflow</text>

                <line x1="376" y1="92" x2="412" y2="92" stroke="#E569B6" stroke-width="2" marker-end="url(#arr)"/>

                <rect x="420" y="48" width="150" height="88" rx="14" fill="url(#boxFill)" stroke="rgba(15,23,42,0.1)"/>
                <text x="495" y="82" text-anchor="middle" font-family="Onest, system-ui, sans-serif" font-size="13" font-weight="700" fill="#0F172A">SCP / SSH</text>
                <text x="495" y="104" text-anchor="middle" font-family="JetBrains Mono, monospace" font-size="11" fill="#64748b">SERVER_* secrets</text>

                <line x1="570" y1="92" x2="606" y2="92" stroke="#E569B6" stroke-width="2" marker-end="url(#arr)"/>

                <rect x="614" y="48" width="140" height="88" rx="14" fill="url(#boxFill)" stroke="rgba(15,23,42,0.1)"/>
                <text x="684" y="82" text-anchor="middle" font-family="Onest, system-ui, sans-serif" font-size="13" font-weight="700" fill="#0F172A">Hostinger</text>
                <text x="684" y="104" text-anchor="middle" font-family="JetBrains Mono, monospace" font-size="11" fill="#64748b">deploy.sh</text>

                <line x1="754" y1="92" x2="790" y2="92" stroke="#E569B6" stroke-width="2" marker-end="url(#arr)"/>

                <rect x="798" y="48" width="110" height="88" rx="14" fill="#FDF5FA" stroke="rgba(229,105,182,0.22)"/>
                <circle cx="853" cy="74" r="5" fill="#6ECED9"/>
                <text x="853" y="100" text-anchor="middle" font-family="Onest, system-ui, sans-serif" font-size="13" font-weight="700" fill="#0F172A">Live</text>
                <text x="853" y="118" text-anchor="middle" font-family="JetBrains Mono, monospace" font-size="10" fill="#64748b">app URL</text>

                <text x="460" y="198" text-anchor="middle" font-family="Onest, system-ui, sans-serif" font-size="12.5" fill="#64748b">
                    Trigger: push to master → artifact upload → remote deploy → this page updates
                </text>
            </svg>
        </div>

        <div class="pipe-grid">
            <div class="pipe-flow">
                <div class="pipe-step">
                    <div class="n">1</div>
                    <h3>Push</h3>
                    <p>Commit lands on <span class="mono">master</span>.</p>
                </div>
                <div class="pipe-step">
                    <div class="n">2</div>
                    <h3>Build</h3>
                    <p>Actions installs deps and runs <span class="mono">npm run build</span>.</p>
                </div>
                <div class="pipe-step">
                    <div class="n">3</div>
                    <h3>Package</h3>
                    <p>Release ZIP is created for transfer.</p>
                </div>
                <div class="pipe-step">
                    <div class="n">4</div>
                    <h3>Transfer</h3>
                    <p>SCP/SSH uses Hostinger credentials from secrets.</p>
                </div>
                <div class="pipe-step">
                    <div class="n">5</div>
                    <h3>Apply</h3>
                    <p><span class="mono">deploy.sh</span> updates the live app.</p>
                </div>
            </div>
        </div>

        <h2>Verification details</h2>
        <table>
            <thead>
                <tr>
                    <th>Field</th>
                    <th>Value</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Stamp</td>
                    <td class="mono" data-testid="deploy-smoke-stamp">{{ $stamp }}</td>
                </tr>
                <tr>
                    <td>App URL</td>
                    <td class="mono">{{ config('app.url') }}</td>
                </tr>
                <tr>
                    <td>Generated at</td>
                    <td class="mono">{{ now()->toIso8601String() }}</td>
                </tr>
                <tr>
                    <td>Workflow</td>
                    <td class="mono">.github/workflows/deploy.yml</td>
                </tr>
            </tbody>
        </table>

        <p style="margin-top:24px;color:var(--fa);font-size:14px;">
            You can remove this route/page after the deploy is confirmed.
        </p>
    </div>
@endsection
