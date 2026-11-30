@props(['pageTitle' => 'Page'])

{{-- Figma-aligned page header (replaces TailAdmin breadcrumb chrome) --}}
<div class="flex flex-wrap items-start justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-extrabold text-[#0F172A] tracking-tight leading-tight">
            {{ $pageTitle }}
        </h1>
        <nav class="mt-1" aria-label="Breadcrumb">
            <ol class="flex items-center gap-1.5 text-sm text-slate-400">
                <li>
                    <a class="hover:text-[#E569B6] transition-colors" href="{{ url('/dashboard') }}">Home</a>
                </li>
                <li aria-hidden="true" class="text-slate-300">/</li>
                <li class="font-medium text-slate-500">{{ $pageTitle }}</li>
            </ol>
        </nav>
    </div>
    {{ $slot }}
</div>
