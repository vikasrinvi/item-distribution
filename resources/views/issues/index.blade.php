@php($approval = \App\Models\Setting::approval())
<x-layout :title="request('direct') ? __('Direct donations made') : __('Goods sent')" wide>
<div class="head"><h1>{{ request('direct') ? __('Direct donations made') : __('Goods sent') }}</h1>@include('partials.download')@can('issues.create')<a class="btn" href="{{ route('bulk.show', 'dispatch') }}">{{ __('Bulk stock dispatch') }}</a><a class="btn main" href="{{ route('issues.create') }}">{{ __('New entry') }}</a>@endcan</div>
<div class="tabs"><a href="{{ route('issues.index', request()->except('status', 'page')) }}" @class(['on' => ! request('status')])>{{ __('All') }}</a>@foreach(\App\Models\Issue::STATUSES as $s)@if($counts[$s] ?? 0)<a href="{{ route('issues.index', ['status' => $s] + request()->except('page')) }}" @class(['on' => request('status') === $s])>{{ \App\Support\Fmt::status($s) }} {{ $counts[$s] }}</a>@endif @endforeach</div>
<form class="filters">@if(request('direct'))<input type="hidden" name="direct" value="1">@endif @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
  @include('partials.search')
  <div class="vrbox"><label for="vr">{{ __('VR no.') }}</label><input id="vr" name="vr" value="{{ request('vr') }}" maxlength="30" autocomplete="off" placeholder="{{ \App\Services\Vouchers::series('out', now()->toDateString()) }}-15"></div>
  @include('partials.dates')
  @foreach(['destination' => [__('Destination'), $places], 'item' => [__('Item'), $items], 'person' => [__('Person'), $people]] as $n => [$l, $os])
  <div><label for="f-{{ $n }}">{{ $l }}</label><select id="f-{{ $n }}" name="{{ $n }}" data-search><option value="">{{ __('All') }}</option>@foreach($os as $o)<option value="{{ $o->id }}" data-find="{{ $o->seek() }}" @selected(request($n) == $o->id)>{{ $o->name }}</option>@endforeach</select></div>@endforeach
  <button class="btn small">{{ __('Show') }}</button>
</form>
@include('partials.ranges')
<div class="scroll">@if($issues->isEmpty())<p class="empty">{{ __('No entries found.') }}</p>@else<table><thead><tr><th>{{ __('VR no.') }}</th><th>{{ __('Date') }}</th><th>{{ __('Gate pass') }}</th><th>{{ __('Destination') }}</th><th>{{ __('Item') }}</th><th class="n">{{ __('Quantity') }}</th><th>{{ __('Person') }}</th><th>{{ __('Issued by') }}</th>@if($approval)<th>{{ __('Reviewed by') }}</th>@endif<th>{{ __('Status') }}</th></tr></thead><tbody>
@foreach($issues as $i)@foreach(\App\Support\Search::lines($i->lines, request('text')) as $l)<tr @class(['hit' => request('vr') && \App\Services\Vouchers::hit($l->vr_no, request('vr'))])><td class="nw"><a href="{{ route('issues.show', $i) }}">{{ $l->vr_no }}</a></td><td class="nw">@day($i->issued_on)</td><td>{{ $i->gate_pass_no }}</td><td>{{ $i->destination->name }}</td><td>{{ $l->item->name }}</td><td class="n">@qty($l->quantity)</td><td>{{ $i->requester?->name ?? $i->receiver?->name }}</td><td>{{ $i->issuedBy() }}</td>@if($approval)<td>{{ $i->reviewedBy() }}</td>@endif<td><span class="tag {{ $i->status }}">{{ \App\Support\Fmt::status($i->status) }}</span>@if($i->receipt_id) <span class="tag direct">{{ __('Direct') }}</span>@endif</td></tr>@endforeach @endforeach
</tbody></table>@endif</div>@include('partials.count', ['of' => $issues])
</x-layout>
