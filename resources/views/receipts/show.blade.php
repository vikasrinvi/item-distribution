<x-layout :title="__('Goods received')">
<div class="head"><h1 class="dir in">{{ __('Goods received') }}</h1><span class="tag {{ $receipt->status }}">{{ __('status.'.$receipt->status) }}</span></div>
<div class="stack">
<div class="sheet"><dl class="facts"><dt>{{ __('Date') }}</dt><dd>@day($receipt->received_on)</dd><dt>{{ __('Type') }}</dt><dd>{{ __('receipt.'.$receipt->type) }}</dd>
@if($receipt->supplier)<dt>{{ __('Party / supplier') }}</dt><dd>{{ $receipt->supplier->name }}</dd>@endif
@if($receipt->destination)<dt>{{ __('Returned from') }}</dt><dd>{{ $receipt->destination->name }}</dd>@endif
@if($receipt->invoice_no)<dt>{{ __('Bill number') }}</dt><dd>{{ $receipt->invoice_no }}</dd>@endif
@if($receipt->bill_date)<dt>{{ __('Bill date') }}</dt><dd>@day($receipt->bill_date)</dd>@endif
@if($receipt->attachment)<dt>{{ __('Photo or PDF of the bill') }}</dt><dd><a href="{{ route('receipts.file', $receipt) }}" target="_blank">{{ __('Open') }}</a></dd>@endif
@if($receipt->remark)<dt>{{ __('Remark') }}</dt><dd>{{ $receipt->remark }}</dd>@endif
@if($receipt->department)<dt>{{ __('Department') }}</dt><dd>{{ $receipt->department->name }}</dd>@endif
<dt>{{ __('Entered by') }}</dt><dd>{{ $receipt->enteredBy() }}, {{ $receipt->created_at?->format('d-m-Y H:i') }}</dd>
@if($receipt->status === 'cancelled')<dt>{{ __('Cancelled by') }}</dt><dd>{{ $receipt->canceller?->name }}: {{ $receipt->cancel_reason }}</dd>@endif</dl></div>
<div class="scroll"><table><thead><tr><th>{{ __('VR no.') }}</th><th>{{ __('Item') }}</th><th class="n">{{ __('Quantity') }}</th></tr></thead><tbody>@foreach($receipt->lines as $l)<tr @class(['hit' => request('vr') == $l->vr_no])><td><b title="{{ \App\Services\Vouchers::explain((string) $l->vr_no, 'in') }}">{{ $l->vr_no }}</b></td><td>{{ $l->item->name }}@if($l->remark) <span class="hint">{{ $l->remark }}</span>@endif</td><td class="n">@qty($l->quantity)</td></tr>@endforeach</tbody></table></div>
@if($receipt->status === 'posted' && $receipt->type === 'purchase' && $whole)@can('receipts.cancel')
@if($receipt->billMissing())<p class="msg warn">{{ __('The party, bill number or bill date is missing. Please fill it in below.') }}</p>@endif
<details class="more" @if($receipt->billMissing() || $errors->any()) open @endif><summary>{{ __('Change party and bill details') }}</summary><form method="post" action="{{ route('receipts.bill', $receipt) }}" class="sheet">@csrf @method('put')
<div class="fields"><p><label for="sup">{{ __('Party / supplier') }}</label><select id="sup" name="supplier_id" data-search @cannot('masters.people') required @endcannot><option value="">{{ __('Choose') }}</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" @selected(old('supplier_id', $receipt->supplier_id) == $s->id)>{{ $s->name }}</option>@endforeach</select></p>
@can('masters.people')<p><label for="np">{{ __('New party') }} <span class="hint">{{ __('if it is not in the list') }}</span></label><input id="np" name="new_party" value="{{ old('new_party') }}" maxlength="150" autocomplete="off"></p>@endcan
<p><label for="inv">{{ __('Bill number') }}</label><input id="inv" name="invoice_no" value="{{ old('invoice_no', $receipt->invoice_no) }}" maxlength="60" required></p>
<p><label for="bd">{{ __('Bill date') }}</label><input id="bd" type="date" name="bill_date" value="{{ old('bill_date', $receipt->bill_date?->toDateString()) }}" max="{{ now()->toDateString() }}" required></p>
<p class="wide"><label for="rem">{{ __('Remark') }}</label><input id="rem" name="remark" value="{{ old('remark', $receipt->remark) }}" maxlength="1000"></p></div>
<p class="hint" style="margin:10px 0 14px">{{ __('Items and quantities do not change here. To correct a quantity, cancel this entry and enter it again.') }}</p><button class="btn main">{{ __('Save') }}</button></form></details>@endcan @endif
@if($receipt->status === 'posted')@can('receipts.cancel')<details class="more"><summary>{{ __('Cancel this entry') }}</summary><form method="post" action="{{ route('receipts.cancel', $receipt) }}" class="sheet">@csrf
<label for="reason">{{ __('Reason') }}</label><input id="reason" name="reason" maxlength="250" required><p class="hint" style="margin:6px 0 14px">{{ __('The entry stays visible and the stock goes back.') }}</p><button class="btn bad">{{ __('Cancel this entry') }}</button></form></details>@endcan @endif
</div></x-layout>
