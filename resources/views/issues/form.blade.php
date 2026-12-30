@php($approval = \App\Models\Setting::approval())
@php($worker = auth()->user()->isWorker())
<x-layout :title="__('Goods sent')">
<div class="head"><h1 class="dir out">{{ __('Goods sent') }}</h1><a class="btn" href="{{ $worker ? route($issue->exists ? 'mine' : 'home') : route('issues.index') }}">{{ __('Back') }}</a></div>
@if($approval && $issue->status === 'rejected')<p class="msg error">{{ __('Sent back') }}: {{ $issue->reason }}</p>@endif
<form method="post" action="{{ $issue->exists ? route('issues.update', $issue) : route('issues.store') }}" data-entry="out" data-available="{{ route('stock.available') }}" data-today="{{ now()->toDateString() }}" data-say="{{ __(':n in stock') }}" data-sayday="{{ __(':n can be sent on this date') }}" data-sayonly="{{ __('Only :quantity available') }}">@csrf @if($issue->exists)@method('put')@endif
<div class="sheet"><div class="fields">
  <p><label for="dest">{{ __('Where') }}</label><select id="dest" name="destination_id" data-where required><option value="">{{ __('Choose') }}</option>@include('partials.options', ['list' => $places, 'value' => old('destination_id', $issue->destination_id)])</select></p>
  <p><label for="d">{{ __('Date') }}</label><input id="d" type="date" name="issued_on" value="{{ old('issued_on', $issue->issued_on?->toDateString()) }}" max="{{ now()->toDateString() }}" required></p>
  @unless($worker)
  <p><label for="req">{{ __('Requested by') }}</label><select id="req" name="requested_by"><option value="">{{ __('Not known') }}</option>@include('partials.options', ['list' => $people, 'value' => old('requested_by', $issue->requested_by)])</select></p>
  <p><label for="rec">{{ __('Received by') }}</label><select id="rec" name="received_by"><option value="">{{ __('Not known') }}</option>@include('partials.options', ['list' => $people, 'value' => old('received_by', $issue->received_by)])</select></p>
  @endunless
</div></div>
@include('partials.picker', ['chosen' => $issue->lines->mapWithKeys(fn ($l) => [$l->item_id => ['q' => $l->quantity, 'c' => $l->cartons]])->all()])
<details class="more sheet" style="margin-top:18px" @if(old('remark', $issue->remark)) open @endif><summary>{{ $worker ? __('Who took the goods, or a remark') : __('Remark') }}</summary><div class="fields" style="margin-top:10px">
  @if($worker)<p><label for="rec">{{ __('Received by') }}</label><select id="rec" name="received_by"><option value="">{{ __('Not known') }}</option>@include('partials.options', ['list' => $people, 'value' => old('received_by', $issue->received_by)])</select></p>@if($issue->requested_by)<input type="hidden" name="requested_by" value="{{ $issue->requested_by }}">@endif @endif
  <p class="wide"><label for="rem">{{ __('Remark') }}</label><input id="rem" name="remark" value="{{ old('remark', $issue->remark) }}" maxlength="1000"></p>
</div></details>
<div class="savebar">
  @if(! $approval)<button class="btn main big" name="do" value="save">{{ __('Save') }}</button>@unless($worker)<button class="btn big" name="do" value="draft">{{ __('Save as draft') }}</button>@endunless
  @elsecan('issues.approve')<button class="btn main big" name="do" value="approve">{{ __('Save and approve') }}</button><button class="btn big" name="do" value="submit">{{ __('Save for approval') }}</button><button class="btn big" name="do" value="draft">{{ __('Save as draft') }}</button>
  @else<button class="btn main big" name="do" value="submit">{{ __('Save') }}</button>@endif
</div>
</form>
<dialog data-summary><h2>{{ __('Is this right?') }}</h2><p><span class="dir out">{{ __('Goods sent') }}</span> <b data-to></b></p><dl></dl>
<div class="row"><button class="btn main big" type="button" data-yes>{{ __('Yes, save') }}</button><form method="dialog" style="width:100%"><button class="btn big">{{ __('No, go back') }}</button></form></div></dialog>
</x-layout>
