{{-- Settings shell (Sep 30 2026): one page, one menu. Every section renders inside @section('settings_body'). --}}
@extends('layouts.app')

@section('content')
@php
    $vxMenu = \App\Support\SettingsMenu::groups();
    $vxCur = \App\Support\SettingsMenu::find(\App\Support\SettingsMenu::sectionFor(request())['key'] ?? ($settingsKey ?? null));
    $vxCurKey = $vxCur['key'] ?? null;
    $vxLocked = ! empty($vxCur['lock']);
    $vxCurUrl = url()->current();
@endphp
@include('pages.settings.partials.shell-styles')

<div class="st-wrap" x-data="{ q: '' }">
    <div class="st-head">
        <div>
            <h1>Settings</h1>
            <p>How the agency runs, in one place. Sections with a lock are Owner-only and ask for your authenticator code before saving.</p>
        </div>
        <div class="st-head-r" id="vxUnlockState" hidden>
            <span class="st-chip ok">Unlocked · <b id="vxUnlockLeft"></b> left</span>
            <form method="POST" action="{{ route('settings.lock') }}" data-no-review>@csrf<button class="st-btn sm" type="submit">Lock now</button></form>
        </div>
    </div>

    <div class="st-grid">
        <nav class="st-rail" aria-label="Settings sections">
            <input class="st-find" type="search" placeholder="Find a setting" x-model="q" aria-label="Find a setting">
            @foreach($vxMenu as $group => $items)
                <div class="st-g" x-show="!q || {{ \Illuminate\Support\Js::from(collect($items)->map(fn ($i) => mb_strtolower($i['label'].' '.$group.' '.($i['keywords'] ?? '')))->all()) }}.some(t => t.includes(q.toLowerCase()))">{{ $group }}</div>
                @foreach($items as $item)
                    <a href="{{ $item['url'] }}" class="st-item {{ $item['key'] === $vxCurKey ? 'on' : '' }}"
                       x-show="!q || {{ \Illuminate\Support\Js::from(mb_strtolower($item['label'].' '.$group.' '.($item['keywords'] ?? ''))) }}.includes(q.toLowerCase())">
                        <span>{{ $item['label'] }}</span>
                        @if(! empty($item['link']))
                            <svg class="st-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-label="Opens another page"><path d="M7 17 17 7M9 7h8v8"/></svg>
                        @elseif(! empty($item['lock']))
                            <svg class="st-ic" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-label="Locked"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>
                        @endif
                    </a>
                @endforeach
            @endforeach
        </nav>

        <section class="st-panel" data-settings-panel data-lock="{{ $vxLocked ? 1 : 0 }}" data-section="{{ $vxCur['label'] ?? 'Settings' }}">
            <div class="st-panel-top">
                <div class="st-crumb">{{ $vxCur['group'] ?? 'Settings' }} <span>›</span> <b>{{ $vxCur['label'] ?? ($title ?? '') }}</b></div>
                @if($vxLocked)
                    <span class="st-chip lock">Owner only · code to save</span>
                @else
                    <span class="st-chip">Review before save</span>
                @endif
            </div>
            @if(! empty($vxCur['tabs']))
                <div class="st-tabs" role="tablist">
                    @foreach($vxCur['tabs'] as $tab)
                        <a href="{{ $tab['url'] }}" class="{{ rtrim($tab['url'], '/') === rtrim($vxCurUrl, '/') ? 'on' : '' }}">{{ $tab['label'] }}@if(! empty($tab['external'])) ↗@endif</a>
                    @endforeach
                </div>
            @endif
            <div class="st-body">
                @yield('settings_body')
            </div>
        </section>
    </div>
</div>

@include('pages.settings.partials.secure-save')
@endsection
