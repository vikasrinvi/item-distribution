<x-layout :title="__('Stock')">
<div class="head"><h1>{{ __('Stock') }}</h1>@if(auth()->user()->isWorker())<a class="btn" href="{{ route('home') }}">{{ __('Home') }}</a>@else @can('data.export')<a class="btn small" href="{{ route('reports', ['name' => 'stock', 'format' => 'xlsx']) }}">{{ __('Excel') }}</a><a class="btn small" href="{{ route('reports', ['name' => 'stock', 'format' => 'pdf']) }}" target="_blank">{{ __('PDF') }}</a>@endcan @endif</div>
<div class="scroll"><table><tbody>@foreach($groups as $items)<tr class="group"><td colspan="2">{{ $items->first()->category->name }}</td></tr>
@foreach($items as $i)@php($q = $balances[$i->id] ?? 0)<tr><td style="font-size:20px">@can('reports.view')<a href="{{ route('stock.show', $i) }}">{{ $i->name }}</a>@else{{ $i->name }}@endcan</td><td class="n {{ $i->minimum_stock && $q < $i->minimum_stock ? 'low' : '' }}" style="font-size:22px;font-weight:700">@qty($q)</td></tr>@endforeach @endforeach</tbody></table></div>
</x-layout>
