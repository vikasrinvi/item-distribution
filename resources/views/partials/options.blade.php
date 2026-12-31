{{-- $list: ['top' => most used, 'rest' => others], $value --}}
@if($list['top']->isNotEmpty())
<optgroup label="{{ __('Used most') }}">@foreach($list['top'] as $o)<option value="{{ $o->id }}" data-find="{{ $o->seek() }}" @selected($value == $o->id)>{{ $o->name }}</option>@endforeach</optgroup>
<optgroup label="{{ __('All others') }}">@foreach($list['rest'] as $o)<option value="{{ $o->id }}" data-find="{{ $o->seek() }}" @selected($value == $o->id)>{{ $o->name }}</option>@endforeach</optgroup>
@else
@foreach($list['rest'] as $o)<option value="{{ $o->id }}" data-find="{{ $o->seek() }}" @selected($value == $o->id)>{{ $o->name }}</option>@endforeach
@endif
