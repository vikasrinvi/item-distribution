@if($paginator->hasPages())
<nav class="pages" aria-label="{{ __('Pages') }}">
  @if($paginator->previousPageUrl())<a class="btn small" href="{{ $paginator->previousPageUrl() }}">{{ __('Back') }}</a>@endif
  <span>{{ __('Page :n of :all', ['n' => $paginator->currentPage(), 'all' => $paginator->lastPage()]) }}</span>
  @if($paginator->nextPageUrl())<a class="btn small" href="{{ $paginator->nextPageUrl() }}">{{ __('Next') }}</a>@endif
</nav>
@endif
