<?php

namespace App\Services\Chat;

use App\Models\Department;
use App\Models\Destination;
use App\Models\Driver;
use App\Models\FinancialYear;
use App\Models\Issue;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Person;
use App\Models\Receipt;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Analytics;
use App\Services\Prices;
use App\Services\ReportBuilder;
use App\Services\StockService;
use App\Services\Vouchers;
use App\Support\Fmt;
use App\Support\Help;
use App\Support\Search;
use App\Support\Table;

/**
 * What the assistant can look up. Every figure in an answer comes from here, only for what the user may see, and nothing
 * here can change anything. A result has the text for the model, an answer in words, and the table and chart for the screen.
 */
class Tools
{
    private const LISTS = ['items' => Item::class, 'categories' => ItemCategory::class, 'departments' => Department::class, 'places' => Destination::class, 'suppliers' => Supplier::class, 'people' => Person::class, 'vehicles' => Vehicle::class, 'drivers' => Driver::class];

    /** Chosen names in a report => the filter of the report builder. */
    private const FILTERS = ['items' => 'items', 'categories' => 'categories', 'departments' => 'departments', 'places' => 'destinations', 'suppliers' => 'suppliers', 'people' => 'people'];

    /** Kind of row => the filter that would already name it. */
    private const OWN = ['item' => 'items', 'category' => 'categories', 'department' => 'departments', 'destination' => 'destinations', 'person' => 'people', 'supplier' => 'suppliers'];

    private const BY = ['item', 'category', 'department', 'destination', 'district', 'person', 'supplier', 'vehicle', 'driver', 'fy', 'quarter', 'month', 'day'];

    public function __construct(private User $user)
    {
    }

    public static function step(string $tool): string
    {
        return match ($tool) {
            'stock' => __('Looking at the stock'), 'entries' => __('Looking through the entries'), 'overview' => __('Reading the analysis'), 'outlook' => __('Working out what is needed'), 'guide' => __('Reading the help guide'),
            'names' => __('Looking at the lists'), 'calculate' => __('Calculating'), default => __('Adding up the entries'),
        };
    }

    /** The tools this user has, described for the model. */
    public function described(): array
    {
        $names = fn (string $what) => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => "Only these $what, by name"];
        $s = fn (string $d, ?array $enum = null) => ['type' => 'string', 'description' => $d] + ($enum ? ['enum' => $enum] : []);
        $all = [
            'report' => ['Totals of goods sent (donated), received or returned, and donation value in rupees, grouped as you like. Use it for every "how much", "how many", "which most", comparison and trend question', [
                'figures' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => array_values(array_diff(array_keys((new ReportBuilder($this->user))->measures()), ['net', 'opening']))], 'description' => 'sent = pieces donated, value = rupees donated, entries = number of gate passes'],
                'by' => $s('One row for each. fy = financial year, destination = place', self::BY), 'split_by' => $s('One column for each, for comparing', self::BY),
                'items' => $names('items'), 'places' => $names('places'), 'departments' => $names('departments'), 'categories' => $names('categories'), 'suppliers' => $names('suppliers'), 'people' => $names('people'),
                'from' => $s('First day, YYYY-MM-DD'), 'to' => $s('Last day, YYYY-MM-DD'), 'order' => $s('high = largest first', ['high', 'low', 'name']), 'limit' => ['type' => 'integer', 'description' => 'Number of rows'],
            ], ['by'], 'reports.view'],
            'stock' => ['How many pieces are in the store now, or at the end of a day', ['items' => $names('items'), 'departments' => $names('departments'), 'date' => $s('YYYY-MM-DD; leave out for now'), 'only_low' => ['type' => 'boolean', 'description' => 'Only items that are empty or below their minimum']], [], 'stock.view'],
            'entries' => ['Single entries with date, VR number, gate pass number, place, items and status. Use it for "last", "latest", a VR number or a gate pass', ['search' => $s('Words that must all occur: a name, item, place, VR number, remark'), 'gate_pass' => ['type' => 'integer'], 'kind' => $s('out = goods sent, in = goods received, direct = donated without stocking', ['out', 'in', 'direct', 'both']), 'from' => $s('YYYY-MM-DD'), 'to' => $s('YYYY-MM-DD'), 'limit' => ['type' => 'integer', 'description' => 'At most 25']], [], null],
            'overview' => ['The main findings of a financial year: total, change against the year before, main goods and places, warnings', ['year' => $s('Financial year such as 2025-26; leave out for this year')], [], 'reports.view'],
            'outlook' => ['What will be needed: how long each stock lasts, how much to order, and the forecast of the next months', ['items' => $names('items')], [], 'reports.view'],
            'names' => ['The names in a list, and the present price of items', ['list' => $s('Which list', array_keys(self::LISTS)), 'search' => $s('Part of the name')], ['list'], null],
            'guide' => ['How to do something in this software, step by step', ['question' => $s('What the user wants to do')], ['question'], null],
            'calculate' => ['Exact arithmetic. Use it instead of calculating yourself', ['expression' => $s('For example (1200-950)/950*100')], ['expression'], null],
        ];
        $out = [];
        foreach ($all as $name => [$about, $args, $need, $may]) {
            if ($may === null || $this->user->allows($may)) {
                $out[] = ['name' => $name, 'description' => $about, 'parameters' => ['type' => 'object', 'properties' => $args] + ($need ? ['required' => $need] : [])];
            }
        }

        return $out;
    }

    /** @return array{text: string, say: string, table?: Table, charts?: array, links?: array, failed?: bool} */
    public function run(string $name, array $args): array
    {
        if (! in_array($name, array_column($this->described(), 'name'), true)) {
            return $this->no(__('You do not have the permission to see this.'), 'This tool is not available for this user.');
        }
        try {
            return $this->$name($args);
        } catch (UnknownName $e) {
            return $this->no($e->say, $e->getMessage());
        }
    }

    private function no(string $say, string $text): array
    {
        return ['say' => $say, 'text' => $text, 'failed' => true];
    }

    // ---------- the tools ----------

    private function report(array $a): array
    {
        $c = ['rows' => [in_array($a['by'] ?? '', self::BY, true) ? $a['by'] : 'item'], 'col' => in_array($a['split_by'] ?? '', self::BY, true) ? $a['split_by'] : null, 'measures' => (array) ($a['figures'] ?? ['sent']),
            'sort' => $a['order'] ?? 'name', 'limit' => $a['limit'] ?? null, 'from' => $this->day($a['from'] ?? null), 'to' => $this->day($a['to'] ?? null), 'chart' => 'bar'];
        foreach (self::FILTERS as $list => $f) {
            $c[$f] = array_values(array_unique(array_merge(...array_map(fn ($n) => $this->ids($list, (string) $n), array_filter((array) ($a[$list] ?? []))), ...[[]])));
        }

        return $this->fromConfig($c);
    }

    /** Also used by the built-in assistant, which reads a question straight into the settings of the report builder. */
    public function fromConfig(array $c): array
    {
        $b = new ReportBuilder($this->user);
        $run = $b->run($c);
        $x = $run['config'];
        $what = $this->chosen($x);
        $t = $run['table'];
        $what && $t->subtitle = trim($t->subtitle.', '.$what, ', ');
        if (count($t->rows) < 2) {
            $say = __('I found no entries for this: :what.', ['what' => $t->subtitle]);
            // Nothing in the period is only half an answer when there is something outside it.
            if ($x['from'] || $x['to']) {
                $any = $this->fromConfig(['from' => null, 'to' => null, 'fy' => null, 'rows' => ['fy'], 'col' => null, 'sort' => 'name', 'limit' => null] + $x);
                if (empty($any['none'])) {
                    return ['say' => $say."\n".__('Over all dates there is this:')."\n".$any['say'], 'text' => 'No entries for: '.$t->subtitle.". Without the dates there are:\n".$any['text']] + $any;
                }
            }

            return ['say' => $say, 'text' => 'No entries for: '.$t->subtitle, 'none' => true];
        }
        // With one row the total says it all.
        $rows = count($t->rows) - 1;
        $say = trim($t->subtitle).":\n".implode("\n", array_map(fn ($s) => "- $s", $rows > 1 ? $run['insights'] : array_slice($run['insights'], 0, count($x['measures']))));
        if ($rows === 1 && ! $x['col'] && ! $x[self::OWN[$x['rows'][0]] ?? 'fy']) {
            $say .= "\n- ".__('All of it: :name.', ['name' => Table::show($t->rows[0][$x['rows'][0]] ?? '', $t->columns[0]['type'])]);
        }
        $link = $this->user->allows('reports.build') ? [[__('Open in the report builder'), route('builder', array_filter(array_diff_key($x, ['together' => 1])))]] : [];

        return ['say' => $say, 'text' => $this->text($t), 'table' => $t, 'charts' => $rows > 1 ? array_slice($run['charts'], 0, 1) : [], 'links' => $link];
    }

    private function stock(array $a): array
    {
        $day = $this->day($a['date'] ?? null);
        $ids = $this->many('items', $a);
        $deps = $this->many('departments', $a);
        $items = Item::with('category', 'departments')->visibleTo($this->user)->where('is_stock_tracked', true)->when($ids, fn ($q) => $q->whereIn('id', $ids))->when($deps, fn ($q) => $q->whereHas('departments', fn ($d) => $d->whereIn('departments.id', $deps)))->get()
            ->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order]);
        $s = app(StockService::class);
        $now = $day ? $items->mapWithKeys(fn ($i) => [$i->id => $s->balance($i->id, $day)]) : $s->balances();
        $low = fn ($i) => ($now[$i->id] ?? 0) <= 0 || ($i->minimum_stock && ($now[$i->id] ?? 0) < $i->minimum_stock);
        if (! empty($a['only_low'])) {
            $items = $items->filter($low);
        }
        $items = $items->filter(fn ($i) => $i->is_active || ($now[$i->id] ?? 0) != 0);
        $t = (new Table(__('Stock'), $day ? __('At the end of :date', ['date' => Fmt::date($day)]) : __('Now'), 'stock'))->column('item', __('Item'))->column('category', __('Category'))->column('q', __('In stock'), 'qty')->column('min', __('Minimum stock'), 'qty');
        foreach ($items as $i) {
            $t->row(['item' => $i->name, 'category' => $i->category->name, 'q' => $now[$i->id] ?? 0, 'min' => $i->minimum_stock]);
        }
        $link = [[__('Stock'), route('stock.index')]];
        if ($items->isEmpty()) {
            return ['say' => ! empty($a['only_low']) ? __('No item is empty or below its minimum.') : __('No item found.'), 'text' => 'No items match.', 'links' => $link];
        }
        $when = $day ? __('At the end of :date', ['date' => Fmt::date($day)]) : __('Now');
        $line = fn ($i) => '**'.$i->name.'**: '.Fmt::qty($now[$i->id] ?? 0).' '.mb_strtolower(__('unit.'.$i->unit));
        $say = $items->count() <= 6 ? $when.":\n".$items->map(fn ($i) => '- '.$line($i))->join("\n")
            : $when.': '.__(':n items, :q in all. The most is :item with :m.', ['n' => $items->count(), 'q' => Fmt::qty($items->sum(fn ($i) => $now[$i->id] ?? 0)), 'item' => ($top = $items->sortByDesc(fn ($i) => $now[$i->id] ?? 0)->first())->name, 'm' => Fmt::qty($now[$top->id] ?? 0)]);
        $empty = $items->filter($low);
        if (empty($a['only_low']) && $items->count() > 1 && $empty->isNotEmpty()) {
            $say .= "\n".__('Empty or below the minimum: :names.', ['names' => $empty->pluck('name')->join(', ')]);
        }

        return ['say' => $say, 'text' => $this->text($t), 'table' => $items->count() > 1 ? $t : null, 'links' => $link];
    }

    private function entries(array $a): array
    {
        $kind = in_array($a['kind'] ?? '', ['in', 'out', 'direct'], true) ? $a['kind'] : 'both';
        $n = min(25, max(1, (int) ($a['limit'] ?? 10)));
        [$from, $to, $text, $pass] = [$this->day($a['from'] ?? null), $this->day($a['to'] ?? null), trim((string) ($a['search'] ?? '')), (int) ($a['gate_pass'] ?? 0)];
        $ids = $this->user->itemIds();
        $of = function (string $class, string $day, string $may, array $cols, array $names) use ($from, $to, $text, $n, $ids) {
            return $class::visibleTo($this->user)->when(! $this->user->allows($may), fn ($q) => $q->where('created_by', $this->user->id))->with(['lines' => fn ($l) => $l->when($ids !== null, fn ($l) => $l->whereIn('item_id', $ids))->with('item'), ...$names])
                ->when($from, fn ($q) => $q->where($day, '>=', $from))->when($to, fn ($q) => $q->where($day, '<=', $to))
                ->when($text !== '', fn ($q) => ($p = Vouchers::pattern($text)) && preg_match('/[a-z]/i', $p) ? $q->whereHas('lines', fn ($l) => $l->where('vr_no', 'like', $p)) : Search::in($q, $text, $cols, $names, $day, true, $ids))
                ->orderByDesc($day)->orderByDesc('id')->limit($n);
        };
        $rows = collect();
        if ($kind !== 'in') {
            $rows = $rows->concat($of(Issue::class, 'issued_on', 'issues.view', ['remark'], ['destination', 'requester', 'receiver'])->when($kind === 'direct', fn ($q) => $q->whereNotNull('receipt_id'))->when($pass, fn ($q) => $q->where('gate_pass_no', $pass))->get()->map(fn ($i) => ['out', $i->issued_on, $i]));
        }
        if (in_array($kind, ['in', 'both'], true) && ! $pass) {
            $rows = $rows->concat($of(Receipt::class, 'received_on', 'receipts.view', ['invoice_no', 'remark'], ['supplier', 'destination'])->get()->map(fn ($r) => ['in', $r->received_on, $r]));
        }
        $rows = $rows->sortByDesc(fn ($r) => $r[1]->toDateString().sprintf('%09d', $r[2]->id))->take($n)->values();
        if ($rows->isEmpty()) {
            return ['say' => __('I found no entries for this.'), 'text' => 'No entries found.', 'none' => true];
        }
        $t = (new Table(__('Entries'), '', 'entries'))->column('date', __('Date'), 'date')->column('kind', __('Type'))->column('vr', __('VR no.'))->column('who', __('Where / from whom'))->column('items', __('Items'))->column('pass', __('Gate pass'))->column('status', __('Status'));
        foreach ($rows as [$k, $day, $d]) {
            $t->row(['date' => $day, 'kind' => $k === 'in' ? __('Goods received') : __('Goods sent'), 'vr' => Fmt::vrs($d->lines), 'who' => $k === 'in' ? ($d->supplier?->name ?? $d->destination?->name) : $d->destination?->name,
                'items' => $d->lines->map(fn ($l) => $l->item->name.' '.Fmt::qty($l->quantity))->join(', '), 'pass' => $k === 'out' ? $d->gate_pass_no : null, 'status' => Fmt::status($d->status), '_url' => route($k === 'in' ? 'receipts.show' : 'issues.show', $d)]);
        }
        $r = $t->rows[0];
        $say = ($rows->count() === 1 ? '' : __('The newest of these :n entries:', ['n' => $rows->count()])."\n").'**'.Fmt::date($r['date']).'**, '.implode(', ', array_filter([$r['kind'], $r['who'], $r['items'], $r['vr'], $r['pass'] ? __('Gate pass').' '.$r['pass'] : null])).'.';

        return ['say' => $say, 'text' => $this->text($t), 'table' => $t, 'links' => $rows->count() === 1 ? [[__('Open the entry'), $r['_url']]] : []];
    }

    private function overview(array $a): array
    {
        $x = new Analytics($this->user, $fy = $this->fy($a['year'] ?? null));
        if ($x->isEmpty()) {
            return ['say' => __('There are no entries yet.'), 'text' => 'No entries yet.', 'none' => true];
        }
        $all = $x->all();
        $h = $all['head'];
        $first = $x->figure().' '.$fy->name.': **'.$x->say((float) $h['n']).'**'.($h['before'] > 0 ? ' ('.__(':change against the same months of the year before', ['change' => $h['change']]).')' : '').'.';
        $cards = implode("\n", array_map(fn ($c) => "$c[label]: $c[n] (".__('a year before').": $c[was])", $all['cards']));
        $find = array_map(fn ($f) => "$f[1] ".($f[2] ?? ''), $all['findings']);
        $t = (new Table(__('Main goods'), $fy->name, 'goods'))->column('name', __('Item'))->column('n', $x->figure(), $x->money ? 'money' : 'qty')->column('share', __('Share'));
        foreach (array_slice($all['main'], 0, 10) as $m) {
            $t->row(['name' => $m['name'], 'n' => $m['n'], 'share' => number_format(100 * $m['share'], 1).'%']);
        }

        return ['say' => $first."\n".implode("\n", array_map(fn ($f) => "- $f", $find)), 'text' => "$first\n$cards\nFindings:\n".implode("\n", $find)."\n".$this->text($t), 'table' => $t, 'links' => [[__('Dashboard'), route('dashboard', ['fy' => $fy->id])]]];
    }

    private function outlook(array $a): array
    {
        $ids = $this->many('items', $a);
        $x = new Analytics($this->user, FinancialYear::forDate(now()), null, count($ids) === 1 ? $ids[0] : null);
        if ($x->isEmpty()) {
            return ['say' => __('There are no entries yet.'), 'text' => 'No entries yet.', 'none' => true];
        }
        $t = (new Table(__('How long the stock will last'), __('Need as in earlier years, for the next 12 months'), 'outlook'))->column('item', __('Item'))->column('have', __('In stock'), 'qty')->column('use', __('Expected need in 12 months'), 'qty')->column('until', __('Lasts until'))->column('order', __('To order'), 'qty');
        $urgent = [];
        foreach ($x->stock() as $s) {
            if ($ids && ! in_array($s['item']->id, $ids, true)) {
                continue;
            }
            $t->row(['item' => $s['item']->name, 'have' => $s['have'], 'use' => round($s['use']), 'until' => $s['until'] ?? '', 'order' => ($n = round($s['use'] - $s['have'])) > 0 ? $n : null]);
            in_array($s['state'], ['soon', 'out'], true) && $urgent[] = '- **'.$s['item']->name.'**: '.__(':have in stock, :use needed in 12 months', ['have' => Fmt::qty($s['have']), 'use' => Fmt::qty(round($s['use']))]).(! empty($s['until']) ? ', '.__('lasts until about :when', ['when' => $s['until']]) : '').'.';
        }
        $f = $x->forecast();
        $next = '';
        if (! empty($f['next'])) {
            $m = now()->startOfMonth();
            $next = __('Forecast for the next months (:what):', ['what' => $x->figure()])."\n".implode("\n", array_map(function ($n, $i) use ($m, $x) {
                $d = $m->copy()->addMonths($i + 1);

                return '- '.__('month.'.$d->month).' '.$d->year.': '.$x->say((float) $n['n']).' ('.__('between :a and :b', ['a' => $x->say((float) $n['low']), 'b' => $x->say((float) $n['high'])]).')';
            }, array_slice($f['next'], 0, 3), array_keys(array_slice($f['next'], 0, 3))))."\n".__('This is an estimate. In tests it was off by :n on average.', ['n' => number_format(100 * $f['error']).'%']);
        }
        if (! $t->rows && $next === '') {
            return ['say' => __('There is not enough history for an estimate.'), 'text' => 'Not enough history for an estimate.', 'none' => true];
        }
        $say = trim(($urgent ? __('These need new stock soon:')."\n".implode("\n", array_slice($urgent, 0, 8)) : ($t->rows ? __('No item runs out soon.') : ''))."\n".$next);

        return ['say' => $say, 'text' => ($t->rows ? $this->text($t) : '')."\n".$next, 'table' => $t->rows ? $t : null, 'links' => [[__('Dashboard'), route('dashboard')]]];
    }

    private function names(array $a): array
    {
        $list = isset(self::LISTS[$a['list'] ?? '']) ? $a['list'] : 'items';
        $title = ['items' => __('Items'), 'categories' => __('Categories'), 'departments' => __('Departments'), 'places' => __('Destinations'), 'suppliers' => __('Suppliers'), 'people' => __('People'), 'vehicles' => __('Vehicles'), 'drivers' => __('Drivers')][$list];
        $all = self::LISTS[$list]::active()->when($list === 'items', fn ($q) => $q->with('category', 'departments')->visibleTo($this->user))->get();
        if ($s = Search::words($a['search'] ?? null)) {
            $all = $all->filter(fn ($x) => collect($s)->every(fn ($w) => str_contains(Search::fold($x->seek()), Search::fold($w))));
        }
        $all = $list === 'items' ? $all->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order]) : $all->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE);
        $t = (new Table($title, '', $list))->column('name', __('Name'));
        $price = $list === 'items' && $this->user->allows('values.view');
        $list === 'items' && $t->column('category', __('Category'));
        $price && $t->column('price', __('Price (Rs.)'), 'money');
        $p = new Prices;
        foreach ($all as $x) {
            $t->row(['name' => $x->name] + ($list === 'items' ? ['category' => $x->category->name, 'price' => $price ? $p->on($x->id, now()->toDateString()) : null] : []));
        }
        $say = $all->isEmpty() ? __('Nothing found. Try another word.') : __(':n in the list ":list"', ['n' => $all->count(), 'list' => $title]).($all->count() <= 12 ? ': '.collect($t->rows)->map(fn ($r) => $r['name'].(isset($r['price']) ? ' (Rs. '.Fmt::money($r['price']).')' : ''))->join(', ') : '').'.';

        return ['say' => $say, 'text' => "$say\n".$this->text($t, 60), 'table' => $all->count() > 12 ? $t : null];
    }

    private function guide(array $a): array
    {
        $words = array_filter(preg_split('/[^\p{L}\p{M}\p{N}]+/u', Search::fold((string) ($a['question'] ?? ''))), fn ($w) => mb_strlen($w) > 2 && ! in_array($w, ['how', 'the', 'can', 'for', 'and', 'you', 'what', 'does', 'कैसे', 'करें', 'करना', 'kaise', 'kare', 'karu', 'karna'], true));
        $best = [];
        foreach (Help::topics($this->user) as $k => $t) {
            $head = Search::fold($t['title'].' '.$k);
            $body = Search::fold($t['why'].' '.implode(' ', $t['steps']).' '.implode(' ', $t['notes']));
            $n = 0;
            foreach ($words as $w) {
                $w = mb_strlen($w) > 5 ? mb_substr($w, 0, -2) : $w;
                $n += (str_contains($head, $w) ? 4 : 0) + min(2, substr_count($body, $w));
            }
            $n && $best[$k] = $n;
        }
        arsort($best);
        if (! $best) {
            return ['say' => __('I found nothing about this in the help guide.'), 'text' => 'Nothing in the help guide.', 'none' => true];
        }
        $k = array_key_first($best);
        $t = Help::topics($this->user)[$k];
        $plain = fn (string $s) => preg_replace_callback('/\{([^}]+)\}/', fn ($m) => '**'.__($m[1]).'**', $s);
        $say = '**'.$t['title']."**\n".implode("\n", array_map(fn ($s, $i) => ($i + 1).'. '.$plain($s), $t['steps'], array_keys($t['steps'])));

        return ['say' => $say, 'text' => $say."\nNotes: ".$plain(implode(' ', $t['notes'])), 'links' => array_filter([$t['url'] ? [__('Open this page'), $t['url']] : null, [__('Help'), route('help').'#'.$k]])];
    }

    private function calculate(array $a): array
    {
        $s = str_replace([',', '×', '÷', ' '], ['', '*', '/', ''], (string) ($a['expression'] ?? ''));
        $n = Sum::of($s);

        return $n === null ? $this->no(__('I cannot calculate this.'), 'Cannot calculate this expression.') : ['say' => Fmt::qty(round($n, 2)), 'text' => "$s = ".round($n, 4)];
    }

    // ---------- helpers ----------

    /** A table as short lines for the model. */
    private function text(Table $t, int $most = 30): string
    {
        $out = [trim("$t->title. $t->subtitle"), implode(' | ', array_column($t->columns, 'label'))];
        $total = array_filter($t->rows, fn ($r) => ($r['_kind'] ?? '') === 'total');
        $rows = array_diff_key($t->rows, $total);
        foreach ([...array_slice($rows, 0, $most), ...$total] as $r) {
            $out[] = implode(' | ', array_map(fn ($c) => Table::show($r[$c['key']] ?? null, $c['type']), $t->columns));
        }
        count($rows) > $most && $out[] = '('.(count($rows) - $most).' more rows; the total counts them all)';

        return implode("\n", [...$out, ...array_values($t->notes)]);
    }

    private function chosen(array $c): string
    {
        $out = [];
        foreach (self::FILTERS as $list => $f) {
            $c[$f] && $out[] = self::LISTS[$list]::whereIn('id', $c[$f])->get()->pluck('name')->join(', ');
        }

        return implode(', ', $out);
    }

    private function day($d): ?string
    {
        return is_string($d) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $d, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $d : null;
    }

    private function fy(?string $y): FinancialYear
    {
        $known = $y && preg_match('/(20\d\d)/', $y, $m) ? FinancialYear::where('name', FinancialYear::nameFor("$m[1]-04-01"))->first() : null;

        return $known ?? FinancialYear::forDate(now());
    }

    private function many(string $list, array $a): array
    {
        return array_values(array_unique(array_merge([], ...array_map(fn ($n) => $this->ids($list, (string) $n), array_values(array_filter((array) ($a[$list] ?? [])))))));
    }

    /** The rows a typed name means. A name that is not known is never left out silently: the answer would be for everything. */
    public function ids(string $list, string $name): array
    {
        $all = self::LISTS[$list]::query()->when($list === 'items', fn ($q) => $q->with('category', 'departments')->visibleTo($this->user))->get();
        $n = Search::fold(trim($name));
        $exact = $all->filter(fn ($x) => in_array($n, [Search::fold((string) $x->name_en), Search::fold((string) $x->name_hi)], true));
        if ($exact->isNotEmpty()) {
            return $exact->pluck('id')->all();
        }
        $words = array_map(fn ($w) => preg_replace('/s$/', '', $w), preg_split('/\s+/u', $n, -1, PREG_SPLIT_NO_EMPTY));
        $part = $all->filter(fn ($x) => $words && collect($words)->every(fn ($w) => str_contains(Search::fold($x->name_en.' '.$x->name_hi), $w)));
        // "kambal" is the name of a category; it means its items.
        $part = $part->isEmpty() && $list === 'items' ? $all->filter(fn ($x) => $words && collect($words)->every(fn ($w) => str_contains(Search::fold($x->seek()), $w))) : $part;
        if ($part->isNotEmpty() && $part->count() <= 15) {
            return $part->pluck('id')->all();
        }
        $near = $all->map(function ($x) use ($n) {
            similar_text($n, Search::fold((string) $x->name_en), $a);

            return [$a, $x];
        })->sortByDesc(fn ($p) => $p[0])->values();
        if (($near[0][0] ?? 0) >= 82 && ($near[1][0] ?? 0) < $near[0][0]) {
            return [$near[0][1]->id];
        }
        $like = $near->take(5)->map(fn ($p) => $p[1]->name)->join(', ');
        throw new UnknownName("\"$name\" is not in the list of $list. Similar names: $like. Ask the user which one is meant, or use one of these.", __('":name" is not in the list. Did you mean one of these: :names?', ['name' => $name, 'names' => $like]));
    }
}
