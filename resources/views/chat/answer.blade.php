{{-- $m: ChatMessage of the assistant --}}
@php($d = $m->data ?? [])
<article class="say bot"><img class="face" src="{{ asset('favicon.svg') }}" alt="" width="30" height="30"><div class="words">
@if(! empty($d['note']))<p class="hint">{{ $d['note'] }}</p>@endif
<div class="text">{!! $m->html() !!}</div>
@if(! empty($d['odd']))<p class="msg warn">{{ __('Please check: these numbers are in no figure of the register that was looked up: :list.', ['list' => implode(', ', $d['odd'])]) }}</p>@endif
@foreach($d['sources'] ?? [] as $s)
@if($s['chart'])<div class="graph">{!! $s['chart'] !!}</div>@endif
@if($s['table'])<details @class(['proof', 'months' => $s['wide'] ?? false]) @if(($s['wide'] ?? false) || $s['open'] && count($s['table']['rows']) <= 14) open @endif><summary>{{ __('Figures from the register') }}: {{ $s['title'] }}</summary><div class="scroll"><table data-table-off><thead><tr>@foreach($s['table']['heads'] as [$h, $n])<th @class(['n' => $n])>{{ $h }}</th>@endforeach</tr></thead><tbody>
@foreach($s['table']['rows'] as $r)<tr @class(['total' => $r['total']])>@foreach($r['cells'] as $i => $c)<td @class(['n' => $s['table']['heads'][$i][1]])>@if($i === 0 && $r['url'])<a href="{{ $r['url'] }}">{{ $c }}</a>@else{{ $c }}@endif</td>@endforeach</tr>@endforeach</tbody></table></div>
@if($s['table']['more'])<p class="hint">{{ __('and :n more rows', ['n' => $s['table']['more']]) }}</p>@endif
@foreach($s['table']['notes'] as $n)<p class="hint">{{ $n }}</p>@endforeach</details>@endif
@if($s['links'])<p class="go">@foreach($s['links'] as [$l, $u])<a href="{{ $u }}">{{ $l }}</a>@endforeach</p>@endif
@endforeach
@if(! empty($d['next']))<div class="more">@if(empty($d['pick']))<p>{{ __('You can also ask:') }}</p>@endif<div class="tries">@foreach($d['next'] as $q)<button type="button" data-try>{{ $q }}</button>@endforeach</div></div>@endif
@if(($d['by'] ?? '') !== 'talk')<p class="from">{{ ($d['by'] ?? '') === 'general' ? __('A general answer of the AI model, not from the register. It can be wrong.') : ( ($d['by'] ?? '') === 'model' ? __('Written by AI from the register. Check important figures.') : (($d['by'] ?? '') === 'python' ? __('Worked out from the entries of the register.') : __('Built-in assistant'))) }}</p>@endif
</div></article>
