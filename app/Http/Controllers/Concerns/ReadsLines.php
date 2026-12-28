<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Item;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

trait ReadsLines
{
    /** The form sends quantity[item_id] and cartons[item_id]; empty boxes are ignored. */
    protected function lines(Request $request): array
    {
        $request->validate(['quantity' => 'array', 'quantity.*' => 'nullable|numeric|min:0|max:9999999', 'cartons' => 'array', 'cartons.*' => 'nullable|numeric|min:0|max:999999']);
        $items = Item::visibleTo($request->user())->whereIn('id', array_keys($request->input('quantity', [])))->get()->keyBy('id');
        $out = [];
        foreach ($request->input('quantity', []) as $id => $q) {
            $item = $items[$id] ?? null;
            $c = (float) ($request->input("cartons.$id") ?: 0);
            $q = round((float) ($q ?: 0), 2);
            if ($item && $item->pack_size && $q == 0 && $c > 0) {
                $q = round($c * $item->pack_size);
            }
            if ($item && $item->unit === 'piece') {
                $q = round($q);
            }
            if ($item && $q > 0) {
                $out[] = ['item_id' => $item->id, 'quantity' => $q, 'cartons' => $item->pack_size && $c > 0 ? $c : null];
            }
        }

        return $out;
    }

    /** Items by category with their balance, for the entry forms. */
    protected function shelf(array $keep = []): array
    {
        $items = Item::with('category')->visibleTo(auth()->user())->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $keep))->get()
            ->sortBy(fn ($i) => [$i->category->sort_order, $i->category_id, $i->sort_order, $i->id]);

        return ['groups' => $items->groupBy('category_id'), 'balances' => app(StockService::class)->balances()];
    }

    /** Active rows with the most used first. */
    protected function byUse(string $model, string $table, string $column)
    {
        $used = DB::table($table)->whereNotNull($column)->groupBy($column)->selectRaw("$column k, COUNT(*) n")->pluck('n', 'k');
        $all = $model::active()->get()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
        $top = $all->filter(fn ($x) => isset($used[$x->id]))->sortByDesc(fn ($x) => $used[$x->id])->take(6);

        return ['top' => $top->values(), 'rest' => $all->whereNotIn('id', $top->pluck('id'))->values()];
    }
}
