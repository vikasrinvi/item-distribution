<x-layout :title="__('My entries')">
<div class="head"><h1>{{ __('My entries') }}</h1><a class="btn" href="{{ route('home') }}">{{ __('Home') }}</a></div>
<form class="filters">@include('partials.search')@include('partials.dates')<button class="btn small">{{ __('Show') }}</button></form>
@include('partials.ranges')
@forelse($entries as ['in' => $in, 'doc' => $d])
<div @class(['entry', 'in' => $in])>
  <div class="row"><span><span class="dir {{ $in ? 'in' : 'out' }}">{{ $in ? __('Goods received') : __('Goods sent') }}</span> @day($in ? $d->received_on : $d->issued_on)</span>
    <span class="tag {{ $d->status }}">{{ \App\Support\Fmt::status($d->status) }}</span></div>
  <p>@include('partials.lines', ['doc' => $d])@if(! $in || $d->destination)<br>{{ $d->destination->name }}@endif</p>
  @if(! $in && $d->status === 'rejected' && \App\Models\Setting::approval())<p class="low">{{ __('Reason') }}: {{ $d->reason }}</p>@endif
  <div class="row" style="justify-content:flex-start;margin-top:8px">
    @if(! $in && $d->editable())<a class="btn small" href="{{ route('issues.edit', $d) }}">{{ $d->status === 'rejected' ? __('Correct it') : __('Change') }}</a>@endif
    @if(! $in && $d->gate_pass_no && $d->status === 'approved')<a class="btn small" href="{{ route('issues.gatepass', $d) }}" target="_blank">{{ __('Print gate pass') }}</a>@endif
  </div>
</div>
@empty
<p class="sheet empty">{{ request('text') || request('from') || request('to') ? __('No entries found.') : __('You have not entered anything yet.') }}</p>
@endforelse
</x-layout>
