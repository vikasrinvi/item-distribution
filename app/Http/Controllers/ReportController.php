<?php

namespace App\Http\Controllers;

use App\Models\Destination;
use App\Models\FinancialYear;
use App\Models\Item;
use App\Models\Person;
use App\Services\Exporter;
use App\Services\ReportService;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    /** Which filters each report uses besides the period. */
    private const FILTERS = ['summary' => [], 'stock' => [], 'ledger' => ['item'], 'destinations' => ['destination', 'item'], 'people' => ['person', 'item'], 'gatepass' => ['destination']];

    public function show(Request $request, ReportService $reports, Exporter $exporter, string $name = 'summary')
    {
        abort_unless(in_array($name, ReportService::NAMES, true), 404);
        $f = $request->validate(['fy' => 'nullable|integer', 'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from', 'item' => 'nullable|integer', 'destination' => 'nullable|integer', 'person' => 'nullable|integer', 'format' => 'nullable|string']);
        abort_if(! empty($f['item']) && ! $request->user()->mayUse((int) $f['item']), 403);
        $table = $reports->build($name, $f);

        return $exporter->respond($table, $f['format'] ?? null) ?? view('reports.show', [
            'table' => $table, 'name' => $name, 'filters' => self::FILTERS[$name], 'years' => FinancialYear::orderByDesc('starts_on')->get(),
            'items' => Item::with('category')->visibleTo($request->user())->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order]), 'places' => Destination::all()->sortBy('name'), 'people' => Person::all()->sortBy('name'),
        ]);
    }
}
