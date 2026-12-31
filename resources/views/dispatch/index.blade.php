@php($can = auth()->user()->can('dispatch.manage'))
<x-layout :title="__('Dispatch and delivery')">
<div class="head"><h1>{{ __('Dispatch and delivery') }}</h1>@include('partials.download')</div>
<div class="tabs">@foreach([...\App\Models\Issue::DISPATCH, 'all'] as $s)<a href="{{ route('dispatch.index', ['status' => $s] + request()->except('page')) }}" @class(['on' => $s === $status])>{{ $s === 'all' ? __('All') : __("dispatch.$s") }} {{ $s === 'all' ? $counts->sum() : ($counts[$s] ?? 0) }}</a>@endforeach</div>
<form class="filters"><input type="hidden" name="status" value="{{ $status }}">
  @include('partials.search')
  <div class="vrbox"><label for="vr">{{ __('VR no.') }}</label><input id="vr" name="vr" value="{{ request('vr') }}" maxlength="30" autocomplete="off" placeholder="{{ \App\Services\Vouchers::series('out', now()->toDateString()) }}-15"></div>
  @include('partials.dates')
  @foreach(['vehicle' => [__('Vehicle'), $vehicles], 'driver' => [__('Driver'), $drivers]] as $n => [$l, $os])<div><label for="f{{ $n }}">{{ $l }}</label><select id="f{{ $n }}" name="{{ $n }}"><option value="">{{ __('All') }}</option>@foreach($os as $o)<option value="{{ $o->id }}" data-find="{{ $o->seek() }}" @selected(request($n) == $o->id)>{{ $o->name }}</option>@endforeach</select></div>@endforeach
  <button class="btn small">{{ __('Show') }}</button></form>
@include('partials.ranges')
@forelse($issues as $i)
<article class="entry way-{{ $i->dispatch_status }}"><div class="row"><span><b>#{{ $i->gate_pass_no }}</b> @day($i->issued_on) <b>{{ $i->destination->name }}</b></span><span class="tag {{ $i->dispatch_status === 'delivered' ? 'approved' : ($i->dispatch_status === 'pending' ? 'submitted' : '') }}">{{ __('dispatch.'.$i->dispatch_status) }}</span></div>
  <p>@include('partials.lines', ['doc' => $i])</p>
  @include('partials.thumbs', ['owner' => $i])
  @if($i->dispatched_on)<p class="hint">{{ __('Dispatched on') }} @day($i->dispatched_on){{ $i->vehicle ? ', '.$i->vehicle->name : '' }}{{ $i->driver ? ', '.$i->driver->name : '' }}@if($i->delivered_on). {{ __('Delivered on') }} @day($i->delivered_on){{ $i->delivery_note ? ': '.$i->delivery_note : '' }}@endif</p>@endif
  @if($can && ! $i->lines->every(fn ($l) => auth()->user()->mayUse($l->item_id)))<p class="hint">{{ __('Only a person of every department on this gate pass can change it.') }}</p>
  @elseif($can)<div class="row act">
  @if($i->dispatch_status === 'pending')<form method="post" action="{{ route('dispatch.update', $i) }}" class="inline">@csrf @method('put')<input type="hidden" name="step" value="dispatch">
    <label>{{ __('Vehicle') }}<select name="vehicle_id"><option value="">{{ __('Not known') }}</option>@foreach($vehicles as $v)<option value="{{ $v->id }}" data-find="{{ $v->seek() }}">{{ $v->name }}</option>@endforeach</select></label>
    <label>{{ __('Driver') }}<select name="driver_id"><option value="">{{ __('Not known') }}</option>@foreach($drivers as $v)<option value="{{ $v->id }}" data-find="{{ $v->seek() }}">{{ $v->name }}</option>@endforeach</select></label>
    <label>{{ __('Date') }}<input type="date" name="dispatched_on" value="{{ now()->toDateString() }}" min="{{ $i->issued_on->toDateString() }}" max="{{ now()->toDateString() }}" required></label>
    <button class="btn main">{{ __('Dispatch') }}</button></form>
  @else @if($i->dispatch_status === 'dispatched')<form method="post" action="{{ route('dispatch.update', $i) }}" class="inline" enctype="multipart/form-data">@csrf @method('put')<input type="hidden" name="step" value="deliver">
    <label>{{ __('Delivered on') }}<input type="date" name="delivered_on" value="{{ now()->toDateString() }}" min="{{ $i->dispatched_on?->toDateString() }}" max="{{ now()->toDateString() }}" required></label>
    <label>{{ __('Remark') }}<input name="delivery_note" maxlength="250"></label><label>{{ __('Photo as proof') }}<input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf"></label><button class="btn in">{{ __('Mark delivered') }}</button></form>@endif
    <form method="post" action="{{ route('dispatch.update', $i) }}">@csrf @method('put')<input type="hidden" name="step" value="undo"><button class="btn small">{{ __('Go one step back') }}</button></form>@endif
  <a class="btn small" href="{{ route('issues.gatepass', $i) }}" target="_blank">{{ __('Print gate pass') }}</a></div>@endif
</article>
@empty<p class="sheet empty">{{ $status === 'pending' ? __('No goods are waiting for dispatch.') : __('No entries found.') }}</p>@endforelse
@include('partials.count', ['of' => $issues])
</x-layout>
