<x-layout :title="__('Change log')" wide>
<div class="head"><h1>{{ __('Change log') }}</h1>@include('partials.download')</div>
<div class="tabs">@foreach($kinds as $k => $l)<a href="{{ route('activity', ['kind' => $k] + request()->only('text', 'user', 'item', 'from', 'to')) }}" @class(['on' => $k === $kind])>{{ $l }}</a>@endforeach</div>
<form class="filters"><input type="hidden" name="kind" value="{{ $kind }}">
@include('partials.search')
@include('partials.dates')
<div><label for="i">{{ __('Item') }}</label><select id="i" name="item" data-search><option value="">{{ __('All') }}</option>@foreach($items as $i)<option value="{{ $i->id }}" data-find="{{ $i->seek() }}" @selected(request('item') == $i->id)>{{ $i->name }}</option>@endforeach</select></div>
<div><label for="u">{{ __('User') }}</label><select id="u" name="user"><option value="">{{ __('All') }}</option>@foreach($users as $u)<option value="{{ $u->id }}" @selected(request('user') == $u->id)>{{ $u->name }}</option>@endforeach</select></div><button class="btn small">{{ __('Show') }}</button></form>
@include('partials.ranges')
<div class="scroll">@if(! $rows)<p class="empty">{{ __('No changes in this period.') }}</p>
@elseif($kind === 'prices')<table><thead><tr><th>{{ __('Time') }}</th><th>{{ __('User') }}</th><th>{{ __('Item') }}</th><th>{{ __('Action') }}</th><th>{{ __('Before') }}</th><th>{{ __('After') }}</th></tr></thead><tbody>
@foreach($rows as $r)<tr><td class="nw">{{ $r['time'] }}</td><td>{{ $r['user'] }}</td><td>@if($r['url'])<a href="{{ $r['url'] }}">{{ $r['item'] }}</a>@else{{ $r['item'] }}@endif</td><td>{{ $r['action'] }}</td><td>{{ $r['old'] }}</td><td>{{ $r['new'] }}</td></tr>@endforeach</tbody></table>
@else<table><thead><tr><th>{{ __('Time') }}</th><th>{{ __('User') }}</th><th>{{ __('Action') }}</th><th>{{ __('Record') }}</th><th>{{ __('What changed') }}</th></tr></thead><tbody>
@foreach($rows as $r)<tr><td class="nw">{{ $r['time'] }}</td><td>{{ $r['user'] }}</td><td>{{ $r['action'] }}</td><td>{{ $r['record'] }}<br>@if($r['url'])<a href="{{ $r['url'] }}">{{ $r['which'] }}</a>@else{{ $r['which'] }}@endif</td><td class="wrap">@foreach($r['changes'] as [$what, $old, $new])<div><span class="hint">{{ $what }}:</span> @if($old !== null)<s>{{ $old }}</s> @endif{{ $new }}</div>@endforeach</td></tr>@endforeach</tbody></table>@endif</div>@include('partials.count', ['of' => $log])
</x-layout>
