<?php

namespace App\Http\Controllers\Concerns;

use App\Exceptions\RegisterException;
use App\Models\Department;
use App\Models\FinancialYear;
use App\Models\Item;
use App\Models\Receipt;
use App\Models\StockCorrection;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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

    /** The correction form sends line[n][id, item_id, cartons, quantity, remark]; a line without a quantity is taken out. */
    protected function correctedLines(Request $request, $doc): array
    {
        $request->validate(['line' => 'required|array|max:300', 'line.*.id' => 'nullable|integer', 'line.*.item_id' => 'nullable|integer', 'line.*.quantity' => 'nullable|numeric|min:0|max:9999999', 'line.*.remark' => 'nullable|string|max:1000'],
            [], ['line.*.quantity' => __('Quantity')]);
        $items = Item::visibleTo($request->user())->get()->keyBy('id');
        $have = $doc->lines()->get()->keyBy('id');
        $out = [];
        foreach ($request->input('line') as $l) {
            $old = $have->get((int) ($l['id'] ?? 0));
            $q = round((float) ($l['quantity'] ?? 0), 2);
            if ($q <= 0) {
                continue;
            }
            $item = $items[(int) ($l['item_id'] ?? 0)] ?? throw new RegisterException(__('Choose the item for every quantity.'));
            if ($item->unit === 'piece') {
                $q = round($q);
            }
            $same = $old && $old->item_id === $item->id && $old->quantity === $q;
            $out[] = ['id' => $old?->id, 'item_id' => $item->id, 'quantity' => $q, 'cartons' => $same ? $old->cartons : null] + ($doc instanceof Receipt ? ['remark' => trim((string) ($l['remark'] ?? '')) ?: null] : []);
        }

        return $out;
    }

    /** What the correction form needs besides the entry itself. */
    protected function correcting($doc): array
    {
        $used = $doc->lines->pluck('item_id');

        return ['items' => Item::with('category')->visibleTo(auth()->user())->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $used))->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order, $i->id])];
    }

    /** A count that was approved later was compared with the old figure, so it is worth counting again. */
    protected function correctedMessage($doc, string $from): string
    {
        $later = StockCorrection::where('status', 'approved')->where('corrected_on', '>=', $from)->whereIn('item_id', $doc->lines()->pluck('item_id'))->with('item')->get()->pluck('item.name')->unique();

        return __('Corrected. The stock of every later day follows.').($later->isEmpty() ? '' : ' '.__('There was a stock count after this date for :items. Please count again.', ['items' => $later->join(', ')]));
    }

    /** Items by category with their balance, for the entry forms. */
    protected function shelf(array $keep = []): array
    {
        $items = Item::with('category')->visibleTo(auth()->user())->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $keep))->get()
            ->sortBy(fn ($i) => [$i->category->sort_order, $i->category_id, $i->sort_order, $i->id]);

        return ['groups' => $items->groupBy('category_id'), 'balances' => app(StockService::class)->balances(), 'years' => $this->yearChoices(), 'departments' => $this->byDepartment($items)];
    }

    /** The years an entry can be made for, newest first; at least the last five. */
    private function yearChoices(): array
    {
        $today = now()->toDateString();
        $closed = FinancialYear::whereNotNull('closed_at')->pluck('name')->all();
        $first = min(substr((string) FinancialYear::min('starts_on') ?: $today, 0, 10), now()->subYears(5)->toDateString());

        return array_reverse(array_map(fn ($y) => ['name' => $y[0], 'from' => ((int) $y[0]).'-04-01', 'to' => $y[2], 'closed' => in_array($y[0], $closed, true)], FinancialYear::spans($first, $today)));
    }

    /** [department id => [name, items by category]]; an item of two departments is in both. */
    private function byDepartment($items): array
    {
        $out = [];
        $left = $items->keyBy('id');
        foreach (Department::active()->with('items:id')->get()->sortBy('id') as $d) {
            $own = $items->whereIn('id', $d->items->pluck('id'));
            if ($own->isNotEmpty()) {
                $out[$d->id] = [$d->name, $own->groupBy('category_id')];
                $left = $left->except($own->pluck('id')->all());
            }
        }

        return $left->isEmpty() ? $out : $out + [0 => [__('Others'), $left->groupBy('category_id')]];
    }

    /** The chosen year must be the year of the date, and the chosen department must have the first item. */
    protected function chosen(Request $request, string $date, array $lines): array
    {
        $c = $request->validate(['year' => 'nullable|string|max:10', 'department_id' => 'nullable|integer']);
        if (! empty($c['year']) && $c['year'] !== FinancialYear::nameFor($date)) {
            throw ValidationException::withMessages(['year' => __('The date is not in the year :year.', ['year' => $c['year']])]);
        }
        $ok = ! empty($c['department_id']) && $lines && DB::table('department_item')->where(['department_id' => $c['department_id'], 'item_id' => $lines[0]['item_id']])->exists();

        return $ok ? ['department_id' => (int) $c['department_id']] : [];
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
