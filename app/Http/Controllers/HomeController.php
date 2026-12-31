<?php

namespace App\Http\Controllers;

use App\Models\FinancialYear;
use App\Models\ImportBatch;
use App\Models\Issue;
use App\Models\Item;
use App\Models\Receipt;
use App\Models\Setting;
use App\Models\StockCorrection;
use App\Services\ReportBuilder;
use App\Services\ReportService;
use App\Services\StockService;
use App\Support\Search;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class HomeController extends Controller
{
    public function index(Request $request, ReportService $reports, StockService $stock)
    {
        if ($request->user()->isWorker()) {
            return view('home.worker', ['rejected' => Issue::where('created_by', $request->user()->id)->whereIn('status', Setting::approval() ? ['rejected'] : ['draft', 'submitted', 'rejected'])->count()]);
        }
        $me = $request->user();
        $fy = FinancialYear::forDate(now());
        $charts = [];
        if ($me->allows('reports.view')) {
            $b = new ReportBuilder($me);
            $figure = $me->allows('values.view') ? 'value' : 'sent';
            $charts = array_filter([
                $b->run(['rows' => ['month'], 'measures' => [$figure], 'chart' => 'bar', 'from' => now()->startOfMonth()->subMonths(11)->toDateString()], $figure === 'value' ? __('Donation value in the last 12 months') : __('Goods sent in the last 12 months'))['chart'],
                $b->run(['rows' => ['destination'], 'measures' => [$figure], 'chart' => 'bar', 'fy' => $fy->id, 'sort' => 'high', 'limit' => 6], __('Largest destinations in :year', ['year' => $fy->name]))['chart'],
            ]);
            array_walk($charts, fn ($c) => $c->narrow());
        }
        $balances = $stock->balances();

        return view('home.dashboard', [
            'fy' => $fy,
            'value' => $me->allows('values.view') ? $reports->yearValue($fy) : null,
            'charts' => $charts,
            'waiting' => Issue::visibleTo($me)->with('destination', 'lines.item', 'creator')->where('status', 'submitted')->orderBy('issued_on')->limit(20)->get(),
            'corrections' => StockCorrection::where('status', 'submitted')->when($me->itemIds() !== null, fn ($q) => $q->whereIn('item_id', $me->itemIds()))->count(),
            'dispatch' => $me->allows('dispatch.view') ? Issue::visibleTo($me)->where('dispatch_status', 'pending')->count() : 0,
            'items' => Item::with('category')->visibleTo($me)->active()->where('is_stock_tracked', true)->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order]),
            'balances' => $balances,
            'recent' => $this->entries(null, 8, $me),
            'backupWarning' => Cache::get('backup-warning'),
            'unset' => $me->allows('users.manage') && $me->allows('data.all') ? \App\Models\User::with('role')->where('is_active', true)->doesntHave('departments')->orderBy('name')->get()->reject(fn ($u) => $u->allows('data.all')) : collect(),
            'fresh' => ! Receipt::exists() && ! ImportBatch::exists(),
        ]);
    }

    public function mine(Request $request)
    {
        $f = $request->validate(['text' => 'nullable|string|max:100', 'from' => 'nullable|date', 'to' => 'nullable|date|after_or_equal:from']) + ['text' => null, 'from' => null, 'to' => null];

        return view('home.mine', ['entries' => $this->entries($request->user()->id, $f['from'] || $f['to'] || $f['text'] ? 300 : 60, null, $f)]);
    }

    /** Receipts and issues together, newest first. */
    private function entries(?int $userId, int $n, ?\App\Models\User $me = null, array $f = ['text' => null, 'from' => null, 'to' => null])
    {
        $mine = fn ($q, string $day) => $q->when($userId, fn ($q) => $q->where('created_by', $userId))->when($f['from'], fn ($q, $v) => $q->where($day, '>=', $v))->when($f['to'], fn ($q, $v) => $q->where($day, '<=', $v))
            ->when($f['text'], fn ($q, $v) => $day === 'issued_on' ? Search::in($q, $v, ['gate_pass_no', 'remark'], ['destination', 'requester', 'receiver'], $day, true) : Search::in($q, $v, ['invoice_no', 'remark'], ['supplier', 'destination'], $day, true))->latest('created_at')->latest('id')->limit($n)->get();

        return $mine(Receipt::visibleTo($me)->with('lines.item', 'supplier', 'destination'), 'received_on')->map(fn ($r) => ['in' => true, 'doc' => $r])
            ->concat($mine(Issue::visibleTo($me)->with('lines.item', 'destination'), 'issued_on')->map(fn ($i) => ['in' => false, 'doc' => $i]))
            ->sortByDesc(fn ($e) => [$e['doc']->created_at->getTimestamp(), $e['doc']->id])->take($n)->values();
    }
}
