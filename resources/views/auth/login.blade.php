<x-layout :title="__('Sign in')">
<div class="login">
  <h1 style="margin-bottom:18px">{{ $office ? __('Office sign in') : __('Who are you?') }}</h1>
  <form method="post" action="{{ route('login') }}" class="sheet">@csrf
  @if($office)
    <p><label for="username">{{ __('Username') }}</label><input id="username" name="username" value="{{ old('username') }}" autocomplete="username" autocapitalize="none" required autofocus></p>
    <p style="margin:16px 0 20px"><label for="password">{{ __('Password') }}</label><input id="password" type="password" name="password" autocomplete="current-password" required></p>
  @else
    <div class="names" role="radiogroup" aria-label="{{ __('Who are you?') }}">
      @foreach($workers as $w)<label><input type="radio" name="worker" value="{{ $w->id }}" required @checked(old('worker') == $w->id || $workers->count() === 1)>{{ $w->name }}</label>@endforeach
    </div>
    <p style="margin-bottom:20px"><label for="password">{{ __('PIN') }} <span class="hint">{{ __('6 numbers') }}</span></label><input id="password" class="pin" type="password" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" name="password" autocomplete="off" required></p>
  @endif
    <button class="btn main big">{{ __('Sign in') }}</button>
  </form>
  @if($workers->isNotEmpty())<p style="margin-top:18px"><a href="{{ route('login', $office ? [] : ['office' => 1]) }}">{{ $office ? __('Sign in as a factory worker') : __('Office sign in') }}</a></p>@endif
</div>
</x-layout>
