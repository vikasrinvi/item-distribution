@php($shots = $owner->photos->reject->isPdf())
@if($shots->isNotEmpty())<span class="thumbs">@foreach($shots->take(3) as $p)<a href="{{ route('photos.show', $p) }}" data-zoom target="_blank"><img class="thumb" src="{{ route('photos.show', $p) }}" alt="{{ __('Photo') }}" loading="lazy"></a>@endforeach</span>@endif
