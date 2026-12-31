<?php

namespace App\Services;

/**
 * Looks ahead a few months. Several simple methods are tried on months that are already known; the one that was closest
 * is used, and its past errors give the range. No method is trusted without that test.
 */
class Forecast
{
    public const AHEAD = 6;

    /** Fewest months of history: two full years to learn from and one to test on. */
    public const NEEDED = 36;

    /**
     * @param  float[]  $y  one value per month, oldest first, without gaps
     * @param  int  $first  calendar month (1-12) of the first value
     * @return ?array{method: string, next: array<int, array{n: float, low: float, high: float}>, error: float, better: float, trust: string}
     */
    public static function run(array $y, int $first): ?array
    {
        $n = count($y);
        if ($n < self::NEEDED || array_sum(array_slice($y, -12)) <= 0) {
            return null;
        }
        $methods = ['average', 'last_year', 'same_month', 'season'];
        $errors = $sum = array_fill_keys($methods, []);
        // Each of the last 12 months is forecast from what was known one, three and six months earlier.
        for ($t = $n - 12; $t < $n; $t++) {
            foreach ([1, 3, self::AHEAD] as $h) {
                foreach ($methods as $m) {
                    $errors[$m][] = abs($y[$t] - self::one(array_slice($y, 0, $t - $h + 1), $first, $h, $m));
                }
            }
        }
        $mae = array_map(fn ($e) => array_sum($e) / count($e), $errors);
        asort($mae);
        $best = array_key_first($mae);
        $e = $errors[$best];
        sort($e);
        $range = $e[(int) ceil(.8 * count($e)) - 1];
        $next = [];
        for ($h = 1; $h <= self::AHEAD; $h++) {
            $v = self::one($y, $first, $h, $best);
            $next[] = ['n' => $v, 'low' => max(0, $v - $range), 'high' => $v + $range];
        }
        $error = $mae[$best] / (array_sum(array_slice($y, -12)) / 12);
        if ($error > .8) {
            // Off by nearly the whole amount: no figure is better than a misleading one.
            return null;
        }

        return ['method' => $best, 'next' => $next, 'error' => $error, 'better' => $mae['average'] > 0 ? 1 - $mae[$best] / $mae['average'] : 0.0, 'trust' => $error < .25 ? 'good' : ($error < .4 ? 'fair' : 'rough')];
    }

    /** One value, h months after the end of $y. */
    private static function one(array $y, int $first, int $h, string $method): float
    {
        $n = count($y);
        $at = $n - 1 + $h;
        $mean = array_sum(array_slice($y, -12)) / min(12, $n);
        $same = [];
        for ($i = $at - 12; $i >= 0; $i -= 12) {
            $same[] = $y[$i];
        }

        return match ($method) {
            'average' => $mean,
            'last_year' => $same[0] ?? $mean,
            'same_month' => $same ? array_sum(array_slice($same, 0, 3)) / count(array_slice($same, 0, 3)) : $mean,
            'season' => $mean * self::index($y)[$at % 12],
        };
    }

    /** How strong each month of the year is against an ordinary month; pulled towards 1 while there are few years. */
    private static function index(array $y): array
    {
        $all = array_sum($y) / count($y) ?: 1;
        $s = $c = array_fill(0, 12, 0);
        foreach ($y as $i => $v) {
            $s[$i % 12] += $v / $all;
            $c[$i % 12]++;
        }
        $x = array_map(fn ($s, $c) => ($s + 1) / ($c + 1), $s, $c);
        $m = array_sum($x) / 12;

        return array_map(fn ($v) => $v / $m, $x);
    }
}
