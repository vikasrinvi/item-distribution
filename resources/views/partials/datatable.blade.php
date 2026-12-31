@php($kinds = array_map(fn ($r) => ($r['_kind'] ?? '') === 'total', $table->rows))
@php($first = array_search(true, $kinds, true))
{{-- A ledger has totals between its rows; its order may not change. --}}
<div class="scroll report">@if(! $table->rows)<p class="empty">{{ __('No entries found.') }}</p>@else<table data-table="{{ $first !== false && in_array(false, array_slice($kinds, $first), true) ? 'keep' : '' }}"><thead><tr>@foreach($table->columns as $c)<th @class(['n' => in_array($c['type'], ['qty', 'money'])])>{{ $c['label'] }}</th>@endforeach</tr></thead><tbody>
@foreach($table->rows as $r)<tr class="{{ $r['_kind'] ?? '' }}">@foreach($table->columns as $n => $c)@php($v = in_array($c['key'], $r['_same'] ?? [], true) ? '' : \App\Support\Table::show($r[$c['key']] ?? null, $c['type']))<td @if(in_array($c['key'], $r['_same'] ?? [], true)) data-full="{{ \App\Support\Table::show($r[$c['key']] ?? null, $c['type']) }}" @endif @class(['n' => in_array($c['type'], ['qty', 'money']), 'nw' => $c['type'] === 'date'])>@if($n === 0 && isset($r['_url']))<a href="{{ $r['_url'] }}">{{ $v }}</a>@else{{ $v }}@endif</td>@endforeach</tr>@endforeach
</tbody></table>@endif</div>
@foreach($table->notes as $n)<p class="hint" style="margin-top:8px">{{ $n }}</p>@endforeach
