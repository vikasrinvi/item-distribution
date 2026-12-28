<?php

namespace App\Support;

/** Indian number and date formats. */
class Fmt
{
    public static function group(string $int): string
    {
        $neg = str_starts_with($int, '-');
        $int = ltrim($int, '-');
        if (strlen($int) > 3) {
            $int = preg_replace('/\\B(?=(\\d{2})+$)/', ',', substr($int, 0, -3)).','.substr($int, -3);
        }

        return ($neg ? '-' : '').$int;
    }

    public static function qty($n): string
    {
        [$i, $d] = explode('.', number_format((float) $n, 2, '.', ''));

        return self::group($i).(rtrim($d, '0') === '' ? '' : '.'.rtrim($d, '0'));
    }

    public static function money($n): string
    {
        [$i, $d] = explode('.', number_format((float) $n, 2, '.', ''));

        return self::group($i).($d === '00' ? '' : '.'.$d);
    }

    public static function date($d): string
    {
        return $d ? \Illuminate\Support\Carbon::parse($d)->format('d-m-Y') : '';
    }
}
