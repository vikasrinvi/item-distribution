<x-layout :title="__('Item prices')">
<div class="head"><h1>{{ __('Item prices') }}</h1>@include('partials.download')</div>
<p class="lead">{{ __('Reports use the price that was valid on the date of each entry. Press an item to see and change its price history.') }}</p>
<form class="filters"><div><label for="on">{{ __('Show prices on') }}</label><input id="on" type="date" name="on" value="{{ $on }}" required></div><button class="btn small">{{ __('Show') }}</button></form>
<form method="post" action="{{ route('prices.update') }}">@csrf @method('put')
<div class="scroll"><table data-table="search"><thead><tr><th>{{ __('Item') }}</th><th class="n">{{ __('Price (Rs.)') }}</th><th>{{ __('From date') }}</th><th>{{ __('To date') }}</th><th class="n">{{ __('New price') }}</th></tr></thead><tbody>
@foreach($groups as $items)<tr class="group"><td colspan="5">{{ $items->first()->category->name }}</td></tr>@foreach($items as $i)@php($p = $prices[$i->id] ?? null)<tr><td><a href="{{ route('prices.show', $i) }}">{{ $i->name }}</a></td>
<td class="n">@if($p)<b>@money($p->rate)</b>@else<span class="low">{{ __('Not set') }}</span>@endif</td><td class="nw">@if($p)@day($p->from_date)@endif</td><td class="nw">@if($p){{ $p->to_date ? \App\Support\Fmt::date($p->to_date) : __('Until changed') }}@endif</td>
<td class="n"><input type="number" step="0.01" min="0" name="rate[{{ $i->id }}]" value="{{ old("rate.$i->id") }}" aria-label="{{ __('New price') }}: {{ $i->name }}" class="short"></td></tr>@endforeach @endforeach</tbody></table></div>
<div class="savebar"><div class="inline"><label>{{ __('New prices from') }}<input type="date" name="from" value="{{ old('from', now()->toDateString()) }}" required></label>
<label>{{ __('To date (may be empty)') }}<input type="date" name="to" value="{{ old('to') }}"></label><button class="btn main">{{ __('Save new prices') }}</button></div></div>
</form>
</x-layout>
