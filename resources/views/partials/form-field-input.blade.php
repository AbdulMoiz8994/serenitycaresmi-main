{{-- One template field on the Fill / Edit screens. Types: text (default), textarea, date, time, select (options), section. Sep 2026. --}}
@php
    $ft = $field['type'] ?? 'text';
    $fk = $field['key'] ?? '';
    $ro = ! empty($field['readonly']);
    $fcls = 'w-full rounded-lg border border-[#e2e8f0] px-3 py-2 text-[13px] bg-white';
@endphp
@if($ft === 'section')
    <div class="pt-3 mt-1 border-t border-[#eef2f6] first:border-t-0 first:pt-0">
        <div class="text-[13px] font-bold text-[#E569B6] uppercase tracking-wide">{{ $field['label'] ?? '' }}</div>
    </div>
@else
<div>
    <label class="block text-[12px] font-semibold text-[#64748b] mb-1">{{ $field['label'] ?? $fk }}</label>
    @if($ft === 'textarea')
        <textarea name="fields[{{ $fk }}]" x-model="fields['{{ $fk }}']" rows="3" class="{{ $fcls }}" {{ $ro ? 'readonly' : '' }}></textarea>
    @elseif($ft === 'select')
        <select name="fields[{{ $fk }}]" x-model="fields['{{ $fk }}']" class="{{ $fcls }}" {{ $ro ? 'disabled' : '' }}>
            <option value="">Select…</option>
            @foreach($field['options'] ?? [] as $opt)<option value="{{ $opt }}">{{ $opt }}</option>@endforeach
        </select>
    @elseif(in_array($ft, ['date', 'time'], true))
        <input type="{{ $ft }}" name="fields[{{ $fk }}]" x-model="fields['{{ $fk }}']" class="{{ $fcls }}" {{ $ro ? 'readonly' : '' }}>
    @else
        <input type="text" name="fields[{{ $fk }}]" x-model="fields['{{ $fk }}']" class="{{ $fcls }}" {{ $ro ? 'readonly' : '' }}>
    @endif
</div>
@endif
