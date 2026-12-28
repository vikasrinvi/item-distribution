<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Services\Exporter;
use App\Services\ReportService;
use App\Services\StockService;
use Illuminate\Http\Request;

class StockController extends Controller
{
    public function index(StockService $stock)
    {
        $items = Item::with('category')->visibleTo(auth()->user())->where('is_stock_tracked', true)->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order]);
        $balances = $stock->balances();

        return view('stock.index', ['groups' => $items->filter(fn ($i) => $i->is_active || ($balances[$i->id] ?? 0) != 0)->groupBy('category_id'), 'balances' => $balances]);
    }

    public function show(Request $request, Item $item, ReportService $reports, Exporter $exporter)
    {
        abort_unless($request->user()->mayUse($item->id), 403);
        $request->merge(['item' => $item->id]);

        return (new ReportController)->show($request, $reports, $exporter, 'ledger');
    }
}
