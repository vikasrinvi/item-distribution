<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\FinancialYear;
use App\Models\Item;
use App\Models\Setting;
use App\Services\Analytics;
use Illuminate\Http\Request;

/** The analytics page for people who decide: one look, plain sentences, and every figure explained. */
class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $f = $request->validate(['fy' => 'nullable|integer', 'department' => 'nullable|integer', 'item' => 'nullable|integer']);
        $me = $request->user();
        $fy = FinancialYear::find($f['fy'] ?? 0) ?? FinancialYear::forDate(now());
        $items = Item::with('category')->visibleTo($me)->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order]);
        $item = $items->firstWhere('id', (int) ($f['item'] ?? 0));
        $a = new Analytics($me, $fy, isset($f['department']) ? (int) $f['department'] : null, $item?->id);

        return view('dashboard', ['a' => $a, 'x' => $a->all(), 'fy' => $fy, 'item' => $item, 'items' => $items, 'years' => FinancialYear::where('starts_on', '<=', now()->toDateString())->orderByDesc('starts_on')->get(),
            'departments' => Department::active()->get()->sortBy('name'), 'by' => Setting::get('prepared_by')]);
    }
}
