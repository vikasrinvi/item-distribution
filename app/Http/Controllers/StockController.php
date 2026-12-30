<?php

namespace App\Http\Controllers;

use App\Models\FinancialYear;
use App\Models\Item;
use App\Services\Exporter;
use App\Services\ReportService;
use App\Services\StockService;
use Illuminate\Http\Request;

class StockController extends Controller
{
    /** Factory workers see what is there now; the office sees opening, movement and closing of a period, at first this financial year. */
    public function index(Request $request, StockService $stock, ReportService $reports)
    {
        $f = $request->validate(['fy' => 'nullable|integer', 'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']);
        $items = Item::with('category')->visibleTo($request->user())->where('is_stock_tracked', true)->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order]);
        if ($request->user()->isWorker()) {
            $balances = $stock->balances();

            return view('stock.simple', ['groups' => $items->filter(fn ($i) => $i->is_active || ($balances[$i->id] ?? 0) != 0)->groupBy('category_id'), 'balances' => $balances]);
        }
        [$from, $to] = [$f['from'] ?? null, $f['to'] ?? null];
        if (! $from && ! $to) {
            $fy = FinancialYear::find($f['fy'] ?? 0) ?? FinancialYear::forDate(now());
            [$from, $to] = [$fy->starts_on->toDateString(), $fy->ends_on->toDateString()];
        }
        $x = $reports->figures($from, $to);

        return view('stock.index', ['groups' => $items->filter(fn ($i) => $i->is_active || ($x[$i->id]['closing'] ?? 0) != 0 || ($x[$i->id]['moved'] ?? false))->groupBy('category_id'), 'figures' => $x,
            'from' => $from, 'to' => $to, 'fy' => $fy ?? null, 'years' => FinancialYear::orderByDesc('starts_on')->get(), 'now' => ! $to || $to >= now()->toDateString()]);
    }

    /** What can still be sent with a date; the entry form asks again when the date changes. */
    public function available(Request $request, StockService $stock)
    {
        $day = $request->validate(['date' => 'required|date|after:2000-01-01'])['date'];
        $ids = Item::visibleTo($request->user())->where('is_stock_tracked', true)->pluck('id');
        $have = $stock->available($day);

        return response()->json($ids->mapWithKeys(fn ($i) => [$i => ['q' => $have[$i] ?? 0, 'text' => \App\Support\Fmt::qty($have[$i] ?? 0)]]));
    }

    public function show(Request $request, Item $item, ReportService $reports, Exporter $exporter)
    {
        abort_unless($request->user()->mayUse($item->id), 403);
        $request->merge(['item' => $item->id]);

        return (new ReportController)->show($request, $reports, $exporter, 'ledger');
    }
}
