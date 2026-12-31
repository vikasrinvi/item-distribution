<?php

namespace App\Support;

/** The special drawings of the dashboard: woven months, forecast, map of places, small trend lines. */
class Plot extends Chart
{
    /** One hue from light to dark for amounts. */
    public const RAMP = ['#dfe6f8', '#b9c8ee', '#8ba3de', '#5d7cc8', '#3a57a8', '#1b2e68'];

    public function __construct(string $title, bool $money, int $w = 960)
    {
        parent::__construct('plot', $title, [], [], '', $money);
        $this->w = $w;
    }

    private function wrap(float $h, string $body): string
    {
        return sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%1$d" height="%2$d" role="img" aria-label="%3$s">%4$s</svg>', $this->w, (int) ceil($h), e($this->title), $body);
    }

    /** Step of the ramp; amounts are very uneven, so the steps grow with the square. */
    public static function step(float $n, float $max): int
    {
        return $max > 0 ? min(5, (int) floor(6 * sqrt($n / $max))) : 0;
    }

    /**
     * Years below each other, months across, like threads in a cloth.
     *
     * @param  array<string, array<int, array{n: ?float, tip: string}>>  $rows  year => 12 months from April; null is still to come
     * @param  string[]  $months
     */
    public function weave(array $rows, array $months): string
    {
        $left = 78;
        $cw = ($this->w - $left) / 12;
        $ch = 40;
        $max = 0.0;
        foreach ($rows as $r) {
            foreach ($r as $x) {
                $max = max($max, (float) $x['n']);
            }
        }
        $o = '';
        foreach ($months as $i => $m) {
            $o .= $this->text($left + ($i + .5) * $cw, 16, $m, 'middle', self::INK, 15);
        }
        $y = 26;
        foreach ($rows as $year => $r) {
            $o .= $this->text($left - 10, $y + $ch / 2 + 5, $year, 'end', self::INK, 15);
            foreach ($r as $i => $x) {
                $fill = $x['n'] === null ? '#ffffff' : (! empty($x['free']) ? '#fff3cc' : ($x['n'] > 0 ? self::RAMP[self::step($x['n'], $max)] : '#f1f3f9'));
                $o .= sprintf('<rect x="%.1f" y="%d" width="%.1f" height="%d" rx="3" fill="%s"%s data-tip="%s"/>', $left + $i * $cw + 1, $y + 1, $cw - 2, $ch - 2, $fill, $x['n'] === null ? ' stroke="'.self::GRID.'"' : '', e($x['tip']));
            }
            $y += $ch;
        }

        return $this->wrap($y + 2, $o);
    }

    /**
     * Months that were, as full bars; months to come, as pale bars with the range in which they will probably be.
     *
     * @param  array<int, array{label: string, n: float, tip: string, low?: float, high?: float}>  $points
     */
    public function forecast(array $points): string
    {
        [$left, $base, $height] = [84, 300, 270];
        [$top, $ticks] = $this->scale(max(array_map(fn ($p) => max($p['n'], $p['high'] ?? 0), $points) ?: [0]));
        $slot = ($this->w - 40 - $left) / max(1, count($points));
        $th = min(24, $slot * .66);
        $this->labels = array_column($points, 'label');
        $this->time = true;
        $o = $this->frame($ticks, $top, $left, $base, $height);
        $first = null;
        foreach ($points as $i => $p) {
            $x = $left + ($i + .5) * $slot;
            $y = fn (float $n) => $base - $height * $n / $top;
            $next = isset($p['high']);
            $next && $first ??= $left + $i * $slot;
            $o .= sprintf('<rect x="%.1f" y="20" width="%.1f" height="%d" fill="#fff" fill-opacity="0" data-tip="%s"/>', $left + $i * $slot, $slot, $base - 20, e($p['tip']));
            if ($p['n'] > 0) {
                $o .= $this->bar($x - $th / 2, $y($p['n']), $th, max(1, $base - $y($p['n'])), $next ? '#a9c9f5' : self::COLOURS[0], $p['tip'], 'top');
            }
            if ($next) {
                $o .= sprintf('<path d="M%.1f %.1fV%.1fM%.1f %.1fh10M%4$.1f %3$.1fh10" stroke="%6$s" stroke-width="2" fill="none"/>', $x, $y($p['high']), $y($p['low']), $x - 5, $y($p['high']), self::INK);
            }
        }
        if ($first) {
            $o .= sprintf('<path d="M%.1f 12V%d" stroke="%s" stroke-dasharray="4 4"/>', $first, $base, self::SOFT).$this->text($first + 8, 22, __('Forecast'), 'start', self::INK, 15, '600');
        }
        [$room, $names] = $this->under($left, $base, $slot);

        return $this->wrap($base + $room, $o.$names);
    }

    /**
     * One dot per place: how often it came, against how much it got. Both axes grow by factors, so small places can be seen.
     *
     * @param  array<int, array{x: float, y: float, s: int, name: string, tip: string}>  $dots
     */
    public function scatter(array $dots, string $xName, string $yName): string
    {
        [$left, $base, $height] = [84, 340, 310];
        $width = $this->w - 60 - $left;
        $logs = fn (string $k) => [floor(log10(max(1, min(array_column($dots, $k))))), max(1, ceil(log10(max(2, max(array_column($dots, $k))))))];
        [$y0, $y1] = $logs('y');
        $x1 = log10(max(2, max(array_column($dots, 'x')) * 1.25));
        $px = fn (float $x) => $left + 24 + ($width - 24) * log10(max(1, $x)) / $x1;
        $py = fn (float $y) => $base - $height * (log10(max(1, $y)) - $y0) / max(1, $y1 - $y0);
        $o = '';
        for ($e = $y0; $e <= $y1; $e++) {
            $y = $py(10 ** $e);
            $o .= sprintf('<path d="M%d %.1fH%d" stroke="%s"/>', $left, $y, $left + $width, $e == $y0 ? self::SOFT : self::GRID).$this->text($left - 10, $y + 5, self::short(10 ** $e), 'end');
        }
        foreach ([1, 2, 5, 10, 20, 50, 100, 200, 500] as $t) {
            if (log10($t) <= $x1) {
                $o .= $this->text($px($t), $base + 22, (string) $t, 'middle', self::INK);
            }
        }
        $o .= $this->text($left + $width / 2, $base + 46, $xName, 'middle').$this->text($left, 14, $yName, 'start');
        usort($dots, fn ($a, $b) => $b['y'] <=> $a['y']);
        $taken = $spots = $all = [];
        $names = '';
        foreach ($dots as $d) {
            [$x, $y] = [$px($d['x']), $py($d['y'])];
            // Dots on the same spot move a little aside, so that every one can be pointed at.
            foreach ([0, 11, -11, 22, -22] as $aside) {
                if (! array_filter($spots, fn ($s) => ($s[0] - $x - $aside) ** 2 + ($s[1] - $y) ** 2 < 110)) {
                    $x += $aside;
                    break;
                }
            }
            $spots[] = [$x, $y];
            $all[] = [$x, $y, $d];
            $o .= sprintf('<circle cx="%.1f" cy="%.1f" r="8" fill="%s" stroke="#fff" stroke-width="2" data-s="%d" data-tip="%s"/>', $x, $y, self::COLOURS[$d['s']], $d['s'], e($d['tip']));
        }
        foreach ($all as [$x, $y, $d]) {
            // A few names, and only where they do not cover each other.
            $w = mb_strlen($this->cut($d['name'], 18)) * 8;
            $right = $x + 14 + $w < $left + $width + 50;
            $box = [$right ? $x + 12 : $x - 12 - $w, $y - 9, $right ? $x + 12 + $w : $x - 12, $y + 9];
            $free = ! array_filter($taken, fn ($t) => $box[0] < $t[2] && $t[0] < $box[2] && $box[1] < $t[3] && $t[1] < $box[3]);
            $free = $free && ! array_filter($spots, fn ($s) => $s !== [$x, $y] && $s[0] + 9 > $box[0] && $s[0] - 9 < $box[2] && $s[1] + 9 > $box[1] && $s[1] - 9 < $box[3]);
            if ($free && count($taken) < 12) {
                $taken[] = $box;
                $names .= $this->text($right ? $x + 13 : $x - 13, $y + 5, $this->cut($d['name'], 18), $right ? 'start' : 'end', self::INK, 14);
            }
        }

        return $this->wrap($base + 54, $o.$names);
    }

    /** A line without axes beside a figure: only the shape counts. */
    public static function spark(array $v, string $title): string
    {
        $v = array_values(array_map('floatval', $v));
        $top = max($v ?: [0]) ?: 1;
        $n = max(1, count($v) - 1);
        $p = array_map(fn ($x, $i) => sprintf('%.1f %.1f', 3 + 134 * $i / $n, 33 - 28 * $x / $top), $v, array_keys($v));
        $last = explode(' ', end($p) ?: '3 33');

        return sprintf('<svg class="spark" viewBox="0 0 140 36" role="img" aria-label="%s"><path d="M%s" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/><circle cx="%s" cy="%s" r="3" fill="currentColor"/></svg>', e($title), implode('L', $p), $last[0], $last[1]);
    }
}
