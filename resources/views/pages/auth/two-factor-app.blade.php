@extends('layouts.fullscreen-layout')

@section('content')
@include('pages.auth.two-factor-shell')
<div class="tf">
  <div class="tf-card" x-data="{ recovery: false }">
    <div class="tf-brand"><img src="{{ asset('images/serenity-cares-logo.svg') }}" alt="" onerror="this.remove()"><span>Serenity Cares · Secure sign-in</span></div>
    <h1 x-text="recovery ? 'Use a backup code' : 'Enter your code'">Enter your code</h1>
    <p x-show="!recovery">Open your authenticator app and type the 6-digit code for Serenity Cares.</p>
    <p x-show="recovery" x-cloak>Type one of the backup codes you saved when you set up the app. Each code works once.</p>

    @if(session('error'))<div class="tf-err">{{ session('error') }}</div>@endif
    @if($locked)<div class="tf-err">Too many wrong codes. Try again in {{ ceil($locked / 60) }} min.</div>@endif

    <form method="POST" action="{{ route('two-factor.app.verify') }}">
      @csrf
      <input class="tf-code" name="code" x-bind:inputmode="recovery ? 'text' : 'numeric'" autocomplete="one-time-code" maxlength="12"
             x-bind:placeholder="recovery ? 'XXXX-XXXX' : '000000'" placeholder="000000" autofocus required>
      <button class="tf-btn" type="submit">Verify</button>
    </form>

    <div class="tf-foot">
      <button type="button" x-on:click="recovery = !recovery" x-text="recovery ? 'Use the app code instead' : 'Lost your phone? Use a backup code'">Lost your phone? Use a backup code</button>
      @if($fallback)<a href="{{ route('two-factor.choice') }}">Email me a code</a>@endif
    </div>
    <div class="tf-foot" style="margin-top:8px"><span style="color:#7b8f8b">{{ auth()->user()->email }}</span>
      <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form></div>
  </div>
</div>
@endsection
