<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Destination;
use App\Models\FinancialYear;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Person;
use App\Models\SavedReport;
use App\Models\Supplier;
use App\Services\Ask;
use App\Services\Exporter;
use App\Services\ReportBuilder;
use Illuminate\Http\Request;

class BuilderController extends Controller
{
    private const KEYS = ['rows', 'col', 'measures', 'chart', 'sort', 'limit', 'fy', 'from', 'to', 'items', 'categories', 'departments', 'destinations', 'people', 'suppliers', 'together', 'flip'];

    public function show(Request $request, Exporter $exporter)
    {
        $builder = new ReportBuilder($request->user());
        $presets = $builder->presets();
        $saved = SavedReport::visibleTo($request->user())->orderBy('name')->get();
        $config = $request->only(self::KEYS);
        $title = null;
        $open = null;
        $ask = trim(mb_substr((string) $request->input('ask'), 0, 200));
        $understood = null;
        if ($ask !== '') {
            ['config' => $config, 'words' => $understood] = (new Ask($request->user()))->read($ask);
            $config = $request->only('chart', 'flip') + $config;
        }
        if ($ask === '' && (! $config || ! isset($config['rows']))) {
            if ($request->filled('saved')) {
                $open = $saved->firstWhere('id', (int) $request->input('saved')) ?? abort(404);
                [$title, $base] = [$open->name, $open->config];
            } else {
                [$title, $base] = $presets[$request->input('preset')] ?? $presets['month'];
            }
            // A year in the link replaces saved dates, and the other way round.
            $base = $request->filled('fy') ? ['from' => null, 'to' => null] + $base : ($request->hasAny('from', 'to') ? ['fy' => null] + $base : $base);
            $config += $base; // a year or date given in the link still applies
        }
        // Ready-made and shared reports are for everyone who may see reports; own choices need the build permission.
        abort_if(isset($request->query()['rows']) && ! $request->user()->allows('reports.build') && ! $request->filled('format'), 403);
        $config['swap'] = $request->boolean('swap');
        $run = $builder->run($config, $title ?? $request->input('title'));
        if ($request->input('format') === 'xlsx' || $request->input('format') === 'pdf') {
            return $exporter->respond($run['table'], $request->input('format'), $run['charts']);
        }
        $me = $request->user();

        return view('reports.builder', $run + ['ask' => $ask, 'understood' => $understood, 'presets' => $presets, 'saved' => $saved, 'open' => $open, 'title' => $title, 'dimensions' => ReportBuilder::dimensions(), 'measures' => $builder->measures(),
            'years' => FinancialYear::orderByDesc('starts_on')->get(), 'lists' => [
                'items' => [__('Items'), Item::with('category')->visibleTo($me)->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order])],
                'categories' => [__('Categories'), ItemCategory::orderBy('sort_order')->get()], 'departments' => [__('Departments'), Department::all()->sortBy('name')],
                'destinations' => [__('Destinations'), Destination::all()->sortBy('name')], 'people' => [__('People'), Person::all()->sortBy('name')], 'suppliers' => [__('Suppliers'), Supplier::all()->sortBy('name')],
            ]]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:120']);
        $report = SavedReport::updateOrCreate(['user_id' => $request->user()->id, 'name' => $data['name']], [
            'is_shared' => $request->boolean('is_shared') && $request->user()->allows('reports.share'),
            'config' => (new ReportBuilder($request->user()))->clean($request->only(self::KEYS)),
        ]);

        return redirect()->route('builder', ['saved' => $report->id])->with('done', __('Report saved.'));
    }

    public function destroy(Request $request, SavedReport $report)
    {
        abort_unless($report->user_id === $request->user()->id || $request->user()->isAdmin(), 403);
        $report->delete();

        return redirect()->route('builder')->with('done', __('Report deleted.'));
    }
}
