@php($p = fn ($n) => number_format(100 * $n, 0).'%')
<x-layout :title="__('Dashboard')" wide>
<div class="head dash-head"><h1>{{ __('Dashboard') }} <span>{{ \App\Models\Setting::organisation() }}</span></h1><button class="btn small" type="button" onclick="print()">{{ __('Print or save as PDF') }}</button></div>
<div class="dash-top">
<form class="filters">
  <div><label for="fy">{{ __('Financial year') }}</label><select id="fy" name="fy" data-auto-submit>@foreach($years as $y)<option value="{{ $y->id }}" @selected($y->id === $fy->id)>{{ $y->name }}</option>@endforeach</select></div>
  <div><label for="dep">{{ __('Department') }}</label><select id="dep" name="department" data-auto-submit><option value="">{{ __('All') }}</option>@foreach($departments as $d)<option value="{{ $d->id }}" data-find="{{ $d->seek() }}" @selected(request('department') == $d->id)>{{ $d->name }}</option>@endforeach</select></div>
  <div><label for="it">{{ __('Item') }}</label><select id="it" name="item" data-auto-submit><option value="">{{ __('All') }}</option>@foreach($items as $i)<option value="{{ $i->id }}" data-find="{{ $i->seek() }}" @selected($item?->id === $i->id)>{{ $i->name }}</option>@endforeach</select></div>
  <noscript><button class="btn small">{{ __('Show') }}</button></noscript>
</form>
@include('partials.ask')
</div>
@if(! $x)<p class="sheet empty">{{ __('No goods have been sent yet for this choice.') }}</p>@else
@php($h = $x['head'])
<section class="hero">
  <div class="total"><h2>{{ $a->figure() }}, {{ $fy->name }}</h2>
    <strong data-tip="{{ $a->figure().': '.$a->say($h['n']) }}&#10;{{ __('From :from to :to', ['from' => \App\Support\Fmt::date($a->from), 'to' => \App\Support\Fmt::date($a->to)]) }}">{{ $a->say($h['n'], true) }}</strong>
    @if($h['before'] > 0)<p>{{ $a->running() ? __(':c against the same months of the year before (:n).', ['c' => $h['change'], 'n' => $a->say($h['before'], true)]) : __(':c against the year before (:n).', ['c' => $h['change'], 'n' => $a->say($h['before'], true)]) }}</p>@endif
    @if($h['unpriced'] > 0)<p class="soft">{{ __(':p of the lines have no price yet and are not counted here.', ['p' => $h['unpriced'] < .01 ? '<1%' : $p($h['unpriced'])]) }}</p>@endif
  </div>
  <figure class="woven"><figcaption>{{ $x['weave']['season'] ? __('Most goods are needed in :a, :b and :c', ['a' => $x['weave']['season']['names'][0], 'b' => $x['weave']['season']['names'][1], 'c' => $x['weave']['season']['names'][2]]) : __('Every month since the beginning') }}</figcaption>
    <p class="hint">{{ __('Each row is a financial year, each box a month. The darker the box, the more was given.') }}</p>
    <div class="plot">{!! $x['weave']['svg'] !!}</div>
    <p class="ramp">@if($x['weave']['free'])<i style="background:#fff3cc;border:1px solid #d9c06a"></i><span style="margin-right:auto">{{ __('Given, but no price is set') }}</span>@endif<span>{{ __('Less') }}</span>@foreach(\App\Support\Plot::RAMP as $c)<i style="background:{{ $c }}"></i>@endforeach<span>{{ __('More') }}</span></p></figure>
</section>

<section class="says"><h2>{{ __('What the figures say') }}</h2><ul>@foreach($x['findings'] as [$k, $t, $d])<li class="{{ $k }}"><b>{{ $t }}</b><span>{{ $d }}</span></li>@endforeach</ul></section>

<section class="cards">@foreach($x['cards'] as $c)<div data-tip="{{ $c['tip'] }}" tabindex="0"><h3>{{ $c['label'] }}</h3><strong>{{ $c['n'] }}</strong>{!! $c['spark'] !!}
  <p>@if($c['change'])<b @class(['up' => $c['up'] && ! $c['same'], 'down' => ! $c['up']])>{{ $c['same'] ? '' : ($c['up'] ? '▲' : '▼') }} {{ $c['change'] }}</b> {{ __('a year before: :n', ['n' => $c['was']]) }}@else{{ __('Nothing to compare with yet') }}@endif</p></div>@endforeach</section>

@if($f = $x['forecast'])<section class="chart"><h2>{{ __('The next six months will probably need about :n', ['n' => $a->say($f['sum'], true)]) }}</h2>
  <p class="hint">{{ __('Dark bars are months that were. Pale bars are the forecast; the thin line shows the range in which it will most likely fall.') }}</p>
  <div class="plot">{!! $f['svg'] !!}</div>
  <p class="hint">{{ __("method.{$f['method']}") }} {{ __("trust.{$f['trust']}", ['p' => $p($f['error'])]) }} @if($f['better'] > .05){{ __('That is :p closer than a simple average.', ['p' => $p($f['better'])]) }}@endif</p></section>
@else<p class="sheet hint">{{ __('No forecast for this choice: it needs three years of entries, and years that are alike enough.') }}</p>@endif

<div class="pair">
@if($x['years'])<section class="chart"><h2>{{ __('Year by year') }}</h2><p class="hint">{{ $a->running() || $years->first()->id !== $fy->id ? __('The newest year is not over yet, so its bar will still grow.') : '' }} @if($x['weave']['free']){{ __('Years without prices show no value.') }}@endif</p>@include('partials.chart', ['chart' => $x['years'], 'bare' => true])</section>@endif
@if($x['largest'])<section class="chart"><h2>{{ __('Where the goods went in :year', ['year' => $fy->name]) }}</h2><p class="hint">{{ __('The eight places with the largest amount.') }}</p>@include('partials.chart', ['chart' => $x['largest'], 'bare' => true])</section>@endif
</div>

<div class="pair wide-left">
@if($x['main'])<section class="chart"><h2>{{ __('The goods that matter most') }}</h2><p class="hint">{{ __('A: together the first 80% of the total. B: up to 95%. C: the rest. Look after the A goods first.') }}</p>
  <div class="scroll plain"><table class="abc"><thead><tr><th>{{ __('Item') }}</th><th></th><th class="n">{{ $a->money ? __('Rs.') : __('Quantity') }}</th><th class="n">{{ __('Share') }}</th><th class="n">{{ __('Added up') }}</th></tr></thead><tbody>
  @foreach($x['main'] as $m)<tr data-tip="{{ $m['tip'] }}"><td><i class="class-{{ $m['class'] }}">{{ $m['class'] }}</i> {{ $m['name'] }}</td><td class="track"><span style="width:{{ round($m['width'], 1) }}%"></span></td><td class="n">{{ \App\Support\Chart::short($m['n']) }}</td><td class="n">{{ number_format(100 * $m['share'], 1) }}%</td><td class="n">{{ $p($m['run']) }}</td></tr>@endforeach</tbody></table></div></section>@endif
<section class="chart"><h2>{{ __('Goods that go together') }}</h2><p class="hint">{{ __('When the first item is on a gate pass, how often is the second one on it too? Useful for packing in advance.') }}</p>
  @if($x['together'])<ul class="duo">@foreach($x['together'] as $t)<li data-tip="{{ $t['tip'] }}"><strong>{{ $p($t['share']) }}</strong><span>{{ __('of gate passes with :a also have :b', ['a' => $t['a'], 'b' => $t['b']]) }}</span></li>@endforeach</ul>@else<p class="empty">{{ __('No clear pairs yet for this choice.') }}</p>@endif</section>
</div>

@if($s = $x['places'])<section class="chart"><h2>{{ __('Which places come often, and which have gone quiet') }}</h2><p class="hint">{{ __('Each dot is a place. Further right: it came more often. Higher: it got more. Point at a dot to read everything about it.') }}</p>
  <ul class="key">@foreach($s['key'] as [$n, $c, $k, $g])<li data-s="{{ $g }}"><i style="background:{{ $c }}"></i>{{ $n }} ({{ $k }})</li>@endforeach</ul>
  <div class="plot">{!! $s['svg'] !!}</div>
  <p class="hint">{{ __('Regular: 6 or more gate passes in the last 12 months. Now and then: 1 to 5. New: first time in the last 12 months. Quiet: nothing in the last 12 months.') }} {{ __('Dots that would cover each other stand slightly aside; the exact figures are in the tip.') }}</p></section>@endif

@if($x['stock'])<section class="chart"><h2>{{ __('How long the stock will last') }}</h2><p class="hint">{{ __('Expected need is the average of the same months in the last two years, so winter goods are counted for winter.') }}</p>
  <div class="scroll"><table class="last" data-table><thead><tr><th>{{ __('Item') }}</th><th class="n">{{ __('In stock now') }}</th><th class="n">{{ __('Expected need, 12 months') }}</th><th>{{ __('Runs out around') }}</th><th>{{ __('Advice') }}</th></tr></thead><tbody>
  @foreach($x['stock'] as $r)<tr data-tip="{{ $r['tip'] }}"><td>{{ $r['item']->name }}</td><td class="n">@qty($r['have'])</td><td class="n">{{ $r['use'] > 0 ? \App\Support\Fmt::qty(round($r['use'])) : '–' }}</td><td class="nw">{{ $r['until'] ?? '–' }}</td><td><span class="state {{ $r['state'] }}">{{ __("stockstate.{$r['state']}") }}</span></td></tr>@endforeach</tbody></table></div></section>@endif

<div class="pair">
<section class="chart"><h2>{{ __('Unusual entries') }}</h2><p class="hint">{{ __('Quantities far above what is normal for the item. They may be right, but are worth a second look.') }}</p>
  @if($x['unusual'])<ul class="duo">@foreach($x['unusual'] as $l)<li data-tip="{{ $l['name'] }} {{ $l['vr'] }}&#10;{{ __('Quantity: :n', ['n' => \App\Support\Fmt::qty($l['q'])]) }}&#10;{{ __('Usual quantity: about :n', ['n' => \App\Support\Fmt::qty(round($l['usual']))]) }}"><strong>{{ \App\Support\Fmt::qty(round($l['times'])) }}×</strong><span><a href="{{ route('issues.show', ['issue' => $l['doc'], 'vr' => $l['vr']]) }}">{{ $l['name'] }}: @qty($l['q'])</a> @day($l['day']), {{ $l['to'] }}</span></li>@endforeach</ul>@else<p class="empty">{{ __('Nothing unusual was found in this year.') }}</p>@endif</section>
<section class="chart"><h2>{{ __('How complete the data is') }}</h2><p class="hint">{{ __(':n lines in this year, :all since :date.', ['n' => \App\Support\Fmt::qty($x['quality']['lines']), 'all' => \App\Support\Fmt::qty($x['quality']['all']), 'date' => \App\Support\Fmt::date($x['quality']['since'])]) }}</p>
  @foreach($x['quality']['parts'] as [$l, $n])<div class="meter"><span>{{ $l }}</span><b>{{ $p($n) }}</b><div><i style="width:{{ round(100 * $n) }}%"></i></div></div>@endforeach</section>
</div>

<details class="sheet methods"><summary><h2>{{ __('How these figures are worked out') }}</h2></summary><dl>
@foreach([
 __('Donation value') => __('Quantity of each line multiplied by the price that was valid on its date. Cancelled entries are left out. Returned goods are not taken off.'),
 __('Forecast') => __('Four simple methods are tested on the last 12 months: each month is forecast from what was known one, three and six months before. The most accurate one is used. The range covers 8 of 10 of its past errors.'),
 __('The goods that matter most') => __('ABC or Pareto analysis: goods are ordered by amount and their shares are added up.'),
 __('Goods that go together') => __('Association analysis over all gate passes. A pair is shown when it occurs on at least five gate passes and at least 1.2 times as often as by chance.'),
 __('How long the stock will last') => __('The present balance minus the expected need of each coming month, until nothing is left.'),
 __('Unusual entries') => __('Robust z-score above 3 on the logarithm of the quantity, using the median of the item. Items need at least 12 entries.'),
] as $t => $d)<dt>{{ $t }}</dt><dd>{{ $d }}</dd>@endforeach</dl><p class="hint">{{ __('All of this is worked out on this computer from the entries. Nothing is sent to the internet.') }}</p></details>
<p class="hint dash-foot">{{ __('As of :time.', ['time' => now()->format('d-m-Y H:i')]) }} @if($by){{ __('Analysis by :name.', ['name' => $by]) }}@endif</p>
@endif
</x-layout>
