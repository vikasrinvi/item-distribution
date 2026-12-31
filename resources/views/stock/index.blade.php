<x-layout :title="__('Stock')">
@php($p = array_filter(['from' => $from, 'to' => $to]))
<div class="head"><h1>{{ __('Stock') }}</h1>@can('data.export')<a class="btn small" href="{{ route('reports', ['name' => 'stock', 'format' => 'xlsx'] + $p) }}">{{ __('Excel') }}</a><a class="btn small" href="{{ route('reports', ['name' => 'stock', 'format' => 'pdf'] + $p) }}" target="_blank">{{ __('PDF') }}</a>@endcan
@can('reports.view')<a class="btn" href="{{ route('reports', 'years') }}">{{ __('Year-wise stock') }}</a>@endcan</div>
<div class="tabs">@foreach($years as $y)<a href="{{ route('stock.index', ['fy' => $y->id]) }}" @class(['on' => $fy?->id === $y->id])>{{ $y->name }}</a>@endforeach</div>
<form class="filters">@include('partials.dates')<button class="btn small">{{ __('Show') }}</button></form>
<p class="hint" style="margin-bottom:8px">{{ $from ? __('Opening stock on :date.', ['date' => \App\Support\Fmt::date($from)]) : __('Opening stock from the beginning.') }} {{ $now ? __('Closing stock is what is there now.') : __('Closing stock on :date.', ['date' => \App\Support\Fmt::date($to)]) }}</p>
<div class="scroll"><table data-table><thead><tr><th>{{ __('Item') }}</th><th class="n">{{ __('Opening stock') }}</th><th class="n">{{ __('Received') }}</th><th class="n">{{ __('Issued') }}</th><th class="n">{{ __('Corrected') }}</th><th class="n">{{ __('Closing stock') }}</th></tr></thead><tbody>
@foreach($groups as $items)<tr class="group"><td colspan="6">{{ $items->first()->category->name }}</td></tr>
@foreach($items as $i)@php($x = $figures[$i->id] ?? [])@php($q = $x['closing'] ?? 0)<tr><td class="big-t">@can('reports.view')<a href="{{ route('stock.show', ['item' => $i] + $p) }}">{{ $i->name }}</a>@else{{ $i->name }}@endcan</td>
@foreach(['opening', 'received', 'issued', 'corrected'] as $k)<td class="n">@qty($x[$k] ?? 0)</td>@endforeach<td @class(['n', 'big-t', 'low' => $now && $i->minimum_stock && $q < $i->minimum_stock])><b>@qty($q)</b></td></tr>@endforeach @endforeach</tbody></table></div>
</x-layout>
