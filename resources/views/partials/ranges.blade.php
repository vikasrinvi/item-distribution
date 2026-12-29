@php
$t = now()->startOfDay();
$y = $t->month >= 4 ? $t->year : $t->year - 1;
$ranges = [[__('All dates'), null, null], [__('Today'), $t, $t], [__('This month'), $t->copy()->startOfMonth(), $t], [__('Last month'), $t->copy()->subMonthNoOverflow()->startOfMonth(), $t->copy()->subMonthNoOverflow()->endOfMonth()],
    [__('This financial year'), \Illuminate\Support\Carbon::create($y, 4, 1), $t], [__('Last financial year'), \Illuminate\Support\Carbon::create($y - 1, 4, 1), \Illuminate\Support\Carbon::create($y, 3, 31)]];
$q = request()->except('from', 'to', 'fy', 'page', 'format');
@endphp
<p class="ranges">@foreach($ranges as [$l, $a, $b])@php($a = $a?->toDateString())@php($b = $b?->toDateString())<a href="{{ request()->url().'?'.http_build_query($q + array_filter(['from' => $a, 'to' => $b])) }}" @class(['on' => ! request('fy') && request('from') == $a && request('to') == $b])>{{ $l }}</a>@endforeach</p>
