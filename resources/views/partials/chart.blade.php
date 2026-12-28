{{-- $chart --}}
<figure class="chart">
  <figcaption>{{ $chart->title }}</figcaption>
  @if($chart->legend())<ul class="key">@foreach($chart->legend() as [$n, $c])<li><i style="background:{{ $c }}"></i>{{ $n }}</li>@endforeach</ul>@endif
  <div class="plot">{!! $chart->svg() !!}</div>
</figure>
