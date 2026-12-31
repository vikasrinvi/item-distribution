@php($approval = \App\Models\Setting::approval())
@php($open = in_array($issue->status, ['draft', 'submitted'], true))
<x-layout :title="__('Goods sent')">
<div class="head"><h1 class="dir out">{{ __('Goods sent') }}@if($issue->gate_pass_no) #{{ $issue->gate_pass_no }}@endif</h1><span class="tag {{ $issue->status }}">{{ \App\Support\Fmt::status($issue->status) }}</span>@if($issue->receipt_id)<span class="tag direct">{{ __('Direct donation') }}</span>@endif
@if($issue->gate_pass_no && in_array($issue->status, ['approved', 'cancelled'], true))<a class="btn main" href="{{ route('issues.gatepass', $issue) }}" target="_blank">{{ __('Print gate pass') }}</a>@endif
@if($issue->status === 'approved' && $whole)@can('issues.approve')<a class="btn" href="{{ route('issues.correct', $issue) }}">{{ __('Correct this entry') }}</a>@endcan @endif
@if($issue->editable() && $whole)@can('issues.create')<a class="btn" href="{{ route('issues.edit', $issue) }}">{{ __('Change') }}</a>@endcan @endif</div>
<div class="stack">
@if(! $approval && $issue->editable())<p class="msg warn">{{ __('This entry is not finished. The stock has not changed yet.') }}</p>@endif
<div class="sheet"><dl class="facts"><dt>{{ __('Where') }}</dt><dd>{{ $issue->destination->name }}</dd><dt>{{ __('Date') }}</dt><dd>@day($issue->issued_on)@unless(auth()->user()->isWorker())@can('stock.view') <a href="{{ route('stock.index', ['from' => (int) \App\Models\FinancialYear::nameFor($issue->issued_on).'-04-01', 'to' => $issue->issued_on->toDateString()]) }}">{{ __('Stock on this date') }}</a>@endcan @endunless</dd>
@if($issue->requester)<dt>{{ __('Requested by') }}</dt><dd>{{ $issue->requester->name }}</dd>@endif
@if($issue->receiver)<dt>{{ __('Received by') }}</dt><dd>{{ $issue->receiver->name }}</dd>@endif
@if($issue->source)<dt>{{ __('Goods came from') }}</dt><dd>{{ $issue->source->supplier?->name ?? __('Not known') }}@can('receipts.view') <a href="{{ route('receipts.show', $issue->source) }}">{{ __('Entry of goods received') }}</a>@endcan</dd>@endif
@if($issue->remark)<dt>{{ __('Remark') }}</dt><dd>{{ $issue->remark }}</dd>@endif
@if($issue->department)<dt>{{ __('Department') }}</dt><dd>{{ $issue->departmentNames() }}</dd>@endif
@if($issue->dispatch_status)<dt>{{ __('Dispatch') }}</dt><dd>{{ __('dispatch.'.$issue->dispatch_status) }}{{ $issue->vehicle ? ', '.$issue->vehicle->name : '' }}{{ $issue->driver ? ', '.$issue->driver->name : '' }}</dd>@endif
<dt>{{ __('Issued by') }}</dt><dd>{{ $issue->issuedBy() }}, {{ $issue->created_at?->format('d-m-Y H:i') }}</dd>
@if(! $approval && in_array($issue->status, ['submitted', 'rejected'], true))
@elseif($issue->status === 'rejected' && $issue->approver)<dt>{{ __('Sent back by') }}</dt><dd>{{ $issue->approver->name }}</dd>
@elseif($issue->status === 'submitted')<dt>{{ __('Reviewed by') }}</dt><dd>{{ __('Waiting for review') }}</dd>
@elseif($approval && $issue->reviewedBy())<dt>{{ __('Reviewed by') }}</dt><dd>{{ $issue->reviewedBy() }}@if($issue->approved_at && ! $issue->import_batch_id), {{ $issue->approved_at->format('d-m-Y H:i') }}@endif</dd>@endif
@if($issue->canceller)<dt>{{ __('Cancelled by') }}</dt><dd>{{ $issue->canceller->name }}</dd>@endif
@if($issue->reason)<dt>{{ __('Reason') }}</dt><dd>{{ $issue->reason }}</dd>@endif</dl></div>
<div class="scroll"><table><thead><tr><th>{{ __('VR no.') }}</th><th>{{ __('Item') }}</th><th class="n">{{ __('Quantity') }}</th>@if($open)<th class="n">{{ __('In stock') }}</th>@endif</tr></thead><tbody>
@foreach($issue->lines as $l)@php($have = $balances[$l->item_id] ?? 0)<tr @class(['hit' => $l->vr_no && request('vr') == $l->vr_no])><td><b title="{{ \App\Services\Vouchers::explain((string) $l->vr_no, 'out') }}">{{ $l->vr_no }}</b></td><td>{{ $l->item->name }}@if($l->cartons) <span class="hint">{{ __(':n cartons', ['n' => \App\Support\Fmt::qty($l->cartons)]) }}</span>@endif</td><td class="n">@qty($l->quantity)</td>@if($open)<td class="n {{ $l->item->is_stock_tracked && $have < $l->quantity ? 'low' : '' }}">@if($l->item->is_stock_tracked)@qty($have)@endif</td>@endif</tr>@endforeach</tbody></table></div>
@include('partials.gallery', ['owner' => $issue])
@if($whole)@can('issues.approve')
@if($open)<form method="post" action="{{ route('issues.approve', $issue) }}">@csrf<button class="btn main big">{{ $approval ? __('Approve and give gate pass number') : __('Save to stock and give gate pass number') }}</button></form>@endif
@if($approval && $issue->status === 'submitted')<details class="more"><summary>{{ __('Send back for correction') }}</summary><form method="post" action="{{ route('issues.reject', $issue) }}" class="sheet">@csrf<label for="r1">{{ __('What is wrong?') }}</label><input id="r1" name="reason" maxlength="250" required><button class="btn bad" style="margin-top:12px">{{ __('Send back') }}</button></form></details>@endif
@if($issue->status === 'approved')<details class="more"><summary>{{ __('Cancel this entry') }}</summary><form method="post" action="{{ route('issues.cancel', $issue) }}" class="sheet">@csrf<label for="r2">{{ __('Reason') }}</label><input id="r2" name="reason" maxlength="250" required><p class="hint" style="margin:6px 0 14px">{{ $issue->receipt_id ? __('The entry stays visible. The goods received that belong to it are cancelled as well.') : __('The entry stays visible and the stock goes back.') }}</p><button class="btn bad">{{ __('Cancel this entry') }}</button></form></details>@endif
@endcan @endif
</div></x-layout>
