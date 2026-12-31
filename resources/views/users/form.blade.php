@php($chosen = old('departments', $user->exists ? $user->departments()->pluck('departments.id')->all() : []))
@php($own = $user->exists ? $user->items()->pluck('items.id')->all() : [])
@php($some = old('all_items', $own ? '0' : '1') === '0')
<x-layout :title="__('Users')">
<div class="head"><h1>{{ $user->exists ? $user->name : __('New user') }}</h1><a class="btn" href="{{ route('users.index') }}">{{ __('Back') }}</a></div>
<form method="post" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}" class="stack" autocomplete="off">@csrf @if($user->exists)@method('put')@endif
<section class="sheet"><h2 style="margin-bottom:12px">{{ __('Person') }}</h2><div class="fields">
<p><label for="name">{{ __('Name') }}</label><input id="name" name="name" value="{{ old('name', $user->name) }}" required maxlength="100"></p>
<p><label for="username">{{ __('Username') }} <span class="hint">{{ __('English letters or numbers, no space') }}</span></label><input id="username" name="username" value="{{ old('username', $user->username) }}" required maxlength="50" autocapitalize="none" autocomplete="off"></p>
<p><label for="mobile">{{ __('Mobile') }}</label><input id="mobile" name="mobile" value="{{ old('mobile', $user->mobile) }}" maxlength="20"></p>
<p><label for="locale">{{ __('Language') }}</label><select id="locale" name="locale"><option value="hi" @selected(old('locale', $user->locale) === 'hi')>हिन्दी</option><option value="en" @selected(old('locale', $user->locale) === 'en')>English</option></select></p></div></section>
<section class="sheet"><h2>{{ __('Role') }}</h2><p class="hint" style="margin-bottom:10px">{{ __('What this person may do.') }}</p><div class="choice">@foreach($roles as $r)<label><input type="radio" name="role_id" value="{{ $r->id }}" data-home="{{ $r->home }}" data-all="{{ in_array('data.all', $r->permissions(), true) ? 1 : 0 }}" required @checked(old('role_id', $user->role_id) == $r->id)>{{ $r->name }}</label>@endforeach</div>
<div class="fields" style="margin-top:16px"><p data-home-only="worker"><label for="pin">{{ $user->exists ? __('New PIN') : __('PIN') }} <span class="hint">{{ $user->exists ? __('Leave empty to keep the present one') : __('6 numbers') }}</span></label><input id="pin" name="password" inputmode="numeric" maxlength="6" autocomplete="off"></p>
<p data-home-only="office"><label for="pw">{{ $user->exists ? __('New password') : __('Password') }} <span class="hint">{{ $user->exists ? __('Leave empty to keep the present one') : __('At least 8 letters or numbers') }}</span></label><input id="pw" type="password" name="password" autocomplete="new-password"></p></div></section>
<section class="sheet" data-scope><h2>{{ __('Departments and items') }}</h2><p class="hint" style="margin-bottom:10px">{{ __('Which goods this person may see and enter.') }}</p>
<p class="msg warn" data-sees-all hidden>{{ __('This role sees every department.') }}</p>
<div data-pick-scope><div class="choice">@foreach($departments as $d)<label><input type="checkbox" name="departments[]" value="{{ $d->id }}" @checked(in_array($d->id, $chosen))>{{ $d->name }}</label>@endforeach</div>
<div class="choice" style="margin:16px 0 10px"><label><input type="radio" name="all_items" value="1" @checked(! $some)>{{ __('All items of these departments') }}</label><label><input type="radio" name="all_items" value="0" @checked($some)>{{ __('Only the items I tick') }}</label></div>
<div data-show-when="all_items=0">@foreach($departments as $d)<fieldset class="tick" data-dept="{{ $d->id }}"><legend>{{ $d->name }}</legend>@foreach($d->items as $i)<label class="check"><input type="checkbox" name="items[]" value="{{ $i->id }}" @checked(in_array($i->id, old('items', $own)))>{{ $i->name }}</label>@endforeach</fieldset>@endforeach</div></div></section>
<label class="check"><input type="checkbox" name="is_active" value="1" @checked($errors->any() ? old('is_active') : $user->is_active)>{{ __('In use') }}</label>
<div class="savebar"><button class="btn main">{{ __('Save') }}</button></div></form>
@if($user->exists)<div style="margin-top:20px">@include('partials.gallery', ['owner' => $user])</div>@endif
</x-layout>
