<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ActivityController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['user' => 'nullable|integer', 'from' => 'nullable|date', 'to' => 'nullable|date']);

        $log = ActivityLog::with('user')
            ->when($f['user'] ?? null, fn ($q, $v) => $q->where('user_id', $v))->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))->latest('id')->paginate(50)->withQueryString();
        $vr = [];
        foreach (['Receipt' => ['receipt_lines', 'receipt_id'], 'Issue' => ['issue_lines', 'issue_id'], 'StockCorrection' => ['stock_corrections', 'id']] as $type => [$table, $key]) {
            foreach (DB::table($table)->whereIn($key, $log->where('record_type', $type)->pluck('record_id'))->whereNotNull('vr_no')->orderBy('vr_no')->get([$key.' as k', 'vr_no']) as $x) {
                $vr["$type $x->k"][] = $x->vr_no;
            }
        }

        return view('users.activity', ['users' => User::orderBy('name')->get(), 'log' => $log, 'vr' => $vr]);
    }
}
