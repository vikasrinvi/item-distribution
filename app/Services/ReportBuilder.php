<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Destination;
use App\Models\Driver;
use App\Models\FinancialYear;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Person;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Chart;
use App\Support\Fmt;
use App\Support\Table;
use Illuminate\Support\Facades\DB;

/** Turns the choices on the report screen (rows, columns, figures, filters, chart) into one table and one chart. */
class ReportBuilder
{
    public const CHARTS = ['bar', 'stacked', 'line', 'pie', 'small', 'none'];

    private const TIME = ['fy', 'quarter', 'month', 'day'];

    private const MAX_COLUMNS = 40;

    public function __construct(private ?User $user = null)
    {
        $this->user ??= auth()->user();
    }

    private function seesValues(): bool
    {
        return ! $this->user || $this->user->allows('values.view');
    }

    /** What the rows and columns can be. */
    public static function dimensions(): array
    {
        return [
            'vr' => __('VR no.'), 'item' => __('Item'), 'category' => __('Category'), 'department' => __('Department'),
            'destination' => __('Destination'), 'dest_type' => __('Type of destination'), 'district' => __('District'),
            'person' => __('Person'), 'supplier' => __('Party / supplier'), 'vehicle' => __('Vehicle'), 'driver' => __('Driver'),
            'dispatch' => __('Dispatch status'), 'entered_by' => __('Issued / entered by'), 'reviewed_by' => __('Reviewed by'),
            'fy' => __('Financial year'), 'quarter' => __('Quarter'), 'month' => __('Month'), 'day' => __('Date'),
        ];
    }

    /** Figures: label and type. */
    public function measures(): array
    {
        $m = [
            'sent' => [__('Quantity sent'), 'qty'], 'returned' => [__('Quantity returned'), 'qty'], 'net' => [__('Net sent'), 'qty'],
            'received' => [__('Quantity received'), 'qty'], 'opening' => [__('Opening stock'), 'qty'],
            'value' => [__('Donation value (Rs.)'), 'money'], 'entries' => [__('Number of entries'), 'qty'],
        ];
        if (! $this->seesValues()) {
            unset($m['value']);
        }

        return $m;
    }

    /** Ready-made reports, as settings of this same builder. */
    public function presets(): array
    {
        $p = [
            'month' => [__('Goods sent by month'), ['rows' => ['month'], 'measures' => ['sent', 'value'], 'chart' => 'bar']],
            'item_year' => [__('Item by financial year'), ['rows' => ['category', 'item'], 'col' => 'fy', 'measures' => ['sent'], 'chart' => 'bar']],
            'dest_item' => [__('Destination by item'), ['rows' => ['destination'], 'col' => 'item', 'measures' => ['sent'], 'sort' => 'high', 'chart' => 'stacked']],
            'top_dest' => [__('Ten largest destinations'), ['rows' => ['destination'], 'measures' => [$this->seesValues() ? 'value' : 'sent'], 'sort' => 'high', 'limit' => 10, 'chart' => 'bar']],
            'category' => [__('Share of each category'), ['rows' => ['category'], 'measures' => [$this->seesValues() ? 'value' : 'sent'], 'sort' => 'high', 'chart' => 'pie']],
            'cat_year' => [__('Category in each year'), ['rows' => ['fy'], 'col' => 'category', 'measures' => [$this->seesValues() ? 'value' : 'sent'], 'chart' => 'stacked']],
            'in_out' => [__('Received and sent by month'), ['rows' => ['month'], 'measures' => ['received', 'sent', 'returned'], 'chart' => 'line']],
            'department' => [__('Department report'), ['rows' => ['department', 'item'], 'measures' => ['received', 'sent', 'value'], 'chart' => 'bar']],
            'supplier' => [__('Received from each supplier'), ['rows' => ['supplier', 'item'], 'measures' => ['received'], 'chart' => 'bar']],
            'person' => [__('Person by item'), ['rows' => ['person'], 'col' => 'item', 'measures' => ['sent'], 'chart' => 'stacked']],
            'reviewer' => [__('Issued by and reviewed by'), ['rows' => ['entered_by', 'reviewed_by'], 'measures' => ['entries', 'sent'], 'chart' => 'none']],
            'vehicle' => [__('Vehicle and driver trips'), ['rows' => ['vehicle', 'driver'], 'measures' => ['entries', 'sent'], 'chart' => 'bar']],
            'daily' => [__('Daily register'), ['rows' => ['day', 'vr', 'item'], 'measures' => ['received', 'sent'], 'chart' => 'none']],
        ];
        if (! \App\Models\Setting::approval()) {
            unset($p['reviewer']);
        }
        foreach ($p as &$x) {
            $x[1]['measures'] = array_values(array_intersect($x[1]['measures'], array_keys($this->measures())));
        }

        return $p;
    }

    /** Keep only known choices, so a saved or typed setting can never break the report. */
    public function clean(array $c): array
    {
        $dims = array_keys(self::dimensions());
        $rows = array_slice(array_values(array_unique(array_intersect(array_filter((array) ($c['rows'] ?? [])), $dims))), 0, 3) ?: ['item'];
        $col = in_array($c['col'] ?? null, $dims, true) && ! in_array($c['col'], $rows, true) ? $c['col'] : null;
        $out = ['rows' => $rows, 'col' => $col,
            'measures' => array_values(array_intersect(array_keys($this->measures()), (array) ($c['measures'] ?? []))) ?: ['sent'],
            'chart' => in_array($c['chart'] ?? null, self::CHARTS, true) ? $c['chart'] : 'none',
            'sort' => in_array($c['sort'] ?? null, ['name', 'high', 'low'], true) ? $c['sort'] : 'name',
            'limit' => min(1000, max(0, (int) ($c['limit'] ?? 0))) ?: null, 'fy' => (int) ($c['fy'] ?? 0) ?: null];
        foreach (['from', 'to'] as $d) {
            $out[$d] = preg_match('/^\d{4}-\d\d-\d\d$/', (string) ($c[$d] ?? '')) ? $c[$d] : null;
        }
        foreach (['items', 'categories', 'departments', 'destinations', 'people', 'suppliers'] as $f) {
            $out[$f] = array_values(array_filter(array_map('intval', (array) ($c[$f] ?? []))));
        }

        // Several chosen items (or places, people...) are compared, not silently added up, unless that is asked for.
        $out['together'] = ! $col && (($c['col'] ?? null) === 'none' || ! empty($c['together']));
        $out['flip'] = ! empty($c['flip']);
        if (! $col && ! $out['together']) {
            foreach (self::FILTERS as $f => $d) {
                if (count($out[$f]) > 1 && ! in_array($d, $rows, true)) {
                    $out['col'] = $d;
                    break;
                }
            }
        }

        // What stands on X and what has the colours change places; with two rows and no colours, the rows do.
        if (! empty($c['swap'])) {
            if ($out['col']) {
                [$out['rows'][0], $out['col']] = [$out['col'], $out['rows'][0]];
            } elseif (count($out['rows']) > 1) {
                [$out['rows'][0], $out['rows'][1]] = [$out['rows'][1], $out['rows'][0]];
            }
        }

        return $out;
    }

    /** Filter on the screen => what it chooses. */
    private const FILTERS = ['items' => 'item', 'categories' => 'category', 'departments' => 'department', 'destinations' => 'destination', 'people' => 'person', 'suppliers' => 'supplier'];

    /** @return array{table: Table, chart: ?Chart, charts: Chart[], insights: string[], config: array} */
    public function run(array $config, ?string $title = null): array
    {
        $c = $this->clean($config);
        $measures = array_intersect_key($this->measures(), array_flip($c['measures']));
        $dims = array_filter([...$c['rows'], $c['col']]);
        if ($c['fy'] && ! $c['from'] && ! $c['to'] && $fy = FinancialYear::find($c['fy'])) {
            [$c['from'], $c['to']] = [$fy->starts_on->toDateString(), $fy->ends_on->toDateString()];
        }

        $names = $this->names($dims);
        $data = $rowTotals = $colTotals = $rowKeys = $colKeys = $docs = $units = [];
        $grand = [];
        foreach ($this->lines($c) as $l) {
            $units[$l['unit']] = true;
            $rk = implode("\x1f", array_map(fn ($d) => $l[$d] ?? '', $c['rows']));
            $ck = $c['col'] ? (string) ($l[$c['col']] ?? '') : '';
            $rowKeys[$rk] = array_map(fn ($d) => (string) ($l[$d] ?? ''), $c['rows']);
            $colKeys[$ck] = true;
            foreach ($measures as $m => $_) {
                if ($m === 'entries') {
                    foreach ([[&$data[$rk][$ck], "$rk|$ck"], [&$rowTotals[$rk], "$rk|"], [&$colTotals[$ck], "|$ck"], [&$grand, '*']] as [&$cell, $at]) {
                        if (! isset($docs[$at][$l['doc']])) {
                            $docs[$at][$l['doc']] = true;
                            $cell['entries'] = ($cell['entries'] ?? 0) + 1;
                        }
                        unset($cell);
                    }

                    continue;
                }
                $n = $l[$m] ?? null;
                if ($n === null) {
                    continue;
                }
                $data[$rk][$ck][$m] = ($data[$rk][$ck][$m] ?? 0) + $n;
                $rowTotals[$rk][$m] = ($rowTotals[$rk][$m] ?? 0) + $n;
                $colTotals[$ck][$m] = ($colTotals[$ck][$m] ?? 0) + $n;
                $grand[$m] = ($grand[$m] ?? 0) + $n;
            }
        }
        $first = array_key_first($measures);
        // Rows without any of the chosen figures would only be empty lines.
        $rowKeys = array_filter($rowKeys, fn ($k) => array_filter($rowTotals[$k] ?? []), ARRAY_FILTER_USE_KEY);

        $order = array_map(fn ($d) => $this->order($d, $names[$d] ?? []), $c['rows']);
        uksort($rowKeys, function ($a, $b) use ($rowKeys, $order, $c, $rowTotals, $first) {
            if ($c['sort'] !== 'name') {
                $x = ($rowTotals[$a][$first] ?? 0) <=> ($rowTotals[$b][$first] ?? 0);
                if ($x) {
                    return $c['sort'] === 'high' ? -$x : $x;
                }
            }
            foreach ($order as $i => $rank) {
                if ($x = $rank($rowKeys[$a][$i]) <=> $rank($rowKeys[$b][$i])) {
                    return $x;
                }
            }

            return 0;
        });
        $all = count($rowKeys);
        $every = $rowKeys;
        $notes = [];
        if ($c['limit'] && $all > $c['limit']) {
            $rowKeys = array_slice($rowKeys, 0, $c['limit'], true);
            $notes[] = __('Showing :n of :all rows. Totals include every row.', ['n' => $c['limit'], 'all' => $all]);
        }
        $cols = array_keys($colKeys);
        if ($c['col']) {
            $cols = array_values(array_filter($cols, fn ($k) => array_filter($colTotals[$k] ?? [])));
            $rank = $this->order($c['col'], $names[$c['col']] ?? []);
            usort($cols, fn ($a, $b) => $rank((string) $a) <=> $rank((string) $b));
            if (count($cols) > self::MAX_COLUMNS) {
                $notes[] = __('Only the first :n columns are shown. Choose fewer with a filter.', ['n' => self::MAX_COLUMNS]);
                $cols = array_slice($cols, 0, self::MAX_COLUMNS);
            }
        }

        $label = fn (string $d, $k) => $this->label($d, (string) $k, $names[$d] ?? []);
        $dimNames = self::dimensions();
        $title ??= __(':figures by :rows', ['figures' => implode(', ', array_column($measures, 0)), 'rows' => implode(', ', array_map(fn ($d) => $dimNames[$d], $dims))]);
        $t = new Table($title, $this->period($c), 'report');
        foreach ($c['rows'] as $d) {
            $t->column($d, $dimNames[$d], $d === 'day' ? 'date' : 'text');
        }
        foreach ($c['col'] ? $cols : [] as $ck) {
            foreach ($measures as $m => [$ml, $type]) {
                $t->column("$ck:$m", $label($c['col'], $ck).(count($measures) > 1 ? ' '.$ml : ''), $type);
            }
        }
        foreach ($measures as $m => [$ml, $type]) {
            $t->column("total:$m", $c['col'] ? __('Total').(count($measures) > 1 ? ' '.$ml : '') : $ml, $type);
        }
        $prev = [];
        foreach ($rowKeys as $rk => $parts) {
            $row = [];
            $same = true;
            foreach ($c['rows'] as $i => $d) {
                // A repeated first name is shown once, like a printed register. Exports keep it for filtering in Excel.
                $same = $same && ($prev[$i] ?? null) === $parts[$i] && $i < count($c['rows']) - 1;
                $row[$d] = $d === 'day' ? $parts[$i] : $label($d, $parts[$i]);
                $same && $row['_same'][] = $d;
            }
            $prev = $parts;
            foreach ($c['col'] ? $cols : [] as $ck) {
                foreach ($measures as $m => $_) {
                    $row["$ck:$m"] = $data[$rk][$ck][$m] ?? null;
                }
            }
            foreach ($measures as $m => $_) {
                $row["total:$m"] = $rowTotals[$rk][$m] ?? null;
            }
            $t->row($row);
        }
        if ($rowKeys) {
            $row = ['_kind' => 'total', $c['rows'][0] === 'day' ? ($c['rows'][1] ?? '_') : $c['rows'][0] => __('Total')];
            foreach ($c['col'] ? $cols : [] as $ck) {
                foreach ($measures as $m => $_) {
                    $row["$ck:$m"] = $colTotals[$ck][$m] ?? null;
                }
            }
            foreach ($measures as $m => $_) {
                $row["total:$m"] = $grand[$m] ?? null;
            }
            $t->row($row);
        }
        if (count($units) > 1 && array_diff(array_keys($measures), ['value', 'entries'])) {
            $notes[] = __('Totals add pieces and square feet together.');
        }
        if (isset($measures['value']) && $this->unrated) {
            $notes[] = __('No rate is set in some years for: :items. Those quantities have no value here.', ['items' => implode(', ', array_keys($this->unrated))]);
        }
        $t->notes = array_merge($t->notes, $notes);

        $charts = $this->charts($c, $title, $rowKeys, $cols, $data, $rowTotals, $measures, $label, $t);

        return ['table' => $t, 'chart' => $charts[0] ?? null, 'charts' => $charts, 'insights' => $this->insights($c, $every, $rowTotals, $colTotals, $grand, $measures, $label), 'config' => $c];
    }

    /** @var array<string, true> */
    private array $unrated = [];

    /** @return Chart[] one for each kind of figure: rupees, pieces and entries never share an axis */
    private function charts(array $c, string $title, array $rowKeys, array $cols, array $data, array $rowTotals, array $measures, callable $label, Table $t): array
    {
        if ($c['chart'] === 'none' || ! $rowKeys) {
            return [];
        }
        $time = in_array($c['rows'][0], self::TIME, true);
        // Bars over time stand up and run left to right; names are easier to read on lying bars.
        $kind = $c['chart'] === 'bar' && $time ? 'column' : $c['chart'];
        $standing = in_array($kind, ['bar', 'column', 'stacked'], true) && ($time !== $c['flip']);
        $max = match (true) { $kind === 'line' => 60, $kind === 'pie' => 500, $standing => $time ? 36 : 20, default => 25 };
        $keys = $time ? array_slice($rowKeys, -$max, null, true) : array_slice($rowKeys, 0, $max, true);
        if (count($rowKeys) > count($keys)) {
            $t->notes[] = $time ? __('The chart shows the last :n of :all; the table shows all.', ['n' => count($keys), 'all' => count($rowKeys)]) : __('The chart shows the first :n of :all; the table shows all.', ['n' => count($keys), 'all' => count($rowKeys)]);
        }
        if (in_array($c['rows'][0], ['month', 'quarter', 'fy'], true) && count($c['rows']) === 1) {
            $keys = array_slice($this->withGaps($c['rows'][0], $keys), -$max, null, true);
        }
        $labels = [];
        foreach ($keys as $p) {
            $labels[] = implode(' / ', array_map(fn ($d, $k) => $d === 'day' ? Fmt::date($k) : $label($d, $k), $c['rows'], $p));
        }
        $make = function (string $kind, string $title, array $series, bool $money, bool $parts) use ($labels, $time, $c) {
            $x = new Chart($kind, $title, $labels, $series, '', $money);
            [$x->time, $x->parts, $x->flip] = [$time, $parts, $c['flip']];

            return $x;
        };
        $byCol = fn (string $m) => array_combine(array_map(fn ($ck) => $label($c['col'], $ck), $cols), array_map(fn ($ck) => array_map(fn ($rk) => $data[$rk][$ck][$m] ?? null, array_keys($keys)), $cols));
        $total = fn (string $m) => array_map(fn ($rk) => $rowTotals[$rk][$m] ?? null, array_keys($keys));
        $by = $c['col'] ? self::dimensions()[$c['col']] : '';
        $money = fn (string $m) => $measures[$m][1] === 'money';
        $out = [];
        if ($c['col'] && $kind !== 'pie') {
            foreach ($measures as $m => [$ml]) {
                $series = $byCol($m);
                if ($kind !== 'small') {
                    count($series) > count(Chart::COLOURS) && $t->notes['others'] = __('The chart names the largest :n; the rest is under Others. Choose "Small charts" to see each one.', ['n' => count(Chart::COLOURS) - 1]);
                    $out[] = $make($kind, __(':figure, each :what in its own colour', ['figure' => $ml, 'what' => mb_strtolower($by)]), $series, $money($m), true);

                    continue;
                }
                // One small chart each, all with the same scale.
                $series = array_slice(array_filter($series, fn ($v) => (bool) array_filter($v)), 0, 24, true);
                $top = max(array_map(fn ($v) => max(array_map('floatval', $v)), $series) ?: [0]);
                foreach ($series as $name => $v) {
                    $x = $make($time ? 'column' : 'bar', $name, [$ml => $v], $money($m), false)->narrow();
                    $x->top = $top;
                    $out[] = $x;
                }
            }
        } else {
            $groups = [];
            foreach ($measures as $m => [$ml, $type]) {
                $groups[$kind === 'pie' || $kind === 'small' || $m === 'entries' ? $m : $type][$ml] = $m;
            }
            foreach ($groups as $g) {
                $x = $make($kind === 'small' ? ($time ? 'column' : 'bar') : $kind, count($groups) > 1 ? implode(', ', array_keys($g)) : $title, array_map($total, $g), $money(reset($g)), false);
                $out[] = $kind === 'small' && count($groups) > 1 ? $x->narrow() : $x;
            }
        }

        return array_values(array_filter($out, fn ($x) => ! $x->isEmpty()));
    }

    /** The report in a few plain sentences, for somebody who does not want to read the table. */
    private function insights(array $c, array $rowKeys, array $rowTotals, array $colTotals, array $grand, array $measures, callable $label): array
    {
        $m = array_key_first($measures);
        $sum = (float) ($grand[$m] ?? 0);
        if ($sum <= 0 || ! $rowKeys) {
            return [];
        }
        $say = fn (float $n) => $measures[$m][1] === 'money' ? __('Rs.').' '.Fmt::money(round($n)) : Fmt::qty($n);
        $name = fn (string $rk) => implode(' / ', array_map(fn ($d, $k) => $d === 'day' ? Fmt::date($k) : $label($d, $k), $c['rows'], $rowKeys[$rk]));
        $pc = fn (float $n) => number_format(100 * $n / $sum, 0).'%';
        $out = [];
        foreach ($measures as $k => [$l, $type]) {
            $n = (float) ($grand[$k] ?? 0);
            $n && $out[] = __(':figure in all: :n', ['figure' => preg_replace('/ \([^)]*\)$/', '', $l), 'n' => $type === 'money' ? __('Rs.').' '.Fmt::money(round($n)) : Fmt::qty($n)]).'.';
        }
        $v = array_filter(array_map(fn ($k) => (float) ($rowTotals[$k][$m] ?? 0), array_combine(array_keys($rowKeys), array_keys($rowKeys))));
        arsort($v);
        $keys = array_map('strval', array_keys($v));
        if (count($v) > 1) {
            $out[] = __('The largest is :name with :n (:p).', ['name' => $name($keys[0]), 'n' => $say($v[$keys[0]]), 'p' => $pc($v[$keys[0]])]);
        }
        if (count($v) > 5 && ! in_array($c['rows'][0], self::TIME, true)) {
            $out[] = __('The first three together make up :p of everything.', ['p' => $pc(array_sum(array_slice($v, 0, 3)))]);
        }
        if (in_array($c['rows'][0], ['fy', 'month', 'quarter'], true) && count($c['rows']) === 1 && count($v) > 2) {
            $time = array_map('strval', array_keys($rowKeys));
            sort($time);
            [$b, $a] = array_slice($time, -2);
            // The newest one is usually not over yet, so it is not judged.
            $now = array_search($a, [substr(now()->toDateString(), 0, 7), FinancialYear::nameFor(now())], true) !== false;
            if ($now) {
                [$b, $a] = array_slice($time, -3, 2);
            }
            // Seasons are strong, so a month is held against the same month a year before.
            if ($c['rows'][0] !== 'fy') {
                $b = $c['rows'][0] === 'month' ? ((int) $a - 1).substr($a, 4) : ((int) $a - 1).'-'.substr($a, 2, 2).substr($a, 7);
            }
            if (isset($rowKeys[$b]) && ($rowTotals[$b][$m] ?? 0) > 0 && ($rowTotals[$a][$m] ?? 0) > 0) {
                $out[] = __(':a compared with :b: :n.', ['a' => $name($a), 'b' => $name($b), 'n' => Chart::change($rowTotals[$a][$m], $rowTotals[$b][$m])]);
            }
        }
        if ($c['col'] && count($colTotals) > 1) {
            $w = array_filter(array_map(fn ($x) => (float) ($x[$m] ?? 0), $colTotals));
            arsort($w);
            if ($w) {
                $k = (string) array_key_first($w);
                $out[] = __('In the comparison, :name is ahead with :n (:p).', ['name' => $label($c['col'], $k), 'n' => $say(reset($w)), 'p' => $pc(reset($w))]);
            }
        }

        return $out;
    }

    /** Months without entries stay on the axis, so a quiet period is not hidden. */
    private function withGaps(string $d, array $keys): array
    {
        $all = array_map('strval', array_keys($keys));
        $next = function (string $k) use ($d): string {
            $y = (int) substr($k, 0, 4);
            if ($d === 'month') {
                $m = (int) substr($k, 5);

                return $m === 12 ? ($y + 1).'-01' : sprintf('%d-%02d', $y, $m + 1);
            }
            $fy = fn ($y) => $y.'-'.substr((string) ($y + 1), 2);
            if ($d === 'fy') {
                return $fy($y + 1);
            }
            $q = (int) substr($k, 8);

            return $q === 4 ? $fy($y + 1).'-1' : $fy($y).'-'.($q + 1);
        };
        $out = [];
        for ($k = min($all), $n = 0; $k <= max($all) && $n < 400; $k = $next($k), $n++) {
            $out[$k] = [$k];
        }

        return $out;
    }

    private function period(array $c): string
    {
        return match (true) {
            $c['from'] && $c['to'] => __(':from to :to', ['from' => Fmt::date($c['from']), 'to' => Fmt::date($c['to'])]),
            (bool) $c['from'] => __('From :from', ['from' => Fmt::date($c['from'])]),
            (bool) $c['to'] => __('Up to :to', ['to' => Fmt::date($c['to'])]),
            default => __('All dates'),
        };
    }

    private function names(array $dims): array
    {
        $by = fn ($class) => $class::all()->mapWithKeys(fn ($x) => [$x->id => $x->name])->all();
        $n = [];
        foreach ($dims as $d) {
            $n[$d] = match ($d) {
                'item' => Item::with('category')->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order])->mapWithKeys(fn ($x) => [$x->id => $x->name])->all(),
                'category' => ItemCategory::orderBy('sort_order')->get()->mapWithKeys(fn ($x) => [$x->id => $x->name])->all(),
                'department' => $by(Department::class), 'destination' => $by(Destination::class), 'person' => $by(Person::class), 'supplier' => $by(Supplier::class),
                'vehicle' => $by(Vehicle::class), 'driver' => $by(Driver::class), 'entered_by', 'reviewed_by' => User::pluck('name', 'id')->all(),
                'dest_type' => collect(Destination::TYPES)->mapWithKeys(fn ($t) => [$t => __("place.$t")])->all(),
                'dispatch' => collect(\App\Models\Issue::DISPATCH)->mapWithKeys(fn ($t) => [$t => __("dispatch.$t")])->all(),
                default => [],
            };
        }

        return $n;
    }

    private function label(string $d, string $k, array $names): string
    {
        if ($k === '') {
            return __('Not recorded');
        }

        return match ($d) {
            'month' => __('month.'.(int) substr($k, 5)).' '.substr($k, 0, 4),
            'quarter' => substr($k, 0, 7).' '.__('Q:n', ['n' => substr($k, 8)]),
            default => (string) ($names[$k] ?? $k),
        };
    }

    /** Time runs forward, items and categories keep their list order, names go by alphabet; "Not recorded" is last. */
    private function order(string $d, array $names): callable
    {
        if (in_array($d, self::TIME, true)) {
            return fn (string $k) => $k === '' ? '9' : $k;
        }
        if ($d === 'vr') {
            return fn (string $k) => $k === '' ? '~' : Vouchers::order($k);
        }
        if (in_array($d, ['item', 'category', 'dispatch', 'dest_type'], true)) {
            $rank = array_flip(array_map('strval', array_keys($names)));

            return fn (string $k) => $k === '' ? PHP_INT_MAX : ($rank[$k] ?? PHP_INT_MAX - 1);
        }

        return fn (string $k) => $k === '' ? "\u{10FFFF}" : mb_strtolower((string) ($names[$k] ?? $k));
    }

    /** Every line of every counted entry, with all its dimensions and figures. */
    private function lines(array $c): \Generator
    {
        $prices = new Prices;
        $items = Item::all()->keyBy('id');
        $need = array_flip($c['measures']);
        $ids = $this->user?->itemIds();

        $common = function ($q, string $date) use ($c, $ids) {
            return $q->join('items as x', 'x.id', '=', 'l.item_id')->leftJoin('destinations as p', 'p.id', '=', 'd.destination_id')
                ->when($ids !== null, fn ($q) => $q->whereIn('l.item_id', $ids))
                ->when($c['from'], fn ($q, $v) => $q->where("d.$date", '>=', $v))->when($c['to'], fn ($q, $v) => $q->where("d.$date", '<=', $v))
                ->when($c['items'], fn ($q, $v) => $q->whereIn('l.item_id', $v))->when($c['categories'], fn ($q, $v) => $q->whereIn('x.category_id', $v))
                ->when($c['departments'], fn ($q, $v) => Department::keepLines($q, $v))->when($c['destinations'], fn ($q, $v) => $q->whereIn('d.destination_id', $v))
                ->orderBy('l.id');
        };
        $time = function (string $day) {
            $day = substr($day, 0, 10);
            $fy = FinancialYear::nameFor($day);
            $m = (int) substr($day, 5, 2);

            return ['day' => $day, 'month' => substr($day, 0, 7), 'fy' => $fy, 'quarter' => $fy.'-'.(intdiv(($m + 8) % 12, 3) + 1)];
        };
        $dep = Department::ofLine();
        $base = fn ($r) => ['vr' => $r->vr_no, 'item' => $r->item_id, 'category' => $r->category_id, 'department' => $dep($r->item_id, $r->department_id), 'destination' => $r->destination_id, 'dest_type' => $r->ptype,
            'district' => $r->district, 'entered_by' => $r->created_by, 'unit' => $r->unit];
        $cols = ['l.vr_no', 'd.id', 'l.item_id', 'l.quantity', 'x.category_id', 'x.unit', 'd.department_id', 'd.destination_id', 'd.created_by', 'p.type as ptype', 'p.district'];

        // A supplier belongs only to goods received, so that filter leaves goods sent out.
        if (! $c['suppliers'] && array_intersect_key($need, array_flip(['sent', 'net', 'value', 'entries']))) {
            $q = $common(DB::table('issue_lines as l')->join('issues as d', 'd.id', '=', 'l.issue_id')->where('d.status', 'approved'), 'issued_on')
                ->when($c['people'], fn ($q, $v) => $q->where(fn ($q) => $q->whereIn('d.requested_by', $v)->orWhere(fn ($q) => $q->whereNull('d.requested_by')->whereIn('d.received_by', $v))))
                ->select([...$cols, 'd.issued_on', 'd.requested_by', 'd.received_by', 'd.vehicle_id', 'd.driver_id', 'd.dispatch_status', 'd.approved_by', 'd.import_batch_id']);
            foreach ($q->cursor() as $r) {
                $t = $time($r->issued_on);
                $rate = $prices->on($r->item_id, $t['day']);
                if ($rate === null && isset($need['value'])) {
                    $this->unrated[$items[$r->item_id]->name] = true;
                }
                yield $base($r) + $t + ['doc' => 'i'.$r->id, 'person' => $r->requested_by ?? $r->received_by, 'vehicle' => $r->vehicle_id, 'driver' => $r->driver_id, 'dispatch' => $r->dispatch_status, 'reviewed_by' => $r->import_batch_id ? null : $r->approved_by,
                    'sent' => (float) $r->quantity, 'net' => (float) $r->quantity, 'value' => $rate === null ? null : round($r->quantity * $rate, 2)];
            }
        }
        if (! $c['people'] && array_intersect_key($need, array_flip(['received', 'opening', 'returned', 'net', 'entries']))) {
            $q = $common(DB::table('receipt_lines as l')->join('receipts as d', 'd.id', '=', 'l.receipt_id')->where('d.status', 'posted'), 'received_on')
                ->when($c['suppliers'], fn ($q, $v) => $q->whereIn('d.supplier_id', $v))->select([...$cols, 'd.received_on', 'd.type', 'd.supplier_id']);
            // Counting entries next to sent figures only must not pull in goods received.
            if (! array_intersect_key($need, array_flip(['received', 'opening', 'returned', 'net'])) && array_intersect_key($need, array_flip(['sent', 'value']))) {
                return;
            }
            foreach ($q->cursor() as $r) {
                $n = (float) $r->quantity;
                yield $base($r) + $time($r->received_on) + ['doc' => 'r'.$r->id, 'supplier' => $r->supplier_id]
                    + match ($r->type) { 'return' => ['returned' => $n, 'net' => -$n], 'opening' => ['opening' => $n], default => ['received' => $n] };
            }
        }
    }
}
