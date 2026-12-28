<?php

namespace App\Http\Controllers;

use App\Exceptions\RegisterException;
use App\Models\FinancialYear;
use App\Models\Issue;
use App\Models\Item;
use App\Models\ItemRate;
use App\Models\StockCorrection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RateController extends Controller
{
    public function index(Request $request)
    {
        $current = FinancialYear::forDate(now());
        $years = FinancialYear::orderByDesc('starts_on')->get();
        $year = $years->firstWhere('id', (int) $request->input('year')) ?? $current;

        return view('masters.rates', ['years' => $years, 'year' => $year, 'rates' => ItemRate::where('financial_year_id', $year->id)->pluck('rate', 'item_id'),
            'groups' => Item::with('category')->visibleTo($request->user())->active()->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order])->groupBy('category_id')]);
    }

    public function update(Request $request)
    {
        $data = $request->validate(['year' => 'required|exists:financial_years,id', 'rate' => 'array', 'rate.*' => 'nullable|numeric|min:0|max:99999999']);
        $year = $this->open(FinancialYear::findOrFail($data['year']));
        DB::transaction(function () use ($request, $data, $year) {
            foreach ($data['rate'] ?? [] as $item => $rate) {
                if (! $request->user()->mayUse((int) $item)) {
                    continue; // an item of another department
                }
                $key = ['item_id' => (int) $item, 'financial_year_id' => $year->id];
                $rate === null ? ItemRate::where($key)->delete() : ItemRate::updateOrCreate($key, ['rate' => $rate]);
            }
        });

        return back()->with('done', __('Rates saved for :year.', ['year' => $year->name]));
    }

    public function copy(Request $request)
    {
        $year = $this->open(FinancialYear::findOrFail($request->validate(['year' => 'required|exists:financial_years,id'])['year']));
        $last = FinancialYear::where('starts_on', '<', $year->starts_on)->orderByDesc('starts_on')->first();
        $n = 0;
        foreach ($last ? ItemRate::where('financial_year_id', $last->id)->get() : [] as $r) {
            if (! $request->user()->mayUse($r->item_id)) {
                continue;
            }
            $n += (int) ItemRate::firstOrCreate(['item_id' => $r->item_id, 'financial_year_id' => $year->id], ['rate' => $r->rate])->wasRecentlyCreated;
        }

        return back()->with('done', __(':n rates copied from last year. Rates already set were kept.', ['n' => $n]));
    }

    public function close(Request $request, FinancialYear $year)
    {
        $this->everyDepartment($request);
        $this->open($year);
        if ($year->ends_on->endOfDay()->isFuture()) {
            throw new RegisterException(__('This financial year is not over yet.'));
        }
        $range = [$year->starts_on->toDateString(), $year->ends_on->toDateString()];
        if (Issue::where('status', 'submitted')->whereBetween('issued_on', $range)->exists() || StockCorrection::where('status', 'submitted')->whereBetween('corrected_on', $range)->exists()) {
            throw new RegisterException(__('Some entries of this year are still waiting for approval.'));
        }
        $year->update(['closed_at' => now(), 'closed_by' => $request->user()->id]);

        return back()->with('done', __('Financial year :year is closed.', ['year' => $year->name]));
    }

    public function reopen(Request $request, FinancialYear $year)
    {
        $this->everyDepartment($request);
        $data = $request->validate(['reason' => 'required|string|max:250']);
        $year->update(['closed_at' => null, 'closed_by' => null, 'reopen_reason' => $data['reason']]);

        return back()->with('done', __('Financial year :year is open again.', ['year' => $year->name]));
    }

    /** Closing a year stops the entries of every department. */
    private function everyDepartment(Request $request): void
    {
        abort_unless($request->user()->allows('data.all'), 403);
    }

    private function open(FinancialYear $year): FinancialYear
    {
        if ($year->closed_at) {
            throw new RegisterException(__('Financial year :year is closed.', ['year' => $year->name]));
        }

        return $year;
    }
}
