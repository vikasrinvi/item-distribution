<?php

namespace App\Http\Controllers;

use App\Models\Issue;
use App\Models\Item;
use App\Models\Receipt;
use App\Models\StockCorrection;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Http\Request;

/** The search box at the top: VR number, gate pass number, bill number or item name. */
class FindController extends Controller
{
    private const MOST = 30;

    public function __invoke(Request $request, StockService $stock)
    {
        $request->validate(['q' => 'nullable|string|max:100']);
        $q = trim((string) $request->input('q'));
        $me = $request->user();
        $n = self::number($q);
        $vr = $n ? $this->vr($n, $me) : null;
        $gate = $n && ! preg_match('/^\s*(vr|वीआर)/iu', $q) && $me->allows('issues.view')
            ? Issue::visibleTo($me)->with('lines.item', 'destination')->where('gate_pass_no', $n)->get() : collect();
        $text = $q !== '' && ! preg_match('/^\s*(vr|वीआर)/iu', $q);
        $bills = $text && $me->allows('receipts.view') ? Receipt::visibleTo($me)->with('lines.item', 'supplier', 'destination')->where('invoice_no', 'like', '%'.addcslashes($q, '%_\\').'%')->orderByDesc('received_on')->limit(self::MOST)->get() : collect();
        $words = preg_split('/\s+/u', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY);
        $items = $text && ! ctype_digit($q) ? Item::with('category')->visibleTo($me)->get()->filter(fn ($i) => collect($words)->every(fn ($w) => str_contains(mb_strtolower($i->name_en.' '.$i->name_hi), $w)))->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order])->take(self::MOST) : collect();

        // One clear answer opens straight away.
        if ($vr && $gate->isEmpty() && $bills->isEmpty() && $vr['url']) {
            return redirect($vr['url']);
        }

        return view('find', ['q' => $q, 'n' => $n, 'vr' => $vr, 'gate' => $gate, 'bills' => $bills, 'items' => $items, 'balances' => $items->isNotEmpty() ? $stock->balances() : [],
            'none' => ! $vr && $gate->isEmpty() && $bills->isEmpty() && $items->isEmpty()]);
    }

    /** "VR 120", "vr-120", "वीआर १२०" and "120" are the same number. */
    public static function number(?string $q): ?int
    {
        $q = strtr((string) $q, array_combine(['०', '१', '२', '३', '४', '५', '६', '७', '८', '९'], range('0', '9')));
        $q = preg_replace('/^\s*(vr|वीआर)\s*(no|number|नं|नंबर)?[\s.:#\-]*/iu', '', $q);

        return preg_match('/^\s*0*([1-9]\d{0,8})\s*$/', $q, $m) ? (int) $m[1] : null;
    }

    /** The one line with this number, when this user may see it. */
    private function vr(int $n, User $me): ?array
    {
        $line = fn ($doc) => $doc->lines->firstWhere('vr_no', $n);
        $r = Receipt::with('lines.item', 'supplier', 'destination', 'creator')->whereHas('lines', fn ($l) => $l->where('vr_no', $n))->first();
        if ($r) {
            $ok = $me->mayUse($line($r)->item_id) && ($r->created_by === $me->id || $me->allows('receipts.view'));

            return $ok ? ['in' => true, 'doc' => $r, 'line' => $line($r), 'date' => $r->received_on, 'where' => $r->supplier?->name ?? $r->destination?->name, 'url' => route('receipts.show', ['receipt' => $r, 'vr' => $n])] : null;
        }
        $i = Issue::with('lines.item', 'destination', 'creator', 'approver')->whereHas('lines', fn ($l) => $l->where('vr_no', $n))->first();
        if ($i) {
            $ok = $me->mayUse($line($i)->item_id) && ($i->created_by === $me->id || $me->allows('issues.view'));

            return $ok ? ['in' => false, 'doc' => $i, 'line' => $line($i), 'date' => $i->issued_on, 'where' => $i->destination->name, 'url' => route('issues.show', ['issue' => $i, 'vr' => $n])] : null;
        }
        $c = StockCorrection::with('item', 'creator')->where('vr_no', $n)->first();

        return $c && $me->mayUse($c->item_id) && $me->allows('stock.count')
            ? ['in' => null, 'doc' => $c, 'line' => $c, 'date' => $c->corrected_on, 'where' => $c->reason, 'url' => route('corrections.index', ['vr' => $n])] : null;
    }
}
