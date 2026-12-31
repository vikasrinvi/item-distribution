<?php

namespace App\Services\Chat;

/** Plain arithmetic with + - * / and brackets. */
class Sum
{
    private int $i = 0;

    private function __construct(private string $s)
    {
    }

    public static function of(string $s): ?float
    {
        if (! preg_match('#^[\d.+\-*/()]{1,200}$#', $s)) {
            return null;
        }
        $x = new self($s);
        $n = $x->sum();

        return $n !== null && $x->i === strlen($s) && is_finite($n) ? $n : null;
    }

    private function sum(): ?float
    {
        $n = $this->product();
        while ($n !== null && in_array($this->s[$this->i] ?? '', ['+', '-'], true)) {
            $plus = $this->s[$this->i++] === '+';
            $m = $this->product();
            $n = $m === null ? null : ($plus ? $n + $m : $n - $m);
        }

        return $n;
    }

    private function product(): ?float
    {
        $n = $this->one();
        while ($n !== null && in_array($this->s[$this->i] ?? '', ['*', '/'], true)) {
            $times = $this->s[$this->i++] === '*';
            $m = $this->one();
            $n = $m === null || (! $times && $m == 0) ? null : ($times ? $n * $m : $n / $m);
        }

        return $n;
    }

    private function one(): ?float
    {
        if (($this->s[$this->i] ?? '') === '-') {
            $this->i++;
            $n = $this->one();

            return $n === null ? null : -$n;
        }
        if (($this->s[$this->i] ?? '') === '(') {
            $this->i++;
            $n = $this->sum();
            if (($this->s[$this->i] ?? '') !== ')') {
                return null;
            }
            $this->i++;

            return $n;
        }
        if (! preg_match('/\G\d+(\.\d+)?/', $this->s, $m, 0, $this->i)) {
            return null;
        }
        $this->i += strlen($m[0]);

        return (float) $m[0];
    }
}
