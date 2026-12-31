<?php

namespace App\Http\Controllers;

use App\Models\FinancialYear;
use App\Models\Item;
use App\Models\Photo;
use App\Models\Setting;
use App\Models\StockCorrection;
use App\Services\Exporter;
use App\Services\StockService;
use App\Services\Vouchers;
use App\Support\Search;
use App\Support\Table;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CorrectionController extends Controller
{
    public function index(Request $request, StockService $stock, Exporter $exporter)
    {
        $f = $request->validate(['text' => 'nullable|string|max:100', 'per' => 'nullable|integer', 'vr' => 'nullable|string|max:30', 'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'item' => 'nullable|integer', 'status' => 'nullable|in:submitted,approved,rejected', 'format' => 'nullable|string']);
        $ids = $request->user()->itemIds();
        $q = StockCorrection::with('item', 'creator', 'approver', 'photos')->when($ids !== null, fn ($q) => $q->whereIn('item_id', $ids))->when($f['vr'] ?? null, fn ($q, $v) => Vouchers::where($q, $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('corrected_on', '>=', $v))->when($f['to'] ?? null, fn ($q, $v) => $q->where('corrected_on', '<=', $v))
            ->when($f['item'] ?? null, fn ($q, $v) => $q->where('item_id', $v))->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->when($f['text'] ?? null, fn ($q, $v) => Search::in($q, $v, ['vr_no', 'reason'], ['item', 'creator'], 'corrected_on'))->orderByDesc('corrected_on')->orderByDesc('id');
        if ($format = $f['format'] ?? null) {
            $t = (new Table(__('Stock count'), '', 'stock-count'))->column('vr', __('VR no.'))->column('date', __('Date'), 'date')->column('item', __('Item'))->column('system', __('In the register'), 'qty')->column('counted', __('Counted'), 'qty')->column('diff', __('Difference'), 'qty')->column('reason', __('Reason'))->column('status', __('Status'));
            foreach ($q->get() as $c) {
                $t->row(['vr' => $c->vr_no, 'date' => $c->corrected_on, 'item' => $c->item->name, 'system' => $c->system_quantity, 'counted' => $c->counted_quantity, 'diff' => $c->quantity, 'reason' => $c->reason, 'status' => \App\Support\Fmt::status($c->status)]);
            }

            return $exporter->respond($t, $format) ?? abort(404);
        }

        return view('stock.corrections', ['items' => Item::with('category')->visibleTo(auth()->user())->active()->where('is_stock_tracked', true)->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order]),
            'balances' => $stock->balances(), 'corrections' => $q->paginate(Search::perPage(30))->withQueryString()]);
    }

    public function store(Request $request, StockService $stock)
    {
        $data = $request->validate(['corrected_on' => 'required|date|before_or_equal:today|after:2000-01-01', 'item_id' => 'required|exists:items,id', 'counted_quantity' => 'required|numeric|min:0|max:9999999', 'reason' => 'required|string|max:250']);
        Photo::check($request);
        abort_unless($request->user()->mayUse((int) $data['item_id']), 403);
        abort_unless(Item::findOrFail($data['item_id'])->is_stock_tracked, 422);
        FinancialYear::openForDate($data['corrected_on']);
        $made = DB::transaction(function () use ($data, $stock, $request) {
            Vouchers::lock();
            $system = $stock->balance((int) $data['item_id'], $data['corrected_on']);
            $c = StockCorrection::create($data + ['system_quantity' => $system, 'quantity' => round($data['counted_quantity'] - $system, 2), 'status' => 'submitted', 'created_by' => $request->user()->id]);
            Vouchers::giveCount($c->id, $data['corrected_on']);
            Setting::approval() || $stock->approveCorrection($c, null);

            return $c;
        }, 10);
        Photo::keep($request, $made);

        return back()->with('done', Setting::approval() ? __('Count saved. It changes the stock after approval.') : __('Count saved. Stock is corrected.'));
    }

    public function decide(Request $request, StockCorrection $correction, string $decision, StockService $stock)
    {
        abort_unless($request->user()->mayUse($correction->item_id), 403);
        if ($decision === 'approve') {
            $stock->approveCorrection($correction, Setting::approval() ? $request->user()->id : null);

            return back()->with('done', Setting::approval() ? __('Approved. Stock is corrected.') : __('Count saved. Stock is corrected.'));
        }
        abort_unless($correction->status === 'submitted', 422);
        $correction->update(['status' => 'rejected', 'approved_by' => $request->user()->id]);

        return back()->with('done', __('Rejected.'));
    }
}
