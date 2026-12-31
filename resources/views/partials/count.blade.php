{{-- $of: a page of a long list --}}
@if($of->total())<div class="under"><span class="hint">{{ __(':a to :b of :n', ['a' => \App\Support\Fmt::qty($of->firstItem() ?? 0), 'b' => \App\Support\Fmt::qty($of->lastItem() ?? 0), 'n' => \App\Support\Fmt::qty($of->total())]) }}@if(request('text')) {{ __('found for ":text"', ['text' => request('text')]) }}@endif</span>
@if($of->total() > 20)<span class="hint">{{ __('On one page:') }} @foreach([null, 100, 500] as $n)<a href="{{ request()->fullUrlWithQuery(['per' => $n, 'page' => null]) }}" @class(['on' => (int) request('per') === (int) $n])>{{ $n ?? __('few') }}</a> @endforeach</span>@endif</div>@endif
{{ $of->links() }}
