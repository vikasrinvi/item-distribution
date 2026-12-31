{{-- $chart; $head: a heading of its own is already there --}}
@php($turned = $chart->turned())
<figure class="chart">
  @unless($bare ?? false)<figcaption>{{ $chart->title }}</figcaption>@endunless
  @if($chart->legend())<ul class="key">@foreach($chart->legend() as $s => [$n, $c])<li data-s="{{ $s }}" title="{{ __('Point here to see only this one') }}"><i style="background:{{ $c }}"></i>{{ $n }}</li>@endforeach</ul>@endif
  @if($turned)<button type="button" class="turnit" data-turn hidden title="{{ __('Switch X and Y axis') }}">⇄ <span>{{ __('Switch X and Y axis') }}</span></button>@endif
  <div class="plot">{!! $chart->svg() !!}</div>
  @if($turned)<div class="plot" data-turned hidden>{!! $turned->svg() !!}</div>@endif
</figure>
