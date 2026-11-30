@props([
    'label' => '',
    'name' => null,          // input name; omit for interactive-only (not persisted yet)
    'value' => null,         // current value (also used as the read display)
    'type' => 'text',        // text | email | tel | number | date | textarea | select
    'options' => [],         // select options: [value => label] or [label, label, ...]
    'selected' => null,      // selected option value (defaults to $value)
    'placeholder' => '',
    'muted' => false,
    'dropdown' => false,     // shows the "⌄ dropdown" hint + chevron (per Figma)
    'required' => false,
    'col' => 1,
    'editOnly' => false,              // 1 | 2  (column span inside a 2-col grid)
    'rows' => 3,
    'display' => null,       // static read-only display (e.g. masked SSN); disables live text
    'hint' => null,
    'hideEmpty' => false, // Serenity Cares v3: hide the row in view mode when blank (still editable)          // small helper line under a locked (name-less) field
])

@php
    // Value bound to the input — keeps the user's entry across validation errors.
    $bound = $name ? old($name, $value) : $value;
    $selectedVal = $name ? old($name, $selected ?? $value) : ($selected ?? $value);

    // Phone fields render as (xxx) xxx-xxxx in BOTH the read display and the edit
    // input. Normalise whatever is stored (raw digits or an already-formatted
    // string, with or without a leading US "1") so the friendly format shows even
    // for older records; live typing is kept formatted by window.formatPhone below.
    if ($type === 'tel' && filled($bound)) {
        $telDigits = preg_replace('/\D/', '', (string) $bound);
        if (strlen($telDigits) === 11 && str_starts_with($telDigits, '1')) {
            $telDigits = substr($telDigits, 1);
        }
        if (strlen($telDigits) === 10) {
            $bound = '('.substr($telDigits, 0, 3).') '.substr($telDigits, 3, 3).'-'.substr($telDigits, 6);
        }
    }

    // Normalise select options to an associative [value => label] map.
    // A plain list (['A','B']) uses each label as its own value; an associative
    // map ([3 => 'MICH', 5 => 'DHS']) keeps its keys as the option values — even
    // when those keys are numeric ids, so `selected` (an id) matches correctly.
    $optsAssoc = [];
    $optsIsList = array_is_list($options);
    foreach ($options as $k => $v) {
        $optsAssoc[$optsIsList ? $v : $k] = $v;
    }

    $hasError = $name && $errors->has($name);
    $inputBase = 'w-full px-3.5 py-2.5 rounded-[9px] border bg-white text-sm font-medium text-[#0f172a] outline-none transition focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 placeholder-[#94a3b8] '
        . ($hasError ? 'border-[#fda29b]' : 'border-card-border');

    // x-data for the field. Built with Js::from so it is valid, attribute-safe JS
    // (note: the @js Blade directive does not run inside a @php block).
    $valInit = (string) ($type === 'select' ? ($selectedVal ?? '') : ($bound ?? ''));
    $xdata = ['val' => $valInit, 'orig' => ''];
    if ($type === 'select') {
        $xdata['labels'] = $optsAssoc ?: new \stdClass;
    }

    // Cancel reverts to the original value; an interactive 'save' commits it.
    // Both are scoped to the parent edit-panel via its `panelId`.
    $fieldInit = "orig = val;"
        . " if (typeof panelId !== 'undefined') {"
        . "   window.addEventListener('cl-cancel-' + panelId, () => { val = orig });"
        . "   window.addEventListener('cl-commit-' + panelId, () => { orig = val });"
        . " }";
@endphp

<div @if($editOnly) x-show="editing" x-cloak @elseif($hideEmpty) x-show="editing || (val !== '' && val !== null)" @endif x-data="{{ \Illuminate\Support\Js::from($xdata) }}" x-init="{!! $fieldInit !!}" @class(['col-span-2' => $col == 2, 'vxf' => true, 'vxf-block' => $type === 'textarea'])>
    <div class="flex items-center justify-between mb-1.5">
        <span class="vxf-l text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">{{ $label }}@if($required)<span class="text-[#ef4444]"> *</span>@endif</span>
        @if($dropdown)
            <span class="text-xs font-semibold text-[#94a3b8] inline-flex items-center gap-0.5 normal-case tracking-normal">
                <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>dropdown
            </span>
        @endif
    </div>

    {{-- Read-only display --}}
    <div x-show="!editing"
         class="vxf-v px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium break-words [overflow-wrap:anywhere] whitespace-pre-line {{ ($muted && $display !== null) ? 'text-[#94a3b8]' : '' }}"
        @if($display === null) :class="(val === '' || val === null) ? 'text-[#94a3b8]' : 'text-[#0f172a]'" @endif>
        @if($display !== null)
            {{ $display === '' ? '—' : $display }}
        @elseif($type === 'select')
            <span x-text="(labels[val] ?? val) || '—'"></span>
        @else
            <span x-text="val || '—'"></span>
        @endif
    </div>

    {{-- Edit control --}}
    <div x-show="editing" x-cloak>
        @if($name === null)
            {{-- Display-only field: no name = never persisted, so it stays locked even in edit mode. --}}
            <div class="px-3.5 py-2.5 rounded-[9px] border border-dashed border-card-border bg-[#f8fafc] text-sm font-medium text-[#64748b] flex items-center justify-between gap-2 cursor-not-allowed select-none">
                <span class="break-words [overflow-wrap:anywhere] min-w-0">
                    @if($display !== null){{ $display === '' ? '—' : $display }}@elseif($type === 'select')<span x-text="(labels[val] ?? val) || '—'"></span>@else<span x-text="val || '—'"></span>@endif
                </span>
                <svg class="w-3.5 h-3.5 text-[#94a3b8] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
            </div>
            @if($hint)<p class="mt-1 text-xs text-[#94a3b8]">{{ $hint }}</p>@endif
        @elseif($type === 'textarea')
            <textarea
                x-model="val"
                @if($name) name="{{ $name }}" @endif
                rows="{{ $rows }}"
                placeholder="{{ $placeholder }}"
                @if($required) required @endif
                class="{{ $inputBase }}"></textarea>
        @elseif($type === 'select')
            <div class="relative">
                <select
                    x-model="val"
                    @if($name) name="{{ $name }}" @endif
                    @if($required) required @endif
                    class="{{ $inputBase }} appearance-none pr-9 cursor-pointer">
                    @if($placeholder)<option value="">{{ $placeholder }}</option>@endif
                    @foreach($optsAssoc as $val => $lbl)
                        <option value="{{ $val }}">{{ $lbl }}</option>
                    @endforeach
                </select>
                <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
            </div>
        @else
            <input
                type="{{ $type }}"
                x-model="val"
                @if($name) name="{{ $name }}" @endif
                placeholder="{{ $placeholder }}"
                @if($required) required @endif
                @if($type === 'tel') @input="window.formatPhone($event.target)" inputmode="tel" @endif
                {{ $attributes }}
                class="{{ $inputBase }}">
        @endif

        @if($name)
            @error($name)
                <p class="mt-1 text-xs font-medium text-[#d92d20]">{{ $message }}</p>
            @enderror
        @endif
    </div>
</div>
