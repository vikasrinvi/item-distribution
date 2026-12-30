<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\ItemPrice;
use App\Models\ItemPriceLog;
use App\Services\Exporter;
use App\Services\Prices;
use App\Support\Table;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Item prices with the dates they are valid from and to. */
class PriceController extends Controller
{
    /** Every item with its price on one day; a new price can be typed for many items at once. */
    public function index(Request $request, Exporter $exporter)
    {
        $f = $request->validate(['on' => 'nullable|date|after:2000-01-01', 'format' => 'nullable|string']);
        $on = $f['on'] ?? now()->toDateString();
        $prices = ItemPrice::where('from_date', '<=', $on)->where(fn ($q) => $q->whereNull('to_date')->orWhere('to_date', '>=', $on))->get()->keyBy('item_id');
        $items = Item::with('category')->visibleTo($request->user())->active()->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order]);
        if ($format = $f['format'] ?? null) {
            $t = (new Table(__('Item prices'), __('Prices on :date', ['date' => \App\Support\Fmt::date($on)]), 'item-prices'))->column('item', __('Item'))->column('rate', __('Price (Rs.)'), 'money')->column('from', __('From date'), 'date')->column('to', __('To date'), 'date');
            foreach ($items as $i) {
                $t->row(['item' => $i->name, 'rate' => $prices[$i->id]?->rate ?? null, 'from' => $prices[$i->id]?->from_date ?? null, 'to' => $prices[$i->id]?->to_date ?? null]);
            }

            return $exporter->respond($t, $format) ?? abort(404);
        }

        return view('masters.prices', ['on' => $on, 'prices' => $prices, 'groups' => $items->groupBy('category_id')]);
    }

    /** New prices for all the boxes that were filled, from one date. */
    public function update(Request $request)
    {
        $data = $request->validate(['from' => 'required|date|after:2000-01-01', 'to' => 'nullable|date|after_or_equal:from', 'rate' => 'array', 'rate.*' => 'nullable|numeric|min:0|max:99999999']);
        $n = 0;
        DB::transaction(function () use ($request, $data, &$n) {
            foreach (array_filter($data['rate'] ?? [], fn ($r) => $r !== null) as $item => $rate) {
                abort_unless($request->user()->mayUse((int) $item), 403);
                Prices::set((int) $item, (float) $rate, $data['from'], $data['to'] ?? null);
                $n++;
            }
        });

        return $n ? redirect()->route('prices.index', ['on' => $data['from']])->with('done', __('New prices saved: :n. Reports use them for entries of these dates.', ['n' => $n]))
            : back()->withInput()->with('error', __('Type at least one new price.'));
    }

    public function show(Request $request, Item $item)
    {
        abort_unless($request->user()->mayUse($item->id), 403);

        return view('masters.price', ['item' => $item, 'prices' => $item->prices()->reorder()->orderByDesc('from_date')->get(), 'log' => ItemPriceLog::with('user')->where('item_id', $item->id)->latest('id')->paginate(20)]);
    }

    public function store(Request $request, Item $item)
    {
        abort_unless($request->user()->mayUse($item->id), 403);
        $d = $this->read($request);
        Prices::set($item->id, (float) $d['rate'], $d['from_date'], $d['to_date'] ?? null);

        return redirect()->route('prices.show', $item)->with('done', __('Price saved. All reports use it now.'));
    }

    public function change(Request $request, Item $item, ItemPrice $price)
    {
        $this->own($request, $item, $price);
        $d = $this->read($request);
        Prices::edit($price, (float) $d['rate'], $d['from_date'], $d['to_date'] ?? null);

        return redirect()->route('prices.show', $item)->with('done', __('Price saved. All reports use it now.'));
    }

    public function destroy(Request $request, Item $item, ItemPrice $price)
    {
        $this->own($request, $item, $price);
        Prices::remove($price);

        return redirect()->route('prices.show', $item)->with('done', __('Price removed.'));
    }

    private function own(Request $request, Item $item, ItemPrice $price): void
    {
        abort_unless($price->item_id === $item->id && $request->user()->mayUse($item->id), 403);
    }

    private function read(Request $request): array
    {
        return $request->validate(['rate' => 'required|numeric|min:0|max:99999999', 'from_date' => 'required|date|after:2000-01-01', 'to_date' => 'nullable|date|after_or_equal:from_date'], [],
            ['rate' => __('Price (Rs.)'), 'from_date' => __('From date'), 'to_date' => __('To date')]);
    }
}
