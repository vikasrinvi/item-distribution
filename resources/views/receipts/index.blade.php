<x-layout :title="__('Goods received')">
<div class="head"><h1>{{ __('Goods received') }}</h1>@include('partials.download')@can('receipts.create')<a class="btn in" href="{{ route('receipts.create') }}">{{ __('New entry') }}</a>@endcan</div>
<form class="filters">
  <div><label for="from">{{ __('From date') }}</label><input id="from" type="date" name="from" value="{{ request('from') }}"></div>
  <div><label for="to">{{ __('To date') }}</label><input id="to" type="date" name="to" value="{{ request('to') }}"></div>
  <div><label for="item">{{ __('Item') }}</label><select id="item" name="item"><option value="">{{ __('All') }}</option>@foreach($items as $i)<option value="{{ $i->id }}" @selected(request('item') == $i->id)>{{ $i->name }}</option>@endforeach</select></div>
  <div><label for="sup">{{ __('Supplier') }}</label><select id="sup" name="supplier"><option value="">{{ __('All') }}</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected(request('supplier') == $s->id)>{{ $s->name }}</option>@endforeach</select></div>
  <button class="btn small">{{ __('Show') }}</button>
</form>
<div class="scroll">@if($receipts->isEmpty())<p class="empty">{{ __('No entries found.') }}</p>@else<table><thead><tr><th>{{ __('Date') }}</th><th>{{ __('Items') }}</th><th>{{ __('Type') }}</th><th>{{ __('From') }}</th><th>{{ __('Invoice number') }}</th><th></th></tr></thead><tbody>
@foreach($receipts as $r)<tr><td class="nw"><a href="{{ route('receipts.show', $r) }}">@day($r->received_on)</a></td><td>@include('partials.lines', ['doc' => $r])</td><td>{{ __('receipt.'.$r->type) }}</td><td>{{ $r->supplier?->name ?? $r->destination?->name }}</td><td>{{ $r->invoice_no }}</td><td>@if($r->status !== 'posted')<span class="tag cancelled">{{ __('status.cancelled') }}</span>@endif</td></tr>@endforeach
</tbody></table>@endif</div>{{ $receipts->links() }}
</x-layout>
