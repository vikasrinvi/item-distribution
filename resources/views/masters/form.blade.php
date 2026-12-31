<x-layout :title="$title">
<div class="head"><h1>{{ $row->exists ? $row->name : $title.': '.__('Add new') }}</h1><a class="btn" href="{{ route('masters.index', $type) }}">{{ __('Back') }}</a></div>
<form method="post" action="{{ $row->exists ? route('masters.update', [$type, $row->id]) : route('masters.store', $type) }}" class="sheet" enctype="multipart/form-data">@csrf @if($row->exists)@method('put')@endif
<div class="fields">@foreach($fields as $k => $f)@php($v = $f[1] === 'many' ? null : old($k, $row->$k))
@if($f[1] === 'many')@php($on = old($k, $errors->any() ? [] : ($row->exists ? $row->$k()->pluck($k.'.id')->all() : [])))<fieldset class="tick wide"><legend>{{ $f[0] }}</legend>@foreach($f[3] as $o => $l)<label class="check"><input type="checkbox" name="{{ $k }}[]" value="{{ $o }}" @checked(in_array($o, $on))>{{ $l }}</label>@endforeach</fieldset>
@elseif($f[1] === 'check')<label class="check wide"><input type="checkbox" name="{{ $k }}" value="1" @checked($errors->any() ? old($k) : $row->$k)>{{ $f[0] }}</label>
@else<p><label for="{{ $k }}">{{ $f[0] }}</label>@if($f[1] === 'select')<select id="{{ $k }}" name="{{ $k }}">@foreach($f[3] as $o => $l)<option value="{{ $o }}" @selected($v == $o)>{{ $l }}</option>@endforeach</select>@else<input id="{{ $k }}" type="{{ $f[1] }}" @if($f[1] === 'number') step="any" min="0" @endif name="{{ $k }}" value="{{ $v }}" @required($k === 'name_en') @if($k === 'name_hi') lang="hi" @endif>@endif</p>@endif @endforeach
@if($type === 'items')@can('masters.rates')@if($row->exists)<p class="wide"><a class="btn small" href="{{ route('prices.show', $row->id) }}">{{ __('Price and price history') }}</a></p>
@else<p><label for="price">{{ __('Price (Rs.)') }}</label><input id="price" type="number" step="0.01" min="0" name="price" value="{{ old('price') }}"></p>
<p><label for="pf">{{ __('Price from') }}</label><input id="pf" type="date" name="price_from" value="{{ old('price_from', \App\Models\FinancialYear::forDate(now())->starts_on->toDateString()) }}"></p>@endif @endcan @endif</div>
@unless($row->exists)<div style="margin-top:16px">@include('partials.photos')</div>@endunless
<button class="btn main" style="margin-top:20px">{{ __('Save') }}</button></form>
@if($row->exists)<div style="margin-top:20px">@include('partials.gallery', ['owner' => $row])</div>@endif
</x-layout>
