@extends('layouts.app')

@section('content')
@include('pages.settings.partials.shell-styles')
<div class="st-wrap" style="max-width:980px">
    <div class="st-head">
        <div>
            <h1>Notifications</h1>
            <p>Approvals waiting on you, your messages and, for the Owner, system notices. Everything here follows your permissions.</p>
        </div>
        <div class="st-head-r">
            <a href="{{ route('profile') }}#notices" class="st-btn sm" style="text-decoration:none">What reaches me</a>
            <form method="POST" action="{{ route('bell.read-all') }}">@csrf<button class="st-btn sm pri" type="submit">Mark all read</button></form>
        </div>
    </div>
    @include('pages.settings.partials.flash')
    <div class="st-panel">
        <div class="st-tabs">
            @php $unreadIn = fn ($c) => count(array_filter($all, fn ($i) => ! $i['read'] && ($c === null || $i['cat'] === $c))); @endphp
            <a href="{{ route('notifications.page') }}" class="{{ $cat === null ? 'on' : '' }}">All @if($unreadIn(null)) · {{ $unreadIn(null) }} @endif</a>
            @foreach(\App\Services\BellService::CATS as $c)
                <a href="{{ route('notifications.page', ['cat' => $c]) }}" class="{{ $cat === $c ? 'on' : '' }}">{{ $c }} @if($unreadIn($c)) · {{ $unreadIn($c) }} @endif</a>
            @endforeach
        </div>
        <div id="vxNotifList">
            @forelse($items as $i)
                <a href="{{ $i['url'] }}" data-key="{{ $i['key'] }}" style="display:flex;gap:12px;padding:12px 4px;border-bottom:1px solid #F8F9FB;text-decoration:none;color:#0F172A">
                    <span style="margin-top:6px;width:8px;height:8px;border-radius:50%;flex:none;background:{{ $i['read'] ? 'transparent' : ($i['urgent'] ? '#a8321f' : '#6ECED9') }}"></span>
                    <span style="flex:1;min-width:0">
                        <span style="display:block;font-weight:{{ $i['read'] ? 600 : 800 }};color:{{ $i['read'] ? '#5f716d' : '#0F172A' }}">{{ $i['title'] }}</span>
                        <span style="display:block;color:#7b8b87;font-size:13px">{{ $i['sub'] }}</span>
                    </span>
                    <span class="st-chip" style="align-self:flex-start">{{ $i['cat'] }}</span>
                    <span style="color:#9aa8a4;font-size:12px;white-space:nowrap;align-self:flex-start;min-width:90px;text-align:right">{{ $i['at'] ? \Illuminate\Support\Carbon::parse($i['at'])->format('M j · g:i a') : '' }}</span>
                </a>
            @empty
                <p style="color:#7b8b87;padding:30px 0;text-align:center">Nothing here. You’re up to date.</p>
            @endforelse
        </div>
    </div>
</div>
<script>
document.getElementById('vxNotifList')?.addEventListener('click', e => {
    const a = e.target.closest('a[data-key]'); if (!a) return;
    e.preventDefault();
    fetch(@js(route('bell.read')), { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) }, body: JSON.stringify({ key: a.dataset.key }) })
        .finally(() => { location.href = a.getAttribute('href'); });
});
</script>
@endsection
