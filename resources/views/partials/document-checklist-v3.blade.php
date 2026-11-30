{{--
    Serenity Cares v3 — Required documents (Documents tab).
    An item counts as ON FILE when the client has a matching document (read from
    the document's name / filename / type, or its folder for the PA letter), or
    when staff ticked it manually ("Mark on file", stored in
    clients.document_checklist via clients.document-checklist.toggle).
    Items come from Admin Settings → Document Checklist (DocumentChecklistItems).
--}}
@php
    $vxItems = \App\Support\DocumentChecklistItems::list();
    $vxChecked = collect($client->document_checklist ?? []);
    $vxSvc = app(\App\Services\ClientDocumentsExportService::class);
    $vxLabels = \App\Services\ClientDocumentsExportService::FOLDER_LABELS;
    $vxDocs = $client->documents->sortByDesc('created_at')->values();
    $vxClientName = trim($client->first_name.' '.$client->last_name);

    // Words that identify each default checklist item in a document's name/type.
    $vxKw = [
        'enrollment-application'     => ['enroll', 'application', 'champs', 'dhs-390', 'dhs 390', 'client application'],
        'physician-order-medical'    => ['physician', 'medical need', 'medical_need', 'doctor order', 'msa-4676', 'msa 4676', 'medical needs'],
        'insurance-mco-card'         => ['insurance', 'mco', 'medicaid card', 'medicare card', 'member card', 'health card'],
        'prior-authorization-letter' => ['prior auth', 'authorization letter', 'pa letter', 'approval notice', 'dhs-1210', 'dhs 1210'],
        'time-and-task-sheet'        => ['time and task', 'time & task', 'task sheet', 'time and taks', 'time task'],
        'plan-of-care-assessment'    => ['plan of care', 'care plan', 'care_plan', 'assessment'],
        'id'                         => ['state id', 'photo id', 'identification', 'driver', 'passport', 'client id'],
        'ssn'                        => ['ssn', 'social security', 'ss card'],
    ];
    // A document filed in this folder counts for the item.
    $vxFolderIs = [
        'prior-authorization-letter' => 'authorizations',
        'time-and-task-sheet' => 'authorizations',
        'enrollment-application' => 'intake',
        'insurance-mco-card' => 'intake',
        'id' => 'intake',
        'ssn' => 'intake',
        'physician-order-medical' => 'eligibility',
    ];
    // Folder an upload for the item is suggested into.
    $vxTarget = [
        'enrollment-application' => 'intake', 'physician-order-medical' => 'eligibility',
        'insurance-mco-card' => 'intake', 'prior-authorization-letter' => 'authorizations',
        'time-and-task-sheet' => 'authorizations',
        'plan-of-care-assessment' => 'eligibility', 'id' => 'intake', 'ssn' => 'intake',
    ];

    $vxReq = [];
    foreach ($vxItems as $it) {
        $k = $it['key'];
        $words = $vxKw[$k] ?? [];
        $label = strtolower($it['label']);
        $matches = $vxDocs->filter(function ($d) use ($k, $words, $label, $vxFolderIs, $vxSvc) {
            if (! empty($d->archived_at)) {
                return false;
            }
            $blob = strtolower(trim(($d->name ?? '').' '.($d->original_filename ?? '').' '.($d->type ?? '')));
            $folder = $vxSvc->folderFor($d);
            // Folder match alone is enough when the file was filed into the
            // checklist item's target folder (e.g. ID uploaded to Intake).
            if (isset($vxFolderIs[$k]) && $folder === $vxFolderIs[$k]) {
                // Shared folders (intake: ID/SSN/insurance; authorizations: PA + Time & Task)
                // need a name hint so one upload does not clear every item.
                // Medical Needs in Eligibility is unique enough for folder-alone.
                if ($k === 'physician-order-medical') {
                    return true;
                }
            }
            if ($blob === '') {
                return false;
            }
            if ($k === 'id' && preg_match('/\bid\b/', $blob)) {
                return true;
            }
            foreach ($words as $w) {
                if ($w !== '' && str_contains($blob, $w)) {
                    return true;
                }
            }
            // Custom checklist items: match on the full label.
            return empty($words) && strlen($label) >= 4 && str_contains($blob, $label);
        })->values();

        $vxReq[] = [
            'key' => $k,
            'label' => $it['label'],
            'docs' => $matches,
            'folder' => $vxLabels[$vxTarget[$k] ?? 'general'] ?? 'General',
        ];
    }
    $vxTotal = count($vxReq);
    $vxHas = collect($vxReq)->mapWithKeys(fn ($r) => [$r['key'] => $r['docs']->isNotEmpty()])->all();
    $vxManual = collect($vxReq)->mapWithKeys(fn ($r) => [$r['key'] => $vxChecked->contains($r['key'])])->all();
    $vxIcoOk = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
    $vxIcoMiss = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5h.01"/></svg>';
    $vxIcoUp = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5M5 20h14"/></svg>';
@endphp

@if($vxTotal)
<div class="vx-rq-card"
     x-data="vxReqList({ url: '{{ route('clients.document-checklist.toggle', $client->id) }}', csrf: '{{ csrf_token() }}', has: @js($vxHas), manual: @js($vxManual) })">
    <div class="vx-rq-h">
        <span class="vxp-ic vxp-ic-a"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 11h6M9 15h4"/></svg></span>
        <h3 class="vx-rq-t">Required documents</h3>
        <div class="vx-fchips vx-rq-f">
            <button type="button" :class="f === 'all' && 'is-on'" @click="f = 'all'">All</button>
            <button type="button" :class="f === 'missing' && 'is-on'" @click="f = 'missing'">Missing <span x-text="total - doneCount"></span></button>
            <button type="button" :class="f === 'have' && 'is-on'" @click="f = 'have'">On file <span x-text="doneCount"></span></button>
        </div>
        <span class="vx-ring" :class="doneCount === total && 'is-done'" :style="`--p:${Math.round(doneCount / total * 100)}`"><b x-text="doneCount + '/' + total"></b></span>
    </div>

    <div class="vx-rq-list">
        @foreach($vxReq as $r)
            @php $k = $r['key']; @endphp
            <div class="vx-rq-item" x-data="{ v: false }" x-show="show(@js($k))">
                @if($r['docs']->isNotEmpty())
                    @php $d0 = $r['docs']->first(); $dn = $d0->name ?: ($d0->original_filename ?: basename($d0->path)); @endphp
                    <div class="vx-rq-row is-ok">
                        <span class="vx-rq-l"><i class="vx-rq-si">{!! $vxIcoOk !!}</i><span><b>{{ $r['label'] }}</b><small>On file · {{ $d0->created_at?->format('M j, Y') ?? '—' }}</small></span></span>
                        <span class="vx-rq-v">
                            <span class="vx-rq-fn" title="{{ $dn }}">{{ $dn }}</span>
                            @if($r['docs']->count() > 1)
                                <button type="button" class="vx-vtag" @click="v = !v">{{ $r['docs']->count() }} versions</button>
                            @endif
                            <a href="{{ route('documents.download', $d0->id) }}" target="_blank" class="vx-rq-lk">View</a>
                            <form method="POST" action="{{ route('documents.archive', $d0->id) }}" class="inline"
                                  @submit.prevent="$store.dialog.confirmSubmit($el, {
                                      title: 'Archive this file?',
                                      message: 'You can restore it from Archived under Files.',
                                      confirmLabel: 'Archive',
                                      variant: 'warning',
                                  })">
                                @csrf
                                <button type="submit" class="vx-rq-lk" style="color:#b54708">Remove</button>
                            </form>
                        </span>
                    </div>
                    @if($r['docs']->count() > 1)
                        <div class="vx-rq-vers" x-show="v" x-cloak>
                            @foreach($r['docs']->slice(1) as $od)
                                <div>
                                    <span>{{ $od->name ?: ($od->original_filename ?: basename($od->path)) }} · {{ $od->created_at?->format('M j, Y') ?? '—' }}</span>
                                    <a href="{{ route('documents.download', $od->id) }}" target="_blank" class="vx-rq-lk">View</a>
                                    <form method="POST" action="{{ route('documents.archive', $od->id) }}" class="inline"
                                          @submit.prevent="$store.dialog.confirmSubmit($el, {
                                              title: 'Archive this file?',
                                              message: 'You can restore it from Archived under Files.',
                                              confirmLabel: 'Archive',
                                              variant: 'warning',
                                          })">
                                        @csrf
                                        <button type="submit" class="vx-rq-lk" style="color:#b54708">Remove</button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    @endif
                @else
                    <div class="vx-rq-row is-ok" x-show="manual[@js($k)]" x-cloak>
                        <span class="vx-rq-l"><i class="vx-rq-si">{!! $vxIcoOk !!}</i><span><b>{{ $r['label'] }}</b><small>Marked on file (paper copy)</small></span></span>
                        <span class="vx-rq-v">
                            <button type="button" class="vx-rq-lk" @click="setManual(@js($k), false)">Undo</button>
                            <button type="button" class="vx-btn vx-pri vx-xs" @click="$dispatch('open-scan', { name: @js($r['label'].' — '.$vxClientName), folder: @js($r['folder']) })">Upload scan</button>
                        </span>
                    </div>
                    <div class="vx-rq-row is-miss" x-show="!manual[@js($k)]">
                        <span class="vx-rq-l"><i class="vx-rq-si">{!! $vxIcoMiss !!}</i><span><b>{{ $r['label'] }}</b><small>Goes to {{ $r['folder'] }}</small></span></span>
                        <span class="vx-rq-v">
                            <span class="vx-pill vx-t-amber">Missing</span>
                            <button type="button" class="vx-rq-lk" @click="setManual(@js($k), true)">Mark on file</button>
                            <button type="button" class="vx-btn vx-pri vx-xs" @click="$dispatch('open-scan', { name: @js($r['label'].' — '.$vxClientName), folder: @js($r['folder']) })">{!! $vxIcoUp !!} Upload</button>
                        </span>
                    </div>
                @endif
            </div>
        @endforeach
        <div class="vx-empty2" x-show="visibleCount === 0" x-cloak>Nothing here for this filter.</div>
    </div>
</div>

@once
@push('scripts')
<script>
function vxReqList(cfg) {
    return {
        f: 'all',
        has: cfg.has || {},
        manual: cfg.manual || {},
        get total() { return Object.keys(this.has).length; },
        done(k) { return !!(this.has[k] || this.manual[k]); },
        get doneCount() { return Object.keys(this.has).filter(k => this.done(k)).length; },
        get visibleCount() { return Object.keys(this.has).filter(k => this.show(k)).length; },
        show(k) { return this.f === 'all' || (this.f === 'missing' && !this.done(k)) || (this.f === 'have' && this.done(k)); },
        setManual(k, v) {
            this.manual[k] = v;
            fetch(cfg.url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'Accept': 'application/json' },
                body: JSON.stringify({ key: k, checked: v ? 1 : 0 }),
            }).catch(() => {});
        },
    };
}
</script>
@endpush
@endonce
@endif