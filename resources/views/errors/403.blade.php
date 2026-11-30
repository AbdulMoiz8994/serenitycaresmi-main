<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Access Denied | {{ config('app.name', 'Serenity Cares') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#F8F9FB] font-onest text-[#1e293b]">
    <div class="min-h-screen flex items-center justify-center px-6">
        <div class="w-full max-w-xl rounded-3xl border border-[#dbe7fb] bg-white p-10 text-center shadow-sm">
            <div class="mb-5 flex flex-col items-center gap-3">
                <img src="{{ asset('images/serenity-cares-logo.svg') }}" alt="Serenity Cares" class="h-14 w-14 rounded-full bg-white shadow-sm">
                <div class="text-[22px] font-black tracking-tight leading-none uppercase">
                    <span class="text-[#0f172a]">Serenity</span>
                    <span class="text-[#E569B6]"> Cares</span>
                </div>
            </div>
            <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#64748b]">Error 403</p>
            <h1 class="mt-2 text-3xl font-extrabold text-[#0f172a]">Access denied</h1>
            <p class="mt-3 text-sm text-[#64748b]">
                You do not have permission to view this page. Contact your administrator if you need access.
            </p>
            <a href="{{ url('/dashboard') }}"
               class="mt-7 inline-flex items-center justify-center rounded-[10px] bg-[#E569B6] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#C94A9A] transition-colors">
                Return to dashboard
            </a>
        </div>
    </div>
</body>
</html>
