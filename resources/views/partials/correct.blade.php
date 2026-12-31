{{-- Lines of a saved entry, to correct item and quantity. $doc, $items, $remarks --}}
@php
$n = 0;
$typed = old('line');
$lines = $typed !== null ? collect($typed)->map(fn ($l) => $l + ['vr' => $doc->lines->firstWhere('id', $l['id'] ?? 0)?->vr_no])->values()->all()
    : [...$doc->lines->sortBy('id')->map(fn ($l) => ['id' => $l->id, 'item_id' => $l->item_id, 'quantity' => $l->quantity + 0, 'remark' => $l->remark, 'vr' => $l->vr_no])->values()->all(), ['id' => null, 'item_id' => null, 'quantity' => null, 'remark' => null, 'vr' => null]];
@endphp
<div class="scroll"><table class="lines" data-lines><thead><tr><th>{{ __('VR no.') }}</th><th>{{ __('Item') }}</th><th class="n">{{ __('Quantity') }}</th>@if($remarks)<th>{{ __('Remark') }}</th>@endif</tr></thead><tbody>
@foreach($lines as $n => $l)<tr><td class="nw"><b>{{ $l['vr'] ?: __('New') }}</b><input type="hidden" name="line[{{ $n }}][id]" value="{{ $l['id'] ?? '' }}"></td>
<td><select name="line[{{ $n }}][item_id]" aria-label="{{ __('Item') }}"><option value="">{{ __('Choose') }}</option>@foreach($items->groupBy('category_id') as $g)<optgroup label="{{ $g->first()->category->name }}">@foreach($g as $i)<option value="{{ $i->id }}" data-find="{{ $i->seek() }}" @selected(($l['item_id'] ?? null) == $i->id)>{{ $i->name }}</option>@endforeach</optgroup>@endforeach</select></td>
<td class="n"><input type="number" step="any" min="0" name="line[{{ $n }}][quantity]" value="{{ $l['quantity'] ?? '' }}" class="short" aria-label="{{ __('Quantity') }}"></td>
@if($remarks)<td><input name="line[{{ $n }}][remark]" value="{{ $l['remark'] ?? '' }}" maxlength="1000" aria-label="{{ __('Remark') }}"></td>@endif</tr>@endforeach</tbody></table></div>
<p><button type="button" class="btn small" data-addline data-new="{{ __('New') }}">{{ __('Add another item') }}</button> <span class="hint">{{ __('To take an item out, make its quantity empty.') }}</span></p>
