<x-layout :title="__('Goods received')">
<div class="head"><h1 class="dir in">{{ __('Goods received') }}</h1><span class="tag {{ $receipt->status }}">{{ \App\Support\Fmt::status($receipt->status) }}</span>
@if($receipt->status === 'posted' && $whole)@can('receipts.cancel')<a class="btn in" href="{{ route('receipts.edit', $receipt) }}">{{ __('Correct this entry') }}</a>@endcan @endif</div>
<div class="stack">
<div class="sheet"><dl class="facts"><dt>{{ __('Date') }}</dt><dd>@day($receipt->received_on)@unless(auth()->user()->isWorker())@can('stock.view') <a href="{{ route('stock.index', ['from' => (int) \App\Models\FinancialYear::nameFor($receipt->received_on).'-04-01', 'to' => $receipt->received_on->toDateString()]) }}">{{ __('Stock on this date') }}</a>@endcan @endunless</dd><dt>{{ __('Type') }}</dt><dd>{{ __('receipt.'.$receipt->type) }}</dd>
@if($receipt->supplier)<dt>{{ __('Party / supplier') }}</dt><dd>{{ $receipt->supplier->name }}</dd>@endif
@if($receipt->destination)<dt>{{ __('Returned from') }}</dt><dd>{{ $receipt->destination->name }}</dd>@endif
@if($receipt->invoice_no)<dt>{{ __('Bill number') }}</dt><dd>{{ $receipt->invoice_no }}</dd>@endif
@if($receipt->bill_date)<dt>{{ __('Bill date') }}</dt><dd>@day($receipt->bill_date)</dd>@endif
@if($receipt->donation)<dt>{{ __('Direct donation') }}</dt><dd>@can('issues.view')<a href="{{ route('issues.show', $receipt->donation) }}">{{ __('Given on the same day') }}: {{ $receipt->donation->destination->name }}</a>@else{{ $receipt->donation->destination->name }}@endcan</dd>@endif
@if($receipt->remark)<dt>{{ __('Remark') }}</dt><dd>{{ $receipt->remark }}</dd>@endif
@if($receipt->department)<dt>{{ __('Department') }}</dt><dd>{{ $receipt->departmentNames() }}</dd>@endif
<dt>{{ __('Entered by') }}</dt><dd>{{ $receipt->enteredBy() }}, {{ $receipt->created_at?->format('d-m-Y H:i') }}</dd>
@if($receipt->status === 'cancelled')<dt>{{ __('Cancelled by') }}</dt><dd>{{ $receipt->canceller?->name }}: {{ $receipt->cancel_reason }}</dd>@endif</dl></div>
<div class="scroll"><table><thead><tr><th>{{ __('VR no.') }}</th><th>{{ __('Item') }}</th><th class="n">{{ __('Quantity') }}</th></tr></thead><tbody>@foreach($receipt->lines as $l)<tr @class(['hit' => request('vr') == $l->vr_no])><td><b title="{{ \App\Services\Vouchers::explain((string) $l->vr_no, 'in') }}">{{ $l->vr_no }}</b></td><td>{{ $l->item->name }}@if($l->remark) <span class="hint">{{ $l->remark }}</span>@endif</td><td class="n">@qty($l->quantity)</td></tr>@endforeach</tbody></table></div>
@include('partials.gallery', ['owner' => $receipt])
@if($receipt->status === 'posted' && $receipt->partyMissing())<p class="msg warn">{{ __('The party of this entry is missing.') }}</p>@endif
@if($receipt->status !== 'cancelled' && ! $whole)<p class="hint">{{ __('This entry has items of another department.') }}</p>@endif
@if($receipt->status === 'posted' && $whole && $receipt->donation?->status !== 'approved')@can('receipts.cancel')<details class="more"><summary>{{ __('Cancel this entry') }}</summary><form method="post" action="{{ route('receipts.cancel', $receipt) }}" class="sheet">@csrf
<label for="reason">{{ __('Reason') }}</label><input id="reason" name="reason" maxlength="250" required><p class="hint" style="margin:6px 0 14px">{{ __('The entry stays visible and the stock goes back.') }}</p><button class="btn bad">{{ __('Cancel this entry') }}</button></form></details>@endcan @endif
</div></x-layout>
