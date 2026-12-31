<x-layout :title="__('Settings')">
<div class="head"><h1>{{ __('Settings') }}</h1></div>
<form method="post" action="{{ route('settings.update') }}" enctype="multipart/form-data" class="sheet">@csrf @method('put')<div class="fields">
<p class="wide"><label for="a">{{ __('Organisation name in English') }}</label><input id="a" name="organisation_en" value="{{ old('organisation_en', $s['organisation_en']) }}" required></p>
<p class="wide"><label for="b">{{ __('Organisation name in Hindi') }}</label><input id="b" name="organisation_hi" value="{{ old('organisation_hi', $s['organisation_hi']) }}" lang="hi"></p>
<p class="wide"><label for="c">{{ __('Address on the gate pass') }}</label><input id="c" name="address" value="{{ old('address', $s['address']) }}"></p>
<p><label for="l">{{ __('Logo on the gate pass') }} @if($logo)<span class="hint">{{ __('A logo is set') }}</span>@endif</label><input id="l" type="file" name="logo" accept="image/png,image/jpeg"></p>
<p><label for="g">{{ __('Next gate pass number') }}</label><input id="g" type="number" name="next_gate_pass" value="{{ old('next_gate_pass', $next) }}" required></p>
<p class="wide"><label for="d">{{ __('Second backup folder') }} <span class="hint">{{ __('for example D:\ClothBackup on another drive') }}</span></label><input id="d" name="backup_path" value="{{ old('backup_path', $s['backup_path']) }}"></p>
<p class="wide"><label for="pb">{{ __('Name under the dashboard') }} <span class="hint">{{ __('who made the analysis; may stay empty') }}</span></label><input id="pb" name="prepared_by" value="{{ old('prepared_by', $s['prepared_by']) }}" maxlength="120"></p>
</div>
<fieldset class="vrset"><legend>{{ __('Approval') }}</legend><input type="hidden" name="approval" value="0"><label class="check"><input type="checkbox" name="approval" value="1" @checked(old('approval', $approval))>{{ __('A second person must approve goods sent and stock counts') }}</label><p class="hint" style="margin:4px 0 0">{{ __('Without the tick the stock changes as soon as an entry is saved.') }}</p></fieldset>
<fieldset class="vrset"><legend>{{ __('Letters of the VR number') }}</legend><p class="hint">{{ __('Letters, then year and month, then the serial number of that month. A change counts only for new entries.') }}</p><div class="fields">
@foreach(['vr_in' => ['in', __('Goods received')], 'vr_out' => ['out', __('Goods sent')], 'vr_count' => ['count', __('Stock count')]] as $k => [$kind, $label])<p><label for="{{ $k }}">{{ $label }} <span class="hint">{{ \App\Services\Vouchers::series($kind, now()->toDateString()) }}-15</span></label><input id="{{ $k }}" name="{{ $k }}" value="{{ old($k, $vr[$k]) }}" maxlength="4" pattern="[A-Za-z]{1,4}" style="text-transform:uppercase" required></p>@endforeach
</div></fieldset><button class="btn main" style="margin-top:18px">{{ __('Save') }}</button></form>
</x-layout>
