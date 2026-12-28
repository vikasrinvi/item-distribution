<x-layout :title="__('Stock count')">
<div class="head"><h1>{{ __('Stock count') }}</h1></div>
<p class="lead">{{ __('Count the goods in the store and enter the number. The difference changes the stock after approval.') }}</p>
<div class="stack">
<form method="post" action="{{ route('corrections.store') }}" class="sheet">@csrf<div class="fields">
<p><label for="i">{{ __('Item') }}</label><select id="i" name="item_id" required><option value="">{{ __('Choose') }}</option>@foreach($items as $i)<option value="{{ $i->id }}" @selected(old('item_id') == $i->id)>{{ $i->name }} ({{ \App\Support\Fmt::qty($balances[$i->id] ?? 0) }})</option>@endforeach</select></p>
<p><label for="c">{{ __('Counted') }}</label><input id="c" type="number" step="any" min="0" name="counted_quantity" value="{{ old('counted_quantity') }}" required></p>
<p><label for="r">{{ __('Reason') }}</label><input id="r" name="reason" value="{{ old('reason') }}" maxlength="250" required></p></div><button class="btn main" style="margin-top:16px">{{ __('Save count') }}</button></form>
<div class="scroll">@if($corrections->isEmpty())<p class="empty">{{ __('No stock counts yet.') }}</p>@else<table><thead><tr><th>{{ __('Date') }}</th><th>{{ __('Item') }}</th><th class="n">{{ __('In the register') }}</th><th class="n">{{ __('Counted') }}</th><th class="n">{{ __('Difference') }}</th><th>{{ __('Reason') }}</th><th></th></tr></thead><tbody>
@foreach($corrections as $c)<tr><td class="nw">@day($c->corrected_on)</td><td>{{ $c->item->name }}</td><td class="n">@qty($c->system_quantity)</td><td class="n">@qty($c->counted_quantity)</td><td class="n"><b>{{ $c->quantity > 0 ? '+' : '' }}@qty($c->quantity)</b></td><td>{{ $c->reason }}<div class="hint">{{ $c->creator?->name }}</div></td>
<td>@if($c->status === 'submitted' && auth()->user()->can('stock.approve'))<div class="row">@foreach(['approve' => __('Approve'), 'reject' => __('Reject')] as $d => $l)<form method="post" action="{{ route('corrections.decide', [$c, $d]) }}">@csrf<button class="btn small {{ $d === 'approve' ? 'main' : 'bad' }}">{{ $l }}</button></form>@endforeach</div>@else<span class="tag {{ $c->status }}">{{ __('status.'.$c->status) }}</span>@endif</td></tr>@endforeach
</tbody></table>@endif</div>{{ $corrections->links() }}</div></x-layout>
