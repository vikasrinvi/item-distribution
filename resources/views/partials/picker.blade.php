{{-- $groups, $balances, $chosen: [item_id => ['q' => , 'c' => ]], $showStock --}}
<div class="pick">
  @if($groups->flatten()->count() > 12)<label for="find">{{ __('Find an item') }}</label><input id="find" type="search" data-find autocomplete="off">@endif
  <p class="wrong" data-none hidden>{{ __('Enter a quantity for at least one item.') }}</p>
  @foreach($groups as $items)
  <section><h3>{{ $items->first()->category->name }}</h3>
    @foreach($items as $i)
    @php($q = old("quantity.$i->id", $chosen[$i->id]['q'] ?? null))
    <div @class(['item', 'packed' => $i->pack_size]) data-id="{{ $i->id }}" data-name="{{ mb_strtolower($i->name_en.' '.$i->name_hi) }}" data-have="{{ $i->is_stock_tracked ? ($balances[$i->id] ?? 0) : '' }}" data-pack="{{ $i->pack_size }}">
      <div><b>{{ $i->name }}</b>@if($i->is_stock_tracked)<div class="have">{{ __(':n in stock', ['n' => \App\Support\Fmt::qty($balances[$i->id] ?? 0)]) }}</div>@endif</div>
      <div class="boxes">
        @if($i->pack_size)<label>{{ __('Cartons') }}<input type="number" inputmode="decimal" step="any" min="0" name="cartons[{{ $i->id }}]" value="{{ old("cartons.$i->id", $chosen[$i->id]['c'] ?? null) }}" data-cartons></label>@endif
        <label><span @class(['sr' => ! $i->pack_size && $i->unit === 'piece'])>{{ __('unit.'.$i->unit) }}<span class="sr"> {{ $i->name }}</span></span><input type="number" inputmode="{{ $i->unit === 'piece' ? 'numeric' : 'decimal' }}" step="{{ $i->unit === 'piece' ? 1 : 'any' }}" min="0" name="quantity[{{ $i->id }}]" value="{{ $q !== null ? $q + 0 : '' }}" data-qty></label>
      </div>
      <p class="wrong" hidden>{{ __('Only :quantity available', ['quantity' => \App\Support\Fmt::qty($balances[$i->id] ?? 0)]) }}</p>
    </div>
    @endforeach
  </section>
  @endforeach
</div>
