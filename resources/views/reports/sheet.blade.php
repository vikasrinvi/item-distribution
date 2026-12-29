<x-layout :title="__('Excel sheet report')" wide>
<div class="head"><h1>{{ __('Excel sheet report') }}</h1>
@can('data.export')<a class="btn main" href="{{ route('data.sheet', request()->only('from', 'to', 'vr')) }}">{{ __('Download all sheets (.xlsx)') }}</a><a class="btn" href="{{ route('data.sheet', ['type' => 'xls'] + request()->only('from', 'to', 'vr')) }}">{{ __('Download .xls (older Excel)') }}</a>@endcan</div>
<p class="lead" style="margin-bottom:14px">{{ __('The same sheets as "FREE CLOTH DISTRIBUTION GIFT DETAILS", filled from the register up to today. The download has all :n sheets in one file.', ['n' => count($names)]) }}</p>
<form class="filters"><input type="hidden" name="sheet" value="{{ $at + 1 }}">
  <div><label for="from">{{ __('From date') }}</label><input id="from" type="date" name="from" value="{{ request('from') }}"></div>
  <div><label for="to">{{ __('To date') }}</label><input id="to" type="date" name="to" value="{{ request('to') }}"></div>
  <label class="check"><input type="checkbox" name="vr" value="1" @checked(request('vr'))>{{ __('Show VR numbers in notes') }}</label>
  <button class="btn small">{{ __('Show') }}</button>
</form>
@include('partials.ranges')
@if(request('from'))<p class="hint" style="margin:-6px 0 14px">{{ __('Stock from before the first date is shown as an opening balance.') }}</p>@endif
<div class="tabs" role="navigation" aria-label="{{ __('Sheets') }}">@foreach($names as $i => $n)<a href="{{ route('reports.sheet', ['sheet' => $i + 1] + request()->only('from', 'to', 'vr')) }}" @class(['on' => $i === $at]) @if($i === $at) aria-current="page" @endif>{{ trim($n) }}</a>@endforeach</div>
<div class="scroll"><table class="xl"><tbody>
@foreach($rows as $row)<tr>@foreach($row as $c)<td @if($c['class']) class="{{ $c['class'] }}" @endif @if($c['col'] > 1) colspan="{{ $c['col'] }}" @endif @if($c['row'] > 1) rowspan="{{ $c['row'] }}" @endif @if($c['fill']) style="background:#{{ $c['fill'] }};color:{{ hexdec(substr($c['fill'], 0, 2)) > 150 ? '#000' : '#fff' }}" @endif>{{ $c['text'] }}@if($c['note'])<small>{{ $c['note'] }}</small>@endif</td>@endforeach</tr>
@endforeach</tbody></table></div>
</x-layout>
