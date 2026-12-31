<?php

namespace App\Support;

use App\Http\Controllers\BulkController;
use App\Http\Controllers\MasterController;
use App\Models\User;

/** The top menu. A heading with nothing the user may open is left out. */
class Menu
{
    /** @return array<int, array{0: string, 1: string|array, 2: bool}> [label, url or [[label, url, on]...], on] */
    public static function for(User $u): array
    {
        $r = request();
        $at = fn (...$p) => $r->routeIs(...$p);
        $list = fn (string $t) => [MasterController::title($t), route('masters.index', $t), $at('masters.*') && $r->route('type') === $t, MasterController::permission($t)];
        $menu = [
            [__('Home'), route('home'), $at('home')],
            [__('Dashboard'), route('dashboard'), $at('dashboard'), 'reports.view'],
            [__('Donation'), [
                ...array_map(fn ($k) => [BulkController::title($k), route('bulk.show', $k), $at('bulk.*') && $r->route('kind') === $k, fn () => BulkController::allowed($u, $k)], ['donate', 'add', 'dispatch']),
                [__('Direct donations made'), route('issues.index', ['direct' => 1]), $at('issues.index') && $r->boolean('direct'), 'issues.view'],
            ]],
            [__('Master data'), [$list('items'), $list('categories'), $list('departments'), $list('suppliers'), $list('people'), [__('Item prices'), route('prices.index'), $at('prices.*'), 'masters.rates'], [__('Financial years'), route('years.index'), $at('years.*'), 'masters.rates']]],
            [__('Dispatch master'), [$list('destinations'), $list('vehicles'), $list('drivers')]],
            [__('Transactions'), [
                [__('Goods received'), route('receipts.index'), $at('receipts.*'), 'receipts.view'],
                [__('Goods sent'), route('issues.index'), $at('issues.*') && ! $r->boolean('direct'), 'issues.view'],
                [__('Dispatch and delivery'), route('dispatch.index'), $at('dispatch.*'), 'dispatch.view'],
                [__('Stock count'), route('corrections.index'), $at('corrections.*'), 'stock.count'],
                [__('My entries'), route('mine'), $at('mine'), fn () => $u->allows('receipts.create') || $u->allows('issues.create')],
            ]],
            [__('Stock'), route('stock.index'), $at('stock.*'), 'stock.view'],
            [__('Reports'), [
                [__('Excel sheet report'), route('reports.sheet'), $at('reports.sheet'), 'reports.view'],
                [__('Report builder'), route('builder'), $at('builder*'), 'reports.view'],
                ...array_map(fn ($n) => [\App\Services\ReportService::title($n), route('reports', $n), $at('reports') && ($r->route('name') ?? 'summary') === $n, 'reports.view'], \App\Services\ReportService::NAMES),
            ]],
            [__('Administration'), [
                [__('Users'), route('users.index'), $at('users.*'), 'users.manage'],
                [__('Roles and permissions'), route('roles.index'), $at('roles.*'), 'roles.manage'],
                [__('Import and export'), route('data.index'), $at('data.*'), fn () => $u->allows('data.export') || $u->allows('data.import') || $u->allows('data.backup')],
                [__('Change log'), route('activity'), $at('activity'), 'activity.view'],
                [__('Settings'), route('settings.edit'), $at('settings.*'), 'settings.manage'],
            ]],
        ];
        $may = fn ($p) => $p === null || ($p instanceof \Closure ? $p() : $u->allows($p));
        $out = [];
        foreach ($menu as $m) {
            if (is_array($m[1])) {
                $sub = array_values(array_filter($m[1], fn ($x) => $may($x[3])));
                $sub && $out[] = [$m[0], $sub, in_array(true, array_column($sub, 2), true)];
            } elseif ($may($m[3] ?? null)) {
                $out[] = [$m[0], $m[1], $m[2]];
            }
        }

        return $out;
    }
}
