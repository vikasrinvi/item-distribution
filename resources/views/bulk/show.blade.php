@php($u = auth()->user())
@php($tone = ['add' => 'in', 'dispatch' => 'out', 'donate' => 'both'][$kind])
@php($title = \App\Http\Controllers\BulkController::title($kind))
@php($lead = ['add' => __('Goods that come into the store. The stock goes up for every row.'), 'dispatch' => __('Goods that leave the store. The stock goes down for every row.'), 'donate' => __('For goods that go straight to the people, without being stocked first. They are written as received and as sent on the same day, so the stock stays as it is.')][$kind])
<x-layout :title="$title" wide>
<div class="head"><h1>{{ $title }}</h1>
@if($kind === 'add')<a class="btn" href="{{ route('receipts.create') }}">{{ __('One entry at a time') }}</a>@elseif($kind === 'dispatch')<a class="btn" href="{{ route('issues.create') }}">{{ __('One entry at a time') }}</a>@endif
<a class="btn" href="{{ route('home') }}">{{ __('Back') }}</a></div>
<nav class="kinds" aria-label="{{ __('Donation') }}">@foreach(['donate' => ['both', __('In and out together'), 'M4 16h16M14 10l6 6-6 6M44 32H28M34 26l-6 6 6 6'], 'add' => ['in', __('Goods come in'), 'M24 6v24M14 20l10 10 10-10M7 32v9h34v-9'], 'dispatch' => ['out', __('Goods go out'), 'M24 30V6M14 16L24 6l10 10M7 32v9h34v-9']] as $k => [$t, $sub, $path])
@continue(! \App\Http\Controllers\BulkController::allowed($u, $k))
<a href="{{ route('bulk.show', $k) }}" class="{{ $t }}{{ $k === $kind ? ' on' : '' }}" @if($k === $kind) aria-current="page" @endif><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="4.500" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $path }}"/></svg><span><b>{{ \App\Http\Controllers\BulkController::title($k) }}</b>{{ $sub }}</span></a>@endforeach</nav>
<p class="lead">{{ $lead }}</p>
@if($u->itemIds() === [])<p class="msg warn">{{ __('No department is set for you yet, so no goods are shown. Ask the admin.') }}</p>@endif
<form method="post" action="{{ route('bulk.store', $kind) }}" enctype="multipart/form-data" class="bulk tone-{{ $tone }}" data-bulk>@csrf<input type="hidden" name="rows">
<p class="msg error" role="alert" data-error hidden></p>
<section class="sheet bulkhead">
  <div class="fields">
    <p data-field="date"><label for="b-date">{{ __('Date') }}</label><input id="b-date" type="date" name="date" value="{{ old('date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required></p>
    @if($kind !== 'add')<p data-field="place"><label for="b-place">{{ $kind === 'donate' ? __('To whom') : __('Where') }}</label><input id="b-place" name="place" value="{{ old('place') }}" maxlength="150" data-list="places" placeholder="{{ __('Type to find') }}"></p>@endif
    @if($kind === 'add' && count($types) > 1)<p data-field="type"><label for="b-type">{{ __('Type') }}</label><select id="b-type" name="type">@foreach($types as $t)<option value="{{ $t }}" @selected(old('type') === $t)>{{ __("receipt.$t") }}</option>@endforeach</select></p>@endif
    @if($kind !== 'dispatch')<p data-field="party" data-bill><label for="b-party">{{ $kind === 'donate' ? __('Goods came from') : __('Party / supplier') }} @if($kind === 'donate')<span class="hint">{{ __('if known') }}</span>@endif</label><input id="b-party" name="party" value="{{ old('party') }}" maxlength="150" data-list="parties" placeholder="{{ __('Type to find') }}"></p>
    <p data-field="bill" data-bill><label for="b-bill">{{ __('Bill number') }} <span class="hint">{{ __('if there is one') }}</span></label><input id="b-bill" name="bill" value="{{ old('bill') }}" maxlength="60" autocomplete="off"></p>
    <p data-field="bill_date" data-bill><label for="b-billdate">{{ __('Bill date') }} <span class="hint">{{ __('if there is one') }}</span></label><input id="b-billdate" type="date" name="bill_date" value="{{ old('bill_date') }}" max="{{ now()->toDateString() }}"></p>@endif
    @if($kind !== 'add')
    @foreach(['requested_by' => __('Requested by'), 'received_by' => __('Received by')] as $k => $l)<p data-field="{{ $k }}"><label for="b-{{ $k }}">{{ $l }} <span class="hint">{{ __('if known') }}</span></label><select id="b-{{ $k }}" name="{{ $k }}" data-search><option value="">{{ __('Not known') }}</option>@foreach($people as $p)<option value="{{ $p->id }}" data-find="{{ $p->seek() }}" @selected(old($k) == $p->id)>{{ $p->name }}</option>@endforeach</select></p>@endforeach
    @endif
    <p data-field="remark" class="long"><label for="b-remark">{{ __('Remark') }}</label><input id="b-remark" name="remark" value="{{ old('remark') }}" maxlength="1000" autocomplete="off" @if($kind === 'donate') placeholder="{{ __('For example the name of the camp or occasion') }}" @endif></p>
  </div>
  <div class="ticks">
    <label class="check"><input type="checkbox" data-each>{{ ['add' => __('Different date, party or bill in the rows'), 'dispatch' => __('Different date or place in the rows'), 'donate' => __('Different date or receiver in the rows')][$kind] }}</label>
    @if($kind === 'donate')<label class="check"><input type="checkbox" name="handed_over" value="1" checked>{{ __('Already handed over to the receiver') }}</label>@endif
  </div>
</section>
<section class="bulkbox">
  <div class="scroll"><table class="bulktable" data-table-off><thead><tr></tr></thead><tbody></tbody></table></div>
  <div class="bulkadd"><button type="button" class="btn small" data-more>+ {{ __('Add a row') }}</button>
    <label class="all"><span>{{ __('Add every item of a department') }}</span><input data-whole placeholder="{{ __('Type to find') }}"></label>
    <span class="hint">{{ __('Rows copied in Excel can be pasted into the table.') }}</span></div>
</section>
<section class="sheet">@include('partials.photos', ['label' => $kind === 'add' ? __('Photos of the goods or the bill') : __('Photos of the donation')])</section>
<label class="check msg warn" data-repeat @unless($repeat) hidden @endunless><input type="checkbox" name="same_invoice" value="1">{{ __('This is a different receipt with the same bill number') }}</label>
<div class="savebar"><div class="tally" aria-live="polite"><b data-n>0</b> {{ __('items') }} <span class="sep"></span> <b data-q>0</b> {{ __('pieces in all') }}<span class="low" data-short hidden></span></div>
<button class="btn {{ $kind === 'add' ? 'in' : 'main' }}" data-save>{{ ['add' => __('Add to stock'), 'dispatch' => __('Dispatch the goods'), 'donate' => __('Save the donation')][$kind] }}</button></div>
</form>
<noscript><p class="msg error">{{ __('The table needs JavaScript. Use "One entry at a time".') }}</p></noscript>
<script type="application/json" id="bulkdata">{!! json_encode($data + ['say' => ['date' => __('Date'), 'party' => __('Party / supplier'), 'bill' => __('Bill number'), 'bill_date' => __('Bill date'), 'place' => $kind === 'donate' ? __('To whom') : __('Where'), 'department' => __('Department'), 'category' => __('Category'), 'item' => __('Item'),
  'stock' => ['add' => __('Stock after'), 'dispatch' => __('Stays in stock'), 'donate' => __('In stock')][$kind], 'cartons' => __('Cartons'), 'quantity' => __('Quantity'), 'remark' => __('Remark'), 'day' => __('DD-MM-YYYY'), 'baddate' => __('Write the date as DD-MM-YYYY'),
  'newparty' => __('Add new party ":name"'), 'newplace' => __('Add new place ":name"'), 'new' => __('New, will be added'), 'none' => __('Not in the list'), 'remove' => __('Remove row :n'), 'copy' => __('Copy row :n'), 'choose' => __('Choose'), 'instock' => __(':n in stock'), 'only' => __('Only :quantity available'),
  'short' => __('Rows with more than there is in stock: :n'), 'leave' => __('The rows are not saved yet.'), 'failed' => __('Could not save. Check the connection and try again.'), 'saving' => __('Saving...'), 'big' => __('The photos are too big together. Remove some and save again.')]], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
<script src="{{ asset('bulk.js') }}?v={{ config('app.version') }}" defer></script>
</x-layout>
