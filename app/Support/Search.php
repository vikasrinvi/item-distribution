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

    /** Letters such as ड़ can be stored as one sign or as two; both look the same. Here they are always two. */
    public static function fold(string $s): string
    {
        return mb_strtolower(strtr($s, self::NUKTA));
    }

    private const NUKTA = ["\u{0958}" => "\u{0915}\u{093C}", "\u{0959}" => "\u{0916}\u{093C}", "\u{095A}" => "\u{0917}\u{093C}", "\u{095B}" => "\u{091C}\u{093C}",
        "\u{095C}" => "\u{0921}\u{093C}", "\u{095D}" => "\u{0922}\u{093C}", "\u{095E}" => "\u{092B}\u{093C}", "\u{095F}" => "\u{092F}\u{093C}"];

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
                } elseif ($date && preg_match('#^(?:(\d{1,2})[-/.])?(20\d\d)$#', $w, $m)) {
                    // 12-2026 is a month, 2026 a year
                    $m[1] === '' ? $q->orWhereYear($date, $m[2]) : $q->orWhere(fn ($q) => $q->whereYear($date, $m[2])->whereMonth($date, (int) $m[1]));
                }
                if ($lines) {
                    $q->orWhereHas('lines', fn ($l) => $l->when($items !== null, fn ($l) => $l->whereIn('item_id', $items))
                        ->where(fn ($l) => self::or($l, 'vr_no', $w)->orWhereHas('item', fn ($i) => $i->where(fn ($i) => self::named($i, $w)->orWhereHas('category', fn ($c) => self::named($c, $w))->orWhereHas('departments', fn ($d) => self::named($d, $w))))
                            ->when(self::quantity($w) !== null, fn ($l) => $l->orWhere('quantity', self::quantity($w)))));
                }
            });
        }

        return $q;
    }

    private static function or($q, string $column, string $word)
    {
        $two = strtr($word, self::NUKTA);
        foreach (array_unique([$word, $two, strtr($two, array_flip(self::NUKTA))]) as $w) {
            $q->orWhereRaw($q->getGrammar()->wrap($column)." like ? escape '!'", [self::like($w)]);
        }

        return $q;
    }

    private static function named($q, string $word)
    {
        $user = $q->getModel() instanceof \App\Models\User;

        return $q->where(fn ($q) => array_map(fn ($c) => self::or($q, $c, $word), $user ? ['name'] : ['name_en', 'name_hi']));
    }

    private static function quantity(string $word): ?float
    {
        $n = str_replace(',', '', $word);

        return preg_match('/^\d{1,9}(\.\d+)?$/', $n) ? (float) $n : null;
    }

    public static function date(string $word): ?string
    {
        if (preg_match('#^(\d{1,2})[-/.](\d{1,2})[-/.](\d{4})$#', $word, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return Carbon::create((int) $m[3], (int) $m[2], (int) $m[1])->toDateString();
        }

        return null;
    }

    /** An entry can hold many goods. When a word names one of them, its department, quantity or VR number, only those lines are listed. */
    public static function lines($lines, ?string $typed)
    {
        foreach (self::words($typed) as $w) {
            $hit = $lines->filter(fn ($l) => str_contains(self::fold($l->vr_no.' '.$l->item->seek()), self::fold($w)) || (float) $l->quantity === self::quantity($w) || Vouchers::hit($l->vr_no, $w));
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
