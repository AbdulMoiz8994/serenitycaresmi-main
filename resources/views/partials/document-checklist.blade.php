{{--
    Client document checklist — a simple, manual tick-off list. The items are
    configured in Admin Settings → Document Checklist; each client stores which
    ones are checked (clients.document_checklist). Click a box to check it off.
--}}
@php
    $checklistItems = \App\Support\DocumentChecklistItems::list();
    $checkedKeys = collect($client->document_checklist ?? []);
    $initialChecked = [];
    foreach ($checklistItems as $it) {
        $initialChecked[$it['key']] = $checkedKeys->contains($it['key']);
    }
    // Auto-detect: also check an item when the client already has a matching document on file.
    $__docBlobs = $client->documents->map(fn ($d) => strtolower(trim(($d->name ?? '').' '.($d->type ?? ''))))->all();
    $__autoKw = [
        'enrollment-application' => ['enroll', 'application', 'champs'],
        'prior-authorization-letter' => ['prior auth', 'authorization letter', 'pa letter', 'approval notice'],
        'ssn' => ['ssn', 'social security'],
        'physician-order-medical' => ['physician', 'medical need', 'medical_need', 'physician order', 'doctor order'],
        'plan-of-care-assessment' => ['plan of care', 'care plan', 'care_plan', 'assessment'],
        'insurance-mco-card' => ['insurance', 'mco', 'medicaid card', 'medicare card'],
        'id' => ['state id', 'identification', 'driver license', 'driver', 'passport'],
    ];
    foreach ($checklistItems as $__it) {
        $__k = $__it['key'];
        if (! empty($initialChecked[$__k])) {
            continue;
        }
        foreach (($__autoKw[$__k] ?? []) as $__needle) {
            if ($__needle === '') {
                continue;
            }
            foreach ($__docBlobs as $__blob) {
                if (str_contains($__blob, $__needle)) {
                    $initialChecked[$__k] = true;
                    continue 3;
                }
            }
        }
    }
$totalCount = count($checklistItems);
@endphp
@if($totalCount)
    <div class="rounded-2xl border border-[#e2e8f0] bg-white p-5 mb-4"
         x-data="docChecklist({ url: '{{ route('clients.document-checklist.toggle', $client->id) }}', csrf: '{{ csrf_token() }}', items: @js($initialChecked) })">
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-sm font-bold text-[#0f172a]">Document Checklist</h3>
            <span class="text-xs font-semibold" :class="doneCount === {{ $totalCount }} ? 'text-[#067647]' : 'text-[#94a3b8]'"><span x-text="doneCount"></span>/{{ $totalCount }} on file</span>
        </div>
        <div class="h-1.5 w-full rounded-full bg-[#eef2f7] overflow-hidden mb-4">
            <div class="h-full rounded-full transition-all" :class="doneCount === {{ $totalCount }} ? 'bg-[#12b76a]' : 'bg-[#E569B6]'" :style="`width: ${Math.round(doneCount / {{ $totalCount }} * 100)}%`"></div>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-2">
            @foreach($checklistItems as $item)
                <label class="flex items-center gap-2 text-[13px] cursor-pointer select-none">
                    <input type="checkbox" x-model="items['{{ $item['key'] }}']" @change="toggle('{{ $item['key'] }}')"
                        class="w-4 h-4 rounded-[5px] border-[#cbd5e1] text-[#12b76a] focus:ring-[#12b76a]/30 shrink-0">
                    <span class="font-medium" :class="items['{{ $item['key'] }}'] ? 'text-[#0f172a]' : 'text-[#94a3b8]'">{{ $item['label'] }}</span>
                </label>
            @endforeach
        </div>
    </div>

    @once
    @push('scripts')
    <script>
        function docChecklist(cfg) {
            return {
                items: cfg.items || {},
                get doneCount() { return Object.values(this.items).filter(Boolean).length; },
                toggle(key) {
                    fetch(cfg.url, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'Accept': 'application/json' },
                        body: JSON.stringify({ key: key, checked: this.items[key] ? 1 : 0 }),
                    }).catch(() => {});
                },
            };
        }
    </script>
    @endpush
    @endonce
@endif
