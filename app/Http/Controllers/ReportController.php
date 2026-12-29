<?php

namespace App\Http\Controllers;

use App\Models\Destination;
use App\Models\FinancialYear;
use App\Models\Item;
use App\Models\Person;
use App\Models\Supplier;
use App\Services\Exporter;
use App\Services\ReportService;
use App\Services\SheetExporter;
use App\Support\SheetView;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    /** Which filters each report uses besides the period. */
    private const FILTERS = ['received' => ['vr', 'supplier', 'item'], 'sent' => ['vr', 'destination', 'person', 'item'], 'summary' => [], 'stock' => [], 'ledger' => ['item'], 'destinations' => ['destination', 'item'], 'people' => ['person', 'item'], 'gatepass' => ['destination']];

    /** The old workbook on the screen, one tab at a time. */
    public function sheet(Request $request, SheetExporter $sheets)
    {
        @set_time_limit(300);
        $f = $request->validate(['from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'sheet' => 'nullable|integer']);
        $book = $sheets->build($request->user(), $f['from'] ?? null, $f['to'] ?? null, $request->boolean('vr'));
        $names = $book->getSheetNames();
        $at = min(max((int) $request->input('sheet', 1), 1), count($names)) - 1;

        return view('reports.sheet', ['names' => $names, 'at' => $at, 'rows' => SheetView::rows($book->getSheet($at))]);
    }

    public function show(Request $request, ReportService $reports, Exporter $exporter, string $name = 'summary')
    {
        abort_unless(in_array($name, ReportService::NAMES, true), 404);
        $f = $request->validate(['vr' => 'nullable|string|max:30', 'fy' => 'nullable|integer', 'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'item' => 'nullable|integer', 'destination' => 'nullable|integer', 'person' => 'nullable|integer', 'supplier' => 'nullable|integer', 'format' => 'nullable|string']);
        abort_if(! empty($f['item']) && ! $request->user()->mayUse((int) $f['item']), 403);
        if (! empty($f['vr'])) {
            $f['vr'] = FindController::number($f['vr']) ?? -1;
        }
        $table = $reports->build($name, $f);

        return $exporter->respond($table, $f['format'] ?? null) ?? view('reports.show', [
            'table' => $table, 'name' => $name, 'filters' => self::FILTERS[$name], 'years' => FinancialYear::orderByDesc('starts_on')->get(),
            'items' => Item::with('category')->visibleTo($request->user())->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order]), 'places' => Destination::all()->sortBy('name'), 'people' => Person::all()->sortBy('name'), 'suppliers' => Supplier::all()->sortBy('name'),
        ]);
    }
}
