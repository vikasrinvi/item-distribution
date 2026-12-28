<x-layout :title="__('Goods received')">
<div class="head"><h1 class="dir in">{{ __('Goods received') }}</h1><span class="tag {{ $receipt->status }}">{{ __('status.'.$receipt->status) }}</span></div>
<div class="stack">
<div class="sheet"><dl class="facts"><dt>{{ __('Date') }}</dt><dd>@day($receipt->received_on)</dd><dt>{{ __('Type') }}</dt><dd>{{ __('receipt.'.$receipt->type) }}</dd>
@if($receipt->supplier)<dt>{{ __('Supplier') }}</dt><dd>{{ $receipt->supplier->name }}</dd>@endif
@if($receipt->destination)<dt>{{ __('Returned from') }}</dt><dd>{{ $receipt->destination->name }}</dd>@endif
@if($receipt->invoice_no)<dt>{{ __('Invoice number') }}</dt><dd>{{ $receipt->invoice_no }}</dd>@endif
@if($receipt->attachment)<dt>{{ __('Photo or PDF of the invoice') }}</dt><dd><a href="{{ route('receipts.file', $receipt) }}" target="_blank">{{ __('Open') }}</a></dd>@endif
@if($receipt->remark)<dt>{{ __('Remark') }}</dt><dd>{{ $receipt->remark }}</dd>@endif
@if($receipt->department)<dt>{{ __('Department') }}</dt><dd>{{ $receipt->department->name }}</dd>@endif
<dt>{{ __('Entered by') }}</dt><dd>{{ $receipt->creator?->name }}</dd>
@if($receipt->status === 'cancelled')<dt>{{ __('Cancelled by') }}</dt><dd>{{ $receipt->canceller?->name }}: {{ $receipt->cancel_reason }}</dd>@endif</dl></div>
<div class="scroll"><table><thead><tr><th>{{ __('Item') }}</th><th class="n">{{ __('Quantity') }}</th></tr></thead><tbody>@foreach($receipt->lines as $l)<tr><td>{{ $l->item->name }}</td><td class="n">@qty($l->quantity)</td></tr>@endforeach</tbody></table></div>
@if($receipt->status === 'posted')@can('receipts.cancel')<details class="more"><summary>{{ __('Cancel this entry') }}</summary><form method="post" action="{{ route('receipts.cancel', $receipt) }}" class="sheet">@csrf
<label for="reason">{{ __('Reason') }}</label><input id="reason" name="reason" maxlength="250" required><p class="hint" style="margin:6px 0 14px">{{ __('The entry stays visible and the stock goes back.') }}</p><button class="btn bad">{{ __('Cancel this entry') }}</button></form></details>@endcan @endif
</div></x-layout>
