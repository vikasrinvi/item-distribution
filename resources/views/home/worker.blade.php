<x-layout :title="__('Home')">
<h1 class="sr">{{ __('Home') }}</h1>
@if(auth()->user()->itemIds() === [])<p class="msg warn">{{ __('No department is set for you yet, so no goods are shown. Ask the admin.') }}</p>@endif
<div class="tiles">
  @if(\App\Http\Controllers\BulkController::allowed(auth()->user(), 'donate'))<a class="tile both" href="{{ route('bulk.show', 'donate') }}"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 16h24M20 7l9 9-9 9M44 33H20M28 24l-9 9 9 9"/></svg><span>{{ __('Donate directly') }}<small>{{ __('In and out together') }}</small></span></a>@endif
  @can('receipts.create')<a class="tile in" href="{{ route('receipts.create') }}"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M24 5v24M14 20l10 10 10-10M6 30v11h36V30"/></svg>{{ __('Goods received') }}</a>@endcan
  @can('issues.create')<a class="tile out" href="{{ route('issues.create') }}"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M24 30V6M14 15L24 5l10 10M6 30v11h36V30"/></svg>{{ __('Goods sent') }}</a>@endcan
  @can('stock.view')<a class="tile plain" href="{{ route('stock.index') }}"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 41h38M9 41V28h13v13M26 41V28h13v13M17.500 28V15h13v13"/></svg>{{ __('See stock') }}</a>@endcan
  <a class="tile plain" href="{{ route('mine') }}"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 5h28v38H10zM17 15h14M17 24h14M17 33h8"/></svg><span>{{ __('My entries') }}@if($rejected)<small class="low">{{ \App\Models\Setting::approval() ? __(':n sent back', ['n' => $rejected]) : __(':n not finished', ['n' => $rejected]) }}</small>@endif</span></a>
</div>
<p style="margin-top:24px"><a href="{{ route('password.edit') }}">{{ __('Change PIN') }}</a></p>
</x-layout>
