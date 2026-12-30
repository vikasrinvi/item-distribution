@php($worker = auth()->user()->isWorker())
<x-layout :title="__('Goods received')">
<div class="head"><h1 class="dir in">{{ __('Goods received') }}</h1><a class="btn in" href="{{ route('receipts.grid') }}">{{ __('Grid like Excel') }}</a><a class="btn" href="{{ $worker ? route('home') : route('receipts.index') }}">{{ __('Back') }}</a></div>
<form method="post" action="{{ route('receipts.store') }}" enctype="multipart/form-data" data-entry="in" class="goods-in steps">@csrf
<section class="sheet" data-chooser hidden><h2>{{ __('1. Choose the category') }}</h2>
  <div class="cats" role="group" aria-label="{{ __('Category') }}">@foreach($groups as $c => $items)<button type="button" data-cat="{{ $c }}" aria-pressed="false">{{ $items->first()->category->name }}</button>@endforeach</div>
  <div data-items hidden><h2>{{ __('2. Choose the items') }}</h2>
  <div class="chips">@foreach($groups as $c => $items)@foreach($items as $i)<button type="button" data-of="{{ $c }}" data-pick="{{ $i->id }}" aria-pressed="false" hidden>{{ $i->name }}</button>@endforeach @endforeach</div>
  <p class="hint">{{ __('You can choose several items, also from another category.') }}</p></div>
</section>
<section class="sheet"><h2 data-step3>{{ __('3. Quantity') }}</h2><p class="hint" data-nothing hidden>{{ __('Choose an item above. It then appears here.') }}</p>
@include('partials.picker', ['chosen' => []])</section>
<section class="sheet"><h2>{{ __('4. Date and party') }}</h2>
  <div class="fields">
    <p><label for="d">{{ __('Date') }}</label><input id="d" type="date" name="received_on" value="{{ old('received_on', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required></p>
    <p data-show-when="type=return"><label for="dest">{{ __('Returned from') }}</label><select id="dest" name="destination_id" data-where required><option value="">{{ __('Choose') }}</option>@include('partials.options', ['list' => $places, 'value' => old('destination_id')])</select></p>
    <p data-show-when="type=purchase"><label for="sup">{{ __('Party / supplier') }}</label><select id="sup" name="supplier_id" data-where @cannot('masters.people') required @endcannot><option value="">{{ __('Choose') }}</option>@include('partials.options', ['list' => $suppliers, 'value' => old('supplier_id')])</select></p>
    @can('masters.people')<p data-show-when="type=purchase"><label for="np">{{ __('New party') }} <span class="hint">{{ __('if it is not in the list') }}</span></label><input id="np" name="new_party" value="{{ old('new_party') }}" maxlength="150" autocomplete="off"></p>@endcan
    <p data-show-when="type=purchase"><label for="inv">{{ __('Bill number') }} <span class="hint">{{ __('if there is one') }}</span></label><input id="inv" name="invoice_no" value="{{ old('invoice_no') }}" maxlength="60" autocomplete="off"></p>
    <p data-show-when="type=purchase"><label for="bd">{{ __('Bill date') }} <span class="hint">{{ __('if there is one') }}</span></label><input id="bd" type="date" name="bill_date" value="{{ old('bill_date') }}" max="{{ now()->toDateString() }}"></p>
    <p class="wide"><label for="rem">{{ __('Remark') }}</label><input id="rem" name="remark" value="{{ old('remark') }}" maxlength="1000"></p>
  </div>
  <details class="more" @if(old('type', 'purchase') !== 'purchase') open @endif><summary>{{ __('Returned goods, opening stock or photo of the bill') }}</summary><div class="fields" style="margin-top:10px">
    <div class="wide"><span class="label">{{ __('Type') }}</span><div class="choice">
      @foreach($worker ? ['purchase', 'return'] : \App\Models\Receipt::TYPES as $t)<label><input type="radio" name="type" value="{{ $t }}" @checked(old('type', 'purchase') === $t)>{{ __("receipt.$t") }}</label>@endforeach</div></div>
    <p><label for="att">{{ __('Photo or PDF of the bill') }}</label><input id="att" type="file" name="attachment" accept="image/jpeg,image/png,application/pdf"></p>
  </div></details>
</section>
@if(session('repeat'))<label class="check msg warn"><input type="checkbox" name="same_invoice" value="1">{{ __('This is a different receipt with the same bill number') }}</label>@endif
<div class="savebar"><button class="btn in big">{{ __('Save') }}</button></div>
</form>
<dialog data-summary><h2>{{ __('Is this right?') }}</h2><p><span class="dir in">{{ __('Goods received') }}</span> <span data-to></span></p><dl></dl>
<div class="row"><button class="btn in big" type="button" data-yes>{{ __('Yes, save') }}</button><form method="dialog" style="width:100%"><button class="btn big">{{ __('No, go back') }}</button></form></div></dialog>
</x-layout>
