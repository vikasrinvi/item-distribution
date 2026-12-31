{{-- The saved photos of $owner, with adding and removing for those who may. --}}
@php($type = \App\Models\Photo::typeOf($owner))
@php($mine = \App\Models\Photo::mayChange(auth()->user(), $type, $owner))
@if($owner->photos->isNotEmpty() || $mine)
<section class="sheet gallery"><h2>{{ __('Photos') }}</h2>
@if($owner->photos->isNotEmpty())<div class="shots">@foreach($owner->photos as $p)<figure>
<a href="{{ route('photos.show', $p) }}" target="_blank" @unless($p->isPdf()) data-zoom @endunless>@if($p->isPdf())<span class="pdf">PDF</span>@else<img src="{{ route('photos.show', $p) }}" alt="{{ $p->name }}" loading="lazy">@endif</a>
<figcaption>{{ $p->created_at?->format('d-m-Y') }}@if($mine)<form method="post" action="{{ route('photos.destroy', $p) }}" data-ask="{{ __('Remove this photo?') }}">@csrf @method('delete')<button aria-label="{{ __('Remove photo') }}">{{ __('Remove') }}</button></form>@endif</figcaption></figure>@endforeach</div>@endif
@if($mine)<form method="post" action="{{ route('photos.store', [$type, $owner->id]) }}" enctype="multipart/form-data">@csrf @include('partials.photos', ['label' => __('Add photos')])<button class="btn small" data-photosave hidden>{{ __('Save the photos') }}</button></form>@endif
</section>@endif
