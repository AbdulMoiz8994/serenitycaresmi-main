<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Serenity Cares' }} | Serenity Cares</title>
    @include('partials.favicon')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Onest:wght@400..800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg: #F8F9FB;
            --tx: #0F172A;
            --mu: #475569;
            --fa: #64748b;
            --gl: #FDF5FA;
            --glb: rgba(229,105,182,0.08);
            --line: #e5e7eb;
            --g2: #6ECED9;
            --ico: #E569B6;
            --icoBg: #FCE8F5;
            --chipTx: #C94A9A;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: Onest, system-ui, sans-serif;
            -webkit-font-smoothing: antialiased;
            background: var(--bg);
            color: var(--tx);
        }
        a { color: inherit; text-decoration: none; }
        .mono { font-family: 'JetBrains Mono', ui-monospace, monospace; }
        .hero-bg {
            position: absolute;
            inset: 0 0 auto 0;
            height: 520px;
            pointer-events: none;
            background: radial-gradient(46% 60% at 100% 0%, rgba(229,105,182,0.28), rgba(229,105,182,0) 72%), radial-gradient(34% 50% at 0% 0%, rgba(110,206,217,0.18), rgba(110,206,217,0) 70%);
        }
        .hdr {
            position: relative;
            z-index: 5;
            max-width: 1320px;
            margin: 0 auto;
            padding: 0 48px;
            height: 92px;
            display: flex;
            align-items: center;
            gap: 24px;
        }
        .hdr-side { width: 240px; display: flex; align-items: center; }
        .navl {
            display: flex;
            gap: 2px;
            padding: 5px;
            border-radius: 12px;
            font-size: 15.5px;
            font-weight: 500;
            background: linear-gradient(180deg, rgba(255,255,255,.85), rgba(255,255,255,.55));
            box-shadow: inset 0 1px 0 #ffffff, 0 0 0 1px rgba(15,23,42,.06), 0 12px 30px -16px rgba(15,23,42,.3);
            backdrop-filter: blur(14px);
        }
        .navl a { padding: 10px 16px; border-radius: 9px; color: #475569; transition: color .2s, background .25s, box-shadow .25s; }
        .navl a:hover, .navl a.on {
            color: #0F172A;
            background: linear-gradient(180deg, #FFFFFF 0%, #FDF5FA 100%);
            box-shadow: inset 0 1px 0 #ffffff, 0 0 0 1px rgba(15,23,42,.06), 0 6px 14px -6px rgba(15,23,42,.28);
        }
        .btn-ink {
            display: inline-flex;
            align-items: center;
            font-weight: 600;
            font-size: 15px;
            border-radius: 10px;
            padding: 12px 18px;
            white-space: nowrap;
            color: #ffffff;
            background: linear-gradient(180deg, #0F172A 0%, #1e293b 100%);
            box-shadow: inset 0 1px 0 rgba(255,255,255,.18), 0 14px 28px -14px rgba(15,23,42,.7);
            transition: transform .25s cubic-bezier(.2,.8,.2,1), background .25s;
        }
        .btn-ink:hover { transform: translateY(-2px); background: linear-gradient(180deg, #C94A9A 0%, #1e293b 100%); }
        .wrap {
            position: relative;
            max-width: 900px;
            margin: 0 auto;
            padding: 40px 32px 112px;
        }
        .panel {
            border-radius: 20px;
            padding: 56px 52px;
            background: #ffffff;
            box-shadow: inset 0 1px 0 #ffffff, 0 0 0 1px #e5e7eb, 0 24px 48px -30px rgba(15,23,42,0.35);
        }
        h1 {
            margin: 0;
            font-size: 48px;
            font-weight: 700;
            letter-spacing: -0.04em;
            line-height: 1.05;
            color: var(--tx);
        }
        .meta {
            margin-top: 14px;
            font-size: 14px;
            color: var(--fa);
        }
        .legal {
            margin-top: 40px;
            font-size: 16.5px;
            line-height: 1.7;
            color: var(--mu);
        }
        .legal h2 {
            margin: 44px 0 14px;
            font-size: 23px;
            font-weight: 700;
            letter-spacing: -0.025em;
            color: var(--tx);
            line-height: 1.3;
        }
        .legal h2:first-child { margin-top: 0; }
        .legal p { margin: 0 0 14px; }
        .legal ul {
            margin: 0 0 14px;
            padding-left: 1.25em;
        }
        .legal li { margin-bottom: 8px; }
        .legal table {
            width: 100%;
            border-collapse: collapse;
            margin: 0 0 18px;
            font-size: 15px;
        }
        .legal th, .legal td {
            text-align: left;
            vertical-align: top;
            padding: 12px 14px;
            border: 1px solid var(--line);
        }
        .legal th {
            background: var(--icoBg);
            color: var(--chipTx);
            font-weight: 600;
            font-size: 13px;
            letter-spacing: 0.03em;
        }
        .legal strong { color: var(--tx); font-weight: 600; }
        .legal a { color: var(--ico); text-decoration: underline; text-underline-offset: 3px; }
        .legal a:hover { color: #E569B6; }
        .ft {
            position: relative;
            background: #0F172A;
            color: #94a3b8;
            padding: 64px 48px 48px;
        }
        .ft::before {
            content: "";
            position: absolute;
            left: 0;
            right: 0;
            top: 0;
            height: 1px;
            background: linear-gradient(90deg, rgba(229,105,182,0), rgba(229,105,182,.35), rgba(229,105,182,0));
        }
        .ft a { color: #94a3b8; transition: color .2s; }
        .ft a:hover { color: #ffffff; }
        @media (max-width: 760px) {
            .hdr { padding: 0 18px; height: 70px; }
            .hdr img { height: 30px !important; }
            .navl, .hide-m { display: none !important; }
            .hdr-side { width: auto; }
            .wrap { padding: 16px 18px 72px; }
            .panel { padding: 32px 22px; }
            h1 { font-size: 34px; }
            .legal { font-size: 15.5px; }
            .legal table { display: block; overflow-x: auto; }
            .ft { padding: 48px 18px 40px; }
        }
    </style>
</head>
<body>
<div style="position: relative; overflow: hidden">
    <div class="hero-bg" aria-hidden="true"></div>

    <header class="hdr">
        <a class="hdr-side" href="{{ route('home') }}" aria-label="Serenity Cares home" style="display:flex;align-items:center;gap:10px">
            <img src="{{ asset('images/serenity-cares-logo.svg') }}" alt="Serenity Cares" style="height: 40px; width: 40px; border-radius: 9999px; display: block; background: #fff; box-shadow: 0 2px 8px rgba(15,23,42,.08)">
            <span style="font-size:12px;letter-spacing:.12em;text-transform:uppercase;line-height:1.2"><span style="color:#0F172A;font-weight:900;display:block">Serenity</span><span style="color:#E569B6;font-weight:700">Cares</span></span>
        </a>
        <div style="flex-grow: 1; display: flex; justify-content: center">
            <nav class="navl" aria-label="Main">
                <a href="{{ route('home') }}">Home</a>
                <a href="{{ route('privacy') }}" @class(['on' => request()->routeIs('privacy')])>Privacy Policy</a>
                <a href="{{ route('terms') }}" @class(['on' => request()->routeIs('terms')])>Terms</a>
            </nav>
        </div>
        <div class="hdr-side" style="justify-content: flex-end; gap: 6px; margin-left: auto">
            <a class="hide-m" href="{{ route('signin') }}" style="font-size: 15.5px; font-weight: 500; padding: 10px 14px">Log in</a>
            <a class="btn-ink" href="{{ route('home') }}#demo">Book a demo</a>
        </div>
    </header>

    <main class="wrap">
        <article class="panel">
            @yield('content')
        </article>
    </main>
</div>

<footer class="ft">
    <div style="max-width: 1220px; margin: 0 auto; display: flex; justify-content: space-between; align-items: flex-start; gap: 40px; flex-wrap: wrap">
        <div style="display: flex; flex-direction: column; gap: 16px">
            <img src="{{ asset('images/serenity-cares-logo.svg') }}" alt="Serenity Cares" style="height: 40px; width: 40px; border-radius: 9999px; align-self: flex-start; background:#fff">
            <div style="font-size: 15px; line-height: 1.6; max-width: 320px">Home Help with Heart — Michigan care administration.</div>
        </div>
        <div style="display: flex; flex-direction: column; gap: 12px; font-size: 15px">
            <span class="mono" style="font-size: 12px; letter-spacing: 0.06em; color: #64748b">LEGAL</span>
            <a href="{{ route('privacy') }}">Privacy Policy</a>
            <a href="{{ route('terms') }}">Terms and Conditions</a>
        </div>
    </div>
    <div style="max-width: 1220px; margin: 48px auto 0; padding-top: 24px; border-top: 1px solid rgba(255,255,255,0.1); display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap; font-size: 13.5px; color: #64748b">
        <span>&copy; {{ date('Y') }} Serenity Cares. All rights reserved.</span>
        <span>Southfield, Michigan</span>
    </div>
</footer>
</body>
</html>
