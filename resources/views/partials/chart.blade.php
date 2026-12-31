{{-- $chart --}}
<figure class="chart">
  <figcaption>{{ $chart->title }}</figcaption>
  @if($chart->legend())<ul class="key">@foreach($chart->legend() as $s => [$n, $c])<li data-s="{{ $s }}" title="{{ __('Point here to see only this one') }}"><i style="background:{{ $c }}"></i>{{ $n }}</li>@endforeach</ul>@endif
  <div class="plot">{!! $chart->svg() !!}</div>
</figure>
