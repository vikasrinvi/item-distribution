<?php

namespace App\Support;

use App\Services\Vouchers;
use Illuminate\Support\Carbon;

/** The search box of the long lists. Every typed word must be found somewhere in the entry, in English or Hindi. */
class Search
{
    /** @return string[] */
    public static function words(?string $typed): array
    {
        return array_slice(array_values(array_filter(preg_split('/\s+/u', trim((string) $typed)))), 0, 6);
    }

    public static function like(string $word): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word).'%';
    }

    /**
     * @param  string[]  $columns  of the entry itself
     * @param  string[]  $names  relations with an English and a Hindi name
     * @param  ?string  $date  a typed date such as 28-12-2026 is looked for here
     * @param  ?int[]  $items  goods the user may see; null is all of them
     */
    public static function in($q, ?string $typed, array $columns, array $names, ?string $date = null, bool $lines = false, ?array $items = null)
    {
        foreach (self::words($typed) as $w) {
            $q->where(function ($q) use ($w, $columns, $names, $date, $lines, $items) {
                foreach ($columns as $c) {
                    self::or($q, $c, $w);
                }
                foreach ($names as $r) {
                    $q->orWhereHas($r, fn ($x) => self::named($x, $w));
                }
                if ($date && ($d = self::date($w))) {
                    $q->orWhereDate($date, $d);
                }
                if ($lines) {
                    $q->orWhereHas('lines', fn ($l) => $l->when($items !== null, fn ($l) => $l->whereIn('item_id', $items))
                        ->where(fn ($l) => self::or($l, 'vr_no', $w)->orWhereHas('item', fn ($i) => self::named($i, $w))));
                }
            });
        }

        return $q;
    }

    private static function or($q, string $column, string $word)
    {
        return $q->orWhereRaw($q->getGrammar()->wrap($column)." like ? escape '!'", [self::like($word)]);
    }

    private static function named($q, string $word)
    {
        $user = $q->getModel() instanceof \App\Models\User;

        return $q->where(fn ($q) => array_map(fn ($c) => self::or($q, $c, $word), $user ? ['name'] : ['name_en', 'name_hi']));
    }

    public static function date(string $word): ?string
    {
        if (preg_match('#^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$#', $word, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return Carbon::create((int) $m[3], (int) $m[2], (int) $m[1])->toDateString();
        }

        return null;
    }

    /** An entry can hold many goods. When a word names one of them, or its VR number, only those lines are listed. */
    public static function lines($lines, ?string $typed)
    {
        foreach (self::words($typed) as $w) {
            $hit = $lines->filter(fn ($l) => mb_stripos($l->vr_no.' '.$l->item->name_en.' '.$l->item->name_hi, $w) !== false || Vouchers::hit($l->vr_no, $w));
            $lines = $hit->isEmpty() ? $lines : $hit;
        }

        return $lines;
    }

    /** Rows on one page of a long list. */
    public static function perPage(int $usual): int
    {
        return in_array((int) request('per'), [50, 100, 500], true) ? (int) request('per') : $usual;
    }
}
