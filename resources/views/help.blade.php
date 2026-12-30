@php($h = fn ($s) => \App\Support\Help::html($s))
@php($flow = [['in', __('Goods received'), __('Stock goes up')], ...(\App\Models\Setting::approval() ? [['out', __('Goods sent'), __('Waits for approval')], ['out', __('Reviewed'), __('Stock goes down, gate pass')]] : [['out', __('Goods sent'), __('Stock goes down, gate pass')]]), ['out', __('dispatch.dispatched'), __('With vehicle and driver')], ['in', __('dispatch.delivered'), __('Work finished')]])
<x-layout :title="__('Help')" wide>
<div class="head"><h1>{{ __('Help') }}</h1><button class="btn small" type="button" onclick="print()">{{ __('Print this guide') }}</button></div>
<ol class="flow" aria-label="{{ __('How goods move') }}">@foreach($flow as [$c, $t, $s])<li class="{{ $c }}"><b>{{ $t }}</b><span>{{ $s }}</span></li>@endforeach</ol>
<div class="guide">
<nav class="toc" aria-label="{{ __('Topics') }}"><label for="hq">{{ __('Find in the guide') }}</label><input id="hq" type="search" data-helpfind autocomplete="off">
<ul>@foreach($topics as $k => $t)<li><a href="#{{ $k }}">{{ $t['title'] }}</a></li>@endforeach</ul>
@if($all)<p><a href="{{ route('help') }}">{{ __('Only what I use') }}</a></p>@elseif($more)<p><a href="{{ route('help', ['all' => 1]) }}">{{ __('Show the whole guide') }}</a></p>@endif</nav>
<div class="topics"><p class="sheet empty" data-nohelp hidden>{{ __('Nothing found. Try another word.') }}</p>
@foreach($topics as $k => $t)<section id="{{ $k }}" class="sheet topic"><div class="row"><h2>{{ $t['title'] }}</h2>@if($t['url'])<a class="btn small" href="{{ $t['url'] }}">{{ __('Open this page') }}</a>@endif</div>
<p class="why"><b>{{ __('Why') }}</b> {!! $h($t['why']) !!}</p>
@if($t['steps'])<h3>{{ __('How') }}</h3><ol>@foreach($t['steps'] as $s)<li>{!! $h($s) !!}</li>@endforeach</ol>@endif
@if($t['notes'])<h3>{{ __('Good to know') }}</h3><ul>@foreach($t['notes'] as $s)<li>{!! $h($s) !!}</li>@endforeach</ul>@endif
</section>@endforeach</div></div>
</x-layout>
