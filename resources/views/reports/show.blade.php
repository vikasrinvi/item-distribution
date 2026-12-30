<x-layout :title="$table->title" wide>
<div class="head"><h1>{{ $table->title }}</h1>@include('partials.download')</div>
<div class="tabs">@foreach(\App\Services\ReportService::NAMES as $r)<a href="{{ route('reports', $r) }}" @class(['on' => $r === $name])>{{ \App\Services\ReportService::title($r) }}</a>@endforeach</div>
<form class="filters" action="{{ route('reports', $name) }}">
  @if(in_array('vr', $filters, true))<div class="vrbox"><label for="vr">{{ __('VR no.') }}</label><input id="vr" name="vr" value="{{ request('vr') }}" maxlength="30" autocomplete="off" placeholder="{{ \App\Services\Vouchers::series($name === 'sent' ? 'out' : 'in', now()->toDateString()) }}-15"></div>@endif
  <div><label for="fy">{{ __('Financial year') }}</label><select id="fy" name="fy"><option value="">{{ __('All') }}</option>@foreach($years as $y)<option value="{{ $y->id }}" @selected(request('fy') == $y->id)>{{ $y->name }}</option>@endforeach</select></div>
  <div><label for="from">{{ __('From date') }}</label><input id="from" type="date" name="from" value="{{ request('from') }}"></div>
  <div><label for="to">{{ __('To date') }}</label><input id="to" type="date" name="to" value="{{ request('to') }}"></div>
  @foreach(['item' => [__('Item'), $items], 'destination' => [__('Destination'), $places], 'person' => [__('Person'), $people], 'supplier' => [__('Party / supplier'), $suppliers]] as $n => [$l, $os])@if(in_array($n, $filters, true))
  <div><label for="f-{{ $n }}">{{ $l }}</label><select id="f-{{ $n }}" name="{{ $n }}" data-search><option value="">{{ $name === 'ledger' ? __('Choose') : __('All') }}</option>@foreach($os as $o)<option value="{{ $o->id }}" @selected(request($n) == $o->id)>{{ $o->name }}</option>@endforeach</select></div>@endif @endforeach
  <button class="btn small">{{ __('Show') }}</button>
</form>
@include('partials.ranges')
@if($name === 'ledger' && ! request('item'))<p class="sheet empty">{{ __('Choose an item to see its ledger.') }}</p>@else<p class="hint" style="margin-bottom:8px">{{ $table->subtitle }}</p>@include('partials.datatable')@endif
</x-layout>
