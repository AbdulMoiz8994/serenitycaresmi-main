@extends('layouts.fullscreen-layout')

@section('content')
@include('pages.auth.two-factor-shell')
<div class="tf">
  <div class="tf-card">
    <div class="tf-brand"><img src="{{ asset('images/serenity-cares-logo.svg') }}" alt="" onerror="this.remove()"><span>Serenity Cares · Secure sign-in</span></div>
    <h1>Set up your authenticator</h1>
    <p>This protects client records. You only do this once.</p>
    <ol class="tf-steps">
      <li>Install <b>Google Authenticator</b>, <b>Microsoft Authenticator</b> or <b>Authy</b> on your phone.</li>
      <li>In the app, tap <b>+</b> and scan this code.</li>
      <li>Type the 6-digit code the app shows.</li>
    </ol>
    <div class="tf-qr"><div id="tfQr" aria-label="QR code for your authenticator app"></div></div>
    <p style="margin-bottom:6px;font-size:12.5px">Can’t scan? Choose “enter a setup key” in the app and type:</p>
    <div class="tf-key">{{ $secret }}</div>

    @if(session('error'))<div class="tf-err" style="margin-top:14px">{{ session('error') }}</div>@endif
    @if($locked)<div class="tf-err" style="margin-top:14px">Too many wrong codes. Try again in {{ ceil($locked / 60) }} min.</div>@endif

    <form method="POST" action="{{ route('two-factor.app.confirm') }}" style="margin-top:16px">
      @csrf
      <input class="tf-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="7" placeholder="000000" autofocus required>
      <button class="tf-btn" type="submit">Turn on and continue</button>
    </form>
    <div class="tf-foot"><span style="color:#7b8f8b">Signed in as {{ auth()->user()->email }}</span>
      <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit">Sign out</button></form></div>
  </div>
</div>
<script src="/vendor/qrcode.min.js"></script>
<script>
  try { new QRCode(document.getElementById('tfQr'), { text: @json($uri), width: 188, height: 188, colorDark: '#0F172A', colorLight: '#ffffff', correctLevel: QRCode.CorrectLevel.M }); }
  catch (e) { document.getElementById('tfQr').textContent = 'Use the setup key below.'; }
</script>
@endsection
