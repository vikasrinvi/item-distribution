<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The VR number of every item line that moves stock, for example GR2612-418:
 * GR = goods received, 26 = year, 12 = month, 418 = serial number in that month.
 *
 * Goods received get it when saved, goods sent and stock counts when approved. The month is the month of the entry's
 * own date. A cancelled line keeps its number, and no number is given out twice.
 */
class Vouchers
{
    /** Letters in front, until others are chosen in Settings. */
    public const LETTERS = ['in' => 'GR', 'out' => 'GS', 'count' => 'SC'];

    private const TABLES = ['receipt_lines', 'issue_lines', 'stock_corrections'];

    public static function letters(string $kind): string
    {
        return Setting::get("vr_$kind") ?: self::LETTERS[$kind];
    }

    /** Year and month as people write them: 264 is April 2026, 2612 is December 2026. */
    public static function series(string $kind, string $day): string
    {
        return self::letters($kind).substr($day, 2, 2).(int) substr($day, 5, 2);
    }

    /** Numbers the lines of one entry. Call inside the transaction that posts the stock. */
    public static function give(string $table, string $key, int $docId, string $day): void
    {
        $ids = DB::table($table)->where($key, $docId)->whereNull('vr_no')->orderBy('id')->pluck('id')->all();
        $ids && self::number($table, $ids, self::series($table === 'receipt_lines' ? 'in' : 'out', $day));
    }

    /** An approved stock count changes the stock too, so it has a number as well. */
    public static function giveCount(int $id, string $day): void
    {
        self::number('stock_corrections', [$id], self::series('count', $day));
    }

    /** Numbers every entry that has none, or that still has a plain number from version 2.2 or 2.3; oldest first. */
    public static function fill(): void
    {
        DB::transaction(function () {
            self::lock();
            foreach (self::TABLES as $t) {
                DB::table($t)->where('vr_no', 'not like', '%-%')->update(['vr_no' => null]);
            }
            $in = DB::table('receipt_lines as l')->join('receipts as d', 'd.id', '=', 'l.receipt_id')->whereNull('l.vr_no')->orderBy('d.received_on')->orderBy('l.id')->get(['l.id', 'd.received_on as day']);
            $out = DB::table('issue_lines as l')->join('issues as d', 'd.id', '=', 'l.issue_id')->whereNull('l.vr_no')->whereIn('d.status', ['approved', 'cancelled'])->orderBy('d.issued_on')->orderBy('l.id')->get(['l.id', 'd.issued_on as day']);
            $count = DB::table('stock_corrections')->whereNull('vr_no')->where('status', 'approved')->orderBy('corrected_on')->orderBy('id')->get(['id', 'corrected_on as day']);
            foreach (['in' => $in, 'out' => $out, 'count' => $count] as $kind => $rows) {
                foreach ($rows->groupBy(fn ($r) => substr($r->day, 0, 7)) as $month) {
                    self::number(['in' => 'receipt_lines', 'out' => 'issue_lines', 'count' => 'stock_corrections'][$kind], $month->pluck('id')->all(), self::series($kind, $month->first()->day));
                }
            }
        });
    }

    private static function number(string $table, array $ids, string $series): void
    {
        self::lock();
        $row = Setting::whereKey("vr:$series")->lockForUpdate()->first();
        $last = $row ? (int) $row->value : 0;
        if (! $row) {
            foreach (self::TABLES as $t) {
                foreach (DB::table($t)->where('vr_no', 'like', "$series-%")->lockForUpdate()->pluck('vr_no') as $v) {
                    $last = max($last, (int) Str::afterLast($v, '-'));
                }
            }
        }
        foreach ($ids as $id) {
            DB::table($table)->where('id', $id)->update(['vr_no' => $series.'-'.++$last]);
        }
        $row ? $row->update(['value' => (string) $last]) : Setting::create(['key' => "vr:$series", 'value' => (string) $last]);
    }

    /**
     * One row everybody waits for, so two people can never get the same number. Whoever posts stock takes it first,
     * before writing anything; otherwise two savers could each hold what the other one needs.
     */
    public static function lock(): void
    {
        Setting::whereKey('vr_lock')->lockForUpdate()->first() ?? Setting::create(['key' => 'vr_lock', 'value' => '1']);
    }

    /**
     * What somebody typed, as a search pattern. "GR2612-15", "gr 2612/015" and "VR GR2612-15" are one number;
     * "2612-15" leaves the letters open, "15" the month too, and "GR2612" means the whole month.
     */
    public static function pattern(?string $q): ?string
    {
        $q = strtr((string) $q, array_combine(['०', '१', '२', '३', '४', '५', '६', '७', '८', '९'], range('0', '9')));
        $q = strtoupper(trim(preg_replace('/^\s*(vr|वीआर)(?=[\s.:#\-\d])\s*(no|number|नंबर|नं)?[\s.:#\-]*/iu', '', $q)));

        return match (true) {
            (bool) preg_match('/^([A-Z]{1,4})?[\s\-]*(\d{2})0?(\d{1,2})\s*[-\/\s]\s*0*([1-9]\d{0,8})$/', $q, $m) => ($m[1] ?: '%').$m[2].$m[3].'-'.$m[4],
            (bool) preg_match('/^([A-Z]{1,4})[\s\-]*(\d{2})0?(\d{1,2})[\s\-]*$/', $q, $m) => $m[1].$m[2].$m[3].'-%',
            (bool) preg_match('/^0*([1-9]\d{0,8})$/', $q, $m) => '%-'.$m[1],
            default => null,
        };
    }

    /** Limits a query on lines or counts to what was typed; nonsense finds nothing. */
    public static function where($q, ?string $typed)
    {
        return ($p = self::pattern($typed)) ? $q->where('vr_no', 'like', $p) : $q->whereRaw('1 = 0');
    }

    public static function hit(?string $vr, ?string $typed): bool
    {
        return $vr && ($p = self::pattern($typed)) && Str::is(str_replace('%', '*', $p), $vr);
    }

    /** Sorts by month, then letters, then serial number, so 2 comes before 10. */
    public static function order(string $vr): string
    {
        return preg_match('/^([A-Z]+)(\d\d)(\d{1,2})-(\d+)$/', $vr, $m) ? sprintf('%s%02d%-4s%09d', $m[2], $m[3], $m[1], $m[4]) : "~$vr";
    }

    /** Several numbers in short: "GR2612-1 to GR2612-4, GR2611-9". */
    public static function span(array $codes): string
    {
        $by = [];
        foreach (array_filter($codes) as $c) {
            $by[Str::beforeLast($c, '-')][] = (int) Str::afterLast($c, '-');
        }

        return implode(', ', array_map(fn ($s, $n) => count($n) > 1 ? __(':from to :to', ['from' => "$s-".min($n), 'to' => "$s-".max($n)]) : "$s-$n[0]", array_keys($by), $by));
    }

    /** "Goods received, December 2026, number 418 of the month". */
    public static function explain(string $vr, string $kind): string
    {
        if (! preg_match('/(\d\d)(\d{1,2})-(\d+)$/', $vr, $m)) {
            return '';
        }

        return __(':what, :month 20:year, number :n of that month', ['what' => ['in' => __('Goods received'), 'out' => __('Goods sent'), 'count' => __('Stock count')][$kind], 'month' => __('month.'.(int) $m[2]), 'year' => $m[1], 'n' => $m[3]]);
    }
}
