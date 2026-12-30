@php($me = auth()->user())
@php($locked = $role->isAdmin() || ($role->exists && ! $me->isAdmin() && (! $me->mayGive($role) || $role->id === $me->role_id)))
<x-layout :title="__('Roles and permissions')">
<div class="head"><h1>{{ $role->exists ? $role->name : __('New role') }}</h1><a class="btn" href="{{ route('roles.index') }}">{{ __('Back') }}</a></div>
@if($role->isAdmin())<p class="msg warn">{{ __('The admin role always has every permission and cannot be changed.') }}</p>@endif
<form method="post" action="{{ $role->exists ? route('roles.update', $role) : route('roles.store') }}" class="stack">@csrf @if($role->exists)@method('put')@endif
<div class="sheet"><div class="fields"><p><label for="a">{{ __('Name in English') }}</label><input id="a" name="name_en" value="{{ old('name_en', $role->name_en) }}" required maxlength="100" @disabled($locked)></p><p><label for="b">{{ __('Name in Hindi') }}</label><input id="b" name="name_hi" lang="hi" value="{{ old('name_hi', $role->name_hi) }}" maxlength="100" @disabled($locked)></p>
<div class="wide"><span class="label">{{ __('Home screen') }}</span><div class="choice">@foreach(['office' => __('Full menu, password'), 'worker' => __('Four large buttons, PIN')] as $k => $l)<label><input type="radio" name="home" value="{{ $k }}" @checked(old('home', $role->home) === $k) @disabled($locked)>{{ $l }}</label>@endforeach</div></div></div></div>
<div class="perms">@foreach(\App\Support\Permissions::GROUPS as $g => $every)@php($ps = \App\Support\Permissions::shown($g))<fieldset class="sheet"><legend class="sr">{{ __($g) }}</legend><div class="row" style="justify-content:space-between"><h2>{{ __($g) }}</h2>@unless($locked)<button type="button" class="btn small" data-tick-all>{{ __('All') }}</button>@endunless</div>
@foreach($ps as $p => $l)<label class="check"><input type="checkbox" name="permissions[]" value="{{ $p }}" @checked(in_array($p, old('permissions', $errors->any() ? [] : $granted), true)) @disabled($locked || ! $me->can($p))>{{ __($l) }}</label>@endforeach @foreach(array_diff_key($every, $ps) as $p => $l)@if(! $locked && $me->can($p) && in_array($p, $granted, true))<input type="hidden" name="permissions[]" value="{{ $p }}">@endif @endforeach</fieldset>@endforeach</div>
@unless($locked)<div class="savebar"><button class="btn main">{{ __('Save') }}</button></div>@endunless
</form></x-layout>
