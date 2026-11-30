{{-- read-only key/value (prototype .f style): $label, $value --}}
<div>
    <div class="text-[10px] font-bold uppercase tracking-wider text-[#849790]">{{ $label }}</div>
    <div class="text-[13px] font-medium text-[#122420] mt-1">{{ $value !== null && $value !== '' ? $value : '' }}</div>
</div>
