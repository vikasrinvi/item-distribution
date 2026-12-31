@props(['title', 'wide' => false])
@php($u = auth()->user())
@php($office = $u && ! $u->isWorker() && ! $u->must_change_password)
<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf" content="{{ csrf_token() }}">
<title>{{ $title }} | {{ __('Sevarth') }}</title>
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="stylesheet" href="{{ asset('app.css') }}?v={{ config('app.version') }}">
<script src="{{ asset('app.js') }}?v={{ config('app.version') }}" defer></script>
</head>
<body class="{{ $u?->isWorker() ? 'worker' : '' }}" data-words="{{ json_encode(['search' => __('Search in this table'), 'filter' => __('Filter by column'), 'clear' => __('Clear'), 'all' => __('All'), 'count' => __(':n of :all rows'), 'none' => __('Nothing found. Try another word.'), 'sum' => __('Total of the rows shown'), 'whole' => __('Excel and PDF hold all rows.'), 'contains' => __('contains'), 'find' => __('Type to find')]) }}">
<header class="top"><div class="top-in">
  <a class="brand" href="{{ route('home') }}"><img src="{{ asset('favicon.svg') }}" alt="" width="30" height="30">{{ __('Sevarth') }}</a>
  @if($u && ! $u->must_change_password)<form class="find" action="{{ route('find') }}" role="search"><label for="q" class="sr">{{ __('Search') }}</label><input id="q" type="search" name="q" value="{{ request()->routeIs('find') ? request('q') : '' }}" maxlength="100" placeholder="{{ $office ? __('VR no., bill, gate pass or item') : __('VR no. or item') }}"><button class="btn small">{{ __('Search') }}</button></form>
  <a class="btn small ai" href="{{ route('chat') }}" @if(request()->routeIs('chat*')) aria-current="page" @endif><svg viewBox="0 0 24 24" width="20" height="20" fill="currentColor" aria-hidden="true"><path d="M10 3l1.900 5.100L17 10l-5.100 1.900L10 17l-1.900-5.100L3 10l5.100-1.900zM18 14l1 2.700 2.700 1-2.700 1L18 21.500l-1-2.800-2.700-1 2.700-1z"/></svg> {{ __('Ask AI') }}</a>
  <a class="btn small help" href="{{ route('help') }}#{{ \App\Support\Help::topicFor() }}"><span aria-hidden="true">?</span> {{ __('Help') }}</a>@endif
  @auth<span class="who">{{ $u->name }} <small>{{ $u->role?->name }}</small></span>@endauth
  <form method="post" class="lang" action="{{ route('language', 'en') }}" aria-label="{{ __('Language') }}">@csrf
    <button formaction="{{ route('language', 'hi') }}" lang="hi" aria-pressed="{{ app()->getLocale() === 'hi' ? 'true' : 'false' }}">हिन्दी</button>
    <button formaction="{{ route('language', 'en') }}" lang="en" aria-pressed="{{ app()->getLocale() === 'en' ? 'true' : 'false' }}">English</button>
  </form>
  @auth
  @if($office)<a class="btn small" href="{{ route('password.edit') }}">{{ __('Change password') }}</a>@endif
  <form method="post" action="{{ route('logout') }}">@csrf<button class="btn small">{{ __('Sign out') }}</button></form>@endauth
</div>
@if($office)
<nav class="bar" aria-label="{{ __('Menu') }}"><details class="burger"><summary>{{ __('Menu') }}</summary></details>
<ul>@foreach(\App\Support\Menu::for($u) as [$label, $to, $on])
  @if(is_array($to))
  <li><details name="menu" class="drop"><summary @class(['on' => $on])>{{ $label }}</summary><div>@foreach($to as [$l, $url, $here])<a href="{{ $url }}" @class(['on' => $here]) @if($here) aria-current="page" @endif>{{ $l }}</a>@endforeach</div></details></li>
  @else<li><a href="{{ $url = $to }}" @class(['on' => $on]) @if($on) aria-current="page" @endif>{{ $label }}</a></li>@endif
@endforeach</ul></nav>
@endif
</header>
<main @class(['wide' => $wide])>@include('partials.messages'){{ $slot }}</main>
</body>
</html>
