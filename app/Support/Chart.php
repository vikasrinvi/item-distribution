<?php

namespace App\Support;

/**
 * Draws charts as plain SVG on the server: no chart library, no internet.
 * Hover values come from data-tip, which app.js shows. The table under the chart carries every number.
 */
class Chart
{
    /** Fixed order, checked for colour-blind readers. Never cycled: an eighth series is folded into "Other". */
    public const COLOURS = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2'];

    protected const OTHER = '#8b96b3';

    protected const INK = '#17203a';

    protected const SOFT = '#525c78';

    protected const GRID = '#dde2ee';

    /** The labels are days, months or years: then a value is compared with the one before it. */
    public bool $time = false;

    /** The series are parts of one whole, so they may be added up. */
    public bool $parts = false;

    /** X and Y axis changed over: bars that stood lie down, and the other way round. */
    public bool $flip = false;

    /** A fixed end of the axis, so that small charts beside each other can be compared. */
    public ?float $top = null;

    /** A colour other than the first, for a chart with one series. */
    public ?string $one = null;

    /** Drawing width. Narrow charts use a smaller one, so their words stay readable. */
    protected int $w = 960;

    public function narrow(): static
    {
        $this->w = 620;

        return $this;
    }

    /**
     * @param  string  $kind  bar | column | stacked | line | pie
     * @param  string[]  $labels  one per category
     * @param  array<string, array<int, float|null>>  $series  name => values in label order
     */
    public function __construct(public string $kind, public string $title, public array $labels, public array $series, public string $unit = '', public bool $money = false)
    {
        if (count($this->series) > count(self::COLOURS)) {
            // The largest keep their own colour, in the order they came; the rest is put together.
            $sums = array_map(fn ($v) => array_sum(array_map('floatval', $v)), $this->series);
            arsort($sums);
            $big = array_slice($sums, 0, count(self::COLOURS) - 1, true);
            $this->series = array_intersect_key($this->series, $big) + $this->series;
            $keep = array_slice($this->series, 0, count(self::COLOURS) - 1, true);
            $rest = array_fill(0, count($labels), 0.0);
            foreach (array_slice($this->series, count(self::COLOURS) - 1, null, true) as $v) {
                foreach ($v as $i => $n) {
                    $rest[$i] += (float) $n;
                }
            }
            $this->series = $keep + [__('Others') => $rest];
        }
    }

    public function isEmpty(): bool
    {
        foreach ($this->series as $v) {
            if (array_filter($v)) {
                return false;
            }
        }

        return true;
    }

    protected function colour(int $i): string
    {
        return array_keys($this->series)[$i] === __('Others') ? self::OTHER : ($this->one && count($this->series) === 1 ? $this->one : self::COLOURS[$i]);
    }

    public static function short(float $n): string
    {
        $a = abs($n);
        $f = fn ($x) => rtrim(rtrim(number_format($x, 1, '.', ''), '0'), '.');

        return match (true) {
            $a >= 1e7 => $f($n / 1e7).' '.__('crore'),
            $a >= 1e5 => $f($n / 1e5).' '.__('lakh'),
            default => Fmt::qty(round($n, 1)),
        };
    }

    protected function full(float $n): string
    {
        return $this->money ? __('Rs.').' '.Fmt::money(round($n)) : trim(Fmt::qty($n).' '.$this->unit);
    }

    protected function text(float $x, float $y, string $s, string $anchor = 'start', string $fill = self::SOFT, int $size = 14, string $weight = '400'): string
    {
        return sprintf('<text x="%.1f" y="%.1f" text-anchor="%s" fill="%s" font-size="%d" font-weight="%s" font-family="Mukta, sans-serif">%s</text>', $x, $y, $anchor, $fill, $size, $weight, e($s));
    }

    protected function cut(string $s, int $n): string
    {
        return mb_strlen($s) > $n ? mb_substr($s, 0, $n - 1).'…' : $s;
    }

    /** A clean top for the axis and four or five steps. */
    protected function scale(float $max): array
    {
        if ($max <= 0) {
            return [1.0, [0.0, 1.0]];
        }
        $raw = $max / 4;
        $p = 10 ** floor(log10($raw));
        $step = 10 * $p;
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            if ($m * $p >= $raw) {
                $step = $m * $p;
                break;
            }
        }
        $top = ceil(round($max / $step, 6)) * $step;
        $ticks = [];
        for ($t = 0; $t <= $top + $step / 2; $t += $step) {
            $ticks[] = $t;
        }

        return [$top, $ticks];
    }

    public function max(): float
    {
        if ($this->top) {
            return $this->top;
        }
        if ($this->kind === 'stacked') {
            $sum = [];
            foreach ($this->series as $v) {
                foreach ($v as $i => $n) {
                    $sum[$i] = ($sum[$i] ?? 0) + max(0, (float) $n);
                }
            }

            return $sum ? max($sum) : 0;
        }

        return max(array_map(fn ($v) => $v ? max(array_map('floatval', $v)) : 0, $this->series) ?: [0]);
    }

    public function svg(): string
    {
        [$h, $body] = match ($this->kind) {
            'pie' => $this->pie(),
            'line' => $this->flip ? $this->lying() : $this->line(),
            'stacked' => $this->flip !== ! $this->time ? $this->bars(true) : $this->columns(true),
            default => $this->flip !== ($this->kind === 'bar') ? $this->bars(false) : $this->columns(false),
        };

        return sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d" role="img" aria-label="%s">%s</svg>', $this->w, $h, $this->w, $h, e($this->title), $body);
    }

    /**
     * Everything worth knowing about one mark, one fact per line. A line that starts with a colour gets a small square of it.
     */
    protected function tip(int $i, int $s): string
    {
        $names = array_keys($this->series);
        $name = $names[$s];
        $n = (float) ($this->series[$name][$i] ?? 0);
        $out = [$this->labels[$i]];
        $pc = fn (float $a, float $b) => $b > 0 ? number_format(100 * $a / $b, 1).'%' : '';
        if (count($names) === 1) {
            $all = array_map('floatval', $this->series[$name]);
            $out[] = $this->colour(0).' '.$name.': '.$this->full($n);
            $sum = array_sum($all);
            $sum > 0 && $out[] = __('Share of all shown: :n', ['n' => $pc($n, $sum)]);
            $rank = 1 + count(array_filter($all, fn ($x) => $x > $n));
            count($all) > 2 && $n > 0 && $out[] = __('Rank :n of :all', ['n' => $rank, 'all' => count(array_filter($all))]);
        } else {
            foreach ($names as $j => $x) {
                $v = $this->series[$x][$i] ?? null;
                ($v || $j === $s) && $out[] = $this->colour($j).' '.$x.': '.$this->full((float) $v).($j === $s ? ' ◂' : '');
            }
            if ($this->parts) {
                $sum = array_sum(array_map(fn ($v) => max(0, (float) ($v[$i] ?? 0)), $this->series));
                $out[] = __('Together: :n', ['n' => $this->full($sum)]);
                $sum > 0 && $out[] = __(':name is :n of it', ['name' => $name, 'n' => $pc($n, $sum)]);
            }
        }
        if ($this->time && $i > 0) {
            $b = (float) ($this->series[$name][$i - 1] ?? 0);
            $b > 0 && $out[] = __('Change since :before: :n', ['before' => $this->labels[$i - 1], 'n' => self::change($n, $b)]);
        }

        return implode("\n", $out);
    }

    /** "+12%", "−40%"; from five times upwards the factor is easier to grasp. */
    public static function change(float $now, float $before): string
    {
        if ($before <= 0) {
            return '';
        }
        $p = 100 * ($now - $before) / $before;
        if (abs($p) < .05) {
            return __('no change');
        }

        return $p >= 400 ? __(':n times as much', ['n' => Fmt::qty(round($now / $before, 1))]) : ($p >= 0 ? '+' : '−').number_format(abs($p), abs($p) < 10 ? 1 : 0).'%';
    }

    /** Only shown for two or more series. */
    public function legend(): array
    {
        if ($this->kind === 'pie' || count($this->series) < 2) {
            return [];
        }

        return array_map(fn ($n, $i) => [$n, $this->colour($i)], array_keys($this->series), array_keys(array_keys($this->series)));
    }

    /** A bar with a rounded end and a square foot. */
    protected function bar(float $x, float $y, float $w, float $h, string $fill, string $tip, string $round, int $s = 0): string
    {
        $r = min(4, $w, $h);
        $d = match ($round) {
            'right' => sprintf('M%.1f %.1fh%.1fq%4$.1f 0 %4$.1f %4$.1fv%5$.1fq0 %4$.1f -%4$.1f %4$.1fh-%3$.1fz', $x, $y, max(0, $w - $r), $r, max(0, $h - 2 * $r)),
            'top' => sprintf('M%.1f %.1fv-%.1fq0 -%4$.1f %4$.1f -%4$.1fh%5$.1fq%4$.1f 0 %4$.1f %4$.1fv%3$.1fz', $x, $y + $h, max(0, $h - $r), $r, max(0, $w - 2 * $r)),
            default => sprintf('M%.1f %.1fh%.1fv%.1fh-%3$.1fz', $x, $y, $w, $h),
        };

        return sprintf('<path d="%s" fill="%s" data-s="%d" data-tip="%s"/>', $d, $fill, $s, e($tip));
    }

    protected function bars(bool $stack): array
    {
        $k = $stack ? 1 : count($this->series);
        $th = $k === 1 ? 20 : max(8, min(16, (int) (44 / $k)));
        $band = $k * ($th + 2) + 14;
        $left = $this->w < 800 ? 180 : 230;
        $right = 90;
        $h = count($this->labels) * $band + 34;
        $pw = $this->w - $left - $right;
        [$top, $ticks] = $this->scale($this->max());
        $o = '';
        foreach ($ticks as $t) {
            $x = $left + $pw * $t / $top;
            $o .= sprintf('<path d="M%.1f 0V%d" stroke="%s"/>', $x, $h - 28, self::GRID).$this->text($x, $h - 8, self::short($t), 'middle');
        }
        foreach ($this->labels as $i => $label) {
            $y = $i * $band + 7;
            $o .= $this->text($left - 10, $y + ($k * ($th + 2)) / 2 + 4, $this->cut($label, $this->w < 800 ? 22 : 30), 'end', self::INK, 15);
            $at = 0.0;
            foreach (array_values($this->series) as $s => $v) {
                $n = max(0, (float) ($v[$i] ?? 0));
                if ($n <= 0) {
                    continue;
                }
                $w = max(2, $pw * $n / $top);
                $yy = $stack ? $y : $y + $s * ($th + 2);
                $o .= $this->bar($left + $at, $yy, $stack ? max(1, $w - 2) : $w, $th, $this->colour($s), $this->tip($i, $s), $stack ? 'none' : 'right', $s);
                $stack && $at += $w;
                if ($k === 1 && ! $stack) {
                    $o .= $this->text($left + $w + 8, $yy + $th / 2 + 5, self::short($n), 'start', self::INK);
                }
            }
            if ($stack && $at > 0) {
                $o .= $this->text($left + $at + 6, $y + $th / 2 + 5, self::short(array_sum(array_map(fn ($v) => max(0, (float) ($v[$i] ?? 0)), $this->series))), 'start', self::INK);
            }
        }
        $o .= sprintf('<path d="M%d 0V%d" stroke="%s"/>', $left, $h - 28, self::SOFT);

        return [$h, $o];
    }

    protected function frame(array $ticks, float $top, int $left, int $base, int $height): string
    {
        $o = '';
        foreach ($ticks as $t) {
            $y = $base - $height * $t / $top;
            $o .= sprintf('<path d="M%d %.1fH%d" stroke="%s"/>', $left, $y, $this->w - 40, $t == 0 ? self::SOFT : self::GRID).$this->text($left - 10, $y + 5, self::short($t), 'end');
        }

        return $o;
    }

    /** @return array{0: int, 1: string} room needed below the axis, and the labels */
    protected function under(int $left, int $base, float $slot): array
    {
        $longest = max(array_map('mb_strlen', $this->labels) ?: [1]);
        $every = max(1, (int) ceil($longest * 8.5 / $slot));
        $o = '';
        if ($every > 1 && ! $this->time) {
            // A name may not be left out, so names lean instead.
            foreach ($this->labels as $i => $l) {
                $x = $left + ($i + .5) * $slot + 5;
                $o .= sprintf('<g transform="rotate(-38 %.1f %d)">%s</g>', $x, $base + 16, $this->text($x, $base + 16, $this->cut($l, 20), 'end', self::INK));
            }

            return [30 + (int) (min(20, $longest) * 5.2), $o];
        }
        foreach ($this->labels as $i => $l) {
            if ($i % $every === 0) {
                $o .= $this->text($left + ($i + .5) * $slot, $base + 22, $this->cut($l, 22), 'middle', self::INK);
            }
        }

        return [36, $o];
    }

    protected function columns(bool $stack): array
    {
        [$left, $base, $height] = [84, 300, 280];
        [$top, $ticks] = $this->scale($this->max());
        $slot = ($this->w - 40 - $left) / max(1, count($this->labels));
        $k = $stack ? 1 : count($this->series);
        $th = min(24, max(3, ($slot * .72) / $k - 2));
        $o = $this->frame($ticks, $top, $left, $base, $height);
        foreach ($this->labels as $i => $label) {
            $x = $left + ($i + .5) * $slot - ($k * ($th + 2) - 2) / 2;
            $up = 0.0;
            $s = 0;
            $names = array_keys($this->series);
            $last = null;
            foreach ($names as $j => $n) {
                ((float) ($this->series[$n][$i] ?? 0)) > 0 && $last = $j;
            }
            foreach ($this->series as $name => $v) {
                $n = max(0, (float) ($v[$i] ?? 0));
                if ($n > 0) {
                    $px = $height * $n / $top;
                    $tip = $this->tip($i, $s);
                    if ($stack) {
                        $o .= $this->bar($x, $base - $up - $px, $th, max(1, $px - ($s < $last ? 2 : 0)), $this->colour($s), $tip, $s === $last ? 'top' : 'none', $s);
                        $up += $px;
                    } else {
                        $o .= $this->bar($x + $s * ($th + 2), $base - $px, $th, max(1, $px), $this->colour($s), $tip, 'top', $s);
                    }
                }
                $s++;
            }
        }

        [$room, $names] = $this->under($left, $base, $slot);

        return [$base + $room, $o.$names];
    }

    protected function line(): array
    {
        [$left, $base, $height] = [84, 300, 280];
        [$top, $ticks] = $this->scale($this->max());
        $slot = ($this->w - 40 - $left) / max(1, count($this->labels));
        $o = $this->frame($ticks, $top, $left, $base, $height);
        $s = 0;
        $dots = '';
        foreach ($this->series as $name => $v) {
            $pts = [];
            foreach ($this->labels as $i => $label) {
                $n = max(0, (float) ($v[$i] ?? 0));
                $x = $left + ($i + .5) * $slot;
                $y = $base - $height * $n / $top;
                $pts[] = sprintf('%.1f %.1f', $x, $y);
                // Long lines would drown in dots; every point still answers to the pointer.
                $dots .= count($this->labels) > 24 ? '' : sprintf('<circle cx="%.1f" cy="%.1f" r="4" fill="%s" stroke="#fff" stroke-width="2" data-s="%d"/>', $x, $y, $this->colour($s), $s);
                $dots .= sprintf('<circle cx="%.1f" cy="%.1f" r="12" fill="#fff" fill-opacity="0" data-tip="%s"/>', $x, $y, e($this->tip($i, $s)));
            }
            $o .= sprintf('<path d="M%s" fill="none" stroke="%s" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" data-s="%d"/>', implode('L', $pts), $this->colour($s), $s);
            $s++;
        }

        [$room, $names] = $this->under($left, $base, $slot);

        return [$base + $room, $o.$dots.$names];
    }

    /** The line chart with its axes changed over: time or names run down, amounts to the right. */
    protected function lying(): array
    {
        $left = $this->w < 800 ? 180 : 230;
        $band = max(16, min(34, 900 / max(1, count($this->labels))));
        $h = (int) (count($this->labels) * $band) + 34;
        $pw = $this->w - $left - 60;
        [$top, $ticks] = $this->scale($this->max());
        $o = $dots = '';
        foreach ($ticks as $t) {
            $x = $left + $pw * $t / $top;
            $o .= sprintf('<path d="M%.1f 0V%d" stroke="%s"/>', $x, $h - 28, $t == 0 ? self::SOFT : self::GRID).$this->text($x, $h - 8, self::short($t), 'middle');
        }
        foreach ($this->labels as $i => $l) {
            $o .= $this->text($left - 10, ($i + .5) * $band + 5, $this->cut($l, $this->w < 800 ? 22 : 30), 'end', self::INK, $band < 20 ? 12 : 14);
        }
        foreach (array_values($this->series) as $s => $v) {
            $pts = [];
            foreach ($this->labels as $i => $_) {
                [$x, $y] = [$left + $pw * max(0, (float) ($v[$i] ?? 0)) / $top, ($i + .5) * $band];
                $pts[] = sprintf('%.1f %.1f', $x, $y);
                $dots .= sprintf('<circle cx="%.1f" cy="%.1f" r="4" fill="%s" stroke="#fff" stroke-width="2" data-s="%d"/><circle cx="%1$.1f" cy="%2$.1f" r="11" fill="#fff" fill-opacity="0" data-tip="%5$s"/>', $x, $y, $this->colour($s), $s, e($this->tip($i, $s)));
            }
            $o .= sprintf('<path d="M%s" fill="none" stroke="%s" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" data-s="%d"/>', implode('L', $pts), $this->colour($s), $s);
        }

        return [$h, $o.$dots];
    }

    /** The same chart with X and Y changed over. A ring has no axes. */
    public function turned(): ?static
    {
        if ($this->kind === 'pie') {
            return null;
        }
        $c = clone $this;
        $c->flip = ! $this->flip;

        return $c;
    }

    /** A ring with at most seven parts; each part is named beside the ring with its value and share. */
    protected function pie(): array
    {
        $v = [];
        foreach (reset($this->series) ?: [] as $i => $n) {
            (float) $n > 0 && $v[$this->labels[$i]] = ($v[$this->labels[$i]] ?? 0) + (float) $n;
        }
        arsort($v);
        if (count($v) > 7) {
            $rest = array_sum(array_slice($v, 6));
            $v = array_slice($v, 0, 6, true) + [__('Others') => $rest];
        }
        $sum = array_sum($v) ?: 1;
        $h = max(280, count($v) * 34 + 30);
        // Beside another chart the ring is smaller and the list moves closer.
        $n = $this->w < 800;
        [$cx, $cy, $r, $in] = $n ? [110, $h / 2, 96, 58] : [190, $h / 2, 125, 74];
        [$lx, $vx, $px, $cut] = $n ? [226, 545, 612, 20] : [390, 800, 880, 34];
        $a = -M_PI / 2;
        $o = $list = '';
        $i = 0;
        foreach ($v as $name => $n) {
            $c = $name === __('Others') ? self::OTHER : self::COLOURS[$i];
            $b = $a + 2 * M_PI * $n / $sum;
            $tip = $name."\n".$c.' '.array_key_first($this->series).': '.$this->full($n)."\n".__('Share of all shown: :n', ['n' => number_format(100 * $n / $sum, 1).'%']);
            if ($n / $sum > .9999) {
                $o .= sprintf('<circle cx="%d" cy="%.1f" r="%.1f" fill="none" stroke="%s" stroke-width="%d" data-tip="%s"/>', $cx, $cy, ($r + $in) / 2, $c, $r - $in, e($tip));
            } else {
                $big = $b - $a > M_PI ? 1 : 0;
                $p = fn ($q, $t) => sprintf('%.2f %.2f', $cx + $q * cos($t), $cy + $q * sin($t));
                $o .= sprintf('<path d="M%s A%d %d 0 %d 1 %s L%s A%d %d 0 %4$d 0 %s Z" fill="%s" stroke="#fff" stroke-width="2" data-tip="%s"/>', $p($r, $a), $r, $r, $big, $p($r, $b), $p($in, $b), $in, $in, $p($in, $a), $c, e($tip));
            }
            $y = ($h - count($v) * 34) / 2 + $i * 34 + 22;
            $list .= sprintf('<rect x="%d" y="%.1f" width="14" height="14" rx="3" fill="%s"/>', $lx, $y - 12, $c).$this->text($lx + 24, $y, $this->cut((string) $name, $cut), 'start', self::INK, 16)
                .$this->text($vx, $y, $this->full($n), 'end', self::INK, 16, '600').$this->text($px, $y, number_format(100 * $n / $sum, 1).'%', 'end');
            $a = $b;
            $i++;
        }

        return [$h, $o.$list];
    }
}
