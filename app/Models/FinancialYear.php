<?php

namespace App\Models;

use App\Exceptions\RegisterException;
use App\Models\Concerns\LogsActivity;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** 1 April to 31 March. Rows are created on demand from entry dates. */
class FinancialYear extends Model
{
    use LogsActivity;

    protected $fillable = ['name', 'starts_on', 'ends_on', 'closed_at', 'closed_by', 'reopen_reason'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'closed_at' => 'datetime'];

    public static function nameFor(CarbonInterface|string $date): string
    {
        $d = Carbon::parse($date);
        $y = $d->month >= 4 ? $d->year : $d->year - 1;

        return $y.'-'.substr((string) ($y + 1), 2);
    }

    /** Every financial year between two days, with the days that fall inside: [name, first day, last day]. */
    public static function spans(string $from, string $to): array
    {
        $out = [];
        for ($y = (int) self::nameFor($from); "$y-04-01" <= $to; $y++) {
            $out[] = [self::nameFor("$y-04-01"), max($from, "$y-04-01"), min($to, ($y + 1).'-03-31')];
        }

        return $out;
    }

    public static function forDate(CarbonInterface|string $date): self
    {
        $name = self::nameFor($date);
        $y = (int) substr($name, 0, 4);

        return self::firstOrCreate(['name' => $name], ['starts_on' => "$y-04-01", 'ends_on' => ($y + 1).'-03-31']);
    }

    public static function openForDate(CarbonInterface|string $date): self
    {
        $fy = self::forDate($date);
        if ($fy->closed_at) {
            throw new RegisterException(__('Financial year :year is closed. Ask the admin to reopen it.', ['year' => $fy->name]));
        }

        return $fy;
    }
}
