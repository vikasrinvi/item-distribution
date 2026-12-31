<x-layout :title="__('Correct goods received')">
<div class="head"><h1 class="dir in">{{ __('Correct goods received') }}</h1><a class="btn" href="{{ route('receipts.show', $receipt) }}">{{ __('Back') }}</a></div>
<p class="lead">{{ __('Change what is wrong and save. The stock of this date and of every later day follows by itself. The VR numbers stay, and the change is kept in the log.') }}</p>
<form method="post" action="{{ route('receipts.update', $receipt) }}" class="stack">@csrf @method('put')
<div class="sheet"><div class="fields">
<p><label for="d">{{ __('Date') }}</label><input id="d" type="date" name="received_on" value="{{ old('received_on', $receipt->received_on->toDateString()) }}" max="{{ now()->toDateString() }}" required></p>
@if($receipt->type === 'purchase')<p><label for="sup">{{ __('Party / supplier') }}</label><select id="sup" name="supplier_id" data-search @cannot('masters.people') required @endcannot><option value="">{{ __('Choose') }}</option>@foreach($suppliers as $s)<option value="{{ $s->id }}" data-find="{{ $s->seek() }}" @selected(old('supplier_id', $receipt->supplier_id) == $s->id)>{{ $s->name }}</option>@endforeach</select></p>
@can('masters.people')<p><label for="np">{{ __('New party') }} <span class="hint">{{ __('if it is not in the list') }}</span></label><input id="np" name="new_party" value="{{ old('new_party') }}" maxlength="150" autocomplete="off"></p>@endcan
<p><label for="inv">{{ __('Bill number') }} <span class="hint">{{ __('if there is one') }}</span></label><input id="inv" name="invoice_no" value="{{ old('invoice_no', $receipt->invoice_no) }}" maxlength="60"></p>
<p><label for="bd">{{ __('Bill date') }} <span class="hint">{{ __('if there is one') }}</span></label><input id="bd" type="date" name="bill_date" value="{{ old('bill_date', $receipt->bill_date?->toDateString()) }}" max="{{ now()->toDateString() }}"></p>
@elseif($receipt->type === 'return')<p><label for="dest">{{ __('Returned from') }}</label><select id="dest" name="destination_id" data-search required><option value="">{{ __('Choose') }}</option>@foreach($places as $s)<option value="{{ $s->id }}" data-find="{{ $s->seek() }}" @selected(old('destination_id', $receipt->destination_id) == $s->id)>{{ $s->name }}</option>@endforeach</select></p>@endif
<p class="wide"><label for="rem">{{ __('Remark') }}</label><input id="rem" name="remark" value="{{ old('remark', $receipt->remark) }}" maxlength="1000"></p></div></div>
@include('partials.correct', ['doc' => $receipt, 'remarks' => true])
<div class="savebar"><button class="btn in big">{{ __('Save the correction') }}</button></div></form>
</x-layout>
