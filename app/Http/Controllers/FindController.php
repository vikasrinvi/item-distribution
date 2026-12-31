<?php

namespace App\Http\Controllers;

use App\Models\Issue;
use App\Models\IssueLine;
use App\Models\Item;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\StockCorrection;
use App\Models\User;
use App\Services\StockService;
use App\Services\Vouchers;
use Illuminate\Http\Request;

/** The search box at the top: VR number, gate pass number, bill number or item name. */
class FindController extends Controller
{
    private const MOST = 30;

    private const VRS = 40;

    public function __invoke(Request $request, StockService $stock)
    {
        $request->validate(['q' => 'nullable|string|max:100']);
        $q = trim((string) $request->input('q'));
        $me = $request->user();
        $p = Vouchers::pattern($q);
        $vr = $p ? $this->vr($p, $me) : collect();
        $n = ctype_digit($q) ? (int) $q : null;
        $gate = $n && strlen($q) < 10 && $me->allows('issues.view') ? Issue::visibleTo($me)->with('lines.item', 'destination')->where('gate_pass_no', $n)->get() : collect();
        $text = $q !== '';
        $bills = $text && $me->allows('receipts.view') ? Receipt::visibleTo($me)->with('lines.item', 'supplier', 'destination')->where('invoice_no', 'like', '%'.addcslashes($q, '%_\\').'%')->orderByDesc('received_on')->limit(self::MOST)->get() : collect();
        $words = preg_split('/\s+/u', \App\Support\Search::fold($q), -1, PREG_SPLIT_NO_EMPTY);
        $items = $text && ! ctype_digit($q) ? Item::with('category')->visibleTo($me)->get()->filter(fn ($i) => collect($words)->every(fn ($w) => str_contains(\App\Support\Search::fold($i->seek()), $w)))->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order])->take(self::MOST) : collect();

        // One clear answer opens straight away.
        if ($vr->count() === 1 && $gate->isEmpty() && $bills->isEmpty()) {
            return redirect($vr->first()['url']);
        }

        return view('find', ['q' => $q, 'n' => $n, 'vr' => $vr, 'most' => self::VRS, 'gate' => $gate, 'bills' => $bills, 'items' => $items, 'balances' => $items->isNotEmpty() ? $stock->balances() : [],
            'none' => $vr->isEmpty() && $gate->isEmpty() && $bills->isEmpty() && $items->isEmpty()]);
    }

    /** Lines with this number that this user may see, newest first. */
    private function vr(string $p, User $me)
    {
        $ids = $me->itemIds();
        $lines = fn ($q, string $doc, string $see) => $q->where('vr_no', 'like', $p)->when($ids !== null, fn ($q) => $q->whereIn('item_id', $ids))
            ->when(! $me->allows($see), fn ($q) => $q->whereHas($doc, fn ($d) => $d->where('created_by', $me->id)))->latest('id')->limit(200)->get();
        $in = $lines(ReceiptLine::with('item', 'receipt.supplier', 'receipt.destination'), 'receipt', 'receipts.view')->map(fn ($l) => ['kind' => 'in', 'line' => $l, 'date' => $l->receipt->received_on,
            'where' => $l->receipt->supplier?->name ?? $l->receipt->destination?->name, 'url' => route('receipts.show', ['receipt' => $l->receipt_id, 'vr' => $l->vr_no])]);
        $out = $lines(IssueLine::with('item', 'issue.destination'), 'issue', 'issues.view')->map(fn ($l) => ['kind' => 'out', 'line' => $l, 'date' => $l->issue->issued_on,
            'where' => $l->issue->destination->name, 'url' => route('issues.show', ['issue' => $l->issue_id, 'vr' => $l->vr_no])]);
        $count = $me->allows('stock.count') ? StockCorrection::with('item')->where('vr_no', 'like', $p)->when($ids !== null, fn ($q) => $q->whereIn('item_id', $ids))->latest('id')->limit(200)->get()
            ->map(fn ($c) => ['kind' => 'count', 'line' => $c, 'date' => $c->corrected_on, 'where' => $c->reason, 'url' => route('corrections.index', ['vr' => $c->vr_no])]) : collect();

        return $in->concat($out)->concat($count)->sortByDesc(fn ($x) => Vouchers::order($x['line']->vr_no))->take(self::VRS)->values();
    }
}
