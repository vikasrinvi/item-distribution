@php($worker = auth()->user()->isWorker())
<x-layout :title="__('Goods received: grid')" wide>
<div class="head"><h1 class="dir in">{{ __('Goods received: grid') }}</h1><a class="btn" href="{{ route('receipts.create') }}">{{ __('One entry at a time') }}</a><a class="btn" href="{{ $worker ? route('home') : route('receipts.index') }}">{{ __('Back') }}</a></div>
<p class="lead">{{ __('Fill it like an Excel sheet. Type a few letters to find an item or party. Press Enter for the next box. You can also copy rows from Excel and paste them here.') }}</p>
<form method="post" action="{{ route('receipts.grid.store') }}" id="gridform">@csrf<input type="hidden" name="rows">
<div class="scroll gridwrap"><table class="grid" data-grid><thead><tr><th class="no"><span class="sr">{{ __('No.') }}</span></th><th>{{ __('Date') }}</th><th>{{ __('Party / supplier') }}</th><th>{{ __('Bill number') }}</th><th>{{ __('Bill date') }}</th><th>{{ __('Item') }}</th><th>{{ __('Cartons') }}</th><th>{{ __('Quantity') }}</th><th>{{ __('Unit') }}</th><th>{{ __('Remark') }}</th><th><span class="sr">{{ __('Remove') }}</span></th></tr></thead><tbody></tbody></table></div>
@if($repeat)<label class="check msg warn" style="margin-top:14px"><input type="checkbox" name="same_invoice" value="1">{{ __('This is a different receipt with the same bill number') }}</label>@endif
<div class="savebar"><button type="button" class="btn" data-more>{{ __('Add 10 rows') }}</button><span class="gridsum" data-sum aria-live="polite"></span><button class="btn in" data-save>{{ __('Save all rows') }}</button></div>
</form>
<p class="hint">{{ __('The date, party and bill are copied from the row above when you choose an item. Rows with the same date, party and bill are saved together. The bill number and bill date may stay empty. Each item gets its VR number when you save.') }} {{ __('For returned goods or opening stock, use "One entry at a time".') }}</p>
<noscript><p class="msg error">{{ __('The grid needs JavaScript. Use "One entry at a time".') }}</p></noscript>
<script type="application/json" id="griddata">{!! json_encode(['items' => $items, 'parties' => $parties, 'newParty' => $newParty, 'rows' => $rows, 'wrong' => (object) $wrong, 'today' => now()->toDateString(), 'say' => ['day' => __('DD-MM-YYYY'), 'baddate' => __('Write the date as DD-MM-YYYY'), 'add' => __('Add new party ":name"'), 'new' => __('New party, will be added'), 'none' => __('Not in the list'), 'remove' => __('Remove row :n'), 'sum' => __(':n rows, total quantity :q'), 'leave' => __('The rows are not saved yet.')]], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
<script src="{{ asset('grid.js') }}?v={{ config('app.version') }}" defer></script>
</x-layout>
