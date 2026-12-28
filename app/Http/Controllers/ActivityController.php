<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['user' => 'nullable|integer', 'from' => 'nullable|date', 'to' => 'nullable|date']);

        return view('users.activity', ['users' => User::orderBy('name')->get(), 'log' => ActivityLog::with('user')
            ->when($f['user'] ?? null, fn ($q, $v) => $q->where('user_id', $v))->when($f['from'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))->latest('id')->paginate(50)->withQueryString()]);
    }
}
