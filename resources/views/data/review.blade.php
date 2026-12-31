@php($open = $batch->status === 'review')
<x-layout :title="__('Check the import')">
<div class="head"><h1>{{ $open ? __('Check the import') : __('Import') }}</h1><span class="tag {{ $batch->status }}">{{ __('import.'.$batch->status) }}</span><a class="btn" href="{{ route('data.index') }}">{{ __('Back') }}</a></div>
<p class="lead">{{ $batch->file_name }}. {{ __(':n entries are selected.', ['n' => \App\Support\Fmt::qty($selected)]) }}</p>
@if($comparison)
<h2 style="margin-bottom:8px">{{ __('Compared with the SUMMARY tab') }}</h2><p class="lead">{{ __('SUMMARY was typed by hand. Where it differs, the register follows the dated entries.') }}</p>
<div class="scroll" style="margin-bottom:28px"><table><thead><tr><th>{{ __('Item') }}</th><th>{{ __('Financial year') }}</th><th class="n">SUMMARY</th><th class="n">{{ __('In the register') }}</th><th class="n">{{ __('Difference') }}</th></tr></thead><tbody>@foreach(collect($comparison)->sortByDesc(fn ($c) => $c['diff'] != 0) as $c)<tr @if($c['diff'] != 0) data-level="check" @endif><td>{{ $c['item'] }}</td><td>{{ $c['year'] }}</td><td class="n">@qty($c['sheet'])</td><td class="n">@qty($c['register'])</td><td class="n">@if($c['diff'] != 0)<b>@qty($c['diff'])</b>@else{{ __('Same') }}@endif</td></tr>@endforeach</tbody></table></div>
@endif
@if($rows->isNotEmpty() || $counts->isNotEmpty())
<div class="tabs"><a href="?show=check" @class(['on' => $show === 'check'])>{{ __('Please check') }} {{ ($counts['check'] ?? 0) + ($counts['error'] ?? 0) }}</a>@if($counts['fixed'] ?? 0)<a href="?show=fixed" @class(['on' => $show === 'fixed'])>{{ __('Corrected by the system') }} {{ $counts['fixed'] }}</a>@endif<a href="?show=all" @class(['on' => $show === 'all'])>{{ __('All') }}</a></div>
<form class="filters"><input type="hidden" name="show" value="{{ $show }}">@include('partials.search', ['hint' => __('Name, item or remark')])<button class="btn small">{{ __('Show') }}</button></form>
<form method="post" action="{{ route('data.change', $batch) }}">@csrf @method('put')
<div class="scroll">@if($rows->isEmpty())<p class="empty">{{ __('Nothing here needs checking.') }}</p>@else<table><thead><tr><th>{{ __('Use') }}</th><th>{{ __('Row') }}</th><th>{{ __('Date') }}</th><th>{{ __('Entry') }}</th><th>{{ __('Problem') }}</th></tr></thead><tbody>
@foreach($rows as $r)@php($p = $r->payload)<tr data-level="{{ $r->level }}"><td><input type="hidden" name="seen[]" value="{{ $r->id }}"><input type="checkbox" name="include[{{ $r->id }}]" value="1" aria-label="{{ __('Use') }} {{ $r->row_no }}" @checked($r->include) @disabled(! $open || $r->level === 'error')></td>
<td class="nw">{{ $r->row_no }}<div class="hint">{{ trim($r->sheet) }}</div></td>
<td>@if(! empty($p['date']))@if($open && $r->level !== 'error')<input type="date" name="date[{{ $r->id }}]" value="{{ $p['date'] }}" max="{{ now()->toDateString() }}" aria-label="{{ __('Date') }} {{ $r->row_no }}" style="width:170px;min-height:40px;font-size:17px">@else<span class="nw">@day($p['date'])</span>@endif @endif</td>
<td>@if(isset($p['lines']))<span class="dir {{ $r->kind === 'receipt' ? 'in' : 'out' }}">{{ $r->kind === 'receipt' ? __('Received') : __('Sent') }}</span> @foreach($p['lines'] as $code => $q){{ $items[$code]->name ?? $code }} @qty($q)@if(! $loop->last), @endif @endforeach @elseif(isset($p['quantity'])){{ $p['item'] }} @qty($p['quantity'])@else{{ trim(($p['name_en'] ?? '').' '.($p['name_hi'] ?? '')) }}@endif
<div class="hint">{{ collect([is_string($p['destination'] ?? null) ? $p['destination'] : null, is_array($p['person'] ?? null) ? $p['person']['name'] : ($p['requested_by'] ?? null), $p['remark'] ?? null])->filter()->join('; ') }}</div></td>
<td>@foreach(json_decode($r->problem ?? '[]', true) as [$m, $a])<div>{{ __($m, $a) }}</div>@endforeach</td></tr>@endforeach</tbody></table>@endif</div>@include('partials.count', ['of' => $rows])
@if($open && $rows->isNotEmpty())<p style="margin-top:14px"><button class="btn">{{ __('Save changes on this page') }}</button></p>@endif</form>
@endif
@if($open)
<form method="post" action="{{ route('data.confirm', $batch) }}" class="sheet" style="margin-top:28px" data-ask="{{ __('Add these entries to the register?') }}">@csrf
@if($batch->options['merge'] ?? [])<fieldset style="border:0;padding:0;margin:0 0 16px"><legend class="label">{{ __('Are these the same person?') }}</legend>@foreach($batch->options['merge'] as $raw => $name)<label class="check"><input type="checkbox" name="merge[]" value="{{ $raw }}" checked>{{ __(':a is :b', ['a' => $raw, 'b' => $name]) }}</label>@endforeach</fieldset>@endif
<div class="row"><button class="btn main" @disabled(! $selected)>{{ __('Import :n entries', ['n' => \App\Support\Fmt::qty($selected)]) }}</button><button class="btn bad" formaction="{{ route('data.discard', $batch) }}">{{ __('Discard this import') }}</button></div></form>
@endif
</x-layout>
