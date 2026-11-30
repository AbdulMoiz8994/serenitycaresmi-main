@extends('layouts.fullscreen-layout')

@section('content')
@include('pages.auth.two-factor-shell')
<div class="tf">
  <div class="tf-card">
    <div class="tf-brand"><img src="{{ asset('images/serenity-cares-logo.svg') }}" alt="" onerror="this.remove()"><span>Serenity Cares · Secure sign-in</span></div>
    <div class="tf-ok">Your authenticator is on.</div>
    <h1>Save your backup codes</h1>
    <p>If you lose your phone, each code gets you in once. Store them somewhere safe, like a password manager. <b>They won’t be shown again.</b></p>
    <div class="tf-codes" id="tfCodes">@foreach($codes as $c)<span>{{ $c }}</span>@endforeach</div>
    <button type="button" class="tf-btn" style="background:#fff;color:#3f1830;border:1px solid #cfdcd8;margin-top:0"
      onclick="const t=[...document.querySelectorAll('#tfCodes span')].map(s=>s.textContent).join('\n');navigator.clipboard&&navigator.clipboard.writeText(t).then(()=>this.textContent='Copied');">Copy codes</button>
    <a href="{{ url(\App\Helpers\MenuHelper::getLandingRoute()) }}" class="tf-btn" style="display:block;text-align:center;text-decoration:none">I saved them, continue</a>
  </div>
</div>
@endsection
