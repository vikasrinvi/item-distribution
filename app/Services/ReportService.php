<?php

namespace App\Services;

use App\Models\Destination;
use App\Models\FinancialYear;
use App\Models\Issue;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\ItemRate;
use App\Models\Person;
use App\Models\Receipt;
use App\Models\StockCorrection;
use App\Models\StockMovement;
use App\Support\Fmt;
use App\Support\Table;
use Illuminate\Support\Facades\DB;

/** Every figure here is calculated from the stock ledger; nothing is typed in. */
class ReportService
{
    public const NAMES = ['received', 'sent', 'summary', 'stock', 'ledger', 'destinations', 'people', 'gatepass'];

    public static function title(string $name): string
    {
        return match ($name) {
            'received' => __('Goods received register'),
            'sent' => __('Goods sent register'),
            'summary' => __('Donation summary'),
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
            ->column('person', __('Requested by'))->column('taker', __('Received by'))->column('by', __('Issued by'))->column('review', __('Reviewed by'))->column('remark', __('Remark'));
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
        $issued = $this->mine($this->between(StockMovement::where('source_type', 'issue'), 'moved_on', $f))
            ->groupBy('item_id', 'financial_year_id')->selectRaw('item_id, financial_year_id fy, -SUM(quantity) q')->toBase()->get();
        $q = [];
        foreach ($issued as $r) {
            if (round($r->q, 2) != 0) {
                $q[$r->item_id][$r->fy] = round((float) $r->q, 2);
            }
        }
        $years = FinancialYear::whereIn('id', $issued->pluck('fy')->unique())->orderByDesc('starts_on')->get();
        $rates = [];
        foreach (ItemRate::all() as $r) {
            $rates[$r->item_id][$r->financial_year_id] = $r->rate;
        }
        $t->column('name', __('Item'));
        foreach ($years as $y) {
            $t->column("q$y->id", $y->name.' '.__('Quantity'), 'qty')->column("r$y->id", $y->name.' '.__('Rate'), 'money')->column("a$y->id", $y->name.' '.__('Amount (Rs.)'), 'money');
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
                    $rate = $rates[$i->id][$fy] ?? null;
                    if ($rate === null) {
                        $row["r$fy"] = __('rate not set');
                        $missing = true;

                        continue;
                    }
                    $row["r$fy"] = $rate;
                    $row["a$fy"] = round($n * $rate, 2);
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
            $t->notes[] = __('Items marked "rate not set" are not included in the amounts.');
        }

        return $t;
    }

    private function stock(array $f): Table
    {
        $t = (new Table(__('Stock balance'), $this->period($f), 'stock-balance'))
            ->column('name', __('Item'))->column('opening', __('Opening'), 'qty')->column('received', __('Received'), 'qty')
            ->column('issued', __('Issued'), 'qty')->column('corrected', __('Corrected'), 'qty')->column('closing', __('Closing'), 'qty');
        $sums = $f['from'] ? StockMovement::where('moved_on', '<', $f['from'])->groupBy('item_id')->selectRaw('item_id, SUM(quantity) q')->pluck('q', 'item_id') : collect();
        $opening = $this->between(DB::table('stock_movements as m')->join('receipts as r', fn ($j) => $j->on('r.id', '=', 'm.source_id')->where('m.source_type', 'receipt'))->where('r.type', 'opening'), 'm.moved_on', $f)
            ->groupBy('m.item_id')->selectRaw('m.item_id, SUM(m.quantity) q')->pluck('q', 'item_id');
        $by = [];
        foreach ($this->between(StockMovement::query(), 'moved_on', $f)->groupBy('item_id', 'source_type')->selectRaw('item_id, source_type s, SUM(quantity) q')->toBase()->get() as $r) {
            $by[$r->item_id][$r->s] = (float) $r->q;
        }
        foreach (Item::with('category')->visibleTo(auth()->user())->where('is_stock_tracked', true)->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order]) as $i) {
            $m = $by[$i->id] ?? [];
            $open = (float) ($sums[$i->id] ?? 0) + (float) ($opening[$i->id] ?? 0);
            $row = ['name' => $i->name, 'opening' => $open, 'received' => ($m['receipt'] ?? 0) - (float) ($opening[$i->id] ?? 0), 'issued' => -($m['issue'] ?? 0), 'corrected' => $m['correction'] ?? 0];
            $row['closing'] = round($open + $row['received'] - $row['issued'] + $row['corrected'], 2);
            if (! $m && ! $row['closing'] && ! $i->is_active) {
                continue;
            }
            $t->row($row + ['_url' => route('stock.show', $i->id)]);
        }

        return $t;
    }

    private function ledger(array $f): Table
    {
        $item = $f['item'] ? Item::find($f['item']) : null;
        $t = (new Table(__('Item ledger').($item ? ': '.$item->name : ''), $this->period($f), 'item-ledger'))
            ->column('date', __('Date'), 'date')->column('vr', __('VR no.'))->column('what', __('Entry'))->column('where', __('From / to'))
            ->column('received', __('Received'), 'qty')->column('issued', __('Issued'), 'qty')->column('balance', __('Balance'), 'qty')->column('remark', __('Remark'));
        if (! $item) {
            return $t;
        }
        $running = $f['from'] ? (float) StockMovement::where('item_id', $item->id)->where('moved_on', '<', $f['from'])->sum('quantity') : 0.0;
        if ($f['from']) {
            $t->row(['_kind' => 'group', 'date' => $f['from'], 'what' => __('Opening'), 'balance' => $item->is_stock_tracked ? $running : null]);
        }
        $moves = $this->between(StockMovement::where('item_id', $item->id), 'moved_on', $f)->orderBy('moved_on')->orderBy('id')->get();
        $docs = [
            'receipt' => Receipt::with('supplier', 'destination', 'lines')->findMany($moves->where('source_type', 'receipt')->pluck('source_id'))->keyBy('id'),
            'issue' => Issue::with('destination', 'lines')->findMany($moves->where('source_type', 'issue')->pluck('source_id'))->keyBy('id'),
            'correction' => StockCorrection::findMany($moves->where('source_type', 'correction')->pluck('source_id'))->keyBy('id'),
        ];
        $in = $out = 0;
        $numbers = [];
        foreach ($moves as $m) {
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
                'received' => $isIssue ? null : $m->quantity, 'issued' => $isIssue ? -$m->quantity : null,
                'balance' => $item->is_stock_tracked ? $running : null, 'remark' => $remark];
            $in += $row['received'] ?? 0;
            $out += $row['issued'] ?? 0;
            if ($m->source_type !== 'correction') {
                $row['_url'] = route($m->source_type.'s.show', $m->source_id);
            }
            $t->row($row);
        }
        $t->row(['_kind' => 'total', 'what' => __('Total'), 'received' => $in, 'issued' => $out, 'balance' => $item->is_stock_tracked ? $running : null]);

        return $t;
    }

    /** Issued lines of approved issues, with the rate of their financial year. */
    private function issuedLines(array $f)
    {
        return $this->mine($this->between(DB::table('issue_lines as l')->join('issues as i', 'i.id', '=', 'l.issue_id')->where('i.status', 'approved'), 'i.issued_on', $f), 'l.item_id')
            ->when($f['item'], fn ($q, $v) => $q->where('l.item_id', $v))
            ->when($f['destination'], fn ($q, $v) => $q->where('i.destination_id', $v))
            ->join('financial_years as y', fn ($j) => $j->on('i.issued_on', '>=', 'y.starts_on')->on('i.issued_on', '<=', 'y.ends_on'))
            ->leftJoin('item_rates as r', fn ($j) => $j->on('r.item_id', '=', 'l.item_id')->on('r.financial_year_id', '=', 'y.id'));
    }

    private function destinations(array $f): Table
    {
        $t = (new Table(__('Destination report'), $this->period($f), 'destination-report'))
            ->column('dest', __('Destination'))->column('item', __('Item'))->column('issued', __('Issued'), 'qty')
            ->column('returned', __('Returned'), 'qty')->column('net', __('Net issued'), 'qty')->column('amount', __('Amount (Rs.)'), 'money');
        $rows = $this->issuedLines($f)->groupBy('i.destination_id', 'l.item_id')
            ->selectRaw('i.destination_id d, l.item_id i, SUM(l.quantity) q, SUM(l.quantity * r.rate) a')->get();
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
            ->selectRaw('COALESCE(i.requested_by, i.received_by) p, l.item_id i, SUM(l.quantity) q, SUM(l.quantity * r.rate) a')->get() as $r) {
            $data[$r->p][$r->i] = ['issued' => (float) $r->q, 'amount' => $r->a];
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
                'vr' => Fmt::vrs($i->lines), 'items' => $i->lines->map(fn ($l) => $l->item->name.' '.Fmt::qty($l->quantity))->join(', '), 'status' => __('status.'.$i->status), '_url' => route('issues.show', $i->id)]);
        }

        return $t;
    }

    /** Donation value of one financial year. */
    public function yearValue(FinancialYear $fy): float
    {
        return (float) $this->mine(DB::table('stock_movements as m'), 'm.item_id')->join('item_rates as r', fn ($j) => $j->on('r.item_id', '=', 'm.item_id')->on('r.financial_year_id', '=', 'm.financial_year_id'))
            ->where('m.source_type', 'issue')->where('m.financial_year_id', $fy->id)->selectRaw('-SUM(m.quantity * r.rate) v')->value('v');
    }
}
