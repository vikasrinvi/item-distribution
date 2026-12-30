<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\StockCorrection;
use App\Services\StockService;
use App\Services\Vouchers;
use Illuminate\Http\Request;

class CorrectionController extends Controller
{
    public function index(Request $request, StockService $stock)
    {
        $vr = $request->input('vr');

        return view('stock.corrections', ['items' => Item::with('category')->visibleTo(auth()->user())->active()->where('is_stock_tracked', true)->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order]),
            'balances' => $stock->balances(), 'corrections' => StockCorrection::with('item', 'creator', 'approver')->when(auth()->user()->itemIds() !== null, fn ($q) => $q->whereIn('item_id', auth()->user()->itemIds()))->when($vr, fn ($q) => Vouchers::where($q, (string) $vr))->latest('id')->paginate(30)->withQueryString()]);
    }

    public function store(Request $request, StockService $stock)
    {
        $data = $request->validate(['item_id' => 'required|exists:items,id', 'counted_quantity' => 'required|numeric|min:0|max:9999999', 'reason' => 'required|string|max:250']);
        abort_unless($request->user()->mayUse((int) $data['item_id']), 403);
        abort_unless(Item::findOrFail($data['item_id'])->is_stock_tracked, 422);
        $system = $stock->balance((int) $data['item_id']);
        StockCorrection::create($data + ['corrected_on' => now()->toDateString(), 'system_quantity' => $system, 'quantity' => round($data['counted_quantity'] - $system, 2), 'status' => 'submitted', 'created_by' => $request->user()->id]);

        return back()->with('done', __('Count saved. It changes the stock after approval.'));
    }

    public function decide(Request $request, StockCorrection $correction, string $decision, StockService $stock)
    {
        abort_unless($request->user()->mayUse($correction->item_id), 403);
        if ($decision === 'approve') {
            $stock->approveCorrection($correction, $request->user()->id);

            return back()->with('done', __('Approved. Stock is corrected.'));
        }
        abort_unless($correction->status === 'submitted', 422);
        $correction->update(['status' => 'rejected', 'approved_by' => $request->user()->id]);

        return back()->with('done', __('Rejected.'));
    }
}
