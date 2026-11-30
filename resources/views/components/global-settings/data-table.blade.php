@props(['headers' => []])

<div class="overflow-x-auto min-w-0 -mx-1">
    <table class="w-full">
        <thead>
            <tr class="text-left text-[10px] font-black uppercase tracking-[0.12em] text-[#94a3b8] border-b border-slate-100 bg-slate-50/50">
                @foreach($headers as $header)
                    <th class="py-2.5 px-3 whitespace-nowrap">{{ $header }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody {{ $attributes }}>
            {{ $slot }}
        </tbody>
    </table>
</div>
