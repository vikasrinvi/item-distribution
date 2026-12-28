@php($worker = auth()->user()->isWorker())
<x-layout :title="__('Change password')">
<div class="login">
  <h1 style="margin-bottom:18px">{{ $worker ? __('Change PIN') : __('Change password') }}</h1>
  @if(auth()->user()->must_change_password)<p class="msg warn">{{ __('Choose your own password before you start.') }}</p>@endif
  <form method="post" action="{{ route('password.update') }}" class="sheet stack">@csrf @method('put')
    @foreach(['current' => $worker ? __('Present PIN') : __('Present password'), 'password' => $worker ? __('New PIN') : __('New password'), 'password_confirmation' => $worker ? __('New PIN again') : __('New password again')] as $n => $l)
    <p style="margin-top:14px"><label for="{{ $n }}">{{ $l }}@if($n === 'password') <span class="hint">{{ $worker ? __('6 numbers') : __('At least 8 letters or numbers') }}</span>@endif</label><input id="{{ $n }}" type="password" name="{{ $n }}" @if($worker) inputmode="numeric" maxlength="6" @endif required></p>
    @endforeach
    <button class="btn main big">{{ __('Save') }}</button>
  </form>
</div>
</x-layout>
