<x-layout :title="__('Financial years')">
<div class="head"><h1>{{ __('Financial years') }}</h1><a class="btn" href="{{ route('reports', 'years') }}">{{ __('Year-wise stock') }}</a></div>
<p class="lead">{{ __('The closing stock of a year is always the opening stock of the next one. It is worked out from the entries, so a correction in an old year moves on by itself.') }}</p>
<div class="stack">@foreach($years as $y)<section class="sheet"><div class="row" style="justify-content:space-between"><h2>{{ $y->name }} <span class="tag {{ $y->closed_at ? 'cancelled' : 'approved' }}">{{ $y->closed_at ? __('Closed') : __('Open') }}</span></h2>@can('reports.view')<a class="btn small" href="{{ route('reports', ['name' => 'stock', 'fy' => $y->id]) }}">{{ __('Stock of this year') }}</a>@endcan</div>
<p>@day($y->starts_on) – @day($y->ends_on)</p>
@can('data.all')
@if($y->closed_at)<p style="margin:8px 0 0">{{ __('Closed on :date. Entries and prices of this year cannot change.', ['date' => \App\Support\Fmt::date($y->closed_at)]) }}</p><details class="more"><summary>{{ __('Reopen this year') }}</summary><form method="post" action="{{ route('years.reopen', $y) }}">@csrf<label for="re{{ $y->id }}">{{ __('Reason to reopen') }}</label><input id="re{{ $y->id }}" name="reason" required maxlength="250"><button class="btn bad" style="margin-top:12px">{{ __('Reopen this year') }}</button></form></details>
@elseif($y->ends_on->endOfDay()->isPast())<p style="margin:8px 0 12px">{{ __('After closing, entries and prices of this year cannot change.') }}</p><form method="post" action="{{ route('years.close', $y) }}" data-ask="{{ __('Close this financial year?') }}">@csrf<button class="btn bad">{{ __('Close this year') }}</button></form>
@else<p style="margin-top:8px">{{ __('This year can be closed after :date.', ['date' => \App\Support\Fmt::date($y->ends_on)]) }}</p>@endif @endcan</section>@endforeach</div>
</x-layout>
