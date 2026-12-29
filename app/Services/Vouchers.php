<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One running VR number for every item line that moves stock, in or out. Goods received get it when saved,
 * goods sent when they are approved. A cancelled line keeps its number, and no number is given out twice.
 */
class Vouchers
{
    /** Numbers the lines of one entry. Call inside the transaction that posts the stock. */
    public static function give(string $table, string $key, int $docId): void
    {
        $ids = DB::table($table)->where($key, $docId)->whereNull('vr_no')->orderBy('id')->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        $n = self::reserve($ids->count());
        foreach ($ids as $id) {
            DB::table($table)->where('id', $id)->update(['vr_no' => $n++]);
        }
    }

    /** An approved stock count changes the stock too, so it has a number as well. */
    public static function giveCount(int $id): void
    {
        DB::table('stock_corrections')->where('id', $id)->whereNull('vr_no')->update(['vr_no' => self::reserve(1)]);
    }

    /** Numbers entries made before VR numbers existed, oldest first. */
    public static function fill(): void
    {
        DB::transaction(function () {
            $in = DB::table('receipt_lines as l')->join('receipts as d', 'd.id', '=', 'l.receipt_id')->whereNull('l.vr_no')
                ->get(['l.id', 'd.received_on as day'])->map(fn ($r) => ['receipt_lines', $r->id, substr($r->day, 0, 10), 0]);
            $out = DB::table('issue_lines as l')->join('issues as d', 'd.id', '=', 'l.issue_id')->whereNull('l.vr_no')->whereIn('d.status', ['approved', 'cancelled'])
                ->get(['l.id', 'd.issued_on as day'])->map(fn ($r) => ['issue_lines', $r->id, substr($r->day, 0, 10), 1]);
            $counted = Schema::hasColumn('stock_corrections', 'vr_no')
                ? DB::table('stock_corrections')->whereNull('vr_no')->where('status', 'approved')->get(['id', 'corrected_on as day'])->map(fn ($r) => ['stock_corrections', $r->id, substr($r->day, 0, 10), 2]) : collect();
            $all = $in->concat($out)->concat($counted)->sortBy(fn ($x) => [$x[2], $x[3], $x[1]])->values();
            if ($all->isEmpty()) {
                return;
            }
            $n = self::reserve($all->count());
            foreach ($all as [$table, $id]) {
                DB::table($table)->where('id', $id)->update(['vr_no' => $n++]);
            }
        });
    }

    private static function reserve(int $count): int
    {
        $row = Setting::whereKey('next_vr_no')->lockForUpdate()->first() ?? Setting::create(['key' => 'next_vr_no', 'value' => '1']);
        $n = max((int) $row->value, (int) DB::table('receipt_lines')->max('vr_no') + 1, (int) DB::table('issue_lines')->max('vr_no') + 1,
            Schema::hasColumn('stock_corrections', 'vr_no') ? (int) DB::table('stock_corrections')->max('vr_no') + 1 : 1);
        $row->update(['value' => (string) ($n + $count)]);

        return $n;
    }
}
