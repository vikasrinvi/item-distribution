<?php

namespace App\Services;

use App\Models\Destination;
use App\Models\FinancialYear;
use App\Models\Item;
use App\Models\User;
use App\Support\Chart;
use App\Support\Fmt;
use App\Support\Plot;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Everything on the dashboard, worked out from the entries themselves: trend, season, forecast, main items, groups of
 * places, stock that will run out, unusual entries and goods that go together. Plain statistics on this computer.
 */
class Analytics
{
    /** @var array<int, array{day: string, month: string, fy: string, item: int, place: int, doc: int, q: float, v: ?float}> every line sent */
    private array $all = [];

    /** The part of it in the chosen period. */
    private array $now = [];

    private array $before = [];

    /** @var array<int, Item> */
    private $items;

    private array $places;

    /** The entry of the list that stands for "we do not know where": not a place to be counted. */
    private ?int $unknown;

    public string $from;

    public string $to;

    private string $today;

    public bool $money;

    public function __construct(private User $user, public FinancialYear $fy, private ?int $department = null, private ?int $item = null)
    {
        $this->today = now()->toDateString();
        $this->money = $user->allows('values.view');
        $ids = $user->itemIds();
        $this->items = Item::with('category')->get()->keyBy('id');
        $this->places = Destination::all()->mapWithKeys(fn ($p) => [$p->id => $p->name])->all();
        $this->unknown = Destination::where('name_en', 'Not recorded')->value('id');
        $prices = new Prices;
        $q = DB::table('issue_lines as l')->join('issues as d', 'd.id', '=', 'l.issue_id')->where('d.status', 'approved')
            ->when($ids !== null, fn ($q) => $q->whereIn('l.item_id', $ids))->when($item, fn ($q, $v) => $q->where('l.item_id', $v))->when($department, fn ($q, $v) => \App\Models\Department::keepLines($q, [$v]))
            ->orderBy('d.issued_on')->orderBy('l.id')->get(['d.issued_on', 'l.item_id', 'd.destination_id', 'l.issue_id', 'l.quantity', 'l.vr_no', 'd.requested_by', 'd.received_by']);
        foreach ($q as $r) {
            $day = substr($r->issued_on, 0, 10);
            $rate = $prices->on($r->item_id, $day);
            $this->all[] = ['day' => $day, 'month' => substr($day, 0, 7), 'fy' => FinancialYear::nameFor($day), 'item' => $r->item_id, 'place' => $r->destination_id, 'doc' => $r->issue_id,
                'q' => (float) $r->quantity, 'v' => $rate === null ? null : round($r->quantity * $rate, 2), 'vr' => $r->vr_no, 'who' => (bool) ($r->requested_by || $r->received_by)];
        }
        // A year that is still running is compared with the same months of the year before, not with all of it.
        $this->from = $fy->starts_on->toDateString();
        $this->to = min($this->today, $fy->ends_on->toDateString());
        $a = Carbon::parse($this->from)->subYear()->toDateString();
        $z = Carbon::parse($this->to)->subYearNoOverflow()->toDateString();
        $this->now = array_filter($this->all, fn ($l) => $l['day'] >= $this->from && $l['day'] <= $this->to);
        $this->before = array_filter($this->all, fn ($l) => $l['day'] >= $a && $l['day'] <= $z);
    }

    public function isEmpty(): bool
    {
        return ! $this->all;
    }

    public function running(): bool
    {
        return $this->to < $this->fy->ends_on->toDateString();
    }

    /** The main figure of a line: rupees, or pieces for those who may not see values. */
    private function n(array $l): float
    {
        return (float) ($this->money ? $l['v'] : $l['q']);
    }

    private function sum(array $lines): float
    {
        return array_sum(array_map(fn ($l) => $this->n($l), $lines));
    }

    public function say(float $n, bool $short = false): string
    {
        $x = $short ? Chart::short(round($n)) : ($this->money ? Fmt::money(round($n)) : Fmt::qty($n));

        return $this->money ? __('Rs.').' '.$x : $x;
    }

    public function figure(): string
    {
        return $this->money ? __('Donation value') : __('Quantity sent');
    }

    private function by(array $lines, string $key): array
    {
        $o = [];
        foreach ($lines as $l) {
            $o[$l[$key]] = ($o[$l[$key]] ?? 0) + $this->n($l);
        }

        return $o;
    }

    private function month(string $m): string
    {
        return __('month.'.(int) substr($m, 5)).' '.substr($m, 0, 4);
    }

    private function pc(float $a, float $b): string
    {
        return $b > 0 ? number_format(100 * $a / $b, 0).'%' : '0%';
    }

    /** Main figures with their change against the same time a year before. */
    public function cards(): array
    {
        $last = [];
        for ($i = 11; $i >= 0; $i--) {
            $last[Carbon::parse($this->to)->startOfMonth()->subMonths($i)->format('Y-m')] = [];
        }
        foreach ($this->all as $l) {
            isset($last[$l['month']]) && $l['day'] <= $this->to && $last[$l['month']][] = $l;
        }
        $n = fn (array $ls, string $k) => count(array_unique(array_column($ls, $k)));
        $q = fn (array $ls) => array_sum(array_column($ls, 'q'));
        $of = [
            [__('Goods given'), $q, __('Pieces and square feet that left the store on gate passes.')],
            [__('Places reached'), fn ($ls) => count(array_diff(array_unique(array_column($ls, 'place')), [$this->unknown])), __('Different places that got goods. A place counts once, however often it came.')],
            [__('Gate passes'), fn ($ls) => $n($ls, 'doc'), __('Each entry of goods sent is one gate pass.')],
            [__('Kinds of goods'), fn ($ls) => $n($ls, 'item'), __('Different items that were given.')],
        ];
        $out = [];
        foreach ($of as [$label, $f, $tip]) {
            [$a, $b] = [$f($this->now), $f($this->before)];
            $out[] = ['label' => $label, 'n' => Fmt::qty($a), 'was' => $b ? Fmt::qty($b) : null, 'change' => $b ? Chart::change($a, $b) : null, 'up' => $a >= $b, 'same' => $a == $b, 'tip' => $label.': '.Fmt::qty($a)."\n".$tip."\n".__('Same time a year before: :n', ['n' => Fmt::qty($b)]), 'spark' => Plot::spark(array_map($f, array_values($last)), $label)];
        }

        return $out;
    }

    /** The total, the total a year before, and how much of the goods has no price and so is missing in it. */
    public function head(): array
    {
        [$a, $b] = [$this->sum($this->now), $this->sum($this->before)];
        $free = $this->money ? array_filter($this->now, fn ($l) => $l['v'] === null) : [];

        return ['unpriced' => $free ? count($free) / count($this->now) : 0.0, 'names' => array_values(array_unique(array_map(fn ($l) => $this->items[$l['item']]->name, $free))), 'n' => $a, 'before' => $b, 'change' => Chart::change($a, $b), 'up' => $a >= $b];
    }

    /** All months from the first entry, without gaps, up to the last month that is over. */
    private function months(): array
    {
        if (! $this->all) {
            return [];
        }
        $by = $this->by($this->all, 'month');
        $end = now()->isLastOfMonth() ? now()->format('Y-m') : now()->startOfMonth()->subMonth()->format('Y-m');
        $out = [];
        // Months from before the first price would look as if nothing had been given.
        ksort($by);
        $first = array_key_first(array_filter($by));
        if (! $first) {
            return [];
        }
        for ($m = Carbon::parse($first.'-01'); $m->format('Y-m') <= $end; $m->addMonth()) {
            $out[$m->format('Y-m')] = $by[$m->format('Y-m')] ?? 0.0;
        }

        return $out;
    }

    public function weave(): array
    {
        $by = $this->by($this->all, 'month');
        $docs = [];
        foreach ($this->all as $l) {
            $docs[$l['month']][$l['doc']] = $l['place'];
        }
        $rows = [];
        $free = false;
        foreach (FinancialYear::spans($this->all[0]['day'], $this->today) as [$year]) {
            for ($i = 0; $i < 12; $i++) {
                $m = Carbon::create((int) $year, 4, 1)->addMonths($i)->format('Y-m');
                $n = $m > substr($this->today, 0, 7) ? null : ($by[$m] ?? 0.0);
                $no = $n !== null && $n <= 0 && isset($docs[$m]);
                $free = $free || $no;
                $rows[$year][] = ['n' => $n, 'free' => $no, 'tip' => $this->month($m)."\n".($n === null ? __('Still to come') : ($no ? __('Goods were given, but no price is set') : $this->figure().': '.$this->say($n))."\n".__(':n gate passes to :p places', ['n' => count($docs[$m] ?? []), 'p' => count(array_unique($docs[$m] ?? []))]))];
            }
        }
        $names = array_map(fn ($i) => mb_substr(__('month.'.(($i + 3) % 12 + 1)), 0, 3), range(0, 11));
        if (app()->getLocale() === 'hi') {
            $names = array_map(fn ($i) => __('month.'.(($i + 3) % 12 + 1)), range(0, 11));
        }

        return ['svg' => (new Plot(__('Every month since the beginning'), $this->money, 960))->weave($rows, $names), 'free' => $free, 'season' => $this->season()];
    }

    /** The strong months: how much of a year falls into the best three. Needs two full years. */
    private function season(): ?array
    {
        $m = $this->months();
        $full = array_slice($m, -12 * intdiv(count($m), 12), null, true);
        if (count($full) < 24 || array_sum($full) <= 0) {
            return null;
        }
        $by = array_fill(1, 12, 0.0);
        foreach ($full as $k => $n) {
            $by[(int) substr($k, 5)] += $n;
        }
        arsort($by);
        $top = array_slice($by, 0, 3, true);
        $sum = array_sum($by);
        $times = reset($top) / ($sum / 12);
        uksort($top, fn ($a, $b) => ($a + 8) % 12 <=> ($b + 8) % 12);

        return ['names' => array_map(fn ($k) => __("month.$k"), array_keys($top)), 'share' => array_sum($top) / $sum, 'times' => $times];
    }

    public function years(): ?Chart
    {
        $by = $this->by($this->all, 'fy');
        $names = array_column(FinancialYear::spans($this->all[0]['day'], $this->today), 0);
        $c = (new Chart('column', $this->figure(), $names, [$this->figure() => array_map(fn ($y) => $by[$y] ?? 0, $names)], '', $this->money))->narrow();
        $c->time = true;

        return $c->isEmpty() ? null : $c;
    }

    public function forecast(): ?array
    {
        $m = $this->months();
        if (! $m || ! $f = Forecast::run(array_values($m), (int) substr(array_key_first($m), 5))) {
            return null;
        }
        $points = [];
        $prev = null;
        foreach (array_slice($m, -24, null, true) as $k => $n) {
            $points[] = ['label' => $this->month($k), 'n' => $n, 'tip' => $this->month($k)."\n".$this->figure().': '.$this->say($n).($prev ? "\n".__('Change since the month before: :n', ['n' => Chart::change($n, $prev)]) : '')];
            $prev = $n;
        }
        $at = Carbon::parse(array_key_last($m).'-01');
        $sum = 0.0;
        foreach ($f['next'] as $x) {
            $k = $at->addMonth()->format('Y-m');
            $sum += $x['n'];
            $points[] = ['label' => $this->month($k), 'n' => $x['n'], 'low' => $x['low'], 'high' => $x['high'],
                'tip' => $this->month($k).' ('.__('Forecast').")\n".__('Expected: about :n', ['n' => $this->say($x['n'], true)])."\n".__('Likely range: :a to :b', ['a' => $this->say($x['low'], true), 'b' => $this->say($x['high'], true)])."\n".__('8 of 10 past forecasts were within this distance.')];
        }

        return $f + ['svg' => (new Plot(__('Last 24 months and the next 6'), $this->money))->forecast($points), 'sum' => $sum];
    }

    /** Which few goods make up most of it (ABC analysis). */
    public function main(): array
    {
        $by = array_filter($this->by($this->now, 'item'));
        arsort($by);
        $sum = array_sum($by);
        $q = [];
        foreach ($this->now as $l) {
            $q[$l['item']] = ($q[$l['item']] ?? 0) + $l['q'];
        }
        $run = 0.0;
        $out = [];
        foreach ($by as $i => $n) {
            // A: the goods that reach the first 80%; B: up to 95%; C: the rest.
            $class = $run < .8 * $sum ? 'A' : ($run < .95 * $sum ? 'B' : 'C');
            $run += $n;
            $out[] = ['name' => $this->items[$i]->name, 'n' => $n, 'share' => $n / $sum, 'run' => $run / $sum, 'class' => $class, 'width' => 100 * $n / reset($by),
                'tip' => $this->items[$i]->name."\n".$this->figure().': '.$this->say($n)."\n".__('Quantity: :n', ['n' => Fmt::qty($q[$i])])."\n".__('Share: :n', ['n' => number_format(100 * $n / $sum, 1).'%'])."\n".__('With all goods above it: :n', ['n' => number_format(100 * $run / $sum, 1).'%'])];
        }

        return $out;
    }

    /** Places by how often and how much, over all years; "now" is the last 12 months. */
    public function places(): ?array
    {
        $year = Carbon::parse($this->today)->subYear()->toDateString();
        $p = [];
        foreach ($this->all as $l) {
            if ($l['place'] === $this->unknown) {
                continue;
            }
            $x = &$p[$l['place']];
            $x['first'] ??= $l['day'];
            $x['last'] = $l['day'];
            $x['n'] = ($x['n'] ?? 0) + $this->n($l);
            $x['docs'][$l['doc']] = true;
            $l['day'] > $year && $x['new'][$l['doc']] = true;
            unset($x);
        }
        $groups = [__('Regular'), __('Now and then'), __('New'), __('Quiet for a year')];
        $dots = $names = [];
        foreach ($p as $id => $x) {
            $recent = count($x['new'] ?? []);
            $s = $recent === 0 ? 3 : ($x['first'] > $year ? 2 : ($recent >= 6 ? 0 : 1));
            $names[$s][] = $this->places[$id];
            if ($x['n'] > 0) {
                $dots[] = ['x' => count($x['docs']), 'y' => $x['n'], 's' => $s, 'name' => $this->places[$id], 'tip' => $this->places[$id].' ('.$groups[$s].")\n".$this->figure().': '.$this->say($x['n'])."\n".__('Gate passes: :n, in the last 12 months: :m', ['n' => count($x['docs']), 'm' => $recent])."\n".__('First time: :a, last time: :b', ['a' => Fmt::date($x['first']), 'b' => Fmt::date($x['last'])])];
            }
        }
        if (count($dots) < 3) {
            return null;
        }
        $key = [];
        foreach ($groups as $s => $g) {
            $key[] = [$g, Chart::COLOURS[$s], count($names[$s] ?? []), $s];
        }
        $now = $this->by($this->now, 'place');
        unset($now[$this->unknown]);
        arsort($now);

        return ['svg' => (new Plot(__('Places by number of gate passes and amount'), $this->money))->scatter($dots, __('Number of gate passes since the beginning'), $this->figure().($this->money ? ' ('.__('Rs.').')' : '')), 'key' => $key,
            'quiet' => $names[3] ?? [], 'top5' => $now ? array_sum(array_slice($now, 0, 5)) / (array_sum($now) ?: 1) : 0, 'count' => count($now)];
    }

    public function largest(): ?Chart
    {
        $by = array_filter($this->by($this->now, 'place'));
        arsort($by);
        $all = array_sum($by);
        $top = array_slice($by, 0, 8, true);
        $labels = array_map(fn ($p) => $this->places[$p], array_keys($top));
        $v = array_values($top);
        if (count($by) > 8) {
            $labels[] = __('All others');
            $v[] = $all - array_sum($top);
        }
        $c = (new Chart('bar', $this->figure(), $labels, [$this->figure() => $v], '', $this->money))->narrow();

        return $c->isEmpty() ? null : $c;
    }

    /**
     * How long the stock lasts when the coming months are like the same months of the last two years.
     *
     * @return array<int, array{item: Item, have: float, use: float, until: ?string, state: string, tip: string}>
     */
    public function stock(): array
    {
        if (! $this->user->allows('stock.view')) {
            return [];
        }
        $have = app(StockService::class)->balances();
        $ids = $this->user->itemIds();
        $deps = $this->department ? DB::table('department_item')->where('department_id', $this->department)->pluck('item_id')->all() : null;
        $end = substr($this->today, 0, 7);
        $use = [];
        // The whole use counts here, also that of other departments, because the store is one.
        foreach (DB::table('issue_lines as l')->join('issues as d', 'd.id', '=', 'l.issue_id')->where('d.status', 'approved')->where('d.issued_on', '>=', now()->startOfMonth()->subMonths(24)->toDateString())->where('d.issued_on', '<', now()->startOfMonth()->toDateString())->get(['d.issued_on', 'l.item_id', 'l.quantity']) as $r) {
            $m = substr($r->issued_on, 0, 7);
            $use[$r->item_id][$m] = ($use[$r->item_id][$m] ?? 0) + (float) $r->quantity;
        }
        $out = [];
        foreach ($this->items as $i) {
            if (! $i->is_active || ! $i->is_stock_tracked || ($ids !== null && ! in_array($i->id, $ids)) || ($deps !== null && ! in_array($i->id, $deps)) || ($this->item && $i->id !== $this->item)) {
                continue;
            }
            $left = $h = (float) ($have[$i->id] ?? 0);
            $until = null;
            $need = 0.0;
            for ($k = 0; $k <= 24; $k++) {
                $m = Carbon::parse($end.'-01')->addMonths($k);
                $y = $k % 12;
                $a = $use[$i->id][Carbon::parse($end.'-01')->addMonths($y - 12)->format('Y-m')] ?? 0;
                $b = $use[$i->id][Carbon::parse($end.'-01')->addMonths($y - 24)->format('Y-m')] ?? 0;
                // Of the running month only the days that are left count.
                $d = ($a + $b) / 2 * ($k ? 1 : (now()->daysInMonth - now()->day) / now()->daysInMonth);
                $k < 12 && $need += $d;
                $left -= $d;
                if ($left < 0 && $until === null) {
                    $until = $m->format('Y-m');
                    $gap = $k;
                }
            }
            $state = $need <= 0 ? 'still' : ($h <= 0 ? 'out' : ($until === null ? 'enough' : ($gap <= 2 ? 'soon' : ($gap <= 6 ? 'watch' : 'enough'))));
            $out[] = ['item' => $i, 'have' => $h, 'use' => $need, 'until' => $until ? $this->month($until) : null, 'state' => $state, 'order' => ['out' => 0, 'soon' => 1, 'watch' => 2, 'enough' => 3, 'still' => 4][$state] * 100 + ($until ? $gap : 50),
                'tip' => $i->name."\n".__('In stock now: :n', ['n' => Fmt::qty($h)])."\n".__('Expected need in the next 12 months: :n', ['n' => Fmt::qty(round($need))])."\n".($until ? __('Runs out around :month', ['month' => $this->month($until)]) : ($need > 0 ? __('Lasts longer than two years') : __('Not given in the last two years')))];
        }
        usort($out, fn ($a, $b) => $a['order'] <=> $b['order']);

        return $out;
    }

    /** Lines far above what is usual for the same item: worth a look, not necessarily wrong. */
    public function unusual(): array
    {
        $log = [];
        foreach ($this->all as $l) {
            $l['q'] > 0 && $log[$l['item']][] = log($l['q']);
        }
        $mid = function (array $v) {
            sort($v);
            $n = count($v);

            return $n % 2 ? $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2;
        };
        $of = [];
        foreach ($log as $i => $v) {
            if (count($v) >= 12) {
                $m = $mid($v);
                $of[$i] = [$m, max(.2, $mid(array_map(fn ($x) => abs($x - $m), $v)))];
            }
        }
        $out = [];
        foreach ($this->now as $l) {
            if (isset($of[$l['item']]) && $l['q'] > 0) {
                [$m, $d] = $of[$l['item']];
                $z = .6745 * (log($l['q']) - $m) / $d;
                $z > 3 && $out[] = $l + ['z' => $z, 'usual' => exp($m), 'times' => $l['q'] / exp($m), 'name' => $this->items[$l['item']]->name, 'to' => $this->places[$l['place']]];
            }
        }
        usort($out, fn ($a, $b) => $b['z'] <=> $a['z']);

        return array_slice($out, 0, 6);
    }

    /** Goods that leave on the same gate pass more often than chance would do it. */
    public function together(): array
    {
        $docs = [];
        foreach ($this->all as $l) {
            $docs[$l['doc']][$l['item']] = true;
        }
        $n = count($docs);
        $one = $two = [];
        foreach ($docs as $d) {
            $k = array_keys($d);
            sort($k);
            foreach ($k as $x => $a) {
                $one[$a] = ($one[$a] ?? 0) + 1;
                foreach (array_slice($k, $x + 1) as $b) {
                    $two["$a-$b"] = ($two["$a-$b"] ?? 0) + 1;
                }
            }
        }
        $out = [];
        foreach ($two as $k => $c) {
            [$a, $b] = array_map('intval', explode('-', $k));
            $lift = $c * $n / ($one[$a] * $one[$b]);
            if ($c >= max(5, .01 * $n) && $lift > 1.2) {
                // Told from the rarer of the two, where the link is stronger.
                [$x, $y] = $one[$a] <= $one[$b] ? [$a, $b] : [$b, $a];
                $out[] = ['a' => $this->items[$x]->name, 'b' => $this->items[$y]->name, 'share' => $c / $one[$x], 'count' => $c, 'lift' => $lift,
                    'tip' => $this->items[$x]->name.' + '.$this->items[$y]->name."\n".__('Together on :n gate passes', ['n' => $c])."\n".__(':n times as often as by chance', ['n' => Fmt::qty(round($lift, 1))])];
            }
        }
        usort($out, fn ($a, $b) => $b['share'] * log($b['count']) <=> $a['share'] * log($a['count']));

        return array_slice($out, 0, 5);
    }

    /** What the figures rest on, so that a reader can judge them. */
    public function quality(): array
    {
        $n = max(1, count($this->now));
        $c = fn (callable $f) => count(array_filter($this->now, $f)) / $n;
        $r = [[__('Lines with a VR number'), $c(fn ($l) => (bool) $l['vr'])], [__('Lines with the person named'), $c(fn ($l) => $l['who'])]];
        $this->money && array_splice($r, 1, 0, [[__('Lines with a price'), $c(fn ($l) => $l['v'] !== null)]]);

        return ['lines' => count($this->now), 'all' => count($this->all), 'since' => $this->all[0]['day'] ?? null, 'parts' => $r];
    }

    /** The findings in words, the most useful first. */
    public function findings(array $x): array
    {
        $o = [];
        $h = $x['head'];
        if ($h['before'] > 0 && $h['n'] > 0) {
            $o[] = [$h['up'] ? 'up' : 'down', $h['up'] ? __('More was given than a year before: :c.', ['c' => $h['change']]) : __('Less was given than a year before: :c.', ['c' => $h['change']]), __(':a now, :b in the same months a year earlier.', ['a' => $this->say($h['n'], true), 'b' => $this->say($h['before'], true)]).$this->pieces($h['up'])];
        }
        if ($h['unpriced'] >= .02) {
            $o[] = ['warn', __(':p of the lines have no price, so the real value is higher.', ['p' => number_format(100 * $h['unpriced'], 0).'%']), __('Set a price for: :items.', ['items' => implode(', ', array_slice($h['names'], 0, 4)).(count($h['names']) > 4 ? '…' : '')])];
        }
        $a = array_filter($x['main'], fn ($m) => $m['class'] === 'A');
        if ($a && count($x['main']) > 3) {
            $o[] = ['key', __(':n of :all goods make up :p of the total.', ['n' => count($a), 'all' => count($x['main']), 'p' => number_format(100 * end($a)['run'], 0).'%']), __('First comes :name with :p.', ['name' => $x['main'][0]['name'], 'p' => number_format(100 * $x['main'][0]['share'], 0).'%'])];
        }
        $low = array_filter($x['stock'], fn ($s) => in_array($s['state'], ['out', 'soon'], true));
        if ($low) {
            $o[] = ['warn', count($low) === 1 ? __('One item needs new stock soon.') : __(':n items need new stock soon.', ['n' => count($low)]), implode(', ', array_map(fn ($s) => $s['item']->name, array_slice($low, 0, 4))).(count($low) > 4 ? '…' : '')];
        }
        if ($s = $x['weave']['season'] ?? null) {
            $o[] = ['time', __(':p of a year\'s giving falls into :a, :b and :c.', ['p' => number_format(100 * $s['share'], 0).'%', 'a' => $s['names'][0], 'b' => $s['names'][1], 'c' => $s['names'][2]]), __('Buy and stock before then. The strongest month has :n times an ordinary one.', ['n' => Fmt::qty(round($s['times'], 1))])];
        }
        if ($x['places'] && $x['places']['count'] > 5) {
            $o[] = ['key', __('Five places got :p of the total.', ['p' => number_format(100 * $x['places']['top5'], 0).'%']), $x['places']['quiet'] ? __(':n places from earlier years got nothing in the last 12 months.', ['n' => count($x['places']['quiet'])]) : __('Altogether :n places got goods.', ['n' => $x['places']['count']])];
        }
        if ($x['forecast']) {
            $o[] = ['next', __('The next six months will probably need about :n.', ['n' => $this->say($x['forecast']['sum'], true)]), __("trust.{$x['forecast']['trust']}", ['p' => number_format(100 * $x['forecast']['error'], 0).'%'])];
        }

        return array_slice($o, 0, 6);
    }

    /** Rupees and pieces can go different ways, for instance when more cheap goods are given. That must be said. */
    private function pieces(bool $up): string
    {
        [$a, $b] = [array_sum(array_column($this->now, 'q')), array_sum(array_column($this->before, 'q'))];

        return $this->money && $b > 0 && ($a > $b) !== $up ? ' '.__('The number of pieces went the other way: :c.', ['c' => Chart::change($a, $b)]) : '';
    }

    public function all(): array
    {
        if ($this->isEmpty()) {
            return [];
        }
        $x = ['head' => $this->head(), 'cards' => $this->cards(), 'weave' => $this->weave(), 'years' => $this->years(), 'forecast' => $this->forecast(), 'main' => $this->main(), 'places' => $this->places(),
            'largest' => $this->largest(), 'stock' => $this->stock(), 'unusual' => $this->unusual(), 'together' => $this->item ? [] : $this->together(), 'quality' => $this->quality()];

        return $x + ['findings' => $this->findings($x)];
    }
}
