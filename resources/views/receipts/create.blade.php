@php($worker = auth()->user()->isWorker())
<x-layout :title="__('Goods received')">
<div class="head"><h1 class="dir in">{{ __('Goods received') }}</h1><a class="btn" href="{{ $worker ? route('home') : route('receipts.index') }}">{{ __('Back') }}</a></div>
<form method="post" action="{{ route('receipts.store') }}" enctype="multipart/form-data" data-entry="in" class="goods-in">@csrf
<div class="sheet stack">
  <div class="fields">
    <p><label for="d">{{ __('Date') }}</label><input id="d" type="date" name="received_on" value="{{ old('received_on', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required></p>
    <div class="wide"><span class="label">{{ __('Type') }}</span><div class="choice">
      @foreach($worker ? ['purchase', 'return'] : \App\Models\Receipt::TYPES as $t)<label><input type="radio" name="type" value="{{ $t }}" @checked(old('type', 'purchase') === $t)>{{ __("receipt.$t") }}</label>@endforeach</div></div>
    <p data-show-when="type=return"><label for="dest">{{ __('Returned from') }}</label><select id="dest" name="destination_id" data-where required><option value="">{{ __('Choose') }}</option>@include('partials.options', ['list' => $places, 'value' => old('destination_id')])</select></p>
    <p data-show-when="type=purchase"><label for="sup">{{ __('Supplier') }} <span class="hint">{{ __('if known') }}</span></label><select id="sup" name="supplier_id" data-where><option value="">{{ __('Not known') }}</option>@include('partials.options', ['list' => $suppliers, 'value' => old('supplier_id')])</select></p>
  </div>
</div>
@include('partials.picker', ['chosen' => [], 'showStock' => true])
<details class="more sheet" style="margin-top:18px" @if(old('invoice_no') || old('remark')) open @endif><summary>{{ __('Invoice, remark or photo') }}</summary><div class="fields" style="margin-top:10px">
  <p><label for="inv">{{ __('Invoice number') }}</label><input id="inv" name="invoice_no" value="{{ old('invoice_no') }}" maxlength="60"></p>
  <p><label for="att">{{ __('Photo or PDF of the invoice') }}</label><input id="att" type="file" name="attachment" accept="image/jpeg,image/png,application/pdf"></p>
  <p class="wide"><label for="rem">{{ __('Remark') }}</label><input id="rem" name="remark" value="{{ old('remark') }}" maxlength="1000"></p>
</div></details>
@if(session('repeat'))<label class="check msg warn"><input type="checkbox" name="same_invoice" value="1">{{ __('This is a different receipt with the same invoice number') }}</label>@endif
<div class="savebar"><button class="btn in big">{{ __('Save') }}</button></div>
</form>
<dialog data-summary><h2>{{ __('Is this right?') }}</h2><p><span class="dir in">{{ __('Goods received') }}</span> <span data-to></span></p><dl></dl>
<div class="row"><button class="btn in big" type="button" data-yes>{{ __('Yes, save') }}</button><form method="dialog" style="width:100%"><button class="btn big">{{ __('No, go back') }}</button></form></div></dialog>
</x-layout>
