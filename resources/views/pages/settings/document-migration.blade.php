@extends('layouts.app')

@section('content')
@php
    $card = 'background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:18px 20px;margin-bottom:16px';
    $lbl = 'display:block;font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;margin-bottom:4px';
    $inp = 'width:100%;padding:8px 10px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px;background:#fff';
    $btn = 'padding:9px 16px;border-radius:8px;border:0;background:#E569B6;color:#fff;font-weight:700;font-size:14px;cursor:pointer';
    $btn2 = 'padding:9px 16px;border-radius:8px;border:1px solid #cbd5e1;background:#fff;color:#0f172a;font-weight:700;font-size:14px;cursor:pointer';
    $btnDanger = 'padding:9px 16px;border-radius:8px;border:0;background:#b45309;color:#fff;font-weight:700;font-size:14px;cursor:pointer';
    $summary = $run?->summary ?? [];
    $driveSourceDefault = old('drive_source', $driveSourceDefault ?? 'google_api');
    $drivePathDefault = old('drive_root', request('drive', $defaultDrive));
    $localPathDefault = old('local_root', request('local', $defaultLocalRoot ?? ''));
    $googleFolderDefault = old('drive_folder_id', request('folder_id', $defaultGoogleFolderId ?? ''));
@endphp
<div style="max-width:1200px;margin:0 auto;padding:8px 4px 40px;font-family:Outfit,system-ui,sans-serif"
     x-data="docMigration({
        csrf: @js(csrf_token()),
        envAllowed: @js((bool) $envAllowed),
        driveSource: @js($driveSourceDefault),
        driveRoot: @js($drivePathDefault),
        localRoot: @js($localPathDefault),
        googleFolderId: @js($googleFolderDefault),
        googleConfigured: @js((bool) ($googleConfigured ?? false)),
        googleAccountLabel: @js($googleAccountLabel ?? ''),
        googleInitiallyConnected: @js(($driveSourceDefault === 'google_api') && (bool) ($drive['ok'] ?? false)),
        localInitiallyConnected: @js(($driveSourceDefault === 'local') && (bool) ($drive['ok'] ?? false)),
        verifyDriveUrl: @js(route('settings.document-migration.verify-drive')),
        inspectUrl: @js(route('settings.document-migration.excel.inspect')),
        previewPeopleUrl: @js(route('settings.document-migration.preview-people')),
        startUrl: @js(route('settings.document-migration.dry-scan.start')),
        initialProgress: @js($initialProgress),
        canResume: @js((bool) ($canResume ?? false)),
        isActivelyRunning: @js((bool) ($isActivelyRunning ?? false)),
        watchImport: @js((bool) request('watch')),
        progressUrlTemplate: @js(url('/settings/document-migration/__ID__/progress')),
        resumeUrlTemplate: @js(url('/settings/document-migration/__ID__/dry-scan/resume')),
        stopUrlTemplate: @js(url('/settings/document-migration/__ID__/dry-scan/stop')),
     })">
    <div style="margin-bottom:14px">
        <a href="{{ route('settings.index') }}"
           @click="guardLeave($event)"
           style="font-size:13px;color:#E569B6;font-weight:700;text-decoration:none">← Settings</a>
        <h1 style="font-size:24px;font-weight:900;color:#0f172a;margin:4px 0 2px">Document Migration</h1>
        <p style="font-size:14px;color:#64748b;margin:0;max-width:820px">One-time import of missing chart documents from Google Drive — either the Desktop synced folder or a Google OAuth account (client ID / refresh token). Dry scan never uploads files. After a successful import, form fields are filled automatically from those PDFs — empty fields only, genuine values, conflicts left for staff.</p>
    </div>

    {{-- In-app toaster (replaces browser leave alert) --}}
    <div class="dm-toast-host" aria-live="polite" aria-atomic="true">
        <template x-for="t in toasts" :key="t.id">
            <div class="dm-toast" :data-tone="t.tone" x-show="t.visible" x-transition.opacity.duration.200ms>
                <span class="dm-toast-dot" aria-hidden="true"></span>
                <span x-text="t.message"></span>
            </div>
        </template>
    </div>

    <div style="background:{{ $envAllowed ? '#ecfdf5' : '#fef2f2' }};color:{{ $envAllowed ? '#065f46' : '#991b1b' }};border:1px solid {{ $envAllowed ? '#a7f3d0' : '#fecaca' }};border-radius:10px;padding:12px 14px;margin-bottom:14px;font-size:13px;line-height:1.45">
        <b>Environment:</b> APP_ENV={{ $appEnv }} · DB={{ $dbConnection }}/{{ $dbDatabase }} · chart disk={{ $storageDisk }}
        <br>
        @if ($envAllowed)
            Local validation mode — dry-run and import write only to this Laravel database and private local storage.
        @else
            Blocked on this environment. Set <code>DRIVE_MIGRATION_ALLOW_NON_LOCAL=true</code> only for a deliberate production cutover.
        @endif
    </div>

    @foreach (['success' => ['#ecfdf5', '#065f46'], 'status' => ['#eff6ff', '#1e40af'], 'warning' => ['#fff7ed', '#9a3412']] as $k => $c)
        @if (session($k))
            <div style="background:{{ $c[0] }};color:{{ $c[1] }};border-radius:10px;padding:10px 14px;margin-bottom:12px;font-size:14px;font-weight:600">{{ session($k) }}</div>
        @endif
    @endforeach
    @if ($errors->any())
        <div style="background:#fef2f2;color:#991b1b;border-radius:10px;padding:10px 14px;margin-bottom:12px;font-size:14px">{{ implode(' ', $errors->all()) }}</div>
    @endif

    @php $ou = $openAiUsage ?? []; @endphp
    <div style="{{ $card }}">
        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start;margin-bottom:10px">
            <div>
                <h2 style="font-size:16px;font-weight:900;margin:0 0 4px">OpenAI credits &amp; usage</h2>
                <p style="font-size:12px;color:#64748b;margin:0;max-width:720px">{{ $ou['note'] ?? 'Logged from Serenity Cares API calls only.' }} Exact remaining balance is not available from OpenAI — set <code>OPENAI_PREPAID_BALANCE_USD</code> after a top-up to estimate remaining.</p>
            </div>
            <div style="font-size:12px;font-weight:800;padding:6px 10px;border-radius:999px;border:1px solid {{ !empty($ou['quota_exhausted']) ? '#fecaca' : (!empty($ou['configured']) ? '#a7f3d0' : '#e2e8f0') }};background:{{ !empty($ou['quota_exhausted']) ? '#fef2f2' : (!empty($ou['configured']) ? '#ecfdf5' : '#f8fafc') }};color:{{ !empty($ou['quota_exhausted']) ? '#991b1b' : (!empty($ou['configured']) ? '#065f46' : '#64748b') }}">
                @if (!empty($ou['quota_exhausted']))
                    Credits empty / quota blocked
                @elseif (!empty($ou['configured']))
                    Key configured
                @else
                    Key not configured
                @endif
            </div>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;font-size:13px">
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px">
                <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase">Est. remaining</div>
                <div style="font-size:20px;font-weight:900;color:#0f172a">
                    @if (isset($ou['estimated_remaining_usd']) && $ou['estimated_remaining_usd'] !== null)
                        ${{ number_format((float) $ou['estimated_remaining_usd'], 2) }}
                    @else
                        —
                    @endif
                </div>
                <div style="font-size:11px;color:#94a3b8">prepaid − logged spend</div>
            </div>
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px">
                <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase">Logged spend</div>
                <div style="font-size:20px;font-weight:900;color:#0f172a">${{ number_format((float) ($ou['estimated_spend_usd'] ?? 0), 2) }}</div>
                <div style="font-size:11px;color:#94a3b8">today ${{ number_format((float) ($ou['estimated_spend_today_usd'] ?? 0), 2) }}</div>
            </div>
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px">
                <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase">Tokens</div>
                <div style="font-size:20px;font-weight:900;color:#0f172a">{{ number_format((int) ($ou['total_tokens'] ?? 0)) }}</div>
                <div style="font-size:11px;color:#94a3b8">{{ number_format((int) ($ou['calls'] ?? 0)) }} call(s)</div>
            </div>
            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px">
                <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase">Prepaid set</div>
                <div style="font-size:20px;font-weight:900;color:#0f172a">
                    @if (isset($ou['prepaid_balance_usd']) && $ou['prepaid_balance_usd'] !== null)
                        ${{ number_format((float) $ou['prepaid_balance_usd'], 2) }}
                    @else
                        not set
                    @endif
                </div>
                <div style="font-size:11px;color:#94a3b8">env OPENAI_PREPAID_BALANCE_USD</div>
            </div>
        </div>
        @if (!empty($ou['quota_message']))
            <div style="margin-top:10px;font-size:12px;color:#991b1b;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:8px 10px">
                Last quota signal: {{ $ou['quota_message'] }}
                @if (!empty($ou['quota_at'])) <span style="color:#b91c1c">({{ $ou['quota_at'] }})</span> @endif
            </div>
        @endif
    </div>

    {{-- Setup wizard --}}
    <div style="{{ $card }};padding:0;overflow:hidden;margin-bottom:16px">
        {{-- Step rail --}}
        <div class="dm-steps" style="display:grid;grid-template-columns:repeat(4,1fr);gap:0;border-bottom:1px solid #e2e8f0;background:linear-gradient(180deg,#f8fafc 0%,#fff 100%)">
            <template x-for="(step, idx) in wizardSteps" :key="step.key">
                <button type="button"
                        class="dm-step"
                        @click="goStep(step.key)"
                        :disabled="flowLocked || (step.key === 'tabs' && !sheets.length)"
                        :data-active="wizardStep === step.key"
                        :data-done="stepDone(step.key)"
                        style="appearance:none;border:0;background:transparent;padding:14px 10px;text-align:left;cursor:pointer;border-right:1px solid #eef2f7">
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:2px">
                        <span class="dm-step-num" x-text="idx + 1"
                              style="width:22px;height:22px;border-radius:999px;display:inline-flex;align-items:center;justify-content:center;font-size:11px;font-weight:800;background:#e2e8f0;color:#475569"></span>
                        <span style="font-size:12px;font-weight:800;color:#0f172a" x-text="step.title"></span>
                    </div>
                    <div style="font-size:11px;color:#64748b;padding-left:30px;line-height:1.3" x-text="step.hint"></div>
                </button>
            </template>
        </div>

        <div style="padding:20px 22px 22px">
            {{-- STEP: Drive --}}
            <div x-show="wizardStep === 'drive'" x-cloak>
                <h2 style="font-size:18px;font-weight:900;margin:0 0 6px">Connect document source</h2>
                <p style="font-size:13px;color:#64748b;margin:0 0 16px;max-width:720px">Default is Google Drive account (OAuth). You can also use Google Drive for Desktop or a local server folder. Scan/import works the same once the path or account is verified. Nothing uploads until you confirm READY later.</p>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-bottom:18px">
                    <label @click="googleConfigured && setDriveSource('google_api')"
                           :style="'display:block;cursor:pointer;border-radius:12px;padding:14px 16px;border:2px solid ' + (driveSource === 'google_api' ? '#E569B6' : '#e2e8f0') + ';background:' + (driveSource === 'google_api' ? '#f0fdfa' : '#fff') + ';opacity:' + (googleConfigured ? '1' : '.75')">
                        <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px">
                            <input type="radio" name="drive_source_ui" value="google_api" x-model="driveSource" @change="setDriveSource('google_api')" :disabled="!googleConfigured" style="accent-color:#E569B6">
                            <span style="font-size:14px;font-weight:800;color:#0f172a">Google account (OAuth)</span>
                            <span style="font-size:10px;font-weight:800;color:#E569B6;background:#ccfbf1;padding:2px 6px;border-radius:999px">Default</span>
                        </div>
                        <div style="font-size:12px;color:#64748b;line-height:1.4;padding-left:22px">
                            Dedicated Drive OAuth (<code>DRIVE_MIGRATION_GOOGLE_*</code>, scope <code>drive</code>). Separate from Workspace/Gmail.
                            <span x-show="googleConfigured" style="color:#065f46;font-weight:700" x-text="' · ' + (googleAccountLabel || 'configured')"></span>
                            <span x-show="!googleConfigured" style="color:#9a3412;font-weight:700"> · Drive OAuth not configured</span>
                        </div>
                    </label>
                    <label @click="setDriveSource('desktop')"
                           :style="'display:block;cursor:pointer;border-radius:12px;padding:14px 16px;border:2px solid ' + (driveSource === 'desktop' ? '#E569B6' : '#e2e8f0') + ';background:' + (driveSource === 'desktop' ? '#f0fdfa' : '#fff')">
                        <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px">
                            <input type="radio" name="drive_source_ui" value="desktop" x-model="driveSource" @change="setDriveSource('desktop')" style="accent-color:#E569B6">
                            <span style="font-size:14px;font-weight:800;color:#0f172a">Google Drive for Desktop</span>
                        </div>
                        <div style="font-size:12px;color:#64748b;line-height:1.4;padding-left:22px">Synced Drive path on this machine (e.g. <code>G:\.shortcut-targets-by-id\…</code>).</div>
                    </label>
                    <label @click="setDriveSource('local')"
                           :style="'display:block;cursor:pointer;border-radius:12px;padding:14px 16px;border:2px solid ' + (driveSource === 'local' ? '#E569B6' : '#e2e8f0') + ';background:' + (driveSource === 'local' ? '#f0fdfa' : '#fff')">
                        <div style="display:flex;align-items:center;gap:8px;margin-bottom:6px">
                            <input type="radio" name="drive_source_ui" value="local" x-model="driveSource" @change="setDriveSource('local')" style="accent-color:#E569B6">
                            <span style="font-size:14px;font-weight:800;color:#0f172a">Local directory</span>
                        </div>
                        <div style="font-size:12px;color:#64748b;line-height:1.4;padding-left:22px">Server folder after you upload/extract the PDFs ZIP. Same scan/import as Desktop.</div>
                    </label>
                </div>

                <div x-show="driveSource === 'desktop'" x-cloak>
                    <label style="{{ $lbl }}">Google Drive for Desktop path</label>
                    <input type="text" x-model="driveRoot" @input="desktopConnected = false; desktopVerifyMessage = ''" style="{{ $inp }};margin-bottom:10px" placeholder="G:\.shortcut-targets-by-id\...">
                    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:14px">
                        <span :style="'display:inline-flex;align-items:center;gap:6px;padding:6px 10px;border-radius:999px;font-size:12px;font-weight:700;background:' + (desktopConnected ? '#ecfdf5' : '#fff7ed') + ';color:' + (desktopConnected ? '#065f46' : '#9a3412') + ';border:1px solid ' + (desktopConnected ? '#a7f3d0' : '#fed7aa')">
                            <span :style="'width:8px;height:8px;border-radius:999px;background:' + (desktopConnected ? '#6ECED9' : '#f59e0b')"></span>
                            <span x-text="desktopConnected ? 'Path accessible' : (desktopVerifyMessage || 'Path not verified yet')"></span>
                        </span>
                        <span style="font-size:12px;color:#64748b;word-break:break-all" x-text="driveRoot || 'not set'"></span>
                    </div>
                    <div style="display:flex;gap:8px;flex-wrap:wrap">
                        <button type="button" style="{{ $btn2 }}" @click="checkDriveConnection()" :disabled="verifyingDrive" x-text="verifyingDrive ? 'Checking…' : 'Verify path'"></button>
                        <button type="button" style="{{ $btn }}" @click="continueToExcel()" :disabled="verifyingDrive">Continue to Excel →</button>
                    </div>
                </div>

                <div x-show="driveSource === 'local'" x-cloak>
                    <div style="padding:14px 16px;border-radius:12px;border:1px solid #bfdbfe;background:linear-gradient(180deg,#eff6ff,#fff);margin-bottom:14px">
                        <div style="font-size:13px;font-weight:800;color:#1e3a8a;margin-bottom:4px">Local directory on this server</div>
                        <p style="font-size:12px;color:#1e40af;margin:0 0 12px;line-height:1.45">
                            Upload the overall PDFs folder as a ZIP, extract it on the server, then point here at that folder.
                            Default: <code>storage/app/document-migration-local</code>. Scan/import matches the Desktop flow.
                        </p>
                        <label style="{{ $lbl }}">Server directory path</label>
                        <input type="text" x-model="localRoot" @input="onLocalRootInput()" style="{{ $inp }};margin-bottom:10px" placeholder="C:\laragon\www\valoracares\storage\app\document-migration-local">

                        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:12px">
                            <span :style="'display:inline-flex;align-items:center;gap:6px;padding:6px 10px;border-radius:999px;font-size:12px;font-weight:700;background:' + (localConnected ? '#ecfdf5' : (localVerifyMessage ? '#fef2f2' : '#fff7ed')) + ';color:' + (localConnected ? '#065f46' : (localVerifyMessage ? '#991b1b' : '#9a3412')) + ';border:1px solid ' + (localConnected ? '#a7f3d0' : (localVerifyMessage ? '#fecaca' : '#fed7aa'))">
                                <span :style="'width:8px;height:8px;border-radius:999px;background:' + (localConnected ? '#6ECED9' : (localVerifyMessage ? '#ef4444' : '#f59e0b'))"></span>
                                <span x-text="localConnected ? 'Local directory accessible' : (localVerifyMessage ? 'Path check failed' : 'Path not verified yet')"></span>
                            </span>
                            <span style="font-size:12px;color:#64748b;word-break:break-all" x-text="localRoot || 'not set'"></span>
                        </div>
                        <p x-show="localVerifyMessage" x-cloak x-text="localVerifyMessage"
                           :style="'margin:0 0 12px;font-size:13px;font-weight:600;color:' + (localConnected ? '#065f46' : '#991b1b')"></p>

                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            <button type="button" style="{{ $btn2 }}"
                                    @click="checkDriveConnection(true)"
                                    :disabled="verifyingDrive || !(localRoot && String(localRoot).trim())"
                                    x-text="verifyingDrive ? 'Checking…' : (localConnected ? 'Re-check path' : 'Verify local path')"></button>
                            <button type="button" style="{{ $btn }}"
                                    @click="continueToExcel()"
                                    :disabled="verifyingDrive || !localConnected"
                                    title="Verify the local directory first">Continue to Excel →</button>
                        </div>
                        <p x-show="localConnected" x-cloak style="margin:10px 0 0;font-size:12px;color:#065f46;font-weight:600">
                            Path verified for this session. Re-check only if the folder moves or becomes inaccessible.
                        </p>
                        <p x-show="!localConnected" x-cloak style="margin:10px 0 0;font-size:12px;color:#9a3412;font-weight:600">
                            Excel upload stays locked until the local directory path is verified.
                        </p>
                    </div>
                </div>

                <div x-show="driveSource === 'google_api'" x-cloak>
                    <div style="padding:14px 16px;border-radius:12px;border:1px solid #99f6e4;background:linear-gradient(180deg,#f0fdfa,#fff);margin-bottom:14px">
                        <div style="font-size:13px;font-weight:800;color:#134e4a;margin-bottom:4px">Check Google Drive connection</div>
                        <p style="font-size:12px;color:#0f766e;margin:0 0 12px;line-height:1.45">
                            Uses the dedicated Drive OAuth client in <code>.env</code>
                            (<code>DRIVE_MIGRATION_GOOGLE_CLIENT_ID</code>, <code>CLIENT_SECRET</code>, <code>REFRESH_TOKEN</code>)
                            with scope <code>https://www.googleapis.com/auth/drive</code> — not the Workspace/Gmail credentials.
                            Confirm the shared folder below is reachable before uploading Excel.
                        </p>
                        <label style="{{ $lbl }}">Shared folder ID</label>
                        <input type="text" x-model="googleFolderId" @input="onGoogleFolderInput()" style="{{ $inp }};margin-bottom:10px" placeholder="1OQMp19ZZ2vaSlgMfuyiWcWMMzpOs0wfb">

                        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin-bottom:12px">
                            <span :style="'display:inline-flex;align-items:center;gap:6px;padding:6px 10px;border-radius:999px;font-size:12px;font-weight:700;background:' + (googleConnected ? '#ecfdf5' : (googleVerifyMessage ? '#fef2f2' : '#fff7ed')) + ';color:' + (googleConnected ? '#065f46' : (googleVerifyMessage && !googleConnected ? '#991b1b' : '#9a3412')) + ';border:1px solid ' + (googleConnected ? '#a7f3d0' : (googleVerifyMessage ? '#fecaca' : '#fed7aa'))">
                                <span :style="'width:8px;height:8px;border-radius:999px;background:' + (googleConnected ? '#6ECED9' : (googleVerifyMessage ? '#ef4444' : '#f59e0b'))"></span>
                                <span x-text="googleConnected ? 'Google Drive connected' : (googleVerifyMessage ? 'Connection failed' : 'Connection not checked yet')"></span>
                            </span>
                            <span style="font-size:12px;color:#64748b;word-break:break-all" x-text="googleFolderName || googleFolderId || 'folder not set'"></span>
                        </div>
                        <p x-show="googleVerifyMessage" x-cloak x-text="googleVerifyMessage"
                           :style="'margin:0 0 12px;font-size:13px;font-weight:600;color:' + (googleConnected ? '#065f46' : '#991b1b')"></p>

                        <div style="display:flex;gap:8px;flex-wrap:wrap">
                            <button type="button" style="{{ $btn2 }}"
                                    @click="checkDriveConnection(true)"
                                    :disabled="verifyingDrive || !googleConfigured || !(googleFolderId && String(googleFolderId).trim())"
                                    x-text="verifyingDrive ? 'Checking connection…' : (googleConnected ? 'Re-check connection' : 'Check Google connection')"></button>
                            <button type="button" style="{{ $btn }}"
                                    @click="continueToExcel()"
                                    :disabled="verifyingDrive || !googleConnected"
                                    title="Check Google connection first">Continue to Excel →</button>
                        </div>
                        <p x-show="googleConnected" x-cloak style="margin:10px 0 0;font-size:12px;color:#065f46;font-weight:600">
                            Connection saved for this session. Re-check only if something breaks or you change the folder ID.
                        </p>
                        <p x-show="!googleConnected" x-cloak style="margin:10px 0 0;font-size:12px;color:#9a3412;font-weight:600">
                            Excel upload stays locked until the Google Drive connection check succeeds.
                        </p>
                    </div>
                </div>
            </div>

            {{-- STEP: Excel --}}
            <div x-show="wizardStep === 'excel'" x-cloak>
                <h2 style="font-size:18px;font-weight:900;margin:0 0 6px">Upload Smartsheet Excel</h2>
                <p style="font-size:13px;color:#64748b;margin:0 0 16px;max-width:640px">Drop the export file. We’ll read the tabs automatically so you can choose who to scan.</p>

                <div class="dm-drop"
                     @click="!inspecting && $refs.excel.click()"
                     @dragover.prevent="dragOver = true"
                     @dragleave.prevent="dragOver = false"
                     @drop.prevent="onExcelDrop($event)"
                     :class="{ 'dm-drop-active': dragOver || !!excelFilename, 'dm-drop-busy': inspecting }"
                     style="border:2px dashed #cbd5e1;border-radius:16px;padding:28px 20px;text-align:center;cursor:pointer;background:#f8fafc;transition:border-color .2s, background .2s, transform .15s">
                    <input type="file" x-ref="excel" accept=".xlsx,.xls" :disabled="running || !envAllowed || inspecting" style="display:none" @change="onExcelPicked()">
                    <div style="font-size:28px;font-weight:900;color:#E569B6;letter-spacing:-.03em;margin-bottom:6px">Excel</div>
                    <div style="font-size:14px;font-weight:700;color:#0f172a;margin-bottom:4px"
                         x-text="excelFilename || 'Click to choose, or drag a file here'"></div>
                    <div style="font-size:12px;color:#64748b" x-show="!inspecting">
                        <span x-show="!excelToken">.xlsx / .xls · tabs are inspected automatically</span>
                        <span x-show="excelToken" style="color:#065f46;font-weight:700">Ready — continue to choose tabs</span>
                    </div>
                </div>

                {{-- Enterprise-style inspect progress --}}
                <div x-show="inspecting" x-cloak
                     style="margin-top:16px;padding:16px 16px 14px;border-radius:14px;border:1px solid #99f6e4;background:linear-gradient(180deg,#f0fdfa,#fff)">
                    <div style="display:flex;justify-content:space-between;gap:10px;align-items:center;margin-bottom:8px">
                        <div style="font-size:13px;font-weight:800;color:#134e4a" x-text="inspectPhase"></div>
                        <div style="font-size:18px;font-weight:900;color:#E569B6;font-variant-numeric:tabular-nums" x-text="Math.round(inspectProgress) + '%'"></div>
                    </div>
                    <div class="dm-progress-track"
                         :style="{ '--dm-pct': Math.min(100, Number(inspectProgress) || 0) + '%' }">
                        <div class="dm-progress-fill" aria-hidden="true"></div>
                    </div>
                    <div style="display:flex;justify-content:space-between;gap:8px;margin-top:8px;font-size:11px;color:#0f766e;font-weight:600">
                        <span>Please wait — large Smartsheet exports can take a minute.</span>
                        <span x-text="inspectDetail"></span>
                    </div>
                </div>

                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:14px;align-items:center">
                    <button type="button" class="dm-action" style="{{ $btn2 }}"
                            @click="goStep('drive')"
                            :disabled="flowLocked">← Back</button>
                    <button type="button" class="dm-action" style="{{ $btn2 }}"
                            x-show="!inspecting"
                            @click="inspectExcel()"
                            :disabled="running || !envAllowed">Re-inspect file</button>
                    <span x-show="inspecting" x-cloak class="dm-action-locked"
                          style="padding:9px 16px;border-radius:8px;border:1px solid #99f6e4;background:#f0fdfa;color:#0f766e;font-weight:800;font-size:14px;cursor:not-allowed;user-select:none"
                          x-text="'Working… ' + Math.round(inspectProgress) + '%'"></span>
                    <button type="button" class="dm-action" style="{{ $btn }}"
                            @click="sheets.length ? goStep('tabs') : null"
                            :disabled="flowLocked || !sheets.length">Choose tabs →</button>
                </div>
                <p x-show="inspecting" x-cloak style="margin:10px 0 0;font-size:12px;color:#0f766e;font-weight:600">
                    Navigation is locked while the workbook is reading. Refreshing will ask you to cancel this step.
                </p>
                <p x-show="error && wizardStep === 'excel'" x-text="error" style="margin:12px 0 0;color:#991b1b;font-size:13px;font-weight:600"></p>
            </div>

            {{-- STEP: Tabs --}}
            <div x-show="wizardStep === 'tabs'" x-cloak>
                <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-end;margin-bottom:14px">
                    <div>
                        <h2 style="font-size:18px;font-weight:900;margin:0 0 6px">Choose who to scan</h2>
                        <p style="font-size:13px;color:#64748b;margin:0;max-width:560px">
                            Only supported people tabs are shown. Start with <b>Clients — Active</b>, then add Caregivers or Assignments if needed.
                        </p>
                    </div>
                    <div style="font-size:12px;color:#64748b;text-align:right">
                        <div style="font-weight:800;color:#0f172a" x-text="excelFilename || 'Workbook'"></div>
                        <div><span x-text="supportedSheets.length"></span> supported · <span x-text="selectedSheets.length"></span> selected · ~<span x-text="selectedRowEstimate"></span> people</div>
                    </div>
                </div>

                <div style="display:flex;justify-content:space-between;gap:8px;align-items:center;margin-bottom:10px;flex-wrap:wrap">
                    <div style="font-size:11px;font-weight:800;color:#64748b;text-transform:uppercase;letter-spacing:.04em">Supported tabs</div>
                    <button type="button" @click="toggleSelectAll(!allSelectableChecked())"
                            style="border:0;background:transparent;color:#E569B6;font-weight:800;font-size:12px;cursor:pointer;padding:0"
                            x-text="allSelectableChecked() ? 'Clear selection' : 'Select all supported'"></button>
                </div>

                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px;margin-bottom:16px">
                    <template x-for="sheet in supportedSheets" :key="sheet.name">
                        <label class="dm-tab-card"
                               :class="{
                                   'dm-tab-on': isSheetSelected(sheet.name),
                                   'dm-tab-recommended': sheet.role === 'clients_active' && !isSheetSelected(sheet.name)
                               }"
                               style="display:block;text-align:left;border-radius:14px;border:1.5px solid #e2e8f0;background:#fff;padding:14px 14px 12px;cursor:pointer;transition:border-color .15s, box-shadow .15s, transform .15s;user-select:none">
                            <div style="display:flex;justify-content:space-between;gap:8px;align-items:flex-start">
                                <div style="min-width:0">
                                    <div style="font-size:14px;font-weight:800;color:#0f172a" x-text="sheet.label"></div>
                                    <div style="font-size:11px;color:#94a3b8;margin-top:2px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace" x-text="sheet.name"></div>
                                </div>
                                <input type="checkbox"
                                       class="dm-tab-checkbox"
                                       :value="sheet.name"
                                       :checked="isSheetSelected(sheet.name)"
                                       :disabled="running"
                                       @change="toggleSheet(sheet.name, $event.target.checked)"
                                       style="width:20px;height:20px;margin:0;flex-shrink:0;accent-color:#E569B6;cursor:pointer">
                            </div>
                            <div style="display:flex;gap:8px;align-items:center;margin-top:12px;flex-wrap:wrap">
                                <span style="font-size:20px;font-weight:900;color:#E569B6;letter-spacing:-.02em" x-text="sheet.rows"></span>
                                <span style="font-size:12px;color:#64748b;font-weight:600">people rows</span>
                                <span x-show="sheet.role === 'clients_active'" style="margin-left:auto;font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.04em;color:#065f46;background:#ecfdf5;border:1px solid #a7f3d0;padding:3px 7px;border-radius:999px">Recommended first</span>
                            </div>
                        </label>
                    </template>
                </div>

                <div x-show="!supportedSheets.length" style="padding:16px;border-radius:12px;background:#fff7ed;border:1px solid #fed7aa;color:#9a3412;font-size:13px;font-weight:600;margin-bottom:14px">
                    No supported people tabs found in this workbook. Check that it includes Clients Active / Caregivers / Assignments.
                </div>

                <div style="margin-bottom:16px">
                    <div style="{{ $lbl }}">Status filter</div>
                    <div style="display:flex;flex-wrap:wrap;padding:3px;background:#f1f5f9;border-radius:10px;gap:2px">
                        <template x-for="opt in statusModeOptions" :key="opt.value">
                            <button type="button" @click="setStatusMode(opt.value)"
                                    class="dm-seg" :class="{ 'dm-seg-on': statusMode === opt.value }"
                                    style="border:0;border-radius:8px;padding:8px 12px;font-size:12px;font-weight:700;cursor:pointer;background:transparent;color:#475569"
                                    x-text="opt.label"></button>
                        </template>
                    </div>
                    <p style="font-size:12px;color:#64748b;margin:8px 0 0" x-text="statusModeHint"></p>
                </div>

                <div x-show="unsupportedSheets.length" style="margin-bottom:16px">
                    <button type="button" @click="showUnsupported = !showUnsupported"
                            style="border:0;background:transparent;padding:0;font-size:12px;font-weight:800;color:#64748b;cursor:pointer">
                        <span x-text="showUnsupported ? '▾' : '▸'"></span>
                        <span x-text="unsupportedSheets.length + ' other workbook tabs (not used for people matching)'"></span>
                    </button>
                    <div x-show="showUnsupported" x-cloak style="margin-top:8px;display:flex;flex-wrap:wrap;gap:6px">
                        <template x-for="sheet in unsupportedSheets" :key="sheet.name">
                            <span style="font-size:11px;padding:4px 8px;border-radius:999px;background:#f8fafc;border:1px solid #e2e8f0;color:#94a3b8" x-text="sheet.name"></span>
                        </template>
                    </div>
                </div>

                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                    <button type="button" class="dm-action" style="{{ $btn2 }}" @click="goStep('excel')" :disabled="flowLocked">← Back</button>
                    <button type="button" class="dm-action" style="{{ $btn }}" @click="goPeopleStep()" :disabled="flowLocked || !selectedSheets.length">Choose people →</button>
                </div>
            </div>

            {{-- STEP: People --}}
            <div x-show="wizardStep === 'people'" x-cloak>
                <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-end;margin-bottom:14px">
                    <div>
                        <h2 style="font-size:18px;font-weight:900;margin:0 0 6px">Choose people</h2>
                        <p style="font-size:13px;color:#64748b;margin:0;max-width:620px">
                            Scan everyone from the selected tabs, or pick one or more specific people. Import later only covers READY files from this run.
                        </p>
                    </div>
                    <div style="font-size:12px;color:#64748b;text-align:right">
                        <div style="font-weight:800;color:#0f172a" x-text="peopleSelectionMode === 'all' ? ('All · ' + (peoplePreview.length || selectedRowEstimate) + ' people') : (selectedPersonKeys.length + ' selected')"></div>
                        <div x-text="selectedSheetLabels.join(', ') || '—'"></div>
                    </div>
                </div>

                <div style="display:inline-flex;padding:3px;background:#f1f5f9;border-radius:10px;gap:2px;margin-bottom:14px">
                    <button type="button" @click="peopleSelectionMode = 'all'"
                            class="dm-seg" :class="{ 'dm-seg-on': peopleSelectionMode === 'all' }"
                            style="border:0;border-radius:8px;padding:8px 14px;font-size:13px;font-weight:700;cursor:pointer;background:transparent;color:#475569">
                        All people
                    </button>
                    <button type="button" @click="peopleSelectionMode = 'selected'"
                            class="dm-seg" :class="{ 'dm-seg-on': peopleSelectionMode === 'selected' }"
                            style="border:0;border-radius:8px;padding:8px 14px;font-size:13px;font-weight:700;cursor:pointer;background:transparent;color:#475569">
                        Selected people
                    </button>
                </div>

                <div x-show="peopleSelectionMode === 'all'" style="padding:14px 16px;border-radius:12px;background:#f0fdfa;border:1px solid #99f6e4;margin-bottom:16px">
                    <div style="font-size:14px;font-weight:800;color:#134e4a">Everyone from the selected tabs</div>
                    <p style="margin:6px 0 0;font-size:13px;color:#0f766e;font-weight:600"
                       x-text="'About ' + (peoplePreview.length || selectedRowEstimate) + ' people will be matched to Serenity Cares and Drive (status filter: ' + statusModeLabel + ').'"></p>
                </div>

                <div x-show="peopleSelectionMode === 'selected'" x-cloak>
                    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:10px">
                        <input type="search" x-model="peopleSearch" placeholder="Search name, key, sheet…"
                               style="{{ $inp }};flex:1;min-width:200px;padding:8px 10px;font-size:13px">
                        <button type="button" @click="toggleSelectFilteredPeople(true)"
                                style="border:0;background:transparent;color:#E569B6;font-weight:800;font-size:12px;cursor:pointer;padding:0">Select filtered</button>
                        <button type="button" @click="toggleSelectFilteredPeople(false)"
                                style="border:0;background:transparent;color:#64748b;font-weight:800;font-size:12px;cursor:pointer;padding:0">Clear filtered</button>
                    </div>

                    <div x-show="peopleLoading" style="padding:16px;border-radius:12px;background:#f8fafc;border:1px solid #e2e8f0;color:#64748b;font-size:13px;font-weight:600;margin-bottom:12px">
                        Loading people from Excel…
                    </div>
                    <div x-show="!peopleLoading && !filteredPeoplePreview.length" style="padding:16px;border-radius:12px;background:#fff7ed;border:1px solid #fed7aa;color:#9a3412;font-size:13px;font-weight:600;margin-bottom:12px">
                        No people match this search (or the tabs/status filter returned none).
                    </div>

                    <div x-show="!peopleLoading && filteredPeoplePreview.length"
                         style="max-height:340px;overflow:auto;border:1px solid #e2e8f0;border-radius:12px;margin-bottom:12px">
                        <template x-for="person in filteredPeoplePreview" :key="person.key">
                            <label style="display:flex;gap:10px;align-items:flex-start;padding:10px 12px;border-bottom:1px solid #f1f5f9;cursor:pointer;background:#fff">
                                <input type="checkbox"
                                       :checked="isPersonSelected(person.key)"
                                       @change="togglePerson(person.key, $event.target.checked)"
                                       style="width:18px;height:18px;margin-top:2px;accent-color:#E569B6;flex-shrink:0">
                                <div style="min-width:0;flex:1">
                                    <div style="font-size:14px;font-weight:800;color:#0f172a"
                                         x-text="((person.first_name || '') + ' ' + (person.last_name || '')).trim() || person.excel_key || person.key"></div>
                                    <div style="font-size:11px;color:#94a3b8;margin-top:2px;display:flex;gap:8px;flex-wrap:wrap">
                                        <span x-text="person.entity_type === 'caregiver' ? 'Caregiver' : 'Client'"></span>
                                        <span x-text="person.excel_key || '—'" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace"></span>
                                        <span x-text="person.source_sheet || ''"></span>
                                        <span x-show="person.excel_status" x-text="person.excel_status"></span>
                                    </div>
                                </div>
                            </label>
                        </template>
                    </div>
                    <p style="font-size:12px;color:#64748b;margin:0 0 16px"
                       x-text="selectedPersonKeys.length + ' selected · ' + filteredPeoplePreview.length + ' shown · ' + peoplePreview.length + ' from tabs'"></p>
                </div>

                <p x-show="peopleError" x-text="peopleError" style="margin:0 0 12px;color:#991b1b;font-size:13px;font-weight:600"></p>

                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                    <button type="button" class="dm-action" style="{{ $btn2 }}" @click="goStep('tabs')" :disabled="flowLocked">← Back</button>
                    <button type="button" class="dm-action" style="{{ $btn }}"
                            @click="goStep('start')"
                            :disabled="flowLocked || !canProceedFromPeople">Review & start →</button>
                </div>
            </div>

            {{-- STEP: Start --}}
            <div x-show="wizardStep === 'start'" x-cloak>
                <template x-if="!(running || isActivelyRunning)">
                    <div>
                        <h2 style="font-size:18px;font-weight:900;margin:0 0 6px">Ready to dry-scan</h2>
                        <p style="font-size:13px;color:#64748b;margin:0 0 16px;max-width:640px">
                            Starts a background scan of Drive for the people you selected. Nothing is imported into charts until you review READY files afterward.
                        </p>

                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;margin-bottom:16px">
                            <div style="background:#f0fdfa;border:1px solid #99f6e4;border-radius:12px;padding:12px 14px">
                                <div style="font-size:10px;font-weight:800;color:#0f766e;text-transform:uppercase">People estimate</div>
                                <div style="font-size:26px;font-weight:900;color:#134e4a" x-text="peopleEstimate"></div>
                            </div>
                            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:12px 14px">
                                <div style="font-size:10px;font-weight:800;color:#64748b;text-transform:uppercase">Tabs</div>
                                <div style="font-size:15px;font-weight:800;color:#0f172a;margin-top:6px" x-text="selectedSheetLabels.join(', ') || '—'"></div>
                            </div>
                            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:12px 14px">
                                <div style="font-size:10px;font-weight:800;color:#64748b;text-transform:uppercase">People scope</div>
                                <div style="font-size:15px;font-weight:800;color:#0f172a;margin-top:6px" x-text="peopleScopeLabel"></div>
                            </div>
                            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:12px 14px">
                                <div style="font-size:10px;font-weight:800;color:#64748b;text-transform:uppercase">Status filter</div>
                                <div style="font-size:15px;font-weight:800;color:#0f172a;margin-top:6px" x-text="statusModeLabel"></div>
                            </div>
                        </div>
                        <p x-show="peopleSelectionMode === 'selected' && selectedPersonSummary" style="font-size:12px;color:#64748b;margin:-6px 0 16px"
                           x-text="'Includes: ' + selectedPersonSummary"></p>

                        <label x-show="driveSource === 'google_api'" style="display:flex;align-items:flex-start;gap:10px;margin:0 0 14px;padding:12px 14px;border-radius:12px;background:#f8fafc;border:1px solid #e2e8f0;cursor:pointer;max-width:640px">
                            <input type="checkbox" x-model="forceDriveReindex" style="margin-top:3px;accent-color:#E569B6">
                            <span>
                                <span style="display:block;font-size:13px;font-weight:800;color:#0f172a">Re-index Drive</span>
                                <span style="display:block;font-size:12px;color:#64748b;margin-top:2px;line-height:1.4">
                                    Leave unchecked to reuse the last Drive folder index (much faster). Check only after Drive folders changed or matching looks stale.
                                </span>
                            </span>
                        </label>

                        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                            <button type="button" class="dm-action" style="{{ $btn2 }}" @click="wizardStep = 'people'">← Edit people</button>
                            <button type="button" class="dm-action" style="{{ $btn }};font-size:15px;padding:12px 18px" @click="startDryScan()"
                                    :disabled="!envAllowed || !selectedSheets.length || !canProceedFromPeople">Start dry scan</button>
                        </div>
                        <p x-show="error" x-text="error" style="margin:12px 0 0;color:#991b1b;font-size:13px;font-weight:600"></p>
                        <p style="margin:12px 0 0;font-size:12px;color:#64748b">Requires <code>php artisan queue:work --timeout=7200</code> on this machine (Drive API downloads can be slow).</p>
                    </div>
                </template>

                <template x-if="running || isActivelyRunning">
                    <div>
                        <div style="display:flex;align-items:flex-start;gap:12px;margin-bottom:14px">
                            <span class="dm-pulse" aria-hidden="true" style="width:12px;height:12px;border-radius:999px;background:#E569B6;margin-top:6px;flex-shrink:0"></span>
                            <div>
                                <h2 style="font-size:18px;font-weight:900;margin:0 0 6px">Dry scan is running</h2>
                                <p style="font-size:14px;color:#334155;margin:0;max-width:640px;line-height:1.45"
                                   x-text="scanStatusHeadline"></p>
                            </div>
                        </div>

                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:10px;margin-bottom:14px">
                            <div style="background:#f0fdfa;border:1px solid #99f6e4;border-radius:12px;padding:12px 14px">
                                <div style="font-size:10px;font-weight:800;color:#0f766e;text-transform:uppercase">People</div>
                                <div style="font-size:15px;font-weight:900;color:#134e4a;line-height:1.35;margin-top:4px"
                                     x-text="progress.people_label || ((progress.people_cursor||0) + ' / ' + (progress.people_total||selectedRowEstimate||0))"></div>
                            </div>
                            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:12px 14px">
                                <div style="font-size:10px;font-weight:800;color:#64748b;text-transform:uppercase">Current stage</div>
                                <div style="font-size:15px;font-weight:800;color:#0f172a;margin-top:6px" x-text="scanStageLabel"></div>
                            </div>
                            <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:12px 14px">
                                <div style="font-size:10px;font-weight:800;color:#64748b;text-transform:uppercase">Tabs</div>
                                <div style="font-size:15px;font-weight:800;color:#0f172a;margin-top:6px" x-text="selectedSheetLabels.join(', ') || '—'"></div>
                            </div>
                        </div>

                        <div style="padding:12px 14px;border-radius:12px;background:#eff6ff;border:1px solid #bfdbfe;font-size:13px;color:#1e3a8a;line-height:1.45;margin-bottom:4px">
                            <b>You can leave this page</b> — the scan keeps working on the server.
                            Watch <b>Live progress</b> below for updates. Use the single <b>Stop scan</b> button there if you need to halt.
                        </div>
                        <p x-show="error" x-text="error" style="margin:12px 0 0;color:#991b1b;font-size:13px;font-weight:600"></p>
                    </div>
                </template>
            </div>
        </div>
    </div>

    @if (!empty($canResume) && $run)
        <div style="{{ $card }};border:2px solid #b45309;background:#fff7ed">
            <h2 style="font-size:18px;font-weight:900;margin:0 0 6px;color:#9a3412">
                {{ $run->status === 'cancelled' ? 'Stopped' : 'Interrupted' }} dry scan — run #{{ $run->id }}
            </h2>
            <p style="font-size:14px;color:#9a3412;margin:0 0 12px">
                Progress: {{ $run->peopleProgressLabel() }}
                ({{ $run->people_total > 0 ? (int) round(($run->people_cursor / $run->people_total) * 100) : 0 }}%).
                Resume continues in the background queue.
            </p>
            <p style="font-size:12px;color:#9a3412;margin:0 0 12px">
                Keep <code>php artisan queue:work --timeout=7200</code> running for long Drive API jobs.
            </p>
            <button type="button"
                    id="resume-dry-scan-btn"
                    style="{{ $btnDanger }};font-size:15px;padding:12px 18px"
                    @click="resumeDryScan()"
                    :disabled="running || !envAllowed"
                    x-text="running ? 'Resuming…' : 'Resume dry scan'"></button>
        </div>
    @endif

    {{-- Live progress panel (single Stop control lives here) --}}
    <div x-show="showProgress" x-cloak style="{{ $card }};border-color:#99f6e4">
        <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:flex-start;margin-bottom:12px">
            <div style="min-width:0;flex:1">
                <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px">
                    <span x-show="running || isActivelyRunning" class="dm-pulse" aria-hidden="true"
                          style="width:10px;height:10px;border-radius:999px;background:#E569B6;flex-shrink:0"></span>
                    <h2 style="font-size:16px;font-weight:900;margin:0">
                        Live progress
                        <span x-show="progress.id" x-text="'· run #'+progress.id"></span>
                    </h2>
                </div>
                <div style="font-size:14px;font-weight:600;color:#0f172a" x-text="scanStatusHeadline"></div>
                <div style="font-size:12px;color:#64748b;margin-top:2px" x-text="progress.progress_message || ''"></div>
            </div>
            <div style="display:flex;gap:10px;align-items:center;flex-shrink:0">
                <div style="font-size:28px;font-weight:900;color:#E569B6;font-variant-numeric:tabular-nums;min-width:3ch;text-align:right"
                     x-text="(progress.progress_percent||0)+'%'"></div>
                <button type="button"
                        x-show="running || isActivelyRunning"
                        x-cloak
                        id="stop-dry-scan-btn"
                        style="{{ $btnDanger }};padding:10px 16px;font-size:14px"
                        @click="stopDryScan()"
                        :disabled="stopping"
                        x-text="stopping ? 'Stopping…' : 'Stop scan'"></button>
            </div>
        </div>
        <div class="dm-progress-track dm-progress-track-lg"
             style="margin-bottom:14px"
             :style="{ '--dm-pct': (Number(progress.progress_percent) || 0) + '%' }">
            <div class="dm-progress-fill" aria-hidden="true"></div>
        </div>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(120px,1fr));gap:8px;margin-bottom:14px;font-size:12px">
            <template x-for="stat in liveStats" :key="stat.label">
                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:8px 10px">
                    <div style="font-size:10px;font-weight:700;color:#64748b;text-transform:uppercase" x-text="stat.label"></div>
                    <div style="font-size:18px;font-weight:900" x-text="stat.value"></div>
                </div>
            </template>
        </div>

        <div style="font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;margin-bottom:6px">Activity</div>
        <div style="max-height:220px;overflow:auto;background:#0f172a;color:#e2e8f0;border-radius:10px;padding:10px 12px;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:12px;line-height:1.45">
            <template x-for="(line, idx) in (progress.progress_log || []).slice().reverse().slice(0, 40)" :key="idx">
                <div style="padding:2px 0;border-bottom:1px solid rgba(148,163,184,.15)">
                    <span style="color:#5eead4" x-text="(line.stage || '') + ':'"></span>
                    <span x-text="line.message || ''"></span>
                </div>
            </template>
            <div x-show="!(progress.progress_log || []).length" style="color:#94a3b8">Waiting for the first update…</div>
        </div>
    </div>

    @if ($run && in_array($run->status, ['completed', 'failed', 'cancelled'], true))
        {{-- Staff-facing outcome report --}}
        <div style="{{ $card }}">
            <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center;margin-bottom:12px">
                <div>
                    <h2 style="font-size:16px;font-weight:900;margin:0 0 4px">What happened — run #{{ $run->id }}</h2>
                    <div style="font-size:13px;color:#64748b">
                        {{ $run->excel_filename ?: 'Drive sync' }} · {{ $run->mode }} · {{ $run->status }}
                        · {{ ($runOrigin ?? 'settings') === 'client_sync' ? 'Clients selection' : 'Settings migration' }}
                        · {{ optional($run->completed_at ?? $run->updated_at)->format('M j, Y g:ia') }}
                    </div>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
                    <a href="{{ route('settings.document-migration.export', $run) }}" style="{{ $btn2 }};text-decoration:none;display:inline-block">Export full report</a>
                    <a href="{{ route('settings.document-migration.export', [$run, 'cohort' => 'ambiguous']) }}" style="{{ $btn2 }};text-decoration:none;display:inline-block">Export AMBIGUOUS CSV</a>
                    <a href="{{ route('settings.document-migration.export', [$run, 'cohort' => 'openai_quota']) }}" style="{{ $btn2 }};text-decoration:none;display:inline-block">Export openai_quota CSV</a>
                    @if (!empty($envAllowed))
                        <form method="POST" action="{{ route('settings.document-migration.destroy', $run) }}"
                              @submit.prevent="confirmFormSubmit($event, {
                                  title: 'Delete run #{{ $run->id }}?',
                                  message: 'Staging rows for this run are removed. Chart documents already imported into Serenity Cares are kept.',
                                  confirmLabel: 'Delete run',
                                  variant: 'danger'
                              })">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="confirm" value="1">
                            <button type="submit" style="padding:8px 12px;border-radius:8px;border:1px solid #fecaca;background:#fef2f2;color:#991b1b;font-weight:800;font-size:13px;cursor:pointer">Delete this run</button>
                        </form>
                    @endif
                </div>
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-bottom:8px">
                <div style="background:#ecfdf5;border:1px solid #a7f3d0;border-radius:12px;padding:14px">
                    <div style="font-size:12px;font-weight:800;color:#065f46;text-transform:uppercase">Ready to import now</div>
                    <div style="font-size:28px;font-weight:900;color:#065f46">{{ $run->documents_ready }}</div>
                    <div style="font-size:12px;color:#047857">Matched in Drive and missing from Laravel</div>
                </div>
                <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px">
                    <div style="font-size:12px;font-weight:800;color:#475569;text-transform:uppercase">Already on file</div>
                    <div style="font-size:28px;font-weight:900;color:#0f172a">{{ $run->documents_already_exists }}</div>
                    <div style="font-size:12px;color:#64748b">Same document already in the chart — skipped</div>
                </div>
                <div style="background:#fff7ed;border:1px solid #fed7aa;border-radius:12px;padding:14px">
                    <div style="font-size:12px;font-weight:800;color:#9a3412;text-transform:uppercase">Needs staff review</div>
                    <div style="font-size:28px;font-weight:900;color:#9a3412">{{ $run->documents_review }}</div>
                    <div style="font-size:12px;color:#c2410c">Ambiguous person/folder/type — not auto-imported</div>
                </div>
                <div style="background:#fef2f2;border:1px solid #fecaca;border-radius:12px;padding:14px">
                    <div style="font-size:12px;font-weight:800;color:#991b1b;text-transform:uppercase">Failed / skipped</div>
                    <div style="font-size:28px;font-weight:900;color:#991b1b">{{ $run->documents_failed + $run->documents_skipped }}</div>
                    <div style="font-size:12px;color:#b91c1c">Errors, empty files, or size/type rejects</div>
                </div>
                @if ($run->mode === 'import' || $run->documents_imported > 0)
                    <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:12px;padding:14px">
                        <div style="font-size:12px;font-weight:800;color:#1e40af;text-transform:uppercase">Imported this run</div>
                        <div style="font-size:28px;font-weight:900;color:#1e40af">{{ $run->documents_imported }}</div>
                        <div style="font-size:12px;color:#1d4ed8">Copied into Laravel private storage</div>
                    </div>
                @endif
            </div>

            @if (!empty($runOutcomes))
                @php $o = $runOutcomes; @endphp
                <div style="margin-top:14px;padding-top:14px;border-top:1px solid #e2e8f0">
                    <div style="font-size:12px;font-weight:800;color:#64748b;text-transform:uppercase;margin-bottom:8px">Field fill · photo · data quality</div>
                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:8px;font-size:12px">
                        @foreach ([
                            'Correctly filled' => [$o['correctly_filled'] ?? 0, '#ecfdf5', '#065f46'],
                            'Incorrect / conflict' => [$o['incorrect_or_conflict'] ?? 0, '#fff7ed', '#9a3412'],
                            'Not filled' => [$o['not_filled'] ?? 0, '#f8fafc', '#475569'],
                            'Needs AI' => [$o['needs_ai'] ?? 0, '#eff6ff', '#1e40af'],
                            'OpenAI quota' => [$o['openai_quota'] ?? 0, '#fef2f2', '#991b1b'],
                            'Photo OK' => [$o['photo_ok'] ?? 0, '#ecfdf5', '#065f46'],
                            'Photo failed' => [$o['photo_failed'] ?? 0, '#fef2f2', '#991b1b'],
                            'Docs missing/review' => [$o['docs_missing_or_review'] ?? 0, '#fff7ed', '#9a3412'],
                            'Failed / corrupted' => [$o['docs_failed_or_corrupted'] ?? 0, '#fef2f2', '#991b1b'],
                            'People missing' => [$o['people_missing_laravel'] ?? 0, '#f8fafc', '#475569'],
                            'Folders missing' => [$o['folders_missing'] ?? 0, '#f8fafc', '#475569'],
                        ] as $label => $meta)
                            <div style="background:{{ $meta[1] }};border:1px solid #e2e8f0;border-radius:10px;padding:8px 10px">
                                <div style="font-size:10px;font-weight:700;color:{{ $meta[2] }};text-transform:uppercase">{{ $label }}</div>
                                <div style="font-size:18px;font-weight:900;color:{{ $meta[2] }}">{{ $meta[0] }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>

        <div style="{{ $card }}">
            <h2 style="font-size:16px;font-weight:900;margin:0 0 10px">Migration summary</h2>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:10px;font-size:13px">
                @foreach ([
                    'Excel people' => $summary['total_excel_records'] ?? $run->people_processed,
                    'Matched Laravel' => $summary['records_matched_to_laravel'] ?? $run->people_matched,
                    'Missing Laravel' => $summary['records_missing_from_laravel'] ?? $run->people_missing,
                    'Folders found' => $summary['drive_folders_found'] ?? $run->folders_found,
                    'Folders missing' => $summary['folders_not_found'] ?? $run->folders_not_found,
                    'Docs discovered' => $summary['total_drive_documents_discovered'] ?? $run->documents_discovered,
                ] as $label => $value)
                    <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px">
                        <div style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase">{{ $label }}</div>
                        <div style="font-size:20px;font-weight:900;color:#0f172a">{{ $value }}</div>
                    </div>
                @endforeach
            </div>
            @php
                $fe = $summary['field_extract'] ?? null;
                $feRunning = $run->status === 'running' && (
                    $run->progress_stage === 'field_extract'
                    || in_array(($fe['status'] ?? ''), ['queued', 'running'], true)
                );
                $feChunksTotal = (int) ($fe['chunks_total'] ?? 0);
                $feChunksPending = (int) ($fe['chunks_pending'] ?? 0);
                $feChunksDone = max(0, $feChunksTotal - $feChunksPending);
            @endphp
            @if ($feRunning || is_array($fe))
                <div style="margin-top:12px;padding:10px 12px;border-radius:10px;background:{{ $feRunning ? '#eff6ff' : '#f0fdfa' }};border:1px solid {{ $feRunning ? '#bfdbfe' : '#99f6e4' }};font-size:13px;color:{{ $feRunning ? '#1e40af' : '#0f766e' }};line-height:1.45">
                    <b>Automatic form fill:</b>
                    @if ($feRunning)
                        @if ($feChunksTotal > 0)
                            Running — chunk {{ $feChunksDone }} of {{ $feChunksTotal }}
                            ({{ (int) ($fe['people_total'] ?? $fe['people'] ?? 0) }} people).
                        @else
                            Running after import — reading uploaded PDFs and filling empty chart fields.
                        @endif
                        Keep <code>php artisan queue:work --timeout=7200</code> running
                        (multiple workers process chunks in parallel); this page will refresh when finished.
                    @elseif (($fe['status'] ?? '') === 'failed')
                        Failed — {{ $fe['error'] ?? 'unknown error' }}. Use Re-run extract &amp; fill below if needed.
                    @else
                        {{ (int) ($fe['people'] ?? 0) }} people scanned ·
                        {{ (int) ($fe['applied'] ?? 0) }} empty fields filled ·
                        {{ (int) ($fe['proposed'] ?? 0) }} with proposals ·
                        {{ (int) ($fe['openai_quota'] ?? 0) }} credit-blocked
                        @if (((int) ($fe['person_failures'] ?? 0)) > 0)
                            · {{ (int) $fe['person_failures'] }} person error(s) (others continued)
                        @endif
                        @if (((int) ($fe['chunks_failed'] ?? 0)) > 0)
                            · {{ (int) $fe['chunks_failed'] }} chunk warning(s)
                        @endif
                        @if ($feChunksTotal > 0)
                            · {{ $feChunksTotal }} chunk(s)
                        @endif
                    @endif
                </div>
            @endif
        </div>

        @php
            $dmTab = (string) request('dm_tab', (($readyTotal ?? 0) > 0 ? 'ready' : 'people'));
            $dmTabAllowed = ['people','ready','already_exists','imported','review','failed','reconciliation'];
            if (! in_array($dmTab, $dmTabAllowed, true)) {
                $dmTab = 'people';
            }
            $dmTabCounts = [
                'people' => $people?->total() ?? 0,
                'ready' => ($buckets['ready'] ?? null)?->total() ?? 0,
                'already_exists' => ($buckets['already_exists'] ?? null)?->total() ?? 0,
                'imported' => ($buckets['imported'] ?? null)?->total() ?? 0,
                'review' => ($buckets['review'] ?? null)?->total() ?? 0,
                'failed' => ($buckets['failed'] ?? null)?->total() ?? 0,
                'reconciliation' => $reconciliation?->total() ?? 0,
            ];
        @endphp
        <div id="dm-results" style="{{ $card }};padding:0;overflow:hidden"
             x-data="{ tab: @js($dmTab) }"
             x-init="
                const h = (location.hash || '').replace('#','');
                const map = {
                    'people-detail': 'people',
                    'docs-ready': 'ready',
                    'docs-already_exists': 'already_exists',
                    'docs-imported': 'imported',
                    'docs-review': 'review',
                    'docs-failed': 'failed',
                    'final-reconciliation': 'reconciliation'
                };
                if (map[h]) tab = map[h];
             ">
            <div class="dm-results-tabs" role="tablist" aria-label="Migration listings">
                @foreach ([
                    'people' => 'People',
                    'ready' => 'Ready',
                    'already_exists' => 'On file',
                    'imported' => 'Imported',
                    'review' => 'Review',
                    'failed' => 'Failed',
                    'reconciliation' => 'Reconciliation',
                ] as $tabKey => $tabLabel)
                    <button type="button" role="tab"
                            class="dm-results-tab"
                            :aria-selected="tab === @js($tabKey)"
                            :data-active="tab === @js($tabKey)"
                            @click="tab = @js($tabKey); history.replaceState(null,'', @js(route('settings.document-migration', array_merge(request()->query(), ['run' => $run->id, 'dm_tab' => $tabKey]))))">
                        <span>{{ $tabLabel }}</span>
                        <em>{{ number_format($dmTabCounts[$tabKey] ?? 0) }}</em>
                    </button>
                @endforeach
            </div>

        <div id="people-detail" x-show="tab === 'people'" x-cloak>
            <div style="padding:14px 20px;border-bottom:1px solid #e2e8f0;display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between">
                <div>
                    <b style="font-size:15px">Per-person detail</b>
                    @if ($people)
                        <div style="font-size:12px;color:#64748b;margin-top:2px">
                            {{ number_format($people->total()) }} people
                            @if (($peopleFilters['q'] ?? '') !== '')
                                · filtered
                            @endif
                        </div>
                    @endif
                </div>
                <form method="GET" action="{{ route('settings.document-migration') }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
                    <input type="hidden" name="run" value="{{ $run->id }}">
                    <input type="hidden" name="dm_tab" value="people">
                    @if (request()->filled('drive'))
                        <input type="hidden" name="drive" value="{{ request('drive') }}">
                    @endif
                    @if (request()->boolean('watch'))
                        <input type="hidden" name="watch" value="1">
                    @endif
                    <select name="people_field" style="{{ $inp }};width:auto;min-width:140px;padding:7px 10px;font-size:13px" title="Search in">
                        @foreach ([
                            'all' => 'All fields',
                            'name' => 'Client name',
                            'excel_key' => 'Excel key / sheet',
                            'laravel' => 'Laravel match',
                            'drive' => 'Drive folder',
                            'status' => 'Status',
                        ] as $value => $label)
                            <option value="{{ $value }}" @selected(($peopleFilters['field'] ?? 'all') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <input type="search" name="people_q" value="{{ $peopleFilters['q'] ?? '' }}"
                           placeholder="Search people…"
                           style="{{ $inp }};width:220px;max-width:100%;padding:7px 10px;font-size:13px">
                    <select name="people_per_page" style="{{ $inp }};width:auto;min-width:110px;padding:7px 10px;font-size:13px" title="Rows per page"
                            onchange="this.form.submit()">
                        @foreach ([1, 10, 15, 100] as $size)
                            <option value="{{ $size }}" @selected((int) ($peopleFilters['per_page'] ?? 15) === $size)>{{ $size }} / page</option>
                        @endforeach
                    </select>
                    <button type="submit" style="{{ $btn }};padding:8px 14px;font-size:13px">Apply</button>
                    @if (($peopleFilters['q'] ?? '') !== '' || ($peopleFilters['field'] ?? 'all') !== 'all' || (int) ($peopleFilters['per_page'] ?? 15) !== 15)
                        <a href="{{ route('settings.document-migration', ['run' => $run->id]) }}#people-detail"
                           style="font-size:12px;font-weight:700;color:#64748b;text-decoration:none;padding:8px 6px">Clear</a>
                    @endif
                </form>
            </div>
            @php
                $fieldFillPeople = ($people ?? collect())->filter(fn ($p) => in_array($p->field_extract_status, ['proposed', 'partial'], true)
                    && (count($p->field_fills ?? []) > 0 || count($p->field_conflicts ?? []) > 0));
                $extractablePeople = ($people ?? collect())->filter(fn ($p) => in_array($p->laravel_match_confidence, ['exact', 'high'], true)
                    && $p->laravel_entity_id);
                                $needsAiPeople = ($people ?? collect())->filter(fn ($p) => $p->field_extract_status === 'needs_ai');
                $quotaPeople = ($people ?? collect())->filter(fn ($p) => $p->field_extract_status === 'openai_quota');
            @endphp
            @php
                $feAwaitOverwrite = (bool) (($summary['field_extract']['awaiting_overwrite_decision'] ?? false));
                $feConflictsLeft = (int) (($summary['field_extract']['conflicts_remaining'] ?? 0));
            @endphp
            @if ($feAwaitOverwrite && $feConflictsLeft > 0 && !empty($envAllowed))
                <div style="padding:12px 20px;border-bottom:1px solid #fcd34d;background:#fffbeb">
                    <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start;justify-content:space-between">
                        <div style="font-size:13px;color:#92400e;line-height:1.45;max-width:640px">
                            <b>Extraction finished.</b> Empty chart fields were filled where possible.
                            <b>{{ $feConflictsLeft }}</b> conflicting field(s) still differ from the PDF.
                            Choose whether to keep the chart values or overwrite them with PDF values.
                        </div>
                        <div style="display:flex;flex-wrap:wrap;gap:8px">
                            <form method="POST" action="{{ route('settings.document-migration.apply-fields') }}"
                                  @submit.prevent="confirmFormSubmit($event, {
                                      title: 'Keep existing chart values?',
                                      message: 'Conflicts stay as-is. Empty fields already filled are unchanged.',
                                      confirmLabel: 'Keep chart values',
                                      variant: 'primary'
                                  })">
                                @csrf
                                <input type="hidden" name="run_id" value="{{ $run->id }}">
                                <input type="hidden" name="apply_mode" value="dismiss_overwrite">
                                <button type="submit" style="{{ $btn2 }};padding:8px 14px;font-size:13px">Keep chart values</button>
                            </form>
                            <form method="POST" action="{{ route('settings.document-migration.apply-fields') }}"
                                  @submit.prevent="confirmFormSubmit($event, {
                                      title: 'Overwrite conflicts with PDF?',
                                      message: 'Replace all conflicting chart fields for this run with values extracted from Drive PDFs. Empty fills are applied too.',
                                      confirmLabel: 'Overwrite with PDF',
                                      variant: 'warning'
                                  })">
                                @csrf
                                <input type="hidden" name="run_id" value="{{ $run->id }}">
                                <input type="hidden" name="apply_mode" value="overwrite">
                                <button type="submit" style="{{ $btn }};padding:8px 14px;font-size:13px;background:#b45309;border-color:#b45309">Overwrite conflicts with PDF</button>
                            </form>
                        </div>
                    </div>
                </div>
            @endif
            @if (!empty($envAllowed) && $extractablePeople->isNotEmpty())
                <div style="padding:12px 20px;border-bottom:1px solid #e2e8f0;background:#eff6ff">
                    <form method="POST" action="{{ route('settings.document-migration.extract-fields') }}"
                          @submit.prevent="confirmFormSubmit($event, {
                              title: 'Extract form data?',
                              message: 'Read Client Application, Medicaid, Medical Needs, Time & Task, Live-In, Referral, and caregiver forms for {{ $extractablePeople->count() }} matched person(s). Choose how to apply results. One person failing will not stop the others.',
                              confirmLabel: 'Start extract',
                              variant: 'primary',
                              choiceInputName: 'apply_mode',
                              choiceValue: 'fill_empty',
                              choices: [
                                  { value: 'fill_empty', label: 'Extract & fill empty fields', hint: 'Recommended. Writes only blank chart fields. Conflicts stay for review.', selected: true },
                                  { value: 'overwrite', label: 'Extract, fill empty, and overwrite conflicts', hint: 'Also replaces existing chart values that differ from the PDF.' }
                              ]
                          })">
                        @csrf
                        <input type="hidden" name="run_id" value="{{ $run->id }}">
                        <input type="hidden" name="apply_mode" value="fill_empty">
                        @foreach ($extractablePeople as $ep)
                            <input type="hidden" name="person_ids[]" value="{{ $ep->id }}">
                        @endforeach
                        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between">
                            <div style="font-size:13px;color:#1e3a8a;line-height:1.45">
                                <b>Re-run form fill</b> for <b>{{ $extractablePeople->count() }}</b> matched person(s) on this page.
                                You will confirm fill-empty vs overwrite conflicts.
                                You can leave this page — progress toasts follow you while the queue worker runs.
                                @if (empty($aiConfigured))
                                    <div style="margin-top:6px;color:#9a3412;font-weight:700">
                                        Scanned PDFs need <code>OPENAI_API_KEY</code> (GPT vision) or <code>ANTHROPIC_API_KEY</code> in <code>.env</code>. Without a key, extract cannot read image-only forms.
                                    </div>
                                @elseif (!empty($openAiConfigured))
                                    <div style="margin-top:6px;color:#E569B6">Using GPT (<code>OPENAI_API_KEY</code>) for form field extraction.</div>
                                @endif
                                @if ($quotaPeople->isNotEmpty())
                                    <div style="margin-top:6px;color:#9a3412;font-weight:700">
                                        OpenAI credits are exhausted ({{ $quotaPeople->count() }} person(s) on this page). Add billing credits, then use <b>Retry OpenAI quota people</b> below (or check Skip AI for regex-only).
                                    </div>
                                @endif
                                @if ($needsAiPeople->isNotEmpty())
                                    <div style="margin-top:4px;color:#9a3412">{{ $needsAiPeople->count() }} person(s) currently marked needs AI key.</div>
                                @endif
                                <label style="display:flex;gap:8px;align-items:center;margin-top:8px;font-size:12px;font-weight:700;color:#1e3a8a;cursor:pointer">
                                    <input type="checkbox" name="skip_ai" value="1" style="width:16px;height:16px;accent-color:#E569B6">
                                    Skip AI (regex / auth-parser only) — faster, no GPT burn
                                </label>
                            </div>
                            <button type="submit" style="{{ $btn }};padding:8px 14px;font-size:13px">Re-run extract &amp; fill</button>
                        </div>
                    </form>
                </div>
            @endif
            @if (!empty($envAllowed) && ((int) (($summary['field_extract']['openai_quota'] ?? 0)) > 0 || $quotaPeople->isNotEmpty()))
                <div style="padding:12px 20px;border-bottom:1px solid #fcd34d;background:#fffbeb">
                    <form method="POST" action="{{ route('settings.document-migration.retry-openai-quota') }}"
                          @submit.prevent="confirmFormSubmit($event, {
                              title: 'Retry OpenAI-quota people?',
                              message: 'Re-queues only people parked as openai_quota after credits were exhausted. Uncheck Skip AI once billing credits are restored.',
                              confirmLabel: 'Retry quota people',
                              variant: 'warning',
                              choiceInputName: 'apply_mode',
                              choiceValue: 'fill_empty',
                              choices: [
                                  { value: 'fill_empty', label: 'Fill empty fields only', selected: true },
                                  { value: 'overwrite', label: 'Fill empty + overwrite conflicts' }
                              ]
                          })">
                        @csrf
                        <input type="hidden" name="run_id" value="{{ $run->id }}">
                        <input type="hidden" name="apply_mode" value="fill_empty">
                        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between">
                            <div style="font-size:13px;color:#92400e;line-height:1.45">
                                <b>Retry OpenAI quota people</b> — run-wide, only <code>openai_quota</code> statuses.
                                <label style="display:flex;gap:8px;align-items:center;margin-top:8px;font-size:12px;font-weight:700;cursor:pointer">
                                    <input type="checkbox" name="skip_ai" value="1" style="width:16px;height:16px;accent-color:#b45309">
                                    Skip AI this retry (regex only)
                                </label>
                            </div>
                            <button type="submit" style="{{ $btn }};padding:8px 14px;font-size:13px;background:#b45309;border-color:#b45309">Retry OpenAI quota people</button>
                        </div>
                    </form>
                </div>
            @endif
            @if (!empty($envAllowed))
                <div style="padding:12px 20px;border-bottom:1px solid #e2e8f0;background:#f0fdfa">
                    <form method="POST" action="{{ route('settings.document-migration.apply-proposed') }}"
                          @submit.prevent="confirmFormSubmit($event, {
                              title: 'Apply all proposed fills?',
                              message: 'Writes empty chart fields for every person on this run with proposed/partial extracts (no re-download). Conflicts stay for review.',
                              confirmLabel: 'Apply proposed',
                              variant: 'primary'
                          })">
                        @csrf
                        <input type="hidden" name="run_id" value="{{ $run->id }}">
                        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between">
                            <div style="font-size:13px;color:#0f766e;line-height:1.4">
                                <b>Apply proposed</b> — run-wide fill_empty for people stuck in <code>proposed</code> / <code>partial</code> so fields hit charts.
                            </div>
                            <button type="submit" style="{{ $btn }};padding:8px 14px;font-size:13px">Apply proposed</button>
                        </div>
                    </form>
                </div>
            @endif
            @if ($fieldFillPeople->isNotEmpty() && !empty($envAllowed))
                <div style="padding:12px 20px;border-bottom:1px solid #e2e8f0;background:#ecfdf5">
                    <form method="POST" action="{{ route('settings.document-migration.apply-fields') }}"
                          @submit.prevent="confirmFormSubmit($event, {
                              title: 'Apply extracted fields?',
                              message: 'Choose how to apply proposals for {{ $fieldFillPeople->count() }} person(s) on this page.',
                              confirmLabel: 'Apply',
                              variant: 'primary',
                              choiceInputName: 'apply_mode',
                              choiceValue: 'fill_empty',
                              choices: [
                                  { value: 'fill_empty', label: 'Fill empty fields only', hint: 'Conflicts are left unchanged.', selected: true },
                                  { value: 'overwrite', label: 'Fill empty + overwrite conflicts', hint: 'Replace conflicting chart values with PDF values.' }
                              ]
                          })">
                        @csrf
                        <input type="hidden" name="run_id" value="{{ $run->id }}">
                        <input type="hidden" name="apply_mode" value="fill_empty">
                        @foreach ($fieldFillPeople as $fp)
                            <input type="hidden" name="person_ids[]" value="{{ $fp->id }}">
                        @endforeach
                        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between">
                            <div style="font-size:13px;color:#0f766e;line-height:1.4">
                                <b>{{ $fieldFillPeople->count() }}</b> person(s) on this page have chart-field proposals from Drive PDFs.
                                Confirm fill-empty vs overwrite when applying.
                            </div>
                            <button type="submit" style="{{ $btn }};padding:8px 14px;font-size:13px">Apply page proposals</button>
                        </div>
                    </form>
                </div>
            @endif
            <table style="width:100%;border-collapse:collapse;font-size:13px">
                <thead>
                    <tr style="background:#f8fafc;text-align:left">
                        <th style="padding:10px 12px">Person</th>
                        <th style="padding:10px 12px">Laravel match</th>
                        <th style="padding:10px 12px">Drive folder</th>
                        <th style="padding:10px 12px">Drive docs</th>
                        <th style="padding:10px 12px">Already on file</th>
                        <th style="padding:10px 12px">Missing / ready</th>
                        <th style="padding:10px 12px">Fills</th>
                        <th style="padding:10px 12px">Conflicts</th>
                        <th style="padding:10px 12px">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse (($people ?? collect()) as $person)
                        @php
                            $fillCount = count($person->field_fills ?? []);
                            $conflictCount = count($person->field_conflicts ?? []);
                        @endphp
                        <tr style="border-top:1px solid #e2e8f0">
                            <td style="padding:10px 12px">{{ $person->displayName() }}<div style="color:#94a3b8;font-size:12px">{{ $person->excel_key }} · {{ $person->excel_status }}</div></td>
                            <td style="padding:10px 12px">
                                @if ($person->laravel_entity_id)
                                    {{ class_basename($person->laravel_entity_type) }} #{{ $person->laravel_entity_id }}
                                    <div style="color:#94a3b8;font-size:12px">{{ $person->laravel_match_method }} · {{ $person->laravel_match_confidence }}</div>
                                @else
                                    <span style="color:#9a3412">{{ $person->laravel_match_confidence }}</span>
                                @endif
                            </td>
                            <td style="padding:10px 12px">{{ $person->drive_folder_relative ?: '—' }}<div style="color:#94a3b8;font-size:12px">{{ $person->drive_folder_confidence }}</div></td>
                            <td style="padding:10px 12px">{{ $person->drive_docs_count }}</td>
                            <td style="padding:10px 12px">{{ $person->existing_docs_count }}</td>
                            <td style="padding:10px 12px">{{ $person->missing_docs_count }}</td>
                            <td style="padding:10px 12px">
                                @if ($fillCount > 0)
                                    <span style="color:#065f46;font-weight:700">{{ $fillCount }}</span>
                                    <div style="color:#64748b;font-size:11px;max-width:160px">
                                        @foreach (array_slice($person->field_fills ?? [], 0, 4) as $fill)
                                            {{ $fill['key'] ?? '?' }}@if(!$loop->last), @endif
                                        @endforeach
                                        @if ($fillCount > 4)…@endif
                                    </div>
                                @else
                                    <span style="color:#94a3b8">
                                        @if ($person->field_extract_status === 'applied') applied
                                        @elseif ($person->field_extract_status === 'needs_ai') needs AI key
                                        @elseif ($person->field_extract_status === 'openai_quota') OpenAI credits empty
                                        @else —
                                        @endif
                                    </span>
                                @endif
                            </td>
                            <td style="padding:10px 12px">
                                @if ($conflictCount > 0)
                                    <details>
                                        <summary style="cursor:pointer;color:#9a3412;font-weight:700">{{ $conflictCount }}</summary>
                                        <form method="POST" action="{{ route('settings.document-migration.apply-fields') }}" style="margin-top:8px"
                                              @submit.prevent="confirmFormSubmit($event, {
                                                  title: 'Overwrite with PDF values?',
                                                  message: 'Replace the selected conflicting chart fields for ' + @js($person->displayName()) + ' with values from the Drive PDF.',
                                                  confirmLabel: 'Use PDF values',
                                                  variant: 'warning'
                                              })">
                                            @csrf
                                            <input type="hidden" name="run_id" value="{{ $run->id }}">
                                            <input type="hidden" name="person_ids[]" value="{{ $person->id }}">
                                            @foreach ($person->field_conflicts ?? [] as $conflict)
                                                <label style="display:block;font-size:11px;margin:4px 0;color:#0f172a">
                                                    <input type="checkbox" name="conflict_use_pdf[]" value="{{ $conflict['path'] ?? '' }}">
                                                    {{ $conflict['key'] ?? '?' }}
                                                    @if (! empty($conflict['reason']))
                                                        <span style="color:#9a3412">({{ $conflict['reason'] }})</span>
                                                    @endif
                                                    :
                                                    <span style="color:#64748b">{{ is_scalar($conflict['current'] ?? null) ? $conflict['current'] : '—' }}</span>
                                                    →
                                                    <span style="color:#E569B6">{{ is_scalar($conflict['proposed'] ?? null) ? $conflict['proposed'] : '—' }}</span>
                                                    @if (! empty($conflict['source_path']))
                                                        <div style="color:#94a3b8">{{ $conflict['source_path'] }}</div>
                                                    @endif
                                                </label>
                                            @endforeach
                                            <button type="submit" style="{{ $btn2 }};padding:6px 10px;font-size:11px;margin-top:6px">Use PDF for checked</button>
                                        </form>
                                    </details>
                                @else
                                    <span style="color:#94a3b8">—</span>
                                @endif
                            </td>
                            <td style="padding:10px 12px">
                                {{ $person->needs_review ? 'Review' : $person->person_status }}
                                @if ($person->review_reason)
                                    <div style="color:#9a3412;font-size:11px;max-width:180px">{{ $person->review_reason }}</div>
                                @endif
                                @if ($person->field_extract_status && ! in_array($person->field_extract_status, ['none', 'applied'], true))
                                    <div style="color:#64748b;font-size:11px">extract: {{ $person->field_extract_status }}</div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" style="padding:18px 12px;color:#64748b;font-size:13px">
                                @if (($peopleFilters['q'] ?? '') !== '')
                                    No people match this search.
                                @else
                                    No people in this run yet.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            @if ($people && $people->total() > 0)
                <div style="padding:12px 16px;border-top:1px solid #e2e8f0;display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;background:#fafbfc">
                    <div style="font-size:12px;color:#64748b;font-weight:600">
                        Showing {{ $people->firstItem() }}–{{ $people->lastItem() }} of {{ number_format($people->total()) }}
                    </div>
                    <div class="dm-pager">{{ $people->fragment('people-detail')->links() }}</div>
                </div>
            @endif
        </div>

        @foreach ([
            'ready' => ['Ready to import (from Drive, missing in Laravel)', '#ecfdf5'],
            'already_exists' => ['Already on file (skipped)', '#f8fafc'],
            'imported' => ['Imported into Laravel', '#eff6ff'],
            'review' => ['Needs review (not auto-imported)', '#fff7ed'],
            'failed' => ['Failed / skipped', '#fef2f2'],
        ] as $key => $meta)
            @php
                $bucket = $buckets[$key] ?? null;
                $bf = $bucketFilters[$key] ?? ['q' => '', 'field' => 'all', 'per_page' => 15];
                $anchor = 'docs-'.$key;
            @endphp
            <div id="{{ $anchor }}" x-show="tab === @js($key)" x-cloak>
                <div style="padding:14px 20px;border-bottom:1px solid #e2e8f0;background:{{ $meta[1] }};display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between">
                    <div>
                        <b style="font-size:15px">{{ $meta[0] }}</b>
                        <div style="font-size:12px;color:#64748b;margin-top:2px">
                            {{ number_format($bucket?->total() ?? 0) }} document{{ ($bucket?->total() ?? 0) === 1 ? '' : 's' }}
                            @if (($bf['q'] ?? '') !== '')
                                · filtered
                            @endif
                        </div>
                    </div>
                    <form method="GET" action="{{ route('settings.document-migration') }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
                        <input type="hidden" name="run" value="{{ $run->id }}">
                        <input type="hidden" name="dm_tab" value="{{ $key }}">
                        @if (request()->filled('drive'))
                            <input type="hidden" name="drive" value="{{ request('drive') }}">
                        @endif
                        @if (request()->boolean('watch'))
                            <input type="hidden" name="watch" value="1">
                        @endif
                        {{-- Preserve people + other bucket filters --}}
                        @foreach (request()->query() as $qk => $qv)
                            @if (is_string($qv) && $qk !== 'run' && $qk !== 'drive' && $qk !== 'watch' && $qk !== 'dm_tab'
                                && ! str_starts_with($qk, $key.'_') && $qk !== $key.'_page')
                                <input type="hidden" name="{{ $qk }}" value="{{ $qv }}">
                            @endif
                        @endforeach
                        <select name="{{ $key }}_field" style="{{ $inp }};width:auto;min-width:120px;padding:7px 10px;font-size:13px" title="Search in">
                            @foreach ([
                                'all' => 'All fields',
                                'file' => 'File name',
                                'person' => 'Person',
                                'type' => 'Type / destination',
                                'path' => 'Drive path',
                                'status' => 'Status / error',
                            ] as $value => $label)
                                <option value="{{ $value }}" @selected(($bf['field'] ?? 'all') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <input type="search" name="{{ $key }}_q" value="{{ $bf['q'] ?? '' }}"
                               placeholder="Search…"
                               style="{{ $inp }};width:180px;max-width:100%;padding:7px 10px;font-size:13px">
                        <select name="{{ $key }}_per_page" style="{{ $inp }};width:auto;min-width:100px;padding:7px 10px;font-size:13px"
                                onchange="this.form.submit()">
                            @foreach ([1, 10, 15, 100] as $size)
                                <option value="{{ $size }}" @selected((int) ($bf['per_page'] ?? 15) === $size)>{{ $size }} / page</option>
                            @endforeach
                        </select>
                        <button type="submit" style="{{ $btn }};padding:8px 14px;font-size:13px">Apply</button>
                        @if (($bf['q'] ?? '') !== '' || ($bf['field'] ?? 'all') !== 'all' || (int) ($bf['per_page'] ?? 15) !== 15)
                            <a href="{{ route('settings.document-migration', array_merge(request()->except([$key.'_q', $key.'_field', $key.'_per_page', $key.'_page']), ['run' => $run->id, 'dm_tab' => $key])) }}"
                               style="font-size:12px;font-weight:700;color:#64748b;text-decoration:none;padding:8px 6px">Clear</a>
                        @endif
                    </form>
                </div>
                @if ($key === 'ready')
                    <form method="POST" action="{{ route('settings.document-migration.import') }}" style="padding:14px 20px;border-bottom:1px solid #e2e8f0;background:#fff"
                          @if (($readyTotal ?? 0) > 0 && $envAllowed)
                              @submit.prevent="confirmFormSubmit($event, {
                                  title: 'Import & auto-fill forms?',
                                  message: 'Import READY documents for run #{{ $run->id }}. Files are copied into charts, then demographics/forms fill automatically from those PDFs (empty fields only).',
                                  confirmLabel: 'Import & auto-fill',
                                  variant: 'warning'
                              })"
                          @endif>
                        @csrf
                        <div style="display:flex;flex-wrap:wrap;gap:12px;align-items:flex-start;justify-content:space-between">
                            <div style="flex:1;min-width:240px">
                                <b style="font-size:14px;color:#0f172a">Import validated documents</b>
                                <p style="font-size:12px;color:#64748b;margin:4px 0 0;line-height:1.45">
                                    Imports <b>{{ $readyTotal ?? 0 }}</b> READY document(s). After upload succeeds, demographics/forms are filled automatically from the imported PDFs (empty fields only; conflicts stay for review).
                                </p>
                            </div>
                            <div style="display:flex;flex-direction:column;gap:8px;align-items:flex-end">
                                <label style="display:flex;gap:8px;align-items:center;font-size:13px;{{ (($readyTotal ?? 0) === 0 || ! $envAllowed) ? 'opacity:.55;pointer-events:none' : '' }}">
                                    <input type="hidden" name="run_id" value="{{ $run->id }}">
                                    <input type="checkbox" name="confirm" value="1" required @disabled(($readyTotal ?? 0) === 0 || ! $envAllowed)>
                                    I reviewed READY rows
                                </label>
                                <button type="submit" class="dm-action" style="{{ $btnDanger }}"
                                        @disabled(($readyTotal ?? 0) === 0 || ! $envAllowed)>Import &amp; auto-fill forms</button>
                            </div>
                        </div>
                    </form>
                @endif
                @if (! $bucket || $bucket->total() === 0)
                    <div style="padding:14px 20px;font-size:13px;color:#64748b">
                        @if (($bf['q'] ?? '') !== '')
                            No documents match this search.
                        @else
                            None
                        @endif
                    </div>
                @else
                    @php
                        $bulkMarkable = in_array($key, ['review', 'failed'], true) && !empty($envAllowed);
                    @endphp
                    <div @if ($bulkMarkable) x-data="{ selected: [], allOnPage: @js($bucket->getCollection()->filter(fn ($d) => $d->laravel_entity_id)->pluck('id')->values()->all()), toggleAll(on) { this.selected = on ? [...this.allOnPage] : []; } }" @endif>
                        @if ($bulkMarkable)
                            <form method="POST" action="{{ route('settings.document-migration.mark-ready-bulk') }}"
                                  style="padding:10px 20px;border-bottom:1px solid #e2e8f0;background:#fffbeb;display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between"
                                  @submit.prevent="if (!selected.length) { alert('Select at least one document.'); return; } confirmFormSubmit($event, {
                                      title: 'Mark selected READY?',
                                      message: 'Promote ' + selected.length + ' document(s) so the next Import pulls them into charts. AMBIGUOUS files need this before import.',
                                      confirmLabel: 'Mark READY',
                                      variant: 'warning'
                                  })">
                                @csrf
                                <input type="hidden" name="run_id" value="{{ $run->id }}">
                                <template x-for="id in selected" :key="id">
                                    <input type="hidden" name="document_ids[]" :value="id">
                                </template>
                                <div style="font-size:13px;color:#92400e;font-weight:600">
                                    <span x-text="selected.length"></span> selected on this page ·
                                    <button type="button" @click="toggleAll(true)" style="border:0;background:none;color:#E569B6;font-weight:800;cursor:pointer;padding:0;font-size:12px">Select all matchable</button>
                                    ·
                                    <button type="button" @click="toggleAll(false)" style="border:0;background:none;color:#64748b;font-weight:800;cursor:pointer;padding:0;font-size:12px">Clear</button>
                                </div>
                                <button type="submit" style="{{ $btn }};padding:8px 14px;font-size:13px;background:#b45309;border-color:#b45309"
                                        :disabled="!selected.length">Bulk Mark READY</button>
                            </form>
                        @endif
                        <table style="width:100%;border-collapse:collapse;font-size:13px">
                            <thead>
                                <tr style="text-align:left;background:#fff">
                                    @if ($bulkMarkable)
                                        <th style="padding:8px 12px;width:36px"></th>
                                    @endif
                                    <th style="padding:8px 12px">File</th>
                                    <th style="padding:8px 12px">Person</th>
                                    <th style="padding:8px 12px">Type / destination</th>
                                    <th style="padding:8px 12px">Status</th>
                                    @if (in_array($key, ['review', 'failed'], true))
                                        <th style="padding:8px 12px">Action</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($bucket as $doc)
                                    <tr style="border-top:1px solid #e2e8f0">
                                        @if ($bulkMarkable)
                                            <td style="padding:8px 12px">
                                                @if ($doc->laravel_entity_id)
                                                    <input type="checkbox" value="{{ $doc->id }}"
                                                           :checked="selected.includes({{ $doc->id }})"
                                                           @change="selected.includes({{ $doc->id }}) ? selected = selected.filter(i => i !== {{ $doc->id }}) : selected.push({{ $doc->id }})"
                                                           style="width:16px;height:16px;accent-color:#E569B6;cursor:pointer">
                                                @endif
                                            </td>
                                        @endif
                                        <td style="padding:8px 12px">{{ $doc->original_filename }}<div style="color:#94a3b8;font-size:12px">{{ $doc->drive_relative_path }}</div></td>
                                        <td style="padding:8px 12px">{{ $doc->person?->displayName() }}</td>
                                        <td style="padding:8px 12px">{{ $doc->detected_document_type }} → {{ $doc->intended_destination ?: '—' }}</td>
                                        <td style="padding:8px 12px">{{ $doc->status }}@if($doc->error_message)<div style="color:#9a3412;font-size:12px">{{ $doc->error_message }}</div>@endif</td>
                                        @if (in_array($key, ['review', 'failed'], true))
                                            <td style="padding:8px 12px">
                                                @if ($doc->laravel_entity_id && $envAllowed)
                                                    <form method="POST" action="{{ route('settings.document-migration.mark-ready', $doc) }}" style="display:inline"
                                                          @submit.prevent="confirmFormSubmit($event, {
                                                              title: 'Mark this file READY?',
                                                              message: 'The next Import will pull it into the chart.',
                                                              confirmLabel: 'Mark READY',
                                                              variant: 'warning',
                                                          })">
                                                        @csrf
                                                        <button type="submit" style="font-size:12px;font-weight:700;color:#E569B6;background:none;border:none;cursor:pointer;padding:0">Mark READY</button>
                                                    </form>
                                                @elseif (! $doc->laravel_entity_id)
                                                    <span style="font-size:11px;color:#94a3b8">Needs person match</span>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div style="padding:12px 16px;border-top:1px solid #e2e8f0;display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;background:#fafbfc">
                            <div style="font-size:12px;color:#64748b;font-weight:600">
                                Showing {{ $bucket->firstItem() }}–{{ $bucket->lastItem() }} of {{ number_format($bucket->total()) }}
                            </div>
                            <div class="dm-pager">{{ $bucket->fragment($anchor)->links() }}</div>
                        </div>
                    </div>
                @endif
            </div>
        @endforeach

        @if ($reconciliation)
            @php $rf = $reconFilters ?? ['q' => '', 'field' => 'all', 'per_page' => 15]; @endphp
            <div id="final-reconciliation" x-show="tab === 'reconciliation'" x-cloak>
                <div style="padding:14px 20px;border-bottom:1px solid #e2e8f0;display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between">
                    <div>
                        <b style="font-size:15px">Final reconciliation</b>
                        <div style="font-size:12px;color:#64748b;margin-top:2px">
                            {{ number_format($reconciliation->total()) }} people
                            @if (($rf['q'] ?? '') !== '')
                                · filtered
                            @endif
                        </div>
                    </div>
                    <form method="GET" action="{{ route('settings.document-migration') }}" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
                        <input type="hidden" name="run" value="{{ $run->id }}">
                        <input type="hidden" name="dm_tab" value="reconciliation">
                        @if (request()->filled('drive'))
                            <input type="hidden" name="drive" value="{{ request('drive') }}">
                        @endif
                        @if (request()->boolean('watch'))
                            <input type="hidden" name="watch" value="1">
                        @endif
                        @foreach (request()->query() as $qk => $qv)
                            @if (is_string($qv) && $qk !== 'run' && $qk !== 'drive' && $qk !== 'watch' && $qk !== 'dm_tab'
                                && ! str_starts_with($qk, 'recon_'))
                                <input type="hidden" name="{{ $qk }}" value="{{ $qv }}">
                            @endif
                        @endforeach
                        <select name="recon_field" style="{{ $inp }};width:auto;min-width:120px;padding:7px 10px;font-size:13px" title="Search in">
                            @foreach ([
                                'all' => 'All fields',
                                'person' => 'Person',
                                'outcome' => 'Outcome',
                            ] as $value => $label)
                                <option value="{{ $value }}" @selected(($rf['field'] ?? 'all') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <input type="search" name="recon_q" value="{{ $rf['q'] ?? '' }}"
                               placeholder="Search…"
                               style="{{ $inp }};width:180px;max-width:100%;padding:7px 10px;font-size:13px">
                        <select name="recon_per_page" style="{{ $inp }};width:auto;min-width:100px;padding:7px 10px;font-size:13px"
                                onchange="this.form.submit()">
                            @foreach ([1, 10, 15, 100] as $size)
                                <option value="{{ $size }}" @selected((int) ($rf['per_page'] ?? 15) === $size)>{{ $size }} / page</option>
                            @endforeach
                        </select>
                        <button type="submit" style="{{ $btn }};padding:8px 14px;font-size:13px">Apply</button>
                        @if (($rf['q'] ?? '') !== '' || ($rf['field'] ?? 'all') !== 'all' || (int) ($rf['per_page'] ?? 15) !== 15)
                            <a href="{{ route('settings.document-migration', array_merge(request()->except(['recon_q', 'recon_field', 'recon_per_page', 'recon_page']), ['run' => $run->id, 'dm_tab' => 'reconciliation'])) }}"
                               style="font-size:12px;font-weight:700;color:#64748b;text-decoration:none;padding:8px 6px">Clear</a>
                        @endif
                    </form>
                </div>
                @if ($reconciliation->total() === 0)
                    <div style="padding:14px 20px;font-size:13px;color:#64748b">
                        @if (($rf['q'] ?? '') !== '')
                            No people match this search.
                        @else
                            None
                        @endif
                    </div>
                @else
                    <table style="width:100%;border-collapse:collapse;font-size:13px">
                        <thead>
                            <tr style="background:#f8fafc;text-align:left">
                                <th style="padding:10px 12px">Person</th>
                                <th style="padding:10px 12px">Outcome</th>
                                <th style="padding:10px 12px">Expected missing</th>
                                <th style="padding:10px 12px">Imported</th>
                                <th style="padding:10px 12px">Reviewed/skipped</th>
                                <th style="padding:10px 12px">Failed</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($reconciliation as $row)
                                <tr style="border-top:1px solid #e2e8f0">
                                    <td style="padding:10px 12px">{{ $row['person'] ?? '—' }}</td>
                                    <td style="padding:10px 12px">{{ $row['outcome'] ?? '—' }}</td>
                                    <td style="padding:10px 12px">{{ $row['expected_missing'] ?? 0 }}</td>
                                    <td style="padding:10px 12px">{{ $row['imported'] ?? 0 }}</td>
                                    <td style="padding:10px 12px">{{ $row['reviewed_or_skipped'] ?? 0 }}</td>
                                    <td style="padding:10px 12px">{{ $row['failed'] ?? 0 }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    <div style="padding:12px 16px;border-top:1px solid #e2e8f0;display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;background:#fafbfc">
                        <div style="font-size:12px;color:#64748b;font-weight:600">
                            Showing {{ $reconciliation->firstItem() }}–{{ $reconciliation->lastItem() }} of {{ number_format($reconciliation->total()) }}
                        </div>
                        <div class="dm-pager">{{ $reconciliation->fragment('final-reconciliation')->links() }}</div>
                    </div>
                @endif
            </div>
        @endif
        </div>{{-- /#dm-results --}}
    @elseif ($run && $run->status === 'running' && empty($canResume))
        <div style="{{ $card }};background:#fff7ed;border-color:#fed7aa">
            <b>Run #{{ $run->id }} is incomplete</b>
            <span style="font-size:13px;color:#9a3412">
                ({{ $run->people_cursor }}/{{ $run->people_total }} people), but the temporary cache expired.
                Start a <b>new dry scan</b> with the same Excel file.
            </span>
        </div>
    @endif

    @php
        $historyList = $historyRuns ?? collect();
        $historyOriginFilter = $historyOrigin ?? 'all';
    @endphp
    @if ($historyList->isNotEmpty() || $runs->isNotEmpty())
        <div style="{{ $card }}">
            <div style="display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap;margin-bottom:10px">
                <div>
                    <h2 style="font-size:16px;font-weight:900;margin:0">Migration history</h2>
                    <p style="font-size:12px;color:#64748b;margin:4px 0 0">Settings Excel runs and Clients selection sync — success/fail plus fill / photo / missing / corrupted buckets.</p>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center">
                    @foreach (['all' => 'All', 'settings' => 'Settings', 'client_sync' => 'Clients selection'] as $key => $label)
                        <a href="{{ route('settings.document-migration', array_filter(['history_origin' => $key === 'all' ? null : $key, 'run' => $run?->id])) }}"
                           style="padding:6px 10px;border-radius:8px;font-size:12px;font-weight:800;text-decoration:none;border:1px solid {{ $historyOriginFilter === $key ? '#E569B6' : '#e2e8f0' }};background:{{ $historyOriginFilter === $key ? '#ecfdf5' : '#fff' }};color:{{ $historyOriginFilter === $key ? '#065f46' : '#475569' }}">{{ $label }}</a>
                    @endforeach
                    @if (!empty($envAllowed))
                        <form method="POST" action="{{ route('settings.document-migration.clear-all') }}"
                              @submit.prevent="confirmFormSubmit($event, {
                                  title: 'Delete all migration runs?',
                                  message: (running || isActivelyRunning)
                                      ? 'Any running dry-scan / import / form-fill will be stopped. All run history and staging rows are removed. Chart documents already imported into Serenity Cares are kept. This cannot be undone.'
                                      : 'All previous dry-scan / import history and staging rows are removed. Chart documents already imported into Serenity Cares are kept. This cannot be undone.',
                                  confirmLabel: 'Delete all runs',
                                  variant: 'danger'
                              })">
                            @csrf
                            <input type="hidden" name="confirm" value="1">
                            <button type="submit" style="padding:8px 12px;border-radius:8px;border:1px solid #fecaca;background:#fef2f2;color:#991b1b;font-weight:800;font-size:13px;cursor:pointer"
                                    title="Stops running work, then deletes all staging runs">
                                Delete all runs
                            </button>
                        </form>
                    @endif
                </div>
            </div>
            <p style="font-size:12px;color:#64748b;margin:0 0 10px">OpenAI usage logs are kept when runs are deleted. Chart files already imported are kept.</p>
            <ul style="margin:0;padding:0;list-style:none;font-size:13px">
                @foreach ($historyList as $past)
                    @php
                        $pastModel = $runs->firstWhere('id', $past['id']);
                        $oc = $past['outcomes'] ?? [];
                    @endphp
                    <li style="padding:12px 0;border-top:1px solid #f1f5f9">
                        <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-start;justify-content:space-between">
                            <div style="flex:1;min-width:240px">
                                <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:4px">
                                    <a href="{{ $past['settings_url'] ?? route('settings.document-migration', ['run' => $past['id']]) }}" style="color:#E569B6;font-weight:800;text-decoration:none">#{{ $past['id'] }}</a>
                                    <span style="font-size:11px;font-weight:800;padding:2px 8px;border-radius:999px;background:{{ ($past['origin'] ?? '') === 'client_sync' ? '#eff6ff' : '#f0fdf4' }};color:{{ ($past['origin'] ?? '') === 'client_sync' ? '#1e40af' : '#E569B6' }};border:1px solid {{ ($past['origin'] ?? '') === 'client_sync' ? '#bfdbfe' : '#bbf7d0' }}">
                                        {{ $past['origin_label'] ?? 'Settings' }}
                                    </span>
                                    <span style="font-size:11px;font-weight:800;padding:2px 8px;border-radius:999px;background:{{ !empty($past['successful_run']) ? '#ecfdf5' : (!empty($past['failed_run']) ? '#fef2f2' : '#fff7ed') }};color:{{ !empty($past['successful_run']) ? '#065f46' : (!empty($past['failed_run']) ? '#991b1b' : '#9a3412') }}">
                                        {{ $past['status'] }}
                                    </span>
                                </div>
                                <div style="color:#475569">
                                    {{ $past['excel_filename'] ?: 'Drive sync' }} · {{ $past['mode'] }}
                                    · {{ $past['people_processed'] }}/{{ $past['people_total'] }} people
                                    · ready {{ $past['documents_ready'] }} · imported {{ $past['documents_imported'] }}
                                    @if (($past['documents_failed'] ?? 0) > 0) · failed {{ $past['documents_failed'] }} @endif
                                </div>
                                <div style="margin-top:6px;display:flex;flex-wrap:wrap;gap:6px;font-size:11px;color:#64748b">
                                    <span>filled {{ $oc['correctly_filled'] ?? 0 }}</span>
                                    <span>· conflict {{ $oc['incorrect_or_conflict'] ?? 0 }}</span>
                                    <span>· not filled {{ $oc['not_filled'] ?? 0 }}</span>
                                    <span>· photo {{ $oc['photo_ok'] ?? 0 }}/{{ ($oc['photo_ok'] ?? 0) + ($oc['photo_failed'] ?? 0) }}</span>
                                    <span>· missing/review {{ $oc['docs_missing_or_review'] ?? 0 }}</span>
                                    <span>· bad/corrupt {{ $oc['docs_failed_or_corrupted'] ?? 0 }}</span>
                                    @if (($oc['openai_quota'] ?? 0) > 0)
                                        <span style="color:#991b1b;font-weight:700">· quota {{ $oc['openai_quota'] }}</span>
                                    @endif
                                </div>
                                @if(in_array($past['status'] ?? '', ['running', 'cancelled'], true))
                                    <a href="{{ route('settings.document-migration', ['run' => $past['id']]) }}" style="display:inline-block;margin-top:6px;color:#b45309;font-weight:800">Open / resume</a>
                                @endif
                                @if (($past['origin'] ?? '') === 'client_sync')
                                    <a href="{{ $past['url'] }}" style="display:inline-block;margin-top:6px;margin-left:10px;color:#1e40af;font-weight:700">Clients view</a>
                                @endif
                            </div>
                            @if (!empty($envAllowed) && $pastModel)
                                <form method="POST" action="{{ route('settings.document-migration.destroy', $pastModel) }}"
                                      style="margin:0"
                                      @submit.prevent="confirmFormSubmit($event, {
                                          title: 'Delete run #{{ $past['id'] }}?',
                                          message: @js(($past['status'] ?? '') === 'running'
                                              ? 'This run is still working. Confirming will stop it, then remove staging rows. Chart documents already imported are kept.'
                                              : 'Staging rows for this run are removed. Chart documents already imported are kept.'),
                                          confirmLabel: @js(($past['status'] ?? '') === 'running' ? 'Stop & delete run' : 'Delete run'),
                                          variant: 'danger'
                                      })">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="confirm" value="1">
                                    <button type="submit" style="padding:6px 10px;border-radius:8px;border:1px solid #fecaca;background:#fff;color:#991b1b;font-weight:800;font-size:12px;cursor:pointer"
                                            title="{{ ($past['status'] ?? '') === 'running' ? 'Stop this run, then delete staging' : 'Delete this run' }}">Delete</button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>

<script>
window.docMigration = function docMigration(cfg) {
    return {
        csrf: cfg.csrf,
        previewPeopleUrl: cfg.previewPeopleUrl,
        envAllowed: cfg.envAllowed,
        driveSource: ['desktop', 'local', 'google_api'].includes(cfg.driveSource) ? cfg.driveSource : 'desktop',
        driveRoot: cfg.driveRoot || '',
        localRoot: cfg.localRoot || '',
        googleFolderId: cfg.googleFolderId || '',
        googleConfigured: !!cfg.googleConfigured,
        googleAccountLabel: cfg.googleAccountLabel || '',
        googleConnected: !!cfg.googleInitiallyConnected,
        googleVerifiedFolderId: cfg.googleInitiallyConnected ? String(cfg.googleFolderId || '').trim() : '',
        googleVerifyMessage: cfg.googleInitiallyConnected ? 'Google Drive connected.' : '',
        googleFolderName: '',
        desktopConnected: false,
        desktopVerifiedPath: '',
        desktopVerifyMessage: '',
        localConnected: !!cfg.localInitiallyConnected,
        localVerifiedPath: cfg.localInitiallyConnected ? String(cfg.localRoot || '').trim() : '',
        localVerifyMessage: cfg.localInitiallyConnected ? 'Local directory accessible.' : '',
        verifyingDrive: false,
        verifyDriveUrl: cfg.verifyDriveUrl,
        inspectUrl: cfg.inspectUrl,
        startUrl: cfg.startUrl,
        canResume: !!cfg.canResume,
        isActivelyRunning: !!cfg.isActivelyRunning,
        async confirmFormSubmit(event, options = {}) {
            event.preventDefault();
            const form = event.target;
            if (! form) return false;
            if (window.Alpine?.store?.('dialog')?.confirmSubmit) {
                return await window.Alpine.store('dialog').confirmSubmit(form, options);
            }
            if (window.appConfirm) {
                const ok = await window.appConfirm(options);
                if (ok) form.submit();
                return ok;
            }
            form.submit();
            return true;
        },
        running: false,
        inspecting: false,
        inspectProgress: 0,
        inspectPhase: '',
        inspectDetail: '',
        inspectTimer: null,
        stopping: false,
        dragOver: false,
        showUnsupported: false,
        wizardStep: 'drive',
        error: '',
        excelToken: '',
        excelFilename: '',
        sheets: [],
        selectedSheets: [],
        statusMode: 'active',
        forceDriveReindex: false,
        statusModeOptions: [
            { value: 'active', label: 'Active' },
            { value: 'pending', label: 'Pending' },
            { value: 'on_hold', label: 'On Hold' },
            { value: 'denied', label: 'Denied' },
            { value: 'discharged', label: 'Discharged' },
            { value: 'deceased', label: 'Deceased' },
            { value: 'active_pending', label: 'Active + Pending' },
            { value: 'all', label: 'All' },
        ],
        peopleSelectionMode: 'all',
        peoplePreview: [],
        selectedPersonKeys: [],
        peopleSearch: '',
        peopleLoading: false,
        peopleError: '',
        peoplePreviewKey: '',
        showProgress: !!(cfg.initialProgress && ['running', 'cancelled'].includes(cfg.initialProgress.status)) || !!cfg.watchImport,
        progress: cfg.initialProgress || { progress_percent: 0, progress_log: [], progress_message: '' },
        pollTimer: null,
        activeRunId: cfg.initialProgress?.id || null,
        toasts: [],
        _toastSeq: 0,
        _processToastKey: '',

        get wizardSteps() {
            return [
                { key: 'drive', title: 'Drive', hint: this.driveSource === 'google_api'
                    ? (this.googleConnected ? 'Connected' : 'Check connection')
                    : (this.driveSource === 'local'
                        ? (this.localConnected ? 'Local path OK' : 'Set local path')
                        : (this.driveRoot ? 'Desktop path' : 'Set folder path')) },
                { key: 'excel', title: 'Excel', hint: this.excelFilename || 'Upload export' },
                { key: 'tabs', title: 'Tabs', hint: this.sheets.length ? (this.selectedSheets.length + ' selected') : 'Pick people tabs' },
                { key: 'people', title: 'People', hint: this.peopleSelectionMode === 'selected' ? (this.selectedPersonKeys.length + ' selected') : (this.selectedSheets.length ? 'All from tabs' : 'Choose people') },
                { key: 'start', title: 'Start', hint: this.selectedSheets.length ? '~' + this.peopleEstimate + ' people' : 'Review & queue' },
            ];
        },

        get supportedSheets() {
            const order = ['clients_active', 'caregivers', 'assignments', 'pending_intake', 'client_status', 'caregiver_status'];
            return this.sheets
                .filter(s => s.selectable)
                .slice()
                .sort((a, b) => {
                    const ai = order.indexOf(a.role);
                    const bi = order.indexOf(b.role);
                    return (ai === -1 ? 99 : ai) - (bi === -1 ? 99 : bi);
                });
        },

        get unsupportedSheets() {
            return this.sheets.filter(s => !s.selectable);
        },

        get selectedRowEstimate() {
            return this.sheets
                .filter(s => this.isSheetSelected(s.name))
                .reduce((sum, s) => sum + (Number(s.rows) || 0), 0);
        },

        get selectedSheetLabels() {
            return this.sheets
                .filter(s => this.isSheetSelected(s.name))
                .map(s => s.label || s.name);
        },

        get statusModeLabel() {
            const opt = this.statusModeOptions.find(o => o.value === this.statusMode);
            return opt ? opt.label : 'Active';
        },

        get statusModeHint() {
            const hints = {
                active: 'Uses Clients — Active (and Active rows on status sheets). Skips pending / on hold / denied / discharged / deceased.',
                pending: 'Pending intake sheet + Pending rows on Clients — Status. Auto-selects those tabs when available.',
                on_hold: 'On Hold rows from Clients — Status. Auto-selects that tab when available.',
                denied: 'Denied rows from Clients — Status. Auto-selects that tab when available.',
                discharged: 'Discharged / inactive / terminated rows from Clients — Status. Auto-selects that tab when available.',
                deceased: 'Deceased rows from Clients — Status. Auto-selects that tab when available.',
                active_pending: 'Active cohort plus Pending intake. Still skips on hold / denied / discharged / deceased.',
                all: 'Everyone from the selected tabs, regardless of status.',
            };
            return hints[this.statusMode] || hints.active;
        },

        get peopleEstimate() {
            if (this.peopleSelectionMode === 'selected') {
                return this.selectedPersonKeys.length;
            }
            return this.peoplePreview.length || this.selectedRowEstimate;
        },

        get canProceedFromPeople() {
            if (!this.selectedSheets.length) return false;
            if (this.peopleSelectionMode === 'all') return true;
            return this.selectedPersonKeys.length > 0;
        },

        get filteredPeoplePreview() {
            const q = String(this.peopleSearch || '').trim().toLowerCase();
            if (!q) return this.peoplePreview;
            return this.peoplePreview.filter(p => {
                const hay = [
                    p.first_name, p.last_name, p.excel_key, p.entity_type, p.source_sheet, p.excel_status, p.key,
                ].join(' ').toLowerCase();
                return hay.includes(q);
            });
        },

        get peopleScopeLabel() {
            if (this.peopleSelectionMode === 'selected') {
                return this.selectedPersonKeys.length + ' selected';
            }
            return 'All from tabs';
        },

        get selectedPersonSummary() {
            if (this.peopleSelectionMode !== 'selected' || !this.selectedPersonKeys.length) return '';
            const byKey = Object.fromEntries(this.peoplePreview.map(p => [p.key, p]));
            const names = this.selectedPersonKeys.slice(0, 8).map(k => {
                const p = byKey[k];
                if (!p) return k;
                const name = ((p.first_name || '') + ' ' + (p.last_name || '')).trim();
                return name || p.excel_key || k;
            });
            const more = this.selectedPersonKeys.length > 8 ? (' +' + (this.selectedPersonKeys.length - 8) + ' more') : '';
            return names.join(', ') + more;
        },

        get liveStats() {
            const p = this.progress || {};
            const people = p.people_label
                || `${p.people_total || 0} planned · ${p.people_on_run || p.people_cursor || 0} on run`;
            return [
                { label: 'People', value: people },
                { label: 'Matched', value: p.people_matched || 0 },
                { label: 'Folders found', value: p.folders_found || 0 },
                { label: 'Docs found', value: p.documents_discovered || 0 },
                { label: 'Already on file', value: p.documents_already_exists || 0 },
                { label: 'Ready', value: p.documents_ready || 0 },
                { label: 'Review', value: p.documents_review || 0 },
                { label: 'Imported', value: p.documents_imported || 0 },
            ];
        },

        get processBusy() {
            if (this.inspecting) return true;
            const status = String(this.progress?.status || '');
            if (status === 'running') return true;
            // Just queued / polling not yet synced — only while we still have an active run id
            if ((this.running || this.isActivelyRunning) && this.activeRunId && !['completed', 'cancelled', 'failed'].includes(status)) {
                return true;
            }
            return false;
        },

        get flowLocked() {
            return this.processBusy;
        },

        get scanStageLabel() {
            const stage = String(this.progress?.progress_stage || '');
            if (stage.includes('excel')) return 'Reading Excel';
            if (stage.includes('drive')) return 'Indexing Drive';
            if (stage.includes('match')) return 'Matching people';
            if (stage.includes('cancel')) return 'Stopping…';
            if (stage.includes('complete')) return 'Complete';
            if (stage.includes('import')) return 'Importing files';
            if (this.running || this.isActivelyRunning) return 'Working';
            return 'Idle';
        },

        get scanStatusHeadline() {
            const stage = String(this.progress?.progress_stage || '');
            const pct = Number(this.progress?.progress_percent || 0);
            const people = `${this.progress?.people_cursor || 0}/${this.progress?.people_total || 0}`;
            if (this.stopping || stage.includes('cancel')) {
                return 'Stop requested — finishing the current person, then the scan will halt.';
            }
            if (stage.includes('excel')) {
                return 'Preparing the people list from your selected Excel tabs…';
            }
            if (stage.includes('drive')) {
                return 'Indexing the full Google Drive tree first (folder names here are Drive paths, not selected people). Only your selected people are matched afterward. This is often the longest step.';
            }
            if (stage.includes('match')) {
                return `Matching people to Serenity Cares and Drive folders (${people}). ${pct}% complete.`;
            }
            if (stage.includes('import')) {
                return this.progress?.progress_message || 'Importing READY documents into charts…';
            }
            if (stage.includes('complete') || this.progress?.status === 'completed') {
                return 'Finished. Review the report below — nothing was imported until you confirm READY.';
            }
            if (this.running || this.isActivelyRunning) {
                return 'Background work is in progress. You can leave this page; progress will keep updating below.';
            }
            return this.progress?.progress_message || 'Waiting for the next update…';
        },

        init() {
            this.restorePersistedConnections();
            this.$watch('processBusy', (busy) => this.onProcessBusyChange(busy));

            if ((cfg.watchImport || cfg.isActivelyRunning || (this.progress?.status === 'running')) && this.progress?.id) {
                this.running = !!cfg.isActivelyRunning || this.progress.status === 'running';
                this.showProgress = true;
                this.startPolling(this.progress.id);
            }
            if (this.canResume && this.progress?.id) {
                this.showProgress = true;
                this.activeRunId = this.progress.id;
            }

            // Toast only if a process is already running when the page opens
            this.$nextTick(() => this.onProcessBusyChange(this.processBusy));
        },

        destroy() {
            clearInterval(this.inspectTimer);
            clearInterval(this.pollTimer);
        },

        notify(message, tone = 'info', ms = 4800) {
            const id = ++this._toastSeq;
            const entry = { id, message, tone, visible: true };
            this.toasts.push(entry);
            setTimeout(() => {
                entry.visible = false;
                setTimeout(() => {
                    this.toasts = this.toasts.filter((t) => t.id !== id);
                }, 220);
            }, ms);
        },

        onProcessBusyChange(busy) {
            if (!busy) {
                this._processToastKey = '';
                return;
            }
            const key = this.inspecting
                ? 'inspect'
                : (`run-${this.activeRunId || this.progress?.id || 'active'}`);
            if (this._processToastKey === key) return;
            this._processToastKey = key;
            // One quiet note when background work starts — not on every poll tick.
            // Completion toasts come from document-migration-watch.js only.
            if (this.inspecting) {
                this.notify('Reading your Excel file — stay on this page until inspection finishes.', 'info');
            }
        },

        guardLeave(event) {
            // Excel inspect is request-bound; leaving cancels it. Queue jobs may continue.
            if (!this.inspecting) return;
            event.preventDefault();
            this.notify('Excel inspection is still running — wait for it to finish before leaving.', 'warn');
        },

        stepDone(key) {
            if (key === 'drive') {
                if (this.driveSource === 'google_api') {
                    return this.googleConnected && !!(this.googleFolderId && String(this.googleFolderId).trim());
                }
                if (this.driveSource === 'local') {
                    return this.localConnected && !!(this.localRoot && String(this.localRoot).trim());
                }
                return !!(this.driveRoot && String(this.driveRoot).trim());
            }
            if (key === 'excel') return !!this.excelToken && this.sheets.length > 0;
            if (key === 'tabs') return this.selectedSheets.length > 0;
            if (key === 'people') return this.canProceedFromPeople;
            if (key === 'start') return this.running || this.isActivelyRunning;
            return false;
        },

        goStep(key) {
            if (this.flowLocked) {
                this.notify(
                    this.inspecting
                        ? 'Excel inspection is still running — wait for it to finish.'
                        : 'A job is still processing. Wait for it to finish, or use Stop scan.',
                    'warn'
                );
                return;
            }
            if (key === 'excel' || key === 'tabs' || key === 'people' || key === 'start') {
                this.restorePersistedConnections();
                if (this.driveSource === 'google_api' && !this.googleConnected) {
                    this.wizardStep = 'drive';
                    this.notify('Check the Google Drive connection before continuing to Excel.', 'warn');
                    return;
                }
                if (this.driveSource === 'local' && !this.localConnected) {
                    this.wizardStep = 'drive';
                    this.notify('Verify the local directory path before continuing to Excel.', 'warn');
                    return;
                }
            }
            if (key === 'tabs' && !this.sheets.length) return;
            if (key === 'people' && !this.selectedSheets.length) return;
            if (key === 'start' && !this.canProceedFromPeople) return;
            if (key === 'people') {
                this.goPeopleStep();
                return;
            }
            this.wizardStep = key;
        },

        setDriveSource(source) {
            if (source === 'google_api' && !this.googleConfigured) {
                this.notify('Drive OAuth is not configured (DRIVE_MIGRATION_GOOGLE_* in .env).', 'warn');
                return;
            }
            this.driveSource = ['desktop', 'local', 'google_api'].includes(source) ? source : 'desktop';
            // Restore a previously verified connection for this source — do not force rebuild.
            this.restorePersistedConnections();
        },

        driveConnStorageKey(source) {
            return 'valoracares.doc_mig.drive_conn.' + source;
        },

        persistDriveConnection(source, payload) {
            try {
                sessionStorage.setItem(this.driveConnStorageKey(source), JSON.stringify({
                    ...payload,
                    saved_at: Date.now(),
                }));
            } catch (e) { /* ignore quota / private mode */ }
        },

        loadPersistedDriveConnection(source) {
            try {
                const raw = sessionStorage.getItem(this.driveConnStorageKey(source));
                return raw ? JSON.parse(raw) : null;
            } catch (e) {
                return null;
            }
        },

        clearPersistedDriveConnection(source) {
            try {
                sessionStorage.removeItem(this.driveConnStorageKey(source));
            } catch (e) { /* ignore */ }
        },

        restorePersistedConnections() {
            const g = this.loadPersistedDriveConnection('google_api');
            const folder = String(this.googleFolderId || '').trim();
            if (g?.ok && g.folderId && folder && String(g.folderId) === folder) {
                this.googleConnected = true;
                this.googleVerifiedFolderId = String(g.folderId);
                this.googleVerifyMessage = g.message || 'Google Drive connected.';
                this.googleFolderName = g.folderName || this.googleFolderName || '';
            } else if (this.googleConnected && this.googleVerifiedFolderId && folder === this.googleVerifiedFolderId) {
                // Keep server-initialized connection for matching folder.
            } else if (folder && this.googleVerifiedFolderId && folder !== this.googleVerifiedFolderId) {
                this.googleConnected = false;
            }

            const l = this.loadPersistedDriveConnection('local');
            const localPath = String(this.localRoot || '').trim();
            if (l?.ok && l.path && localPath && String(l.path) === localPath) {
                this.localConnected = true;
                this.localVerifiedPath = String(l.path);
                this.localVerifyMessage = l.message || 'Local directory accessible.';
            }

            const d = this.loadPersistedDriveConnection('desktop');
            const desktopPath = String(this.driveRoot || '').trim();
            if (d?.ok && d.path && desktopPath && String(d.path) === desktopPath) {
                this.desktopConnected = true;
                this.desktopVerifiedPath = String(d.path);
                this.desktopVerifyMessage = d.message || 'Path accessible.';
            }
        },

        onGoogleFolderInput() {
            const folder = String(this.googleFolderId || '').trim();
            if (this.googleConnected && this.googleVerifiedFolderId && folder === this.googleVerifiedFolderId) {
                return;
            }
            if (this.googleConnected || this.googleVerifyMessage) {
                this.invalidateGoogleConnection(false);
            }
        },

        onLocalRootInput() {
            const path = String(this.localRoot || '').trim();
            if (this.localConnected && this.localVerifiedPath && path === this.localVerifiedPath) {
                return;
            }
            this.localConnected = false;
            this.localVerifyMessage = '';
        },

        invalidateGoogleConnection(clearStorage = true) {
            this.googleConnected = false;
            this.googleVerifiedFolderId = '';
            this.googleVerifyMessage = '';
            this.googleFolderName = '';
            if (clearStorage) {
                this.clearPersistedDriveConnection('google_api');
            }
        },

        async continueToExcel() {
            if (this.driveSource === 'google_api') {
                this.restorePersistedConnections();
                if (!this.googleConnected) {
                    this.notify('Check the Google Drive connection first.', 'warn');
                    await this.checkDriveConnection(true);
                    if (!this.googleConnected) return;
                }
            }
            if (this.driveSource === 'local') {
                this.restorePersistedConnections();
                if (!this.localConnected) {
                    this.notify('Verify the local directory path first.', 'warn');
                    await this.checkDriveConnection(true);
                    if (!this.localConnected) return;
                }
            }
            this.wizardStep = 'excel';
        },

        async checkDriveConnection(force = false) {
            if (this.verifyingDrive) return;

            // Reuse a successful session connection unless forced or target changed.
            if (!force) {
                this.restorePersistedConnections();
                if (this.driveSource === 'google_api' && this.googleConnected) {
                    this.notify(this.googleVerifyMessage || 'Google Drive already connected.', 'success');
                    return;
                }
                if (this.driveSource === 'local' && this.localConnected) {
                    this.notify(this.localVerifyMessage || 'Local directory already verified.', 'success');
                    return;
                }
                if (this.driveSource === 'desktop' && this.desktopConnected) {
                    this.notify(this.desktopVerifyMessage || 'Path already verified.', 'success');
                    return;
                }
            }

            if (this.driveSource === 'google_api') {
                if (!this.googleConfigured) {
                    this.googleVerifyMessage = 'Drive OAuth is not configured (DRIVE_MIGRATION_GOOGLE_CLIENT_ID, CLIENT_SECRET, REFRESH_TOKEN).';
                    this.googleConnected = false;
                    this.clearPersistedDriveConnection('google_api');
                    this.notify(this.googleVerifyMessage, 'warn');
                    return;
                }
                if (!(this.googleFolderId && String(this.googleFolderId).trim())) {
                    this.googleVerifyMessage = 'Enter the shared folder ID first.';
                    this.googleConnected = false;
                    this.notify(this.googleVerifyMessage, 'warn');
                    return;
                }
            } else if (this.driveSource === 'local') {
                if (!(this.localRoot && String(this.localRoot).trim())) {
                    this.localVerifyMessage = 'Enter the local directory path first.';
                    this.localConnected = false;
                    this.notify(this.localVerifyMessage, 'warn');
                    return;
                }
            } else if (!(this.driveRoot && String(this.driveRoot).trim())) {
                this.desktopVerifyMessage = 'Enter the local Drive path first.';
                this.desktopConnected = false;
                this.notify(this.desktopVerifyMessage, 'warn');
                return;
            }

            this.verifyingDrive = true;
            try {
                const body = new FormData();
                body.append('drive_source', this.driveSource || 'desktop');
                body.append('drive_root', this.driveRoot || '');
                body.append('local_root', this.localRoot || '');
                body.append('drive_folder_id', this.googleFolderId || '');
                body.append('_token', this.csrf);

                const result = await this.post(this.verifyDriveUrl, body, true);
                if (this.driveSource === 'google_api') {
                    this.googleConnected = !!result.ok;
                    this.googleVerifyMessage = result.message || (result.ok ? 'Connected.' : 'Connection failed.');
                    this.googleFolderName = result.folder_name || '';
                    if (result.folder_id) this.googleFolderId = result.folder_id;
                    if (result.ok) {
                        this.googleVerifiedFolderId = String(this.googleFolderId || '').trim();
                        this.persistDriveConnection('google_api', {
                            ok: true,
                            folderId: this.googleVerifiedFolderId,
                            folderName: this.googleFolderName,
                            message: this.googleVerifyMessage,
                        });
                    } else {
                        this.googleVerifiedFolderId = '';
                        this.clearPersistedDriveConnection('google_api');
                    }
                    this.notify(this.googleVerifyMessage, result.ok ? 'success' : 'warn');
                } else if (this.driveSource === 'local') {
                    this.localConnected = !!result.ok;
                    this.localVerifyMessage = result.message || (result.ok ? 'Path accessible.' : 'Path not accessible.');
                    if (result.path) this.localRoot = result.path;
                    if (result.ok) {
                        this.localVerifiedPath = String(this.localRoot || '').trim();
                        this.persistDriveConnection('local', {
                            ok: true,
                            path: this.localVerifiedPath,
                            message: this.localVerifyMessage,
                        });
                    } else {
                        this.localVerifiedPath = '';
                        this.clearPersistedDriveConnection('local');
                    }
                    this.notify(this.localVerifyMessage, result.ok ? 'success' : 'warn');
                } else {
                    this.desktopConnected = !!result.ok;
                    this.desktopVerifyMessage = result.message || (result.ok ? 'Path accessible.' : 'Path not accessible.');
                    if (result.path) this.driveRoot = result.path;
                    if (result.ok) {
                        this.desktopVerifiedPath = String(this.driveRoot || '').trim();
                        this.persistDriveConnection('desktop', {
                            ok: true,
                            path: this.desktopVerifiedPath,
                            message: this.desktopVerifyMessage,
                        });
                    } else {
                        this.desktopVerifiedPath = '';
                        this.clearPersistedDriveConnection('desktop');
                    }
                    this.notify(this.desktopVerifyMessage, result.ok ? 'success' : 'warn');
                }
            } catch (e) {
                const message = e.message || 'Connection check failed.';
                if (this.driveSource === 'google_api') {
                    this.googleConnected = false;
                    this.googleVerifiedFolderId = '';
                    this.googleVerifyMessage = message;
                    this.clearPersistedDriveConnection('google_api');
                } else if (this.driveSource === 'local') {
                    this.localConnected = false;
                    this.localVerifiedPath = '';
                    this.localVerifyMessage = message;
                    this.clearPersistedDriveConnection('local');
                } else {
                    this.desktopConnected = false;
                    this.desktopVerifiedPath = '';
                    this.desktopVerifyMessage = message;
                    this.clearPersistedDriveConnection('desktop');
                }
                this.notify(message, 'warn');
            } finally {
                this.verifyingDrive = false;
            }
        },

        async goPeopleStep() {
            if (!this.selectedSheets.length) return;
            this.wizardStep = 'people';
            await this.loadPeoplePreview();
        },

        url(template, id) {
            return template.replace('__ID__', id);
        },

        onExcelPicked() {
            this.excelToken = '';
            this.sheets = [];
            this.selectedSheets = [];
            this.resetPeopleSelection();
            this.error = '';
            const file = this.$refs.excel?.files?.[0];
            this.excelFilename = file ? file.name : '';
            if (file) {
                this.inspectExcel();
            }
        },

        resetPeopleSelection() {
            this.peoplePreview = [];
            this.selectedPersonKeys = [];
            this.peopleSearch = '';
            this.peopleError = '';
            this.peoplePreviewKey = '';
            this.peopleSelectionMode = 'all';
        },

        invalidatePeoplePreview() {
            this.peoplePreview = [];
            this.selectedPersonKeys = [];
            this.peoplePreviewKey = '';
            this.peopleError = '';
        },

        setStatusMode(mode) {
            this.statusMode = mode || 'active';
            this.ensureSheetsForStatusMode();
            this.invalidatePeoplePreview();
        },

        ensureSheetsForStatusMode() {
            if (!this.sheets.length) return;

            // Client people tabs are driven by the status filter; caregiver/assignment tabs stay as the user left them.
            const clientRoles = ['clients_active', 'client_status', 'pending_intake'];
            const wantByMode = {
                active: ['clients_active'],
                pending: ['pending_intake', 'client_status'],
                on_hold: ['client_status'],
                denied: ['client_status'],
                discharged: ['client_status'],
                deceased: ['client_status'],
                active_pending: ['clients_active', 'pending_intake', 'client_status'],
                all: ['clients_active', 'client_status', 'pending_intake'],
            };
            const want = wantByMode[this.statusMode] || ['clients_active'];

            const kept = this.selectedSheets.filter((name) => {
                const sheet = this.sheets.find(s => s.name === name);
                return sheet && !clientRoles.includes(sheet.role);
            });

            const add = [];
            for (const role of want) {
                const sheet = this.sheets.find(s => s.role === role && s.selectable);
                if (sheet && add.indexOf(sheet.name) === -1) {
                    add.push(sheet.name);
                }
            }
            this.selectedSheets = kept.concat(add);
        },

        isPersonSelected(key) {
            return this.selectedPersonKeys.indexOf(key) !== -1;
        },

        togglePerson(key, checked) {
            const next = this.selectedPersonKeys.slice();
            const idx = next.indexOf(key);
            if (checked && idx === -1) next.push(key);
            if (!checked && idx !== -1) next.splice(idx, 1);
            this.selectedPersonKeys = next;
        },

        toggleSelectFilteredPeople(checked) {
            const keys = this.filteredPeoplePreview.map(p => p.key);
            if (checked) {
                const set = new Set(this.selectedPersonKeys.concat(keys));
                this.selectedPersonKeys = Array.from(set);
            } else {
                const drop = new Set(keys);
                this.selectedPersonKeys = this.selectedPersonKeys.filter(k => !drop.has(k));
            }
        },

        async loadPeoplePreview(force = false) {
            if (!this.selectedSheets.length || !this.excelToken) {
                this.peopleError = 'Inspect the Excel file and select at least one tab first.';
                return;
            }
            const cacheKey = [this.excelToken, this.statusMode, ...this.selectedSheets.slice().sort()].join('|');
            if (!force && this.peoplePreviewKey === cacheKey && this.peoplePreview.length) {
                return;
            }
            this.peopleLoading = true;
            this.peopleError = '';
            try {
                const body = new FormData();
                body.append('excel_token', this.excelToken);
                body.append('status_mode', this.statusMode || 'active');
                this.selectedSheets.forEach(name => body.append('selected_sheets[]', name));
                body.append('_token', this.csrf);
                const res = await this.post(this.previewPeopleUrl, body, true);
                this.peoplePreview = Array.isArray(res.people) ? res.people : [];
                this.peoplePreviewKey = cacheKey;
                // Drop selections that are no longer in the preview.
                const valid = new Set(this.peoplePreview.map(p => p.key));
                this.selectedPersonKeys = this.selectedPersonKeys.filter(k => valid.has(k));
            } catch (e) {
                this.peopleError = e.message || 'Could not load people from Excel';
                this.peoplePreview = [];
                this.peoplePreviewKey = '';
            } finally {
                this.peopleLoading = false;
            }
        },

        onExcelDrop(event) {
            this.dragOver = false;
            const file = event.dataTransfer?.files?.[0];
            if (!file || this.running || !this.envAllowed) return;
            const dt = new DataTransfer();
            dt.items.add(file);
            this.$refs.excel.files = dt.files;
            this.onExcelPicked();
        },

        isSheetSelected(name) {
            return this.selectedSheets.indexOf(name) !== -1;
        },

        toggleSheet(name, checked) {
            const next = this.selectedSheets.slice();
            const idx = next.indexOf(name);
            if (checked && idx === -1) next.push(name);
            if (!checked && idx !== -1) next.splice(idx, 1);
            this.selectedSheets = next;
            this.invalidatePeoplePreview();
        },

        toggleSelectAll(checked) {
            this.selectedSheets = checked
                ? this.sheets.filter(s => s.selectable).map(s => s.name)
                : [];
            this.invalidatePeoplePreview();
        },

        allSelectableChecked() {
            const names = this.sheets.filter(s => s.selectable).map(s => s.name);
            return names.length > 0 && names.every(n => this.selectedSheets.indexOf(n) !== -1);
        },

        startInspectProgress(file) {
            clearInterval(this.inspectTimer);
            this.inspectProgress = 4;
            this.inspectPhase = 'Uploading workbook…';
            this.inspectDetail = file?.name ? this.prettyBytes(file.size) : '';
            const sizeMb = file?.size ? file.size / (1024 * 1024) : 2;
            // Larger files climb more slowly so the bar feels honest.
            const tickMs = sizeMb > 8 ? 420 : sizeMb > 3 ? 280 : 180;
            this.inspectTimer = setInterval(() => {
                if (!this.inspecting) return;
                let p = this.inspectProgress;
                if (p < 18) {
                    this.inspectPhase = 'Uploading workbook…';
                    p += 2.2;
                } else if (p < 45) {
                    this.inspectPhase = 'Opening Excel sheets…';
                    p += 1.4;
                } else if (p < 72) {
                    this.inspectPhase = 'Counting people rows…';
                    p += 0.9;
                } else if (p < 92) {
                    this.inspectPhase = 'Classifying supported tabs…';
                    p += 0.35;
                } else {
                    this.inspectPhase = 'Finishing up…';
                    p = Math.min(96, p + 0.12);
                }
                this.inspectProgress = Math.min(96, p);
                this.inspectDetail = Math.round(this.inspectProgress) + '% complete';
            }, tickMs);
        },

        finishInspectProgress(ok) {
            clearInterval(this.inspectTimer);
            this.inspectTimer = null;
            this.inspectProgress = 100;
            this.inspectPhase = ok ? 'Workbook ready' : 'Could not finish reading';
            this.inspectDetail = ok ? '100% complete' : '';
        },

        prettyBytes(bytes) {
            if (!bytes && bytes !== 0) return '';
            if (bytes < 1024) return bytes + ' B';
            if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
            return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
        },

        async inspectExcel() {
            this.error = '';
            const file = this.$refs.excel?.files?.[0];
            if (!file) {
                this.error = 'Choose an Excel file first.';
                this.wizardStep = 'excel';
                return;
            }
            this.inspecting = true;
            this.wizardStep = 'excel';
            this.excelToken = '';
            this.sheets = [];
            this.selectedSheets = [];
            this.resetPeopleSelection();
            this.startInspectProgress(file);
            try {
                const body = new FormData();
                body.append('excel', file);
                body.append('_token', this.csrf);
                const res = await this.post(this.inspectUrl, body, true);
                this.excelToken = res.excel_token;
                this.excelFilename = res.filename;
                this.sheets = Array.isArray(res.sheets) ? res.sheets : [];
                const defaults = this.sheets.filter(s => s.default_checked && s.selectable).map(s => s.name);
                this.selectedSheets = defaults.length
                    ? defaults
                    : (this.supportedSheets[0] ? [this.supportedSheets[0].name] : []);
                this.finishInspectProgress(true);
                await new Promise(r => setTimeout(r, 350));
                this.inspecting = false;
                this.wizardStep = 'tabs';
            } catch (e) {
                this.finishInspectProgress(false);
                this.error = e.message || 'Could not read Excel';
                this.inspecting = false;
            }
        },

        async startDryScan() {
            this.error = '';
            if (!this.envAllowed) {
                this.error = 'Migration is blocked on this environment.';
                return;
            }
            if (!this.selectedSheets.length) {
                this.error = 'Inspect the Excel file and select at least one tab.';
                return;
            }
            if (this.driveSource === 'google_api' && !this.googleConnected) {
                this.restorePersistedConnections();
            }
            if (this.driveSource === 'google_api' && !this.googleConnected) {
                this.error = 'Check the Google Drive connection before starting the dry scan.';
                this.wizardStep = 'drive';
                this.notify(this.error, 'warn');
                return;
            }
            if (this.driveSource === 'local' && !this.localConnected) {
                this.restorePersistedConnections();
            }
            if (this.driveSource === 'local' && !this.localConnected) {
                this.error = 'Verify the local directory path before starting the dry scan.';
                this.wizardStep = 'drive';
                this.notify(this.error, 'warn');
                return;
            }
            if (this.peopleSelectionMode === 'selected' && !this.selectedPersonKeys.length) {
                this.error = 'Select at least one person, or switch to All people.';
                this.wizardStep = 'people';
                return;
            }
            if (!this.excelToken && !this.$refs.excel?.files?.[0]) {
                this.error = 'Choose an Excel file first.';
                return;
            }

            clearInterval(this.pollTimer);
            this.running = true;
            this.isActivelyRunning = true;
            this.canResume = false;
            this.showProgress = true;
            this.wizardStep = 'start';
            this.progress = {
                progress_percent: 2,
                progress_stage: 'excel',
                progress_message: 'Queuing dry scan…',
                progress_log: [{ stage: 'ui', message: 'Dry scan queued — safe to leave this page' }],
            };

            try {
                const body = new FormData();
                if (this.excelToken) {
                    body.append('excel_token', this.excelToken);
                    body.append('excel_filename', this.excelFilename || '');
                } else {
                    body.append('excel', this.$refs.excel.files[0]);
                }
                body.append('drive_source', this.driveSource || 'desktop');
                body.append('drive_root', this.driveRoot || '');
                body.append('local_root', this.localRoot || '');
                body.append('drive_folder_id', this.googleFolderId || '');
                body.append('status_mode', this.statusMode || 'active');
                if (this.driveSource === 'google_api' && this.forceDriveReindex) {
                    body.append('force_drive_reindex', '1');
                }
                this.selectedSheets.forEach(name => body.append('selected_sheets[]', name));
                if (this.peopleSelectionMode === 'selected') {
                    this.selectedPersonKeys.forEach(key => body.append('selected_person_keys[]', key));
                }
                body.append('_token', this.csrf);

                const start = await this.post(this.startUrl, body, true);
                this.progress = start.progress;
                this.activeRunId = start.run_id;
                this.pushLog('queue', 'Dry scan job queued — worker will process Drive + people');
                this.startPolling(start.run_id);
            } catch (e) {
                this.running = false;
                this.isActivelyRunning = false;
                this.error = e.message || 'Dry scan failed';
                this.progress = Object.assign({}, this.progress, { progress_message: this.error });
                this.pushLog('error', this.error);
            }
        },

        async resumeDryScan() {
            if (!this.progress?.id && !this.activeRunId) {
                this.error = 'Nothing to resume. Start a new dry scan.';
                return;
            }
            const runId = this.progress?.id || this.activeRunId;
            clearInterval(this.pollTimer);
            this.error = '';
            this.running = true;
            this.isActivelyRunning = true;
            this.showProgress = true;
            try {
                const resume = await this.post(this.url(cfg.resumeUrlTemplate, runId));
                this.progress = resume.progress;
                this.activeRunId = runId;
                this.canResume = false;
                this.pushLog('resume', 'Resume queued from person ' + (this.progress.people_cursor || 0));
                this.startPolling(runId);
            } catch (e) {
                this.running = false;
                this.isActivelyRunning = false;
                this.canResume = true;
                this.error = e.message || 'Resume failed';
                this.pushLog('error', this.error);
            }
        },

        async stopDryScan() {
            const runId = this.progress?.id || this.activeRunId;
            if (!runId) return;
            this.stopping = true;
            try {
                const res = await this.post(this.url(cfg.stopUrlTemplate, runId));
                this.progress = res.progress;
                this.pushLog('cancel', 'Stop requested — worker will halt after the current person');
            } catch (e) {
                this.error = e.message || 'Could not stop';
            } finally {
                this.stopping = false;
            }
        },

        pushLog(stage, message) {
            const log = Array.isArray(this.progress.progress_log) ? this.progress.progress_log.slice() : [];
            log.push({ stage, message, at: new Date().toISOString() });
            this.progress = Object.assign({}, this.progress, { progress_log: log });
        },

        startPolling(runId) {
            clearInterval(this.pollTimer);
            this.pollTimer = setInterval(async () => {
                try {
                    const res = await fetch(this.url(cfg.progressUrlTemplate, runId), {
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    const data = await res.json();
                    if (data.progress) this.progress = data.progress;
                    this.canResume = !!data.can_resume;
                    const statusRunning = data.progress?.status === 'running';
                    this.isActivelyRunning = !!data.is_actively_running || statusRunning;
                    this.running = this.isActivelyRunning;
                    if (data.progress?.done || ['completed', 'cancelled', 'failed'].includes(String(data.progress?.status || ''))) {
                        clearInterval(this.pollTimer);
                        this.running = false;
                        this.isActivelyRunning = false;
                        if (data.progress.status === 'completed') {
                            window.location = `/settings/document-migration?run=${runId}`;
                        }
                    }
                } catch (e) { /* keep polling */ }
            }, 1500);
        },

        async post(url, body = null, isForm = false) {
            const opts = {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': this.csrf,
                },
                credentials: 'same-origin',
            };
            if (isForm) {
                opts.body = body;
            } else {
                opts.headers['Content-Type'] = 'application/json';
                opts.body = JSON.stringify({ _token: this.csrf });
            }
            const res = await fetch(url, opts);
            const text = await res.text();
            let data = {};
            try { data = JSON.parse(text); } catch (e) {
                throw new Error(res.status === 419
                    ? 'Session expired — refresh the page and try again.'
                    : `Server returned non-JSON (${res.status}). Check you are logged in.`);
            }
            if (!res.ok || data.ok === false) {
                throw new Error(data.message || `Request failed (${res.status})`);
            }
            return data;
        },
    }
}
</script>
<style>
[x-cloak]{display:none!important}
.dm-step[data-active="true"]{background:rgba(229,105,182,.06)}
.dm-step[data-active="true"] .dm-step-num,
.dm-step[data-done="true"] .dm-step-num{background:#E569B6;color:#fff}
.dm-step:hover:not(:disabled){background:#f8fafc}
.dm-step:disabled{opacity:.55;cursor:not-allowed}
.dm-drop-active{border-color:#E569B6!important;background:#f0fdfa!important;transform:translateY(-1px)}
.dm-drop-busy{cursor:wait!important;pointer-events:none;opacity:.92}
.dm-tab-card:hover{border-color:#99f6e4;transform:translateY(-1px)}
.dm-results-tabs{
  display:flex;flex-wrap:wrap;gap:0;border-bottom:1px solid #e2e8f0;
  background:linear-gradient(180deg,#f8fafc 0%,#fff 100%);padding:0 8px;
}
.dm-results-tab{
  appearance:none;border:0;background:transparent;cursor:pointer;
  padding:14px 14px 12px;font-family:inherit;display:inline-flex;align-items:center;gap:8px;
  color:#64748b;border-bottom:2px solid transparent;margin-bottom:-1px;transition:color .15s,border-color .15s;
}
.dm-results-tab span{font-size:13px;font-weight:800;letter-spacing:.01em}
.dm-results-tab em{
  font-style:normal;font-size:11px;font-weight:800;min-width:22px;text-align:center;
  padding:2px 7px;border-radius:999px;background:#e2e8f0;color:#475569;
}
.dm-results-tab:hover{color:#0f172a}
.dm-results-tab[data-active="true"]{color:#E569B6;border-bottom-color:#E569B6}
.dm-results-tab[data-active="true"] em{background:#ccfbf1;color:#0f766e}
.dm-tab-on{border-color:#E569B6!important;box-shadow:0 0 0 3px rgba(229,105,182,.14);background:#f0fdfa!important}
.dm-tab-recommended{border-color:#99f6e4}
.dm-tab-checkbox{accent-color:#E569B6}
.dm-seg-on{background:#fff!important;color:#0f172a!important;box-shadow:0 1px 2px rgba(15,23,42,.08)}
.dm-progress-track{
  height:12px;
  background:#ccfbf1;
  border-radius:999px;
  overflow:hidden;
  position:relative;
  --dm-pct: 0%;
}
.dm-progress-track-lg{
  height:14px;
  background:#e2e8f0;
}
.dm-progress-fill{
  display:block;
  height:100%;
  width:var(--dm-pct, 0%);
  max-width:100%;
  background:linear-gradient(90deg,#0f766e,#E569B6 55%,#2dd4bf);
  border-radius:999px;
  transition:width .35s ease;
  box-shadow:0 0 12px rgba(45,212,191,.45);
}
.dm-action:disabled,
.dm-action[disabled]{
  opacity:.45!important;
  cursor:not-allowed!important;
  pointer-events:none!important;
  filter:grayscale(.15);
}
.dm-action-locked{pointer-events:none}
.dm-pulse{
  animation: dmPulse 1.2s ease-in-out infinite;
  box-shadow:0 0 0 0 rgba(229,105,182,.45);
}
@keyframes dmPulse{
  0%{transform:scale(1);box-shadow:0 0 0 0 rgba(229,105,182,.45)}
  70%{transform:scale(1.15);box-shadow:0 0 0 8px rgba(229,105,182,0)}
  100%{transform:scale(1);box-shadow:0 0 0 0 rgba(229,105,182,0)}
}
.dm-toast-host{
  position:fixed;
  top:18px;
  right:18px;
  z-index:10050;
  display:flex;
  flex-direction:column;
  gap:10px;
  max-width:min(420px, calc(100vw - 28px));
  pointer-events:none;
}
.dm-toast{
  display:flex;
  align-items:flex-start;
  gap:10px;
  padding:12px 14px;
  border-radius:12px;
  font-size:13px;
  font-weight:650;
  line-height:1.4;
  color:#0f172a;
  background:#fff;
  border:1px solid #e2e8f0;
  box-shadow:0 12px 32px rgba(15,23,42,.12);
}
.dm-toast[data-tone="info"]{border-color:#99f6e4;background:#f0fdfa;color:#134e4a}
.dm-toast[data-tone="warn"]{border-color:#fcd34d;background:#fffbeb;color:#92400e}
.dm-toast-dot{
  width:8px;height:8px;border-radius:999px;margin-top:5px;flex-shrink:0;background:#E569B6;
}
.dm-toast[data-tone="warn"] .dm-toast-dot{background:#d97706}
.dm-pager nav{display:flex;flex-wrap:wrap;gap:4px;align-items:center}
.dm-pager span,.dm-pager a{
  display:inline-flex;align-items:center;justify-content:center;
  min-width:32px;height:32px;padding:0 10px;border-radius:8px;
  font-size:12px;font-weight:700;text-decoration:none;
  border:1px solid #e2e8f0;background:#fff;color:#0f172a;
}
.dm-pager [aria-current="page"] span,
.dm-pager span[aria-current="page"]{
  background:#E569B6;border-color:#E569B6;color:#fff;
}
.dm-pager a:hover{border-color:#E569B6;color:#E569B6}
@media (max-width:820px){
  .dm-steps{grid-template-columns:1fr 1fr!important}
  .dm-step{border-bottom:1px solid #eef2f7}
}
</style>
@endsection
