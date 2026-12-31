<x-layout :title="__('Price of :item', ['item' => $item->name])">
<div class="head"><h1>{{ __('Price of :item', ['item' => $item->name]) }}</h1><a class="btn" href="{{ route('prices.index') }}">{{ __('Back') }}</a></div>
<div class="stack">
<form method="post" action="{{ route('prices.store', $item) }}" class="sheet">@csrf<h2>{{ __('New price') }}</h2><div class="fields" style="margin-top:12px">
<p><label for="r">{{ __('Price (Rs.)') }}</label><input id="r" type="number" step="0.01" min="0" name="rate" value="{{ old('rate') }}" required></p>
<p><label for="f">{{ __('From date') }}</label><input id="f" type="date" name="from_date" value="{{ old('from_date', now()->toDateString()) }}" required></p>
<p><label for="t">{{ __('To date (may be empty)') }}</label><input id="t" type="date" name="to_date" value="{{ old('to_date') }}"></p></div>
<p class="hint" style="margin:12px 0 14px">{{ __('The old price ends by itself on the day before. Without a last date the new price goes on until the next one.') }}</p><button class="btn main">{{ __('Save') }}</button></form>
<section><h2 style="margin-bottom:10px">{{ __('Price history') }}</h2><div class="scroll">@if($prices->isEmpty())<p class="empty">{{ __('No price has been set yet.') }}</p>@else<table><thead><tr><th>{{ __('Price (Rs.)') }}</th><th>{{ __('From date') }}</th><th>{{ __('To date') }}</th><th></th></tr></thead><tbody>
@foreach($prices as $p)<tr><td><input form="p{{ $p->id }}" type="number" step="0.01" min="0" name="rate" value="{{ $p->rate + 0 }}" class="short" aria-label="{{ __('Price (Rs.)') }}" required></td>
<td><input form="p{{ $p->id }}" type="date" name="from_date" value="{{ $p->from_date->toDateString() }}" aria-label="{{ __('From date') }}" required></td>
<td><input form="p{{ $p->id }}" type="date" name="to_date" value="{{ $p->to_date?->toDateString() }}" aria-label="{{ __('To date') }}">@unless($p->to_date)<span class="hint">{{ __('Until changed') }}</span>@endunless</td>
<td><div class="row"><form id="p{{ $p->id }}" method="post" action="{{ route('prices.change', [$item, $p]) }}">@csrf @method('put')<button class="btn small main">{{ __('Save') }}</button></form>
<form method="post" action="{{ route('prices.destroy', [$item, $p]) }}" data-ask="{{ __('Remove this price? The price before it goes on in its place.') }}">@csrf @method('delete')<button class="btn small bad">{{ __('Remove') }}</button></form></div></td></tr>@endforeach</tbody></table>@endif</div></section>
<section><h2 style="margin-bottom:10px">{{ __('Price change log') }}</h2><div class="scroll">@if($log->isEmpty())<p class="empty">{{ __('No changes yet.') }}</p>@else<table data-table><thead><tr><th>{{ __('Time') }}</th><th>{{ __('User') }}</th><th>{{ __('Action') }}</th><th>{{ __('Before') }}</th><th>{{ __('After') }}</th></tr></thead><tbody>
@foreach($log as $l)<tr><td class="nw">{{ $l->created_at->format('d-m-Y H:i') }}</td><td>{{ $l->user?->name }}</td><td>{{ __("price.$l->action") }}</td>@foreach(['old', 'new'] as $w)<td>{{ \App\Support\LogText::price($l, $w) }}</td>@endforeach</tr>@endforeach</tbody></table>@endif</div>{{ $log->links() }}</section>
</div></x-layout>
