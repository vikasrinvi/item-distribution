<?php

namespace App\Services;

use App\Models\Destination;
use App\Models\FinancialYear;
use App\Models\Issue;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Person;
use App\Models\Receipt;
use App\Models\Setting;
use App\Models\StockCorrection;
use App\Models\StockMovement;
use App\Support\Fmt;
use App\Support\Table;
use Illuminate\Support\Facades\DB;

/** Every figure here is calculated from the stock ledger; nothing is typed in. */
class ReportService
{
    public const NAMES = ['received', 'sent', 'summary', 'years', 'stock', 'ledger', 'destinations', 'people', 'gatepass'];

    public static function title(string $name): string
    {
        return match ($name) {
            'received' => __('Goods received register'),
            'sent' => __('Goods sent register'),
            'summary' => __('Donation summary'),
            'years' => __('Year-wise stock'),
            'stock' => __('Stock balance'),
            'ledger' => __('Item ledger'),
            'destinations' => __('Destination report'),
            'people' => __('Person report'),
            'gatepass' => __('Gate pass register'),
        };
    }

    /** @param array{fy?: ?int, from?: ?string, to?: ?string, item?: ?int, destination?: ?int, person?: ?int} $f */
    public function build(string $name, array $f): Table
    {
        // Typed dates count more than a chosen year.
        if (empty($f['from']) && empty($f['to']) && ! empty($f['fy']) && $fy = FinancialYear::find($f['fy'])) {
            $f['from'] = $fy->starts_on->toDateString();
            $f['to'] = $fy->ends_on->toDateString();
        }
        $f += ['from' => null, 'to' => null, 'item' => null, 'destination' => null, 'person' => null, 'supplier' => null, 'vr' => null];

        $table = $this->$name($f);
        if (auth()->user() && ! auth()->user()->allows('values.view')) {
            $table->columns = array_values(array_filter($table->columns, fn ($c) => $c['type'] !== 'money'));
            $table->notes = [];
        }

        return $table;
    }

    private function period(array $f): string
    {
        return match (true) {
            $f['from'] && $f['to'] => __(':from to :to', ['from' => Fmt::date($f['from']), 'to' => Fmt::date($f['to'])]),
            (bool) $f['from'] => __('From :from', ['from' => Fmt::date($f['from'])]),
            (bool) $f['to'] => __('Up to :to', ['to' => Fmt::date($f['to'])]),
            default => __('All dates'),
        };
    }

    /** Leaves out items the signed-in user may not see. */
    private function mine($q, string $col = 'item_id')
    {
        $ids = auth()->user()?->itemIds();

        return $ids === null ? $q : $q->whereIn($col, $ids);
    }

    private function between($q, string $col, array $f)
    {
        return $q->when($f['from'], fn ($q, $d) => $q->where($col, '>=', $d))->when($f['to'], fn ($q, $d) => $q->where($col, '<=', $d));
    }

    /** Every line received, with its party and bill. */
    private function received(array $f): Table
    {
        $t = (new Table(__('Goods received register'), $this->period($f), 'goods-received-register'))
            ->column('vr', __('VR no.'))->column('date', __('Date'), 'date')->column('type', __('Type'))->column('party', __('Party / supplier'))->column('bill', __('Bill number'))->column('bill_date', __('Bill date'), 'date')
            ->column('item', __('Item'))->column('qty', __('Quantity'), 'qty')->column('unit', __('Unit'))->column('remark', __('Remark'))->column('by', __('Entered by'));
        $q = $this->between(Receipt::visibleTo(auth()->user())->with('supplier', 'destination', 'creator', 'lines.item')->where('status', 'posted'), 'received_on', $f)
            ->when($f['vr'], fn ($q, $v) => $q->whereHas('lines', fn ($l) => Vouchers::where($l, $v)))
            ->when($f['supplier'], fn ($q, $v) => $q->where('supplier_id', $v))->orderBy('received_on')->orderBy('id');

        return $this->lineRows($t, $q->get(), $f, fn ($r, $l) => ['date' => $r->received_on, 'type' => __('receipt.'.$r->type), 'party' => $r->supplier?->name ?? $r->destination?->name, 'bill' => $r->invoice_no, 'bill_date' => $r->bill_date,
            'remark' => $l->remark ?: $r->remark, 'by' => $r->enteredBy(), '_url' => route('receipts.show', $r->id)]);
    }

    /** Every line sent, with who issued it and who reviewed it. */
    private function sent(array $f): Table
    {
        $t = (new Table(__('Goods sent register'), $this->period($f), 'goods-sent-register'))
            ->column('vr', __('VR no.'))->column('date', __('Date'), 'date')->column('gate', __('Gate pass'))->column('dest', __('Destination'))->column('item', __('Item'))->column('qty', __('Quantity'), 'qty')->column('unit', __('Unit'))
            ->column('person', __('Requested by'))->column('taker', __('Received by'))->column('by', __('Issued by'));
        Setting::approval() && $t->column('review', __('Reviewed by'));
        $t->column('remark', __('Remark'));
        $q = $this->between(Issue::visibleTo(auth()->user())->with('destination', 'requester', 'receiver', 'creator', 'approver', 'lines.item')->where('status', 'approved'), 'issued_on', $f)
            ->when($f['vr'], fn ($q, $v) => $q->whereHas('lines', fn ($l) => Vouchers::where($l, $v)))
            ->when($f['destination'], fn ($q, $v) => $q->where('destination_id', $v))
            ->when($f['person'], fn ($q, $v) => $q->where(fn ($q) => $q->where('requested_by', $v)->orWhere('received_by', $v)))->orderBy('issued_on')->orderBy('id');

        return $this->lineRows($t, $q->get(), $f, fn ($i, $l) => ['date' => $i->issued_on, 'gate' => $i->gate_pass_no, 'dest' => $i->destination->name, 'person' => $i->requester?->name, 'taker' => $i->receiver?->name,
            'by' => $i->issuedBy(), 'review' => $i->reviewedBy(), 'remark' => $i->remark, '_url' => route('issues.show', $i->id)]);
    }

    private function lineRows(Table $t, $docs, array $f, callable $row): Table
    {
        $ids = auth()->user()?->itemIds();
        $sum = [];
        foreach ($docs as $d) {
            foreach ($d->lines as $l) {
                if (($ids !== null && ! in_array($l->item_id, $ids)) || ($f['item'] && $l->item_id != $f['item']) || ($f['vr'] && ! Vouchers::hit($l->vr_no, $f['vr']))) {
                    continue;
                }
                $sum[$l->item->unit] = round(($sum[$l->item->unit] ?? 0) + $l->quantity, 2);
                $t->row($row($d, $l) + ['vr' => $l->vr_no, 'item' => $l->item->name, 'qty' => $l->quantity, 'unit' => __('unit.'.$l->item->unit)]);
            }
        }
        // Pieces and square feet are never added together.
        foreach ($sum as $unit => $q) {
            $t->row(['_kind' => 'total', 'item' => __('Total'), 'qty' => $q, 'unit' => __('unit.'.$unit)]);
        }

        return $t;
    }

    private function summary(array $f): Table
    {
        $t = new Table(__('Donation summary'), $this->period($f), 'donation-summary');
        $issued = Prices::join($this->mine($this->between(DB::table('stock_movements as m')->where('m.source_type', 'issue'), 'm.moved_on', $f), 'm.item_id'), 'm.item_id', 'm.moved_on')
            ->groupBy('m.item_id', 'm.financial_year_id', 'p.rate')->orderByRaw('MIN(m.moved_on)')->selectRaw('m.item_id, m.financial_year_id fy, p.rate, -SUM(m.quantity) q')->get();
        $q = $at = [];
        foreach ($issued as $r) {
            if (round($r->q, 2) != 0) {
                $q[$r->item_id][$r->fy] = round(($q[$r->item_id][$r->fy] ?? 0) + $r->q, 2);
                $at[$r->item_id][$r->fy][] = [$r->rate === null ? null : (float) $r->rate, (float) $r->q];
            }
        }
        $years = FinancialYear::whereIn('id', $issued->pluck('fy')->unique())->orderByDesc('starts_on')->get();
        $t->column('name', __('Item'));
        foreach ($years as $y) {
            $t->column("q$y->id", $y->name.' '.__('Quantity'), 'qty')->column("r$y->id", $y->name.' '.__('Price'), 'money')->column("a$y->id", $y->name.' '.__('Amount (Rs.)'), 'money');
        }
        $t->column('total', __('Total amount (Rs.)'), 'money');
        $grand = [];
        $missing = false;
        foreach (ItemCategory::with(['items' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])->orderBy('sort_order')->get() as $cat) {
            $items = $cat->items->filter(fn ($i) => isset($q[$i->id]));
            if ($items->isEmpty()) {
                continue;
            }
            $sub = [];
            $t->row(['_kind' => 'group', 'name' => $cat->name]);
            foreach ($items as $i) {
                $row = ['name' => $i->name, 'total' => 0];
                foreach ($q[$i->id] as $fy => $n) {
                    $row["q$fy"] = $n;
                    // The price may have changed during the year; then every price is named and each piece counts with its own.
                    $known = array_filter($at[$i->id][$fy], fn ($x) => $x[0] !== null);
                    $unset = count($known) < count($at[$i->id][$fy]);
                    $missing = $missing || $unset;
                    $names = [...array_map(fn ($x) => Fmt::money($x[0]), array_values($known)), ...($unset ? [__('price not set')] : [])];
                    $row["r$fy"] = count($names) === 1 && $known ? reset($known)[0] : implode(' / ', $names);
                    if (! $known) {
                        continue;
                    }
                    $row["a$fy"] = round(array_sum(array_map(fn ($x) => $x[0] * $x[1], $known)), 2);
                    $row['total'] += $row["a$fy"];
                    foreach (["a$fy", 'total'] as $k) {
                        $sub[$k] = ($sub[$k] ?? 0) + $row["a$fy"];
                        $grand[$k] = ($grand[$k] ?? 0) + $row["a$fy"];
                    }
                }
                $t->row($row);
            }
            $t->row(['_kind' => 'total', 'name' => __('Total').' '.$cat->name] + $sub);
        }
        $t->row(['_kind' => 'total', 'name' => __('Total donation value')] + $grand);
        if ($missing) {
            $t->notes[] = __('Goods marked "price not set" are not included in the amounts.');
        }

        return $t;
    }

    /**
     * Opening, received, issued, corrected and closing stock of every item in a period. Opening stock that was typed in
     * counts as opening. The closing stock of one period is by its nature the opening stock of the next.
     *
     * @return array<int, array{opening: float, received: float, issued: float, corrected: float, closing: float, moved: bool}>
     */
    public function figures(?string $from, ?string $to): array
    {
        $f = ['from' => $from, 'to' => $to];
        $before = $from ? StockMovement::where('moved_on', '<', $from)->groupBy('item_id')->selectRaw('item_id, SUM(quantity) q')->pluck('q', 'item_id') : collect();
        $typed = $this->between(DB::table('stock_movements as m')->join('receipts as r', fn ($j) => $j->on('r.id', '=', 'm.source_id')->where('m.source_type', 'receipt'))->where('r.type', 'opening'), 'm.moved_on', $f)
            ->groupBy('m.item_id')->selectRaw('m.item_id, SUM(m.quantity) q')->pluck('q', 'item_id');
        $by = [];
        foreach ($this->between(StockMovement::query(), 'moved_on', $f)->groupBy('item_id', 'source_type')->selectRaw('item_id, source_type s, SUM(quantity) q')->toBase()->get() as $r) {
            $by[$r->item_id][$r->s] = (float) $r->q;
        }
        $out = [];
        foreach ($before->keys()->merge(array_keys($by))->unique() as $i) {
            $m = $by[$i] ?? [];
            $in = (float) ($typed[$i] ?? 0);
            $x = ['opening' => round((float) ($before[$i] ?? 0) + $in, 2), 'received' => round(($m['receipt'] ?? 0) - $in, 2), 'issued' => round(-($m['issue'] ?? 0), 2), 'corrected' => round($m['correction'] ?? 0, 2)];
            $out[$i] = $x + ['closing' => round($x['opening'] + $x['received'] - $x['issued'] + $x['corrected'], 2), 'moved' => (bool) $m];
        }

        return $out;
    }

    private const NOTHING = ['opening' => 0.0, 'received' => 0.0, 'issued' => 0.0, 'corrected' => 0.0, 'closing' => 0.0, 'moved' => false];

    private function stockColumns(Table $t): Table
    {
        return $t->column('name', __('Item'))->column('opening', __('Opening stock'), 'qty')->column('received', __('Received'), 'qty')
            ->column('issued', __('Issued'), 'qty')->column('corrected', __('Corrected'), 'qty')->column('closing', __('Closing stock'), 'qty');
    }

    private function trackedItems(array $f)
    {
        return Item::with('category')->visibleTo(auth()->user())->where('is_stock_tracked', true)->when($f['item'], fn ($q, $v) => $q->whereKey($v))->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order]);
    }

    private function stock(array $f): Table
    {
        $t = $this->stockColumns(new Table(__('Stock balance'), $this->period($f), 'stock-balance'));
        $all = $this->figures($f['from'], $f['to']);
        foreach ($this->trackedItems($f) as $i) {
            $x = $all[$i->id] ?? self::NOTHING;
            if ($x['moved'] || $x['closing'] || $i->is_active) {
                $t->row(['name' => $i->name, '_url' => route('stock.show', array_filter(['item' => $i->id, 'from' => $f['from'], 'to' => $f['to']]))] + $x);
            }
        }

        return $t;
    }

    /** Day of the first movement, so that "all dates" has a beginning. */
    private function firstDay(?int $item = null): ?string
    {
        $d = StockMovement::when($item, fn ($q) => $q->where('item_id', $item))->min('moved_on');

        return $d ? substr($d, 0, 10) : null;
    }

    /** One block per financial year, the newest first; what one year closes with, the next one opens with. */
    private function years(array $f): Table
    {
        $t = $this->stockColumns(new Table(__('Year-wise stock'), $this->period($f), 'year-wise-stock'));
        $first = $this->firstDay();
        if (! $first) {
            return $t;
        }
        $items = $this->trackedItems($f);
        foreach (array_reverse(FinancialYear::spans(max($f['from'] ?? $first, $first), max($first, $f['to'] ?? now()->toDateString()))) as [$name, $from, $to]) {
            // Before the first entry there is nothing, so the year may as well begin on its own first day.
            $all = $this->figures($f['from'] && $f['from'] >= $from ? $f['from'] : FinancialYear::spans($from, $from)[0][1], $to);
            $t->row(['_kind' => 'group', 'name' => __('Financial year :year', ['year' => $name])]);
            foreach ($items as $i) {
                $x = $all[$i->id] ?? self::NOTHING;
                if ($x['moved'] || $x['closing'] || $x['opening']) {
                    $t->row(['name' => $i->name, '_url' => route('stock.show', ['item' => $i->id, 'from' => $from, 'to' => $to])] + $x);
                }
            }
        }

        return $t;
    }

    private function ledger(array $f): Table
    {
        $item = $f['item'] ? Item::find($f['item']) : null;
        $t = (new Table(__('Item ledger').($item ? ': '.$item->name : ''), $this->period($f), 'item-ledger'))
            ->column('date', __('Date'), 'date')->column('vr', __('VR no.'))->column('what', __('Entry'))->column('where', __('From / to'))
            ->column('received', __('Received'), 'qty')->column('issued', __('Issued'), 'qty')->column('balance', __('Balance'), 'qty')->column('remark', __('Remark'));
        $first = $item ? $this->firstDay($item->id) : null;
        if (! $first) {
            return $t;
        }
        $tracked = $item->is_stock_tracked;
        $running = $f['from'] ? (float) StockMovement::where('item_id', $item->id)->where('moved_on', '<', $f['from'])->sum('quantity') : 0.0;
        $moves = $this->between(StockMovement::where('item_id', $item->id)->where('is_replaced', false), 'moved_on', $f)->orderBy('moved_on')->orderBy('id')->get();
        $docs = [
            'receipt' => Receipt::with('supplier', 'destination', 'lines')->findMany($moves->where('source_type', 'receipt')->pluck('source_id'))->keyBy('id'),
            'issue' => Issue::with('destination', 'lines')->findMany($moves->where('source_type', 'issue')->pluck('source_id'))->keyBy('id'),
            'correction' => StockCorrection::findMany($moves->where('source_type', 'correction')->pluck('source_id'))->keyBy('id'),
        ];
        $numbers = [];
        $moves = $moves->groupBy(fn ($m) => FinancialYear::nameFor($m->moved_on));
        $start = $f['from'] ? max($f['from'], (int) FinancialYear::nameFor($first).'-04-01') : (int) FinancialYear::nameFor($first).'-04-01';
        $end = $f['to'] ?? max(now()->toDateString(), $moves->flatten(1)->last()?->moved_on->toDateString() ?? '');
        // Each financial year stands by itself: opening stock, its entries, closing stock.
        foreach (FinancialYear::spans($start, $end) as [$year, $from, $to]) {
            $t->row(['_kind' => 'group', 'date' => $from, 'what' => __(':year: opening stock', ['year' => $year]), 'balance' => $tracked ? $running : null]);
            $in = $out = 0;
            foreach ($moves[$year] ?? [] as $m) {
                $d = $docs[$m->source_type][$m->source_id] ?? null;
                // An entry may hold this item twice; its movements were written in the order of its lines.
                $at = "$m->source_type.$m->source_id.".(int) $m->is_reversal;
                $numbers[$at] ??= $m->source_type === 'correction' ? [$d->vr_no] : $d->lines->where('item_id', $item->id)->sortBy('id')->pluck('vr_no')->all();
                $vr = array_shift($numbers[$at]);
                $running = round($running + $m->quantity, 2);
                [$what, $where, $remark] = match ($m->source_type) {
                    'receipt' => [__('receipt.'.$d->type), $d->supplier?->name ?? $d->destination?->name, trim($d->invoice_no.' '.$d->remark)],
                    'issue' => [__('Goods sent').($d->gate_pass_no ? ' #'.$d->gate_pass_no : ''), $d->destination->name, $d->remark],
                    'correction' => [__('Stock correction'), null, $d->reason],
                };
                // A cancelled entry shows on its own side with a minus, so the totals stay true.
                $isIssue = $m->source_type === 'issue';
                $row = ['date' => $m->moved_on, 'vr' => $vr, 'what' => $what.($m->is_reversal ? ' ('.__('status.cancelled').')' : ''), 'where' => $where,
                    'received' => $isIssue ? null : $m->quantity, 'issued' => $isIssue ? -$m->quantity : null, 'balance' => $tracked ? $running : null, 'remark' => $remark];
                $in += $row['received'] ?? 0;
                $out += $row['issued'] ?? 0;
                if ($m->source_type !== 'correction') {
                    $row['_url'] = route($m->source_type.'s.show', $m->source_id);
                }
                $t->row($row);
            }
            $t->row(['_kind' => 'total', 'date' => $to, 'what' => __(':year: closing stock', ['year' => $year]), 'received' => $in, 'issued' => $out, 'balance' => $tracked ? $running : null]);
        }

        return $t;
    }

    /** Issued lines of approved issues, with the price of their date. */
    private function issuedLines(array $f)
    {
        $q = $this->mine($this->between(DB::table('issue_lines as l')->join('issues as i', 'i.id', '=', 'l.issue_id')->where('i.status', 'approved'), 'i.issued_on', $f), 'l.item_id')
            ->when($f['item'], fn ($q, $v) => $q->where('l.item_id', $v))
            ->when($f['destination'], fn ($q, $v) => $q->where('i.destination_id', $v));

        return Prices::join($q, 'l.item_id', 'i.issued_on');
    }

    private function destinations(array $f): Table
    {
        $t = (new Table(__('Destination report'), $this->period($f), 'destination-report'))
            ->column('dest', __('Destination'))->column('item', __('Item'))->column('issued', __('Issued'), 'qty')
            ->column('returned', __('Returned'), 'qty')->column('net', __('Net issued'), 'qty')->column('amount', __('Amount (Rs.)'), 'money');
        $rows = $this->issuedLines($f)->groupBy('i.destination_id', 'l.item_id')
            ->selectRaw('i.destination_id d, l.item_id i, SUM(l.quantity) q, SUM(l.quantity * p.rate) a')->get();
        $ret = $this->mine($this->between(DB::table('receipt_lines as l')->join('receipts as i', 'i.id', '=', 'l.receipt_id')->where('i.status', 'posted')->where('i.type', 'return')->whereNotNull('i.destination_id'), 'i.received_on', $f), 'l.item_id')
            ->when($f['item'], fn ($q, $v) => $q->where('l.item_id', $v))->when($f['destination'], fn ($q, $v) => $q->where('i.destination_id', $v))
            ->groupBy('i.destination_id', 'l.item_id')->selectRaw('i.destination_id d, l.item_id i, SUM(l.quantity) q')->get();
        $data = [];
        foreach ($rows as $r) {
            $data[$r->d][$r->i] = ['issued' => (float) $r->q, 'returned' => 0, 'amount' => $r->a];
        }
        foreach ($ret as $r) {
            $data[$r->d][$r->i] = ($data[$r->d][$r->i] ?? ['issued' => 0, 'amount' => null]);
            $data[$r->d][$r->i]['returned'] = (float) $r->q;
        }
        $this->grouped($t, $data, Destination::findMany(array_keys($data)), 'dest', fn ($v) => $v + ['net' => $v['issued'] - $v['returned']]);

        return $t;
    }

    private function people(array $f): Table
    {
        $t = (new Table(__('Person report'), $this->period($f), 'person-report'))
            ->column('dest', __('Person'))->column('item', __('Item'))->column('issued', __('Quantity'), 'qty')->column('amount', __('Amount (Rs.)'), 'money');
        $data = [];
        foreach ($this->issuedLines($f)->whereRaw('COALESCE(i.requested_by, i.received_by) IS NOT NULL')
            ->when($f['person'], fn ($q, $v) => $q->whereRaw('COALESCE(i.requested_by, i.received_by) = ?', [$v]))
            ->groupByRaw('COALESCE(i.requested_by, i.received_by), l.item_id')
            ->selectRaw('COALESCE(i.requested_by, i.received_by) who, l.item_id i, SUM(l.quantity) q, SUM(l.quantity * p.rate) a')->get() as $r) {
            $data[$r->who][$r->i] = ['issued' => (float) $r->q, 'amount' => $r->a];
        }
        $this->grouped($t, $data, Person::findMany(array_keys($data)), 'dest', fn ($v) => $v);
        $t->notes[] = __('Uses the person who requested the goods, or the person who received them when no request is recorded.');

        return $t;
    }

    private function grouped(Table $t, array $data, $owners, string $key, callable $map): void
    {
        $items = Item::with('category')->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order]);
        $grand = 0;
        foreach ($owners->sortBy('name') as $o) {
            $sum = 0;
            $first = true;
            foreach ($items as $i) {
                if (! isset($data[$o->id][$i->id])) {
                    continue;
                }
                $v = $map($data[$o->id][$i->id]);
                $sum += (float) $v['amount'];
                $t->row([$key => $first ? $o->name : null, 'item' => $i->name] + $v);
                $first = false;
            }
            $grand += $sum;
            $t->row(['_kind' => 'total', $key => __('Total').' '.$o->name, 'amount' => $sum]);
        }
        $t->row(['_kind' => 'total', $key => __('Total'), 'amount' => $grand]);
    }

    private function gatepass(array $f): Table
    {
        $t = (new Table(__('Gate pass register'), $this->period($f), 'gate-pass-register'))
            ->column('no', __('Gate pass number'))->column('date', __('Date'), 'date')->column('dest', __('Destination'))
            ->column('person', __('Person'))->column('vr', __('VR no.'))->column('items', __('Items'))->column('status', __('Status'));
        $q = $this->between(Issue::visibleTo(auth()->user())->with('destination', 'requester', 'receiver', 'lines.item')->whereNotNull('gate_pass_no'), 'issued_on', $f)
            ->when($f['destination'], fn ($q, $v) => $q->where('destination_id', $v))->orderBy('gate_pass_no');
        foreach ($q->get() as $i) {
            $t->row(['no' => $i->gate_pass_no, 'date' => $i->issued_on, 'dest' => $i->destination->name, 'person' => $i->requester?->name ?? $i->receiver?->name,
                'vr' => Fmt::vrs($i->lines), 'items' => $i->lines->map(fn ($l) => $l->item->name.' '.Fmt::qty($l->quantity))->join(', '), 'status' => Fmt::status($i->status), '_url' => route('issues.show', $i->id)]);
        }

        return $t;
    }

    /** Donation value of one financial year. */
    public function yearValue(FinancialYear $fy): float
    {
        return (float) Prices::join($this->mine(DB::table('stock_movements as m'), 'm.item_id'), 'm.item_id', 'm.moved_on')
            ->where('m.source_type', 'issue')->where('m.financial_year_id', $fy->id)->selectRaw('-SUM(m.quantity * p.rate) v')->value('v');
    }
}
