@props([
    'document',              // the Document model
    'current' => 'general',  // its current folder key
    'options' => [],         // [key => label]
])

{{-- Compact "Move to folder" control: a select that re-files the document on
     change. Only other folders trigger a submit (re-picking the current one is a
     no-op). Wired to documents.move. --}}
<form method="POST" action="{{ route('documents.move', $document->id) }}" class="inline-flex items-center"
      x-data="{ cur: @js($current) }">
    @csrf
    <select name="folder" title="Move this document to another folder"
        @change="if ($event.target.value && $event.target.value !== cur) { $el.form.submit(); } else { $event.target.value = cur; }"
        class="text-xs font-semibold text-[#475569] bg-white border border-[#d8e2f0] rounded-[7px] pl-2 pr-6 py-1 outline-none focus:border-[#E569B6] cursor-pointer hover:border-[#94a3b8] appearance-none">
        <option value="" disabled>Move to…</option>
        @foreach($options as $key => $label)
            <option value="{{ $key }}" @selected($key === $current)>{{ $label }}</option>
        @endforeach
    </select>
</form>
