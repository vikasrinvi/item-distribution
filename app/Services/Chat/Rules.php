<?php

namespace App\Services\Chat;

use App\Models\Item;
use App\Models\User;
use App\Services\Ask;
use App\Services\Vouchers;
use App\Support\Search;

/** The built-in assistant. It needs no model and no internet: it recognises what a question is about and asks the same tools. */
class Rules
{
    /** Hindi written in English letters, and other spellings, in words the rest understands. */
    private const SAME = [
        'pichle saal' => 'last year', 'pichhle saal' => 'last year', 'is saal' => 'this year', 'iss saal' => 'this year', 'pichle mahine' => 'last month', 'is mahine' => 'this month', 'iss mahine' => 'this month', 'har mahine' => 'by month', 'har saal' => 'by year', 'sabse zyada' => 'top', 'sabse jyada' => 'top', 'sabse kam' => 'least',
        'kitna' => 'how many', 'kitni' => 'how many', 'kitne' => 'how many', 'bheja' => 'sent', 'bheji' => 'sent', 'bheje' => 'sent', 'diya' => 'given', 'diye' => 'given', 'baanta' => 'distributed', 'aaya' => 'received', 'aayi' => 'received', 'aaye' => 'received', 'kharida' => 'bought', 'kahan' => 'where', 'kaha' => 'where', 'kisne' => 'who', 'kisko' => 'where', 'kaun' => 'which',
        'bacha' => 'in stock', 'bachi' => 'in stock', 'bache' => 'in stock', 'mahine' => 'month', 'saal' => 'year', 'aur' => 'and', 'saree' => 'sari', 'sarees' => 'sari', 'saari' => 'sari', 'sadi' => 'sari', 'saadi' => 'sari', 'tshirt' => 't-shirt', 'notebook' => 'note book', 'notebooks' => 'note book', 'dikhao' => 'show', 'batao' => 'show',
        'compare' => 'show', 'comparison' => 'show', 'versus' => 'and', 'vs' => 'and', 'donations' => 'donated', 'donation' => 'donated', 'dispatched' => 'sent', 'purchase' => 'purchased', 'purchases' => 'purchased',
    ];

    private const VERBS = ['give|gave|giving|get|got|donate|distribute|distribution' => 'given', 'send|sending|dispatch' => 'sent', 'receive|receiving|came|come|arrived' => 'received', 'buy|buying|purchase' => 'bought', 'supplied' => 'supplier', 'towns|cities|villages|locations?|town|city|village' => 'places'];

    private const ROMAN = '/\b(sabse|zyada|jyada|jada|aur|kis|kya|ko|ki|ka|ke|mein|gaya|gayi|gaye|mila|mili|mile|chahiye|kab|kuch|liye|wala|wale|konsa|konsi|kaunsa|kaunsi|kitna|kitni|kitne|bheja|bheji|bheje|diya|diye|aaya|aayi|pichle|pichhle|kaise|kahan|kaha|kisko|kisne|kaun|batao|dikhao|bacha|bachi|bache|hai|hain|mahine|saal)\b/';

    public function __construct(private User $user, private Tools $tools)
    {
    }

    /** The language to answer in: that of the question. */
    public static function language(string $q): ?string
    {
        return preg_match('/\p{Devanagari}/u', $q) || preg_match(self::ROMAN, mb_strtolower($q)) ? 'hi' : (preg_match('/[a-z]{3}/i', $q) ? 'en' : null);
    }

    /**
     * @param ?array $before what the last answer of this kind was made from: [tool, arguments]
     * @return array{say: string, used: array<int, array{0: string, 1: array, 2: array}>}
     */
    public function answer(string $question, ?array $before = null): array
    {
        $raw = trim(mb_strtolower($question));
        $q = ' '.preg_replace('/[?!।,;:]+/u', ' ', $raw).' ';
        foreach (self::SAME as $a => $b) {
            $q = preg_replace('/(?<= )'.preg_quote($a, '/').'(?= )/u', $b, $q);
        }
        $q = preg_replace('/\s+/u', ' ', $q);
        $has = fn (string $re) => (bool) preg_match('/(?<![\p{L}\p{M}])(?:'.$re.')(?![\p{L}\p{M}])/u', $q);
        $use = function (string $tool, array $args) {
            $r = $this->tools->run($tool, $args);

            return ['say' => $r['say'], 'used' => [[$tool, $args, $r]]];
        };

        if (preg_match('/^\W*(hi|hello|hey|namaste|namaskar|नमस्ते|नमस्कार|good (morning|evening|afternoon))\W*$/u', $raw) || $has('what can you do|who are you|help me|क्या कर सकते|कौन हो|kya kar sakte')) {
            return ['say' => $this->intro(), 'used' => []];
        }
        if (preg_match('/^\W*(thanks?|thank you|ok|okay|good|great|dhanyavad|shukriya|धन्यवाद|शुक्रिया|ठीक है)\W*$/u', $raw)) {
            return ['say' => __('Happy to help. Ask me anything else about the register.'), 'used' => []];
        }
        // A VR number or a gate pass means one entry.
        if (preg_match('/\b([a-z]{1,4}\d{3,4}\s?-\s?\d+)\b/i', $raw, $m) && Vouchers::pattern($m[1])) {
            return $use('entries', ['search' => $m[1]]);
        }
        if (preg_match('/(?:gate ?pass|गेट पास)\D{0,12}(\d{1,8})\b/u', $q, $m)) {
            return $use('entries', ['gate_pass' => (int) $m[1], 'kind' => 'out']);
        }
        if ($has('how (?:do|can|to|should)(?: i| we)?|how to|kaise|कैसे|steps? to|where (?:do|can) i')) {
            return $use('guide', ['question' => $question]);
        }
        if ($has('add|delete|remove|cancel|change|correct|edit|जोड़ो|हटाओ|बदलो') && preg_match('/^\W*(please )?(add|delete|remove|cancel|change|correct|edit)/', $raw)) {
            $r = $use('guide', ['question' => preg_match('/^\W*(please )?add/', $raw) ? $question : 'mistake correct cancel entry']);
            $r['say'] = __('I can only read the register, not change it. This is how you do it yourself:')."\n".$r['say'];

            return $r;
        }
        $names = $this->items($q);
        if ($has('forecast|predict\w*|estimate|run(?:s|ning)? out|reorder|need to (?:buy|order)|should (?:we|i) (?:buy|order)|what to (?:buy|order)|next (?:month|months|year)|will (?:we )?need|last(?:s)? until|khatam|kharidna|अनुमान|खत्म|ख़त्म|खरीदना|अगले महीने|कब तक')) {
            return $use('outlook', $names ? ['items' => $names] : []);
        }
        $moved = $has('sent|given|received|distributed|donated|bought|issued|purchased|returned|भेजा|भेजी|भेजे|दिया|दिए|आया|आई|आए|बांटा|बाँटा');
        if ($has('stock|in store|available|left|remaining|inventory|स्टॉक|बचा|बची|बचे|उपलब्ध') && ! $moved) {
            $low = $has('low|empty|below|zero|out of stock|finished|less|कम|खाली');
            $day = preg_match('/(\d{1,2})[-\/.](\d{1,2})[-\/.](20\d\d)/', $raw, $m) ? sprintf('%d-%02d-%02d', $m[3], $m[2], $m[1]) : (preg_match('/(20\d\d-\d\d-\d\d)/', $raw, $m) ? $m[1] : null);

            return $use('stock', array_filter(['items' => $names, 'only_low' => $low, 'date' => $day]));
        }
        if ($has('direct donated|directly|direct|सीधे|सीधा')) {
            return $use('entries', ['kind' => 'direct']);
        }
        if (preg_match('/(?<!\p{L})(last|latest|recent|newest|aakhri|आखिरी|आख़िरी|हाल)(?: (\d{1,2}))?(?! (?:year|month|months|\d{1,2} (?:months?|years?)))(?!\p{L})/u', $q, $m) && ! $has('last (?:year|month)|last \d+ (?:months?|years?)')) {
            $rest = trim(preg_replace('/(?<!\p{L})(show|me|the|last|latest|recent|newest|entry|entries|donated|sent|given|received|goods|what|when|was|is|were|did|we|to|of|from|in|at|give|send|get|got|gate|pass|passes|our|do|go|and|\d{1,2}|aakhri|आखिरी|आख़िरी|हाल|की|का|के|को|में|से|एंट्री|कब|भेजा|दिया|आया|दान|माल)(?!\p{L})/u', ' ', $q));

            return $use('entries', ['search' => preg_replace('/\s+/', ' ', $rest), 'kind' => $has('received|bought|purchased|आया|खरीदा') ? 'in' : ($has('sent|given|donated|distributed|भेजा|दिया|दान') ? 'out' : 'both'), 'limit' => (int) ($m[2] ?? 0) ?: 5]);
        }
        if ($has('price|prices|rate|rates|कीमत|दाम|भाव') && ! $moved) {
            return $use('names', ['list' => 'items', 'search' => $names[0] ?? '']);
        }
        $lists = ['items' => 'items|goods|सामान', 'departments' => 'departments?|विभाग', 'categories' => 'categor(?:y|ies)|श्रेणी|श्रेणियां', 'places' => 'places|destinations|जगह|जगहें', 'suppliers' => 'suppliers|part(?:y|ies)|पार्टी', 'people' => 'people|persons|लोग', 'vehicles' => 'vehicles|गाड़ी|वाहन', 'drivers' => 'drivers|ड्राइवर'];
        if (! $moved && $has('list|names?|how many (?:'.implode('|', $lists).')|which departments|all (?:'.implode('|', $lists).')|सूची|नाम')) {
            foreach ($lists as $l => $re) {
                if ($has($re)) {
                    return $use('names', ['list' => $l]);
                }
            }
        }
        if ($has('summary|summarise|summarize|overview|analysis|analyse|analyze|insights?|findings|performance|how are we doing|highlights|सारांश|विश्लेषण|कैसा चल')) {
            return $use('overview', preg_match('/20\d\d-\d\d/', $q, $m) ? ['year' => $m[0]] : ($has('last year') ? ['year' => (now()->subMonths(3)->year - 1).''] : []));
        }

        return $this->report($q, $question, $before);
    }

    private function report(string $q, string $question, ?array $before): array
    {
        if (! $this->user->allows('reports.view')) {
            return ['say' => __('I can tell you about the stock, your own entries and how to use this software.')."\n".$this->intro(), 'used' => []];
        }
        // Other forms of the words the question reader knows
        foreach (self::VERBS as $re => $w) {
            $q = preg_replace('/(?<= )(?:'.$re.')(?= )/u', $w, $q);
        }
        $asked = $q;
        $q = preg_replace('/ (?:please|tell|about|trends?|details?|can you|could you|what about|how about|exactly|so far)(?= )/', '', $q);
        $q = preg_replace('/ which (\d{1,3}) /', ' top $1 ', $q);
        // "Who received the most?" asks for goods given, not for goods that came into the store.
        if (preg_match('/ (who|whom|where|which (?:place|places|person|people)|top \d+ places) /', $q) && ! preg_match('/ (supplier|suppliers|party|parties|from) /', $q)) {
            $q = str_replace(' received ', ' sent ', $q);
        }
        if (preg_match('/ top /', $q)) {
            $q = str_replace([' most ', ' largest ', ' highest '], ' ', $q);
        }
        ['config' => $c, 'left' => $left, 'told' => $told] = (new Ask($this->user))->read($q);
        // A question word alone ("what is ...") says nothing about the register.
        $known = $told['names'] || $told['time'] || $told['measures'] || ($told['by'] && $left === '');
        // "And coat?" or "last year?" goes on with the question before.
        $said = count(array_filter([$told['names'], $told['time'], $told['measures'], $told['by']]));
        $more = preg_match('/^ (and|also|only|what about|how about|same|but|और|सिर्फ|बस) /u', $asked) || ($said === 1 && count(explode(' ', trim($asked))) <= 3);
        if ($before && $more && $known) {
            [$tool, $args] = $before;
            if ($tool === 'stock' && $told['names'] && ! $told['time'] && ! $told['measures'] && ($i = $this->items($q))) {
                $r = $this->tools->run('stock', ['items' => $i] + $args);

                return ['say' => $r['say'], 'used' => [['stock', ['items' => $i] + $args, $r]]];
            }
            if ($tool === 'config') {
                $new = $args;
                // Other goods take the place of the goods before, whichever list they are from.
                array_intersect($told['names'], ['items', 'categories', 'departments']) && $new = ['items' => [], 'categories' => [], 'departments' => []] + $new;
                foreach ($told['names'] as $f) {
                    $new[$f] = $c[$f];
                }
                $told['time'] && [$new['from'], $new['to']] = [$c['from'], $c['to']];
                $told['measures'] && $new['measures'] = $c['measures'];
                $told['by'] && [$new['rows'], $new['col']] = [$c['rows'], $c['col'] ?? null];
                $c = $new;
            }
        }
        // More than half of the words unknown: better to say so than to answer another question.
        $lost = $left === '' ? 0 : count(preg_split('/\s+/u', $left));
        if (! $known || $lost > 3) {
            $g = $this->tools->run('guide', ['question' => $question]);
            $say = __('I did not understand this question.').' '.__('Try it with the name of an item, a place or a year.');

            return empty($g['none']) && $lost > 1 ? ['say' => $say."\n".__('Perhaps this helps:')."\n".$g['say'], 'used' => [['guide', [], $g]]] : ['say' => $say."\n".$this->intro(), 'used' => []];
        }
        $r = $this->tools->fromConfig($c);
        if ($left !== '') {
            $r['say'] .= "\n".__('I did not understand: :words. The figures do not take it into account.', ['words' => '"'.$left.'"']);
        }

        return ['say' => $r['say'], 'used' => [['config', $c, $r]]];
    }

    /** @return string[] items named in the question */
    private function items(string $q): array
    {
        $q = Search::fold($q);
        $all = Item::with('category', 'departments')->visibleTo($this->user)->get();
        $hit = fn (string $n) => $n !== '' && preg_match('/(?<![\p{L}\p{M}])'.preg_quote($n, '/').'s?(?![\p{L}\p{M}])/u', $q);
        $full = $all->filter(fn ($i) => $hit(Search::fold((string) $i->name_en)) || $hit(Search::fold((string) $i->name_hi)));
        if ($full->isNotEmpty()) {
            return $full->pluck('name_en')->all();
        }
        // "blankets" or "bags", or the name of a category such as "kambal"
        $words = array_filter(preg_split('/[^\p{L}\p{M}\p{N}]+/u', $q), fn ($w) => mb_strlen($w) >= 3);
        $stem = array_map(fn ($w) => preg_replace('/s$/', '', $w), $words);
        $part = $all->filter(fn ($i) => array_intersect($stem, array_map(fn ($w) => preg_replace('/s$/', '', $w), preg_split('/[^\p{L}\p{M}\p{N}]+/u', Search::fold($i->name_en.' '.$i->name_hi)))));
        $part = $part->isNotEmpty() ? $part : $all->filter(fn ($i) => array_filter([$i->category->name_en, $i->category->name_hi], fn ($n) => $hit(Search::fold((string) $n))));

        return $part->count() < $all->count() ? $part->pluck('name_en')->all() : [];
    }

    private function intro(): string
    {
        return __('Ask me about the register, in English or Hindi. For example:')."\n".implode("\n", array_map(fn ($e) => '- '.$e, self::examples($this->user)));
    }

    /** @return string[] questions this user can ask */
    public static function examples(User $u, bool $python = false): array
    {
        // What only the Python assistant can work out
        $ahead = $python && $u->allows('reports.view') && $u->allows('stock.view') ? [__('What should we buy now?'), __('Is our stock enough for next month?'), __('What will probably be given in the next 3 months?'), __('Budget for next year')] : [];

        return array_slice(array_filter([
            ...$ahead,
            $u->allows('stock.view') ? __('How many saris are in stock?') : null,
            $u->allows('reports.view') ? __('Which 10 places got the most this year?') : null,
            $u->allows('reports.view') ? __('Which goods will run out soon?') : null,
            $u->allows('reports.view') ? __('Compare gents woolen and ladies woolen by year') : null,
            __('Show the last 5 donations'),
            $u->allows('reports.view') ? __('Give me a summary of this year') : null,
            __('How do I correct a wrong entry?'),
        ]), 0, $ahead ? 9 : 6);
    }
}
