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

    private const OTHER = '#8b96b3';

    private const INK = '#17203a';

    private const SOFT = '#525c78';

    private const GRID = '#dde2ee';

    /** Drawing width. Narrow charts use a smaller one, so their words stay readable. */
    private int $w = 960;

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

    private function colour(int $i): string
    {
        return array_keys($this->series)[$i] === __('Others') ? self::OTHER : self::COLOURS[$i];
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

    private function full(float $n): string
    {
        return $this->money ? __('Rs.').' '.Fmt::money(round($n)) : trim(Fmt::qty($n).' '.$this->unit);
    }

    private function text(float $x, float $y, string $s, string $anchor = 'start', string $fill = self::SOFT, int $size = 14, string $weight = '400'): string
    {
        return sprintf('<text x="%.1f" y="%.1f" text-anchor="%s" fill="%s" font-size="%d" font-weight="%s" font-family="Mukta, sans-serif">%s</text>', $x, $y, $anchor, $fill, $size, $weight, e($s));
    }

    private function cut(string $s, int $n): string
    {
        return mb_strlen($s) > $n ? mb_substr($s, 0, $n - 1).'…' : $s;
    }

    /** A clean top for the axis and four or five steps. */
    private function scale(float $max): array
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

    private function max(): float
    {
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
            'line' => $this->line(),
            'column' => $this->columns(false),
            'stacked' => $this->columns(true),
            default => $this->bars(),
        };

        return sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d" role="img" aria-label="%s">%s</svg>', $this->w, $h, $this->w, $h, e($this->title), $body);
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
    private function bar(float $x, float $y, float $w, float $h, string $fill, string $tip, string $round): string
    {
        $r = min(4, $w, $h);
        $d = match ($round) {
            'right' => sprintf('M%.1f %.1fh%.1fq%4$.1f 0 %4$.1f %4$.1fv%5$.1fq0 %4$.1f -%4$.1f %4$.1fh-%3$.1fz', $x, $y, max(0, $w - $r), $r, max(0, $h - 2 * $r)),
            'top' => sprintf('M%.1f %.1fv-%.1fq0 -%4$.1f %4$.1f -%4$.1fh%5$.1fq%4$.1f 0 %4$.1f %4$.1fv%3$.1fz', $x, $y + $h, max(0, $h - $r), $r, max(0, $w - 2 * $r)),
            default => sprintf('M%.1f %.1fh%.1fv%.1fh-%3$.1fz', $x, $y, $w, $h),
        };

        return sprintf('<path d="%s" fill="%s" data-tip="%s"/>', $d, $fill, e($tip));
    }

    private function bars(): array
    {
        $k = count($this->series);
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
            $s = 0;
            foreach ($this->series as $name => $v) {
                $n = max(0, (float) ($v[$i] ?? 0));
                if ($n > 0) {
                    $w = max(2, $pw * $n / $top);
                    $yy = $y + $s * ($th + 2);
                    $o .= $this->bar($left, $yy, $w, $th, $this->colour($s), $label.($k > 1 ? ', '.$name : '').': '.$this->full($n), 'right');
                    if ($k === 1) {
                        $o .= $this->text($left + $w + 8, $yy + $th / 2 + 5, self::short($n), 'start', self::INK);
                    }
                }
                $s++;
            }
        }
        $o .= sprintf('<path d="M%d 0V%d" stroke="%s"/>', $left, $h - 28, self::SOFT);

        return [$h, $o];
    }

    private function frame(array $ticks, float $top, int $left, int $base, int $height): string
    {
        $o = '';
        foreach ($ticks as $t) {
            $y = $base - $height * $t / $top;
            $o .= sprintf('<path d="M%d %.1fH%d" stroke="%s"/>', $left, $y, $this->w - 40, $t == 0 ? self::SOFT : self::GRID).$this->text($left - 10, $y + 5, self::short($t), 'end');
        }

        return $o;
    }

    private function under(int $left, int $base, float $slot): string
    {
        $n = count($this->labels);
        $every = max(1, (int) ceil(max(array_map('mb_strlen', $this->labels) ?: [1]) * 8.5 / $slot));
        $o = '';
        foreach ($this->labels as $i => $l) {
            if ($i % $every === 0) {
                $o .= $this->text($left + ($i + .5) * $slot, $base + 22, $this->cut($l, 22), 'middle', self::INK);
            }
        }

        return $n ? $o : '';
    }

    private function columns(bool $stack): array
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
                    $tip = $label.(count($this->series) > 1 ? ', '.$name : '').': '.$this->full($n);
                    if ($stack) {
                        $o .= $this->bar($x, $base - $up - $px, $th, max(1, $px - ($s < $last ? 2 : 0)), $this->colour($s), $tip, $s === $last ? 'top' : 'none');
                        $up += $px;
                    } else {
                        $o .= $this->bar($x + $s * ($th + 2), $base - $px, $th, max(1, $px), $this->colour($s), $tip, 'top');
                    }
                }
                $s++;
            }
        }

        return [$base + 36, $o.$this->under($left, $base, $slot)];
    }

    private function line(): array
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
                $dots .= count($this->labels) > 24 ? '' : sprintf('<circle cx="%.1f" cy="%.1f" r="4" fill="%s" stroke="#fff" stroke-width="2"/>', $x, $y, $this->colour($s));
                $dots .= sprintf('<circle cx="%.1f" cy="%.1f" r="12" fill="#fff" fill-opacity="0" data-tip="%s"/>', $x, $y, e($label.(count($this->series) > 1 ? ', '.$name : '').': '.$this->full($n)));
            }
            $o .= sprintf('<path d="M%s" fill="none" stroke="%s" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>', implode('L', $pts), $this->colour($s));
            $s++;
        }

        return [$base + 36, $o.$dots.$this->under($left, $base, $slot)];
    }

    /** A ring with at most seven parts; each part is named beside the ring with its value and share. */
    private function pie(): array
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
        [$cx, $cy, $r, $in] = [190, $h / 2, 125, 74];
        $a = -M_PI / 2;
        $o = $list = '';
        $i = 0;
        foreach ($v as $name => $n) {
            $c = $name === __('Others') ? self::OTHER : self::COLOURS[$i];
            $b = $a + 2 * M_PI * $n / $sum;
            $tip = $name.': '.$this->full($n);
            if ($n / $sum > .9999) {
                $o .= sprintf('<circle cx="%d" cy="%.1f" r="%.1f" fill="none" stroke="%s" stroke-width="%d" data-tip="%s"/>', $cx, $cy, ($r + $in) / 2, $c, $r - $in, e($tip));
            } else {
                $big = $b - $a > M_PI ? 1 : 0;
                $p = fn ($q, $t) => sprintf('%.2f %.2f', $cx + $q * cos($t), $cy + $q * sin($t));
                $o .= sprintf('<path d="M%s A%d %d 0 %d 1 %s L%s A%d %d 0 %4$d 0 %s Z" fill="%s" stroke="#fff" stroke-width="2" data-tip="%s"/>', $p($r, $a), $r, $r, $big, $p($r, $b), $p($in, $b), $in, $in, $p($in, $a), $c, e($tip));
            }
            $y = ($h - count($v) * 34) / 2 + $i * 34 + 22;
            $list .= sprintf('<rect x="390" y="%.1f" width="14" height="14" rx="3" fill="%s"/>', $y - 12, $c).$this->text(414, $y, $this->cut((string) $name, 34), 'start', self::INK, 16)
                .$this->text(800, $y, $this->full($n), 'end', self::INK, 16, '600').$this->text(880, $y, number_format(100 * $n / $sum, 1).'%', 'end');
            $a = $b;
            $i++;
        }

        return [$h, $o.$list];
    }
}
