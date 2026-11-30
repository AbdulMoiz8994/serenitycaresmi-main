@props([
    'title' => null,
    'action' => null,        // form action; null = interactive-only (not persisted yet)
    'method' => 'POST', // caregivers.update is a POST
    'section' => null,        // unique id; re-opens this panel after a validation error
    'tab' => 'personal',  // tab to return to after a save
    'editLabel' => 'Edit',
    'enctype' => null,
    'kv' => false,        // set to 'multipart/form-data' when the panel uploads files
])

@php
    // Serenity Cares v3: icon tile per card, picked from the title.
    $vxT = strtolower((string) $title);
    $vxIc = match (true) {
        str_contains($vxT, 'champs') || str_contains($vxT, 'provider') || str_contains($vxT, 'eligib') => ['g', '<path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/>'],
        str_contains($vxT, 'employ') => ['g', '<rect x="4" y="3.5" width="16" height="17" rx="2.5"/><circle cx="12" cy="9.5" r="2.4"/><path d="M8 16.5c.6-2 2-3 4-3s3.4 1 4 3"/>'],
        str_contains($vxT, 'pay') => ['g', '<rect x="3" y="6" width="18" height="12" rx="2.5"/><path d="M3 10h18"/>'],
        str_contains($vxT, 'onboarding') || str_contains($vxT, 'application') => ['', '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>'],
        str_contains($vxT, 'note') => ['a', '<path d="M5 3h10l4 4v14H5z"/><path d="M9 12h6M9 16h4"/>'],
        str_contains($vxT, 'personal') => ['', '<circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4 4-6 8-6s7.2 2 8 6"/>'],
        str_contains($vxT, 'physician') || str_contains($vxT, 'medical') => ['', '<path d="M6 3v6a4 4 0 008 0V3"/><path d="M10 13v2a5 5 0 0010 0v-2"/><circle cx="20" cy="11" r="2"/>'],
        str_contains($vxT, 'eligib') || str_contains($vxT, 'insurance') || str_contains($vxT, 'coverage') => ['g', '<path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6z"/><path d="M9 12l2 2 4-4"/>'],
        str_contains($vxT, 'emergency') || str_contains($vxT, 'contact') => ['a', '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/>'],
        str_contains($vxT, 'referral') => ['', '<path d="M3 13l3-8h12l3 8v6H3z"/><path d="M3 13h5l1 3h6l1-3h5"/>'],
        str_contains($vxT, 'service') => ['a', '<path d="M12 20s-7-4.4-7-10a4 4 0 017-2.6A4 4 0 0119 10c0 5.6-7 10-7 10z"/>'],
        str_contains($vxT, 'household') || str_contains($vxT, 'live-in') || str_contains($vxT, 'exemption') => ['g', '<path d="M3 11l9-7 9 7v9H3z"/><path d="M9 20v-6h6v6"/>'],
        str_contains($vxT, 'caregiver') => ['', '<circle cx="9" cy="8" r="3.2"/><path d="M3.5 20c.5-3.4 3-5 5.5-5s5 1.6 5.5 5"/><path d="M17 6.5a3 3 0 010 5.6"/>'],
        str_contains($vxT, 'author') || str_contains($vxT, 'program') => ['', '<path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6z"/>'],
        default => ['', '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v4h4"/>'],
    };
@endphp
@php
    $pid = 'ep_'.\Illuminate\Support\Str::random(8);
    // Re-open this panel automatically if its save bounced back with errors.
    $openOnError = ($section !== null && old('section') === $section && $errors->any()) ? 'true' : 'false';
@endphp

<div x-data="{ editing: {{ $openOnError }}, panelId: '{{ $pid }}', dirty: false }" data-section="{{ $section }}" :class="editing && 'is-editing'"
     {{ $attributes->merge(['class' => 'vp vxp'.($kv?' cl-kv':''), 'style' => 'background:#fff;border:1px solid var(--line);border-radius:18px;box-shadow:var(--shadow);padding:15px 18px 18px']) }}>
    <form
        @if($action) method="POST" action="{{ $action }}" @if($enctype) enctype="{{ $enctype }}" @endif @submit="dirty = false" @else @submit.prevent="editing = false; dirty = false; window.dispatchEvent(new CustomEvent('cl-commit-' + panelId))" @endif
        @input="if (editing) dirty = true" @change="if (editing) dirty = true"
        x-bind:data-dirty="editing && dirty ? 'true' : 'false'"
        x-ref="form">
        @if($action)
            @csrf
            @method($method)
            <input type="hidden" name="section" value="{{ $section }}">
            <input type="hidden" name="tab" value="{{ $tab }}">
        @endif

        {{-- Header --}}
        <div class="flex items-center justify-between mb-4 vxp-h">
            <span class="vxp-ic {{ $vxIc[0] ? 'vxp-ic-'.$vxIc[0] : '' }}" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">{!! $vxIc[1] !!}</svg></span>
            <h3 class="text-base font-bold text-[#0f172a] leading-tight vxp-t">{{ $title }}</h3>

            <button type="button" x-show="!editing" @click="editing = true; dirty = false"
                class="vxp-edit inline-flex items-center gap-1 text-sm font-semibold text-[#E569B6] hover:text-[#C94A9A] transition-colors">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                {{ $editLabel }}
            </button>

            <span x-show="editing" x-cloak class="vxp-editing inline-flex items-center gap-1 text-sm font-semibold text-[#E569B6]">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                Editing
            </span>
        </div>

        {{-- Fields --}}
        <div class="vxp-body">{{ $slot }}</div>

        {{-- Footer --}}
        <div x-show="editing" x-cloak class="vxp-foot flex items-center justify-end gap-2.5 mt-5 pt-4 border-t border-card-border">
            <button type="button"
                @click="editing = false; dirty = false; window.dispatchEvent(new CustomEvent('cl-cancel-' + panelId))"
                class="vx-btn vxp-cancel inline-flex items-center justify-center font-semibold rounded-[9px] text-sm px-4 py-2 bg-white text-[#475569] border border-[#d8e2f0] hover:border-[#94a3b8] hover:text-[#1e293b] transition-all">
                Cancel
            </button>
            <button type="submit"
                class="vx-btn vx-pri vxp-save inline-flex items-center justify-center font-semibold rounded-[9px] text-sm px-4 py-2 bg-[#E569B6] text-white border border-[#E569B6] hover:bg-[#C94A9A] shadow-[0_2px_8px_rgba(229,105,182,0.25)] transition-all">
                Save
            </button>
        </div>
    </form>
</div>