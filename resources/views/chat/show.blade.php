<x-layout :title="__('Assistant')" wide>
<div class="chat" data-chat="{{ route('chat.ask') }}" data-id="{{ $chat?->id }}" data-failed="{{ __('No answer came. Check the connection and ask again.') }}" data-think="{{ __('Reading your question') }}" data-seconds="{{ __(':n seconds') }}">
<aside class="talks"><a class="btn main" href="{{ route('chat') }}">{{ __('New conversation') }}</a>
@if($chats->isNotEmpty())<h2>{{ __('Earlier conversations') }}</h2><ul data-talks>@foreach($chats as $c)<li><a href="{{ route('chat', $c->id) }}" @if($chat?->id === $c->id) class="on" aria-current="page" @endif>{{ $c->title }}</a></li>@endforeach</ul>@else<ul data-talks></ul>@endif</aside>
<section class="talk">
  <div class="head"><h1>{{ $chat ? $chat->title : __('Ask about the register') }}</h1>@if($chat)<form method="post" action="{{ route('chat.destroy', $chat->id) }}" data-ask="{{ __('Delete this conversation?') }}">@csrf @method('delete')<button class="btn small bad">{{ __('Delete') }}</button></form>@endif</div>
  <div class="turns" data-says aria-live="polite">
  @if($chat)@foreach($chat->messages as $m)@if($m->role === 'user')<article class="say me"><p>{{ $m->text }}</p></article>@else @include('chat.answer', ['m' => $m])@endif @endforeach
  @else<div class="hello" data-hello><p class="lead">{{ __('Type a question in English or Hindi. The answer comes from the entries in this system, and you see the figures it is made from.') }}</p>
    <div class="tries">@foreach($examples as $e)<button type="button" data-try>{{ $e }}</button>@endforeach</div></div>@endif
  </div>
  <form class="compose" data-compose><label for="say" class="sr">{{ __('Your question') }}</label><textarea id="say" name="text" rows="1" maxlength="500" placeholder="{{ __('Type your question') }}" required>{{ $ask }}</textarea><button class="btn main" data-send>{{ __('Ask') }}</button></form>
  <p class="hint under">{{ $smart ? __('The AI model is on. It can only read, never change anything.') : ($python ? __('The assistant can only read, never change anything.') : __('The built-in assistant answers. It can only read, never change anything.')) }}@unless($smart && $python)@can('settings.manage') <a href="{{ route('settings.edit') }}#ai">{{ $python ? __('Switch on the free AI model') : __('Set up the Python assistant') }}</a>@endcan @endunless</p>
</section></div>
<script src="{{ asset('chat.js') }}?v={{ config('app.version') }}" defer></script>
</x-layout>
