@php($can = auth()->user()->can('reports.build'))
<x-layout :title="__('Report builder')" wide>
<div class="head"><h1>{{ $title ?? __('Report builder') }}</h1>
@can('data.export')@php($q = ['title' => $table->title] + array_filter(array_diff_key($config, $config['fy'] ? ['from' => 1, 'to' => 1] : [])))<a class="btn small" href="{{ route('builder', $q + ['format' => 'xlsx']) }}">{{ __('Excel') }}</a><a class="btn small" href="{{ route('builder', $q + ['format' => 'pdf']) }}" target="_blank">{{ __('PDF') }}</a>@endcan</div>
@include('partials.ask')
<div class="build">
<aside>
  <details class="sheet" @if(! $can) open @endif @if($can && ! isset(request()->query()['rows'])) open @endif><summary><h2>{{ __('Ready-made reports') }}</h2></summary>
    <ul class="links">@foreach($presets as $k => [$n])<li><a href="{{ route('builder', ['preset' => $k]) }}" @class(['on' => ! $ask && ! request('saved') && ! isset(request()->query()['rows']) && request('preset', 'month') === $k])>{{ $n }}</a></li>@endforeach</ul></details>
  @if($saved->isNotEmpty())<details class="sheet" open><summary><h2>{{ __('Saved reports') }}</h2></summary><ul class="links">@foreach($saved as $s)<li><a href="{{ route('builder', ['saved' => $s->id]) }}" @class(['on' => $open?->id === $s->id])>{{ $s->name }}</a>@if($s->is_shared)<span class="hint">{{ __('shared') }}</span>@endif</li>@endforeach</ul></details>@endif
  @if($can)
  <form class="sheet stack-s" action="{{ route('builder') }}" id="build"><h2>{{ __('Make your own report') }}</h2>
    <fieldset><legend>{{ __('Show by (X axis)') }}</legend>@for($i = 0; $i < 3; $i++)<select name="rows[]" aria-label="{{ __('Show by (X axis)') }} {{ $i + 1 }}">@if($i)<option value="">{{ __('and then by...') }}</option>@endif @foreach($dimensions as $k => $l)<option value="{{ $k }}" @selected(($config['rows'][$i] ?? null) === $k)>{{ $l }}</option>@endforeach</select>@endfor</fieldset>
    <p><label for="col">{{ __('Compare (one colour each)') }}</label><select id="col" name="col"><option value="">{{ __('By itself: what I choose below') }}</option><option value="none" @selected($config['together'])>{{ __('Nothing, add everything up') }}</option>@foreach($dimensions as $k => $l)<option value="{{ $k }}" @selected($config['col'] === $k)>{{ $l }}</option>@endforeach</select></p>
    <fieldset><legend>{{ __('Figures (Y axis)') }}</legend>@foreach($measures as $k => [$l])<label class="check"><input type="checkbox" name="measures[]" value="{{ $k }}" @checked(in_array($k, $config['measures'], true))>{{ $l }}</label>@endforeach</fieldset>
    <p><label for="chart">{{ __('Chart') }}</label><select id="chart" name="chart">@foreach(\App\Services\ReportBuilder::CHARTS as $k)<option value="{{ $k }}" @selected($config['chart'] === $k)>{{ __("chart.$k") }}</option>@endforeach</select></p>
    <label class="check"><input type="checkbox" name="flip" value="1" @checked($config['flip'])>{{ __('Switch X and Y axis') }}</label>
    <fieldset><legend>{{ __('Period') }}</legend><select name="fy" aria-label="{{ __('Financial year') }}"><option value="">{{ __('All years') }}</option>@foreach($years as $y)<option value="{{ $y->id }}" @selected($config['fy'] === $y->id)>{{ $y->name }}</option>@endforeach</select>
      <span class="two"><label>{{ __('From date') }}<input type="date" name="from" value="{{ $config['fy'] ? '' : $config['from'] }}"></label><label>{{ __('To date') }}<input type="date" name="to" value="{{ $config['fy'] ? '' : $config['to'] }}"></label></span></fieldset>
    @foreach($lists as $k => [$l, $os])@if($os->isNotEmpty())<details class="pickmany" @if($config[$k]) open @endif><summary>{{ $l }} @if($config[$k])<span class="tag">{{ count($config[$k]) }}</span>@else<span class="hint">{{ __('all') }}</span>@endif</summary><div>@foreach($os as $o)<label class="check"><input type="checkbox" name="{{ $k }}[]" value="{{ $o->id }}" @checked(in_array($o->id, $config[$k], true))>{{ $o->name }}</label>@endforeach</div></details>@endif @endforeach
    <span class="two"><label>{{ __('Order') }}<select name="sort">@foreach(['name' => __('By name or date'), 'high' => __('Largest first'), 'low' => __('Smallest first')] as $k => $l)<option value="{{ $k }}" @selected($config['sort'] === $k)>{{ $l }}</option>@endforeach</select></label>
    <label>{{ __('Rows to show') }}<input type="number" name="limit" min="1" max="1000" value="{{ $config['limit'] }}" placeholder="{{ __('all') }}"></label></span>
    <button class="btn main big">{{ __('Show report') }}</button>
  </form>
  <details class="sheet"><summary><h2>{{ __('Save this report') }}</h2></summary><form method="post" action="{{ route('builder.store') }}" class="stack-s">@csrf
    @foreach($config as $k => $v)@if(is_array($v))@foreach($v as $x)<input type="hidden" name="{{ $k }}[]" value="{{ $x }}">@endforeach @elseif($v !== null && ! ($config['fy'] && in_array($k, ['from', 'to'])))<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endif @endforeach
    <p><label for="rname">{{ __('Name') }}</label><input id="rname" name="name" maxlength="120" required value="{{ $open?->user_id === auth()->id() ? $open->name : '' }}"></p>
    @can('reports.share')<label class="check"><input type="checkbox" name="is_shared" value="1" @checked($open?->is_shared)>{{ __('Everyone may open it') }}</label>@endcan
    <button class="btn">{{ __('Save report') }}</button></form>
    @if($open && ($open->user_id === auth()->id() || auth()->user()->isAdmin()))<form method="post" action="{{ route('builder.destroy', $open) }}" data-ask="{{ __('Delete this saved report?') }}" style="margin-top:12px">@csrf @method('delete')<button class="btn bad small">{{ __('Delete this saved report') }}</button></form>@endif
  </details>
  @endif
</aside>
<section class="stack">
  <p class="hint">{{ $table->subtitle }}</p>
  @if($insights)<div class="says plain"><h2>{{ __('In short') }}</h2><p>{{ implode(' ', $insights) }}</p></div>@endif
  @if($can)@php($link = fn (array $x) => route('builder', array_filter(array_merge(array_diff_key($config, $config['fy'] ? ['from' => 1, 'to' => 1] : []), $x))))
  <div class="tools" role="group" aria-label="{{ __('Chart') }}">@foreach(\App\Services\ReportBuilder::CHARTS as $k)<a href="{{ $link(['chart' => $k]) }}" @class(['on' => $config['chart'] === $k]) @if($config['chart'] === $k) aria-current="true" @endif>{{ __("chart.$k") }}</a>@endforeach
  @if(in_array($config['chart'], ['bar', 'stacked'], true))<a class="turn" href="{{ $link(['flip' => ! $config['flip']]) }}">⇄ {{ __('Switch X and Y axis') }}</a>@endif
  @if($config['col'] && count($config['rows']) === 1)<a class="turn" href="{{ $link(['rows' => [$config['col']], 'col' => $config['rows'][0]]) }}">{{ __('Swap :a and :b', ['a' => $dimensions[$config['rows'][0]], 'b' => $dimensions[$config['col']]]) }}</a>@endif</div>@endif
  @if($charts)<div @class(['many' => count($charts) > 1 && $config['chart'] === 'small', 'stack' => true])>@foreach($charts as $chart)@include('partials.chart')@endforeach</div>@endif
  @include('partials.datatable')
</section>
</div>
</x-layout>
