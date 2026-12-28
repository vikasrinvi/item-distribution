<?php

namespace App\Services\Import;

use Illuminate\Support\Carbon;

/**
 * Old registers mix real Excel dates, typed text, swapped day/month and typing slips.
 * Each register column is mostly in time order, so the cheapest path through all
 * possible readings of each cell gives the most likely date.
 */
class DateFixer
{
    private const SWAP = 20;

    private const YEAR = 200;

    private const INVALID = 60;

    /**
     * @param  array<int|string, array{0: string, 1: mixed}>  $cells  key => [real|text|blank, value]; real values are Y-m-d
     * @return array<int|string, array{date: ?string, level: string, note: ?string}>
     */
    public function fix(array $cells, string $today): array
    {
        $now = strtotime($today) / 86400;
        $keys = array_keys($cells);
        $opts = [];
        foreach ($keys as $n => $k) {
            $opts[$k] = $this->candidates($cells[$k], $this->swapIsLikely($cells, $keys, $n), $now);
        }

        $prev = [];
        $trail = [];
        foreach ($keys as $k) {
            if (! $opts[$k]) {
                continue;
            }
            $cur = [];
            foreach ($opts[$k] as $i => $o) {
                $best = [INF, null];
                foreach ($prev ?: [[0, null, null]] as $j => $p) {
                    $gap = $p[1] === null ? 0 : $o['day'] - $p[1];
                    $c = $p[0] + ($gap < 0 ? -$gap : $gap * 0.05);
                    if ($c < $best[0]) {
                        $best = [$c, $j];
                    }
                }
                $cur[$i] = [$best[0] + $o['cost'], $o['day']];
                $trail[$k][$i] = $best[1];
            }
            $prev = $cur;
        }

        $pick = [];
        $i = $prev ? array_search(min(array_column($prev, 0)), array_column($prev, 0)) : null;
        foreach (array_reverse($keys) as $k) {
            if ($opts[$k]) {
                $pick[$k] = $opts[$k][$i];
                $i = $trail[$k][$i];
            }
        }

        $out = [];
        $last = null;
        foreach ($keys as $k) {
            if (isset($pick[$k])) {
                $p = $pick[$k];
                $date = gmdate('Y-m-d', $p['day'] * 86400);
                $late = $last !== null && $p['day'] < $last - 7;
                $out[$k] = [
                    'date' => $date,
                    'level' => $late || $p['how'] === 'typo' ? 'check' : ($p['how'] === 'swap' ? 'fixed' : 'ok'),
                    'note' => match (true) {
                        $p['how'] === 'typo' => ['Date in the sheet is ":old". Please check.', ['old' => $this->shown($cells[$k])]],
                        $late => ['Date is earlier than the entry above it. Please check.', []],
                        $p['how'] === 'swap' => ['Day and month were swapped.', []],
                        default => null,
                    },
                ];
                $last = $p['day'];
            } else {
                $out[$k] = ['date' => $last === null ? null : gmdate('Y-m-d', $last * 86400), 'level' => $last === null ? 'error' : 'check',
                    'note' => $last === null ? ['Date is missing or not readable.', []] : ['Date is missing. The date of the entry above is used.', []]];
            }
        }

        return $out;
    }

    private function shown(array $cell): string
    {
        return $cell[0] === 'real' ? Carbon::parse($cell[1])->format('d-m-Y') : trim((string) $cell[1]);
    }

    /** In a column typed as dd/mm, Excel turns only days up to 12 into (swapped) real dates and leaves the rest as text. */
    private function swapIsLikely(array $cells, array $keys, int $n): bool
    {
        if ($cells[$keys[$n]][0] !== 'real') {
            return false;
        }
        for ($d = 1; $d < count($keys); $d++) {
            foreach ([$n - $d, $n + $d] as $m) {
                if (! isset($keys[$m])) {
                    continue;
                }
                [$type, $v] = $cells[$keys[$m]];
                if ($type === 'text' && preg_match('/^\s*(\d+)/', (string) $v, $x) && $x[1] > 12) {
                    return true;
                }
                if ($type === 'real' && (int) substr($v, 8, 2) > 12) {
                    return false;
                }
            }
        }

        return false;
    }

    private function candidates(array $cell, bool $swapLikely, float $now): array
    {
        [$type, $v] = $cell;
        $base = [];
        if ($type === 'real') {
            [$y, $m, $d] = array_map('intval', explode('-', $v));
            $base[] = [$y, $m, $d, $swapLikely ? self::SWAP : 0, 'ok'];
            if ($d <= 12 && $m !== $d) {
                $base[] = [$y, $d, $m, $swapLikely ? 0 : self::SWAP, 'swap'];
            }
        } elseif ($type === 'text' && preg_match('#^\s*(\d{1,2})\s*[-/.]\s*(\d{1,2})\s*[-/.]\s*(\d{2,4})\s*$#', (string) $v, $x)) {
            [$d, $m, $y] = [(int) $x[1], (int) $x[2], (int) $x[3]];
            $odd = $y >= 100 && $y < 2000 || strlen($x[3]) === 3;
            $y = $y < 100 ? $y + 2000 : $y;
            if (checkdate($m, $d, $y)) {
                $base[] = [$y, $m, $d, 0, $odd ? 'typo' : 'ok'];
            } else {
                for ($k = 1; $k <= 12; $k++) {
                    if (checkdate($k, $d, $y)) {
                        $base[] = [$y, $k, $d, self::INVALID, 'typo'];
                    }
                }
            }
        }
        $out = [];
        foreach ($base as [$y, $m, $d, $cost, $how]) {
            foreach ([0, -1, 1, -2, 2, -3, 3] as $dy) {
                if (! checkdate($m, $d, $y + $dy) || $y + $dy < 2015) {
                    continue;
                }
                $day = intdiv(gmmktime(0, 0, 0, $m, $d, $y + $dy), 86400);
                if ($day > $now) {
                    continue;
                }
                $out[] = ['day' => $day, 'cost' => $cost + ($dy ? self::YEAR : 0), 'how' => $dy ? 'typo' : $how];
            }
        }

        return $out;
    }
}
