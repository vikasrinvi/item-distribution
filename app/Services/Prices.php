<?php

namespace App\Services;

use App\Exceptions\RegisterException;
use App\Models\ActivityLog;
use App\Models\FinancialYear;
use App\Models\Item;
use App\Models\ItemPrice;
use App\Models\ItemPriceLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Item prices by date. For any day an item has one price or none: a new period cuts the old ones that it covers.
 * Reports always use the price of the entry's own date, so a changed price shows everywhere at once.
 */
class Prices
{
    /** @var array<int, array<int, array{0: string, 1: ?string, 2: float}>> item => [from, to, rate], oldest first */
    private array $book = [];

    public function __construct()
    {
        foreach (ItemPrice::orderBy('from_date')->toBase()->get() as $p) {
            $this->book[$p->item_id][] = [substr($p->from_date, 0, 10), $p->to_date ? substr($p->to_date, 0, 10) : null, (float) $p->rate];
        }
    }

    /** Price on a day, or null when none is set. */
    public function on(int $item, string $day): ?float
    {
        foreach ($this->book[$item] ?? [] as [$from, $to, $rate]) {
            if ($from <= $day && ($to === null || $day <= $to)) {
                return $rate;
            }
        }

        return null;
    }

    /** The newest price that had begun by that day. */
    public function latest(int $item, string $day): ?float
    {
        $r = null;
        foreach ($this->book[$item] ?? [] as [$from, , $rate]) {
            $from <= $day && $r = $rate;
        }

        return $r;
    }

    /** Joins the price of the day as p.rate. Periods never overlap, so no row is doubled. */
    public static function join($q, string $item, string $day)
    {
        return $q->leftJoin('item_prices as p', fn ($j) => $j->on('p.item_id', '=', $item)->on('p.from_date', '<=', $day)
            ->where(fn ($j) => $j->whereNull('p.to_date')->orOn('p.to_date', '>=', $day)));
    }

    /** Sets a price for a period. Without a last date it goes on until the next price begins. */
    public static function set(int $item, float $rate, string $from, ?string $to = null): void
    {
        self::change($item, function () use ($item, $rate, $from, $to) {
            $to ??= self::dayBeforeNext($item, $from);
            self::clear($item, $from, $to);
            $new = ItemPrice::create(['item_id' => $item, 'rate' => $rate, 'from_date' => $from, 'to_date' => $to]);
            self::log('added', null, $new);
        });
    }

    public static function edit(ItemPrice $price, float $rate, string $from, ?string $to): void
    {
        self::change($price->item_id, function () use ($price, $rate, $from, $to) {
            $price->refresh();
            $old = clone $price;
            $before = self::endingOn($price->item_id, $price->from_date);
            $to ??= self::dayBeforeNext($price->item_id, max($from, $price->from_date->toDateString()), $price->id);
            self::clear($price->item_id, $from, $to, $price->id);
            $price->update(['rate' => $rate, 'from_date' => $from, 'to_date' => $to]);
            if ($price->wasChanged(['rate', 'from_date', 'to_date'])) {
                self::log('changed', $old, $price);
            }
            // The price before it goes on until the later first day, so no days are left without a price.
            if ($before && $from > $old->from_date->toDateString()) {
                self::stretch($before, Carbon::parse($from)->subDay()->toDateString());
            }
        });
    }

    /** The price before it goes on in its place. */
    public static function remove(ItemPrice $price): void
    {
        self::change($price->item_id, function () use ($price) {
            $before = self::endingOn($price->item_id, $price->from_date);
            $price->delete();
            self::log('removed', $price, null);
            $before && self::stretch($before, $price->to_date?->toDateString());
        });
    }

    /** Runs a change for one item at a time and refuses it when it would alter a closed year. */
    private static function change(int $item, callable $do): void
    {
        DB::transaction(function () use ($item, $do) {
            Item::lockForUpdate()->findOrFail($item);
            $before = self::closed($item);
            $do();
            foreach (self::closed($item) as $year => $prices) {
                if ($prices !== $before[$year]) {
                    throw new RegisterException(__('Financial year :year is closed. Its prices cannot change.', ['year' => $year]));
                }
            }
        }, 10);
    }

    /** What the item costs in each closed year. */
    private static function closed(int $item): array
    {
        $out = [];
        $all = ItemPrice::where('item_id', $item)->orderBy('from_date')->get();
        foreach (FinancialYear::whereNotNull('closed_at')->orderBy('starts_on')->get() as $y) {
            [$a, $z] = [$y->starts_on->toDateString(), $y->ends_on->toDateString()];
            $out[$y->name] = [];
            foreach ($all as $p) {
                $from = max($a, $p->from_date->toDateString());
                $to = min($z, $p->to_date?->toDateString() ?? $z);
                if ($from > $to) {
                    continue;
                }
                $last = count($out[$y->name]) - 1;
                if ($last >= 0 && $out[$y->name][$last][2] === $p->rate && Carbon::parse($out[$y->name][$last][1])->addDay()->toDateString() === $from) {
                    $out[$y->name][$last][1] = $to;
                } else {
                    $out[$y->name][] = [$from, $to, $p->rate];
                }
            }
        }

        return $out;
    }

    /** Makes room: shortens, splits or removes the prices inside the period. */
    private static function clear(int $item, string $from, ?string $to, ?int $keep = null): void
    {
        $hit = ItemPrice::where('item_id', $item)->when($keep, fn ($q) => $q->whereKeyNot($keep))
            ->where(fn ($q) => $q->whereNull('to_date')->orWhere('to_date', '>=', $from))->when($to, fn ($q) => $q->where('from_date', '<=', $to))->orderBy('from_date')->get();
        foreach ($hit as $p) {
            $old = clone $p;
            $head = $p->from_date->toDateString() < $from;
            $tail = $to !== null && ($p->to_date === null || $p->to_date->toDateString() > $to);
            $after = $to ? Carbon::parse($to)->addDay()->toDateString() : null;
            if ($head) {
                $end = $p->to_date?->toDateString();
                $p->update(['to_date' => Carbon::parse($from)->subDay()->toDateString()]);
                self::log('changed', $old, $p);
                $tail && self::log('added', null, ItemPrice::create(['item_id' => $item, 'rate' => $p->rate, 'from_date' => $after, 'to_date' => $end]));
            } elseif ($tail) {
                $p->update(['from_date' => $after]);
                self::log('changed', $old, $p);
            } else {
                $p->delete();
                self::log('removed', $old, null);
            }
        }
    }

    private static function dayBeforeNext(int $item, string $from, ?int $not = null): ?string
    {
        $next = ItemPrice::where('item_id', $item)->when($not, fn ($q) => $q->whereKeyNot($not))->where('from_date', '>', $from)->orderBy('from_date')->first();

        return $next?->from_date->copy()->subDay()->toDateString();
    }

    private static function endingOn(int $item, Carbon $next): ?ItemPrice
    {
        return ItemPrice::where('item_id', $item)->whereDate('to_date', $next->copy()->subDay()->toDateString())->first();
    }

    private static function stretch(ItemPrice $p, ?string $to): void
    {
        $p->refresh();
        $old = clone $p;
        $p->update(['to_date' => $to]);
        self::log('changed', $old, $p);
    }

    private static function log(string $action, ?ItemPrice $old, ?ItemPrice $new): void
    {
        if (! ActivityLog::$enabled) {
            return;
        }
        ItemPriceLog::create(['item_id' => ($old ?? $new)->item_id, 'action' => $action, 'user_id' => auth()->id(),
            'old_rate' => $old?->rate, 'old_from' => $old?->from_date->toDateString(), 'old_to' => $old?->to_date?->toDateString(), 'new_rate' => $new?->rate, 'new_from' => $new?->from_date->toDateString(), 'new_to' => $new?->to_date?->toDateString()]);
    }

    /** Turns the rates per financial year of version 2.4 and older into periods; same rates in a row become one period. */
    public static function fromYearRates(): void
    {
        $rows = DB::table('item_rates as r')->join('financial_years as y', 'y.id', '=', 'r.financial_year_id')->orderBy('r.item_id')->orderBy('y.starts_on')->get(['r.item_id', 'r.rate', 'y.starts_on', 'y.ends_on']);
        $today = now()->toDateString();
        $out = [];
        foreach ($rows as $r) {
            $from = substr($r->starts_on, 0, 10);
            $end = substr($r->ends_on, 0, 10);
            $last = array_key_last($out);
            if ($last !== null && $out[$last]['item_id'] === $r->item_id && (float) $out[$last]['rate'] === (float) $r->rate && Carbon::parse($out[$last]['to_date'])->addDay()->toDateString() === $from) {
                $out[$last]['to_date'] = $end;
            } else {
                $out[] = ['item_id' => $r->item_id, 'rate' => $r->rate, 'from_date' => $from, 'to_date' => $end, 'created_at' => now(), 'updated_at' => now()];
            }
        }
        foreach ($out as $i => $p) {
            // The rate of the present year goes on until somebody changes it.
            if ($p['to_date'] >= $today && ($out[$i + 1]['item_id'] ?? null) !== $p['item_id']) {
                $out[$i]['to_date'] = null;
            }
        }
        foreach (array_chunk($out, 200) as $some) {
            DB::table('item_prices')->insert($some);
        }
    }
}
