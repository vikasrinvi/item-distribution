<x-layout :title="__('Settings')">
<div class="head"><h1>{{ __('Settings') }}</h1></div>
<form method="post" action="{{ route('settings.update') }}" enctype="multipart/form-data" class="sheet">@csrf @method('put')<div class="fields">
<p class="wide"><label for="a">{{ __('Organisation name in English') }}</label><input id="a" name="organisation_en" value="{{ old('organisation_en', $s['organisation_en']) }}" required></p>
<p class="wide"><label for="b">{{ __('Organisation name in Hindi') }}</label><input id="b" name="organisation_hi" value="{{ old('organisation_hi', $s['organisation_hi']) }}" lang="hi"></p>
<p class="wide"><label for="c">{{ __('Address on the gate pass') }}</label><input id="c" name="address" value="{{ old('address', $s['address']) }}"></p>
<p><label for="l">{{ __('Logo on the gate pass') }} @if($logo)<span class="hint">{{ __('A logo is set') }}</span>@endif</label><input id="l" type="file" name="logo" accept="image/png,image/jpeg"></p>
<p><label for="g">{{ __('Next gate pass number') }}</label><input id="g" type="number" name="next_gate_pass" value="{{ old('next_gate_pass', $next) }}" required></p>
<p class="wide"><label for="d">{{ __('Second backup folder') }} <span class="hint">{{ __('for example D:\ClothBackup on another drive') }}</span></label><input id="d" name="backup_path" value="{{ old('backup_path', $s['backup_path']) }}"></p>
</div><button class="btn main" style="margin-top:18px">{{ __('Save') }}</button></form>
</x-layout>
