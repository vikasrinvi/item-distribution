<?php

namespace App\Http\Controllers;

use App\Exceptions\RegisterException;
use App\Models\FinancialYear;
use App\Models\Issue;
use App\Models\StockCorrection;
use Illuminate\Http\Request;

/** Financial years: their stock, and closing them so nothing in them can change. */
class YearController extends Controller
{
    public function index()
    {
        FinancialYear::forDate(now());

        return view('masters.years', ['years' => FinancialYear::orderByDesc('starts_on')->get()]);
    }

    public function close(Request $request, FinancialYear $year)
    {
        $this->everyDepartment($request);
        if ($year->closed_at) {
            throw new RegisterException(__('Financial year :year is closed.', ['year' => $year->name]));
        }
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
}
