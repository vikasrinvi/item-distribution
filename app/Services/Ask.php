<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Destination;
use App\Models\FinancialYear;
use App\Models\Item;
use App\Models\ItemCategory;
use App\Models\Person;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Fmt;
use Illuminate\Support\Carbon;

/**
 * Turns a typed question in English or Hindi into the settings of the report builder: "sari to Babina in 2025-26 by month".
 * It knows the names in the lists and words for time, amounts and order. It works on this computer, without internet.
 */
class Ask
{
    private const WORDS = [
        'month' => ['by month', 'per month', 'each month', 'monthly', 'every month', 'trend', 'महीने के अनुसार', 'हर महीने', 'महीनेवार', 'माहवार'],
        'fy' => ['by year', 'per year', 'each year', 'yearly', 'every year', 'year wise', 'yearwise', 'साल के अनुसार', 'हर साल', 'सालवार'],
        'destination' => ['by place', 'by destination', 'which place', 'which places', 'where', 'places', 'destinations', 'कहाँ', 'कहां', 'किस जगह', 'जगह के अनुसार', 'जगहों'],
        'item' => ['by item', 'which item', 'which items', 'items', 'goods', 'what', 'कौन सा सामान', 'सामान के अनुसार', 'क्या'],
        'category' => ['by category', 'categories', 'श्रेणी के अनुसार', 'श्रेणी'],
        'department' => ['by department', 'departments', 'विभाग के अनुसार', 'विभाग'],
        'person' => ['by person', 'who', 'which person', 'people', 'किसने', 'किसके'],
        'supplier' => ['by supplier', 'by party', 'which supplier', 'suppliers', 'parties', 'पार्टी के अनुसार', 'पार्टी'],
    ];

    private const FIGURES = [
        'value' => ['value', 'rupees', 'rs', 'amount', 'cost', 'worth', 'money', 'कीमत', 'रुपये', 'राशि', 'मूल्य', 'दान'],
        'received' => ['received', 'purchased', 'bought', 'came in', 'आया', 'आई', 'आए', 'खरीदा', 'प्राप्त'],
        'returned' => ['returned', 'वापस'],
        'entries' => ['how often', 'how many times', 'gate passes', 'entries', 'कितनी बार', 'गेट पास'],
        'sent' => ['sent', 'given', 'distributed', 'donated', 'issued', 'भेजा', 'भेजी', 'भेजे', 'दिया', 'दी', 'बांटा', 'बाँटा'],
    ];

    private string $q;

    private array $words = [];

    public function __construct(private User $user)
    {
    }

    /** @return array{config: array, words: array<int, array{0: string, 1: string}>, left: string, told: array} settings, what was understood, what was not, and which parts were really said */
    public function read(string $question): array
    {
        $this->q = ' '.trim(preg_replace('/[\s,?!।"\'()]+/u', ' ', mb_strtolower($question))).' ';
        $c = ['sort' => 'name', 'chart' => 'bar'];

        // Names first and the longest first, so that "Ladies suit" is not taken for "suit".
        $lists = ['items' => [__('Items'), Item::visibleTo($this->user)->get()], 'destinations' => [__('Destinations'), Destination::all()], 'categories' => [__('Categories'), ItemCategory::all()],
            'departments' => [__('Departments'), Department::all()], 'suppliers' => [__('Suppliers'), Supplier::all()], 'people' => [__('People'), Person::all()]];
        $names = [];
        foreach ($lists as $k => [$l, $all]) {
            foreach ($all as $x) {
                foreach (array_filter([$x->name_en, $x->name_hi]) as $n) {
                    $names[] = [$this->plain($n), $k, $x];
                }
            }
        }
        usort($names, fn ($a, $b) => mb_strlen($b[0]) <=> mb_strlen($a[0]));
        foreach ($names as [$n, $k, $x]) {
            if (mb_strlen($n) > 1 && $this->take([$n, $n.'s'])) {
                $this->found($c, $k, $x, $lists[$k][0]);
            }
        }
        $time = $this->time($c);

        $c['measures'] = [];
        foreach (self::FIGURES as $m => $w) {
            if ($this->take($w) && ($m !== 'value' || $this->user->allows('values.view'))) {
                $c['measures'][] = $m;
            }
        }
        $told = (bool) $c['measures'];
        // "received value" is not known, so a value is always that of goods sent.
        $c['measures'] = array_values(array_diff($c['measures'], in_array('value', $c['measures'], true) ? ['sent'] : [])) ?: ['sent'];

        if (preg_match('/ (?:top|largest|biggest|highest|first|सबसे ज़्यादा|सबसे ज्यादा|सबसे बड़े|टॉप)(?: (\d{1,3}))? /u', $this->q, $m) || preg_match('/ (?:most|maximum|अधिकतम) /u', $this->q, $m)) {
            [$c['sort'], $c['limit']] = ['high', (int) ($m[1] ?? 0) ?: 10];
            $this->q = str_replace($m[0], ' ', $this->q);
            $this->words[] = [__('Order'), __('Largest first')];
        } elseif (preg_match('/ (?:least|lowest|smallest|सबसे कम) /u', $this->q, $m)) {
            $c['sort'] = 'low';
            $this->q = str_replace($m[0], ' ', $this->q);
            $this->words[] = [__('Order'), __('Smallest first')];
        }

        $by = [];
        foreach (self::WORDS as $d => $w) {
            $this->take($w) && $by[] = $d;
        }
        // Words left over may be a part of a name: "blanket" finds both kinds of blanket.
        foreach (array_unique(array_filter(explode(' ', $this->q), fn ($t) => mb_strlen($t) >= 4)) as $t) {
            $stem = preg_replace('/s$/', '', $t);
            foreach (['items', 'destinations', 'suppliers', 'people'] as $k) {
                $hits = array_filter($names, fn ($n) => $n[1] === $k && preg_match('/(^| )'.preg_quote($stem, '/').'/u', $n[0]));
                if ($hits && count($hits) <= 12) {
                    foreach ($hits as $h) {
                        $this->found($c, $k, $h[2], $lists[$k][0]);
                    }
                    $this->q = str_replace(" $t ", ' ', $this->q);
                    break;
                }
            }
        }
        $free = $by;
        if (! $by) {
            $by = [$time === 'day' || $time === 'month' || (isset($c['items']) && ! isset($c['limit'])) || (isset($c['destinations']) && isset($c['items'])) ? 'month' : (isset($c['destinations']) || isset($c['categories']) || isset($c['departments']) ? 'item' : ($time ? 'item' : 'fy'))];
        }
        $c['rows'] = [$by[0]];
        isset($by[1]) && $c['col'] = $by[1];
        if (in_array($by[0], ['month', 'fy'], true) && ($c['sort'] === 'high') && ! isset($by[1])) {
            unset($c['limit']);
            $c['sort'] = 'name';
        }
        $dims = ReportBuilder::dimensions();
        $this->words[] = [__('Shown by'), implode(', ', array_map(fn ($d) => $dims[$d], $by))];
        $left = trim(preg_replace('/ (?:how|many|much|did|do|we|the|of|in|to|for|and|from|with|show|me|total|all|was|were|is|are|by|per|a|an|on|at|give|get|got|कितना|कितनी|कितने|में|को|का|की|के|और|से|है|हैं|गया|गई|गए|हुआ|कुल|दिखाओ|दिखाएं)(?= )/u', ' ', $this->q));
        $left !== '' && $this->words[] = ['?', preg_replace('/\s+/', ' ', $left)];

        return ['config' => $c, 'words' => $this->words, 'left' => $left, 'told' => ['measures' => $told, 'by' => (bool) $free, 'names' => array_values(array_intersect(array_keys($c), ['items', 'destinations', 'categories', 'departments', 'suppliers', 'people'])), 'time' => isset($c['from'])]];
    }

    private function plain(string $s): string
    {
        return trim(preg_replace('/[\s,?!।"\'()]+/u', ' ', mb_strtolower($s)));
    }

    /** Is one of the words there? Then it is used up. */
    private function take(array $words): bool
    {
        usort($words, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        foreach ($words as $w) {
            if (str_contains($this->q, " $w ")) {
                $this->q = str_replace(" $w ", '  ', $this->q);

                return true;
            }
        }

        return false;
    }

    private function found(array &$c, string $k, $x, string $list): void
    {
        if (! in_array($x->id, $c[$k] ?? [], true)) {
            $c[$k][] = $x->id;
            $this->words[] = [$list, $x->name];
        }
    }

    /** Reads the period. Tells how long it is, to choose between months and a longer view. */
    private function time(array &$c): ?string
    {
        $set = function (string $from, string $to, string $size) use (&$c) {
            [$c['from'], $c['to']] = [$from, $to];
            $this->words[] = [__('Period'), __(':from to :to', ['from' => Fmt::date($from), 'to' => Fmt::date($to)])];

            return $size;
        };
        $fy = function (Carbon $d) use ($set) {
            $y = FinancialYear::nameFor($d);

            return $set(((int) $y).'-04-01', ((int) $y + 1).'-03-31', 'year');
        };
        if (preg_match('/ (20\d\d)\s?-\s?(?:20)?(\d\d) /', $this->q, $m) && ((int) $m[1] + 1) % 100 === (int) $m[2]) {
            $this->q = str_replace($m[0], ' ', $this->q);

            return $set("$m[1]-04-01", ((int) $m[1] + 1).'-03-31', 'year');
        }
        if (preg_match('/ (?:last|past|पिछले) (\d{1,2}) (?:months?|महीने|महीनों) /u', $this->q, $m)) {
            $this->q = str_replace($m[0], ' ', $this->q);

            return $set(now()->startOfMonth()->subMonths(max(0, (int) $m[1] - 1))->toDateString(), now()->toDateString(), 'year');
        }
        foreach (['this year' => 0, 'इस साल' => 0, 'last year' => 1, 'पिछले साल' => 1, 'previous year' => 1] as $w => $back) {
            if ($this->take([$w])) {
                return $fy(now()->subYearsNoOverflow($back));
            }
        }
        foreach (['this month' => 0, 'इस महीने' => 0, 'last month' => 1, 'पिछले महीने' => 1] as $w => $back) {
            if ($this->take([$w])) {
                $d = now()->startOfMonth()->subMonths($back);

                return $set($d->toDateString(), $d->copy()->endOfMonth()->toDateString(), 'short');
            }
        }
        $months = ['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];
        foreach ($months as $i => $n) {
            if ($this->take([$n, substr($n, 0, 3), mb_strtolower(__('month.'.($i + 1), [], 'hi'))])) {
                $y = preg_match('/ (20\d\d) /', $this->q, $m) ? (int) $m[1] : (now()->month >= $i + 1 ? now()->year : now()->year - 1);
                isset($m[0]) && $this->q = str_replace($m[0], ' ', $this->q);
                $d = Carbon::create($y, $i + 1, 1);

                return $set($d->toDateString(), $d->copy()->endOfMonth()->toDateString(), 'short');
            }
        }
        if (preg_match('/ (20\d\d) /', $this->q, $m)) {
            $this->q = str_replace($m[0], ' ', $this->q);

            return $set("$m[1]-01-01", "$m[1]-12-31", 'year');
        }

        return null;
    }
}
