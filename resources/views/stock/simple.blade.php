<x-layout :title="__('Stock')">
<div class="head"><h1>{{ __('Stock') }}</h1><a class="btn" href="{{ route('home') }}">{{ __('Home') }}</a></div>
<div class="scroll"><table data-table="search"><tbody>@foreach($groups as $items)<tr class="group"><td colspan="2">{{ $items->first()->category->name }}</td></tr>
@foreach($items as $i)@php($q = $balances[$i->id] ?? 0)<tr><td style="font-size:20px">{{ $i->name }}</td><td class="n {{ $i->minimum_stock && $q < $i->minimum_stock ? 'low' : '' }}" style="font-size:22px;font-weight:700">@qty($q)</td></tr>@endforeach @endforeach</tbody></table></div>
</x-layout>
