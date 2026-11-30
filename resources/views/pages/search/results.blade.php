@extends('layouts.app')

@section('content')
@include('pages.settings.partials.shell-styles')
<div class="st-wrap" style="max-width:980px">
    <div class="st-head">
        <div>
            <h1>Search</h1>
            <p>Results follow your permissions. Search never matches SSN, Medicaid ID or member ID.</p>
        </div>
    </div>
    <form method="GET" action="{{ route('search.global') }}" style="display:flex;gap:8px;margin-bottom:16px" data-no-review>
        <input type="search" name="q" value="{{ $q }}" placeholder="Name, phone, invoice number, page or setting" class="st-find" style="margin:0;padding:10px 12px;font-size:15px;background:#fff" autofocus>
        <button class="st-btn pri" type="submit">Search</button>
    </form>
    <div class="st-panel">
        @if(mb_strlen($q) < 2)
            <p style="color:#7b8b87">Type at least 2 letters.</p>
        @elseif(empty($groups))
            <p style="color:#7b8b87">No matches for “{{ $q }}”.</p>
        @else
            @foreach($groups as $g)
                <div class="st-g" style="padding-left:0">{{ $g['label'] }}</div>
                @foreach($g['items'] as $i)
                    <a href="{{ $i['url'] }}" style="display:flex;gap:10px;padding:9px 0;border-bottom:1px solid #F8F9FB;text-decoration:none;color:#0F172A">
                        <b style="font-weight:700">{{ $i['label'] }}</b>
                        <span style="margin-left:auto;color:#7b8b87;font-size:13px">{{ $i['sub'] }}</span>
                    </a>
                @endforeach
            @endforeach
        @endif
    </div>
</div>
@endsection
