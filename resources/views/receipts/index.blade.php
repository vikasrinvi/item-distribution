<x-layout :title="__('Goods received')" wide>
<div class="head"><h1>{{ __('Goods received') }}</h1>@include('partials.download')@can('receipts.create')<a class="btn" href="{{ route('receipts.create') }}">{{ __('New entry') }}</a><a class="btn in" href="{{ route('bulk.show', 'add') }}">{{ __('Bulk stock add') }}</a>@endcan</div>
<form class="filters">
  @include('partials.search')
  <div class="vrbox"><label for="vr">{{ __('VR no.') }}</label><input id="vr" name="vr" value="{{ request('vr') }}" maxlength="30" autocomplete="off" placeholder="{{ \App\Services\Vouchers::series('in', now()->toDateString()) }}-15"></div>
  @include('partials.dates')
  <div><label for="item">{{ __('Item') }}</label><select id="item" name="item" data-search><option value="">{{ __('All') }}</option>@foreach($items as $i)<option value="{{ $i->id }}" data-find="{{ $i->seek() }}" @selected(request('item') == $i->id)>{{ $i->name }}</option>@endforeach</select></div>
  <div><label for="sup">{{ __('Party / supplier') }}</label><select id="sup" name="supplier" data-search><option value="">{{ __('All') }}</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" data-find="{{ $s->seek() }}" @selected(request('supplier') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
  <div><label for="ty">{{ __('Type') }}</label><select id="ty" name="type"><option value="">{{ __('All') }}</option>@foreach(\App\Models\Receipt::TYPES as $t)<option value="{{ $t }}" @selected(request('type') === $t)>{{ __("receipt.$t") }}</option>@endforeach</select></div>
  <div><label for="st">{{ __('Status') }}</label><select id="st" name="status"><option value="">{{ __('All') }}</option>@foreach(['posted', 'cancelled'] as $s)<option value="{{ $s }}" @selected(request('status') === $s)>{{ __("status.$s") }}</option>@endforeach</select></div>
  <label class="check"><input type="checkbox" name="missing" value="1" @checked(request('missing'))>{{ __('Only where the party is missing') }}</label>
  <button class="btn small">{{ __('Show') }}</button>
</form>
@include('partials.ranges')
<div class="scroll">@if($receipts->isEmpty())<p class="empty">{{ __('No entries found.') }}</p>@else<table><thead><tr><th>{{ __('VR no.') }}</th><th>{{ __('Date') }}</th><th>{{ __('Party / supplier') }}</th><th>{{ __('Bill number') }}</th><th>{{ __('Bill date') }}</th><th>{{ __('Item') }}</th><th class="n">{{ __('Quantity') }}</th><th>{{ __('Remark') }}</th><th>{{ __('Entered by') }}</th></tr></thead><tbody>
@foreach($receipts as $r)@foreach(\App\Support\Search::lines($r->lines, request('text')) as $l)<tr @class(['off' => $r->status !== 'posted', 'hit' => request('vr') && \App\Services\Vouchers::hit($l->vr_no, request('vr'))])><td class="nw"><a href="{{ route('receipts.show', $r) }}">{{ $l->vr_no }}</a></td><td class="nw">@day($r->received_on)</td><td>@if($r->type === 'purchase'){{ $r->supplier?->name }}@else{{ __('receipt.'.$r->type) }} {{ $r->destination?->name }}@endif</td><td>{{ $r->invoice_no }}</td><td class="nw">@if($r->bill_date)@day($r->bill_date)@endif</td><td>{{ $l->item->name }}</td><td class="n">@qty($l->quantity)</td><td>{{ $l->remark ?: $r->remark }}@if($r->status !== 'posted') <span class="tag cancelled">{{ __('status.cancelled') }}</span>@endif</td><td>{{ $r->enteredBy() }}</td></tr>@endforeach @endforeach
</tbody></table>@endif</div>@include('partials.count', ['of' => $receipts])
</x-layout>
