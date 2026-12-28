<?php

namespace App\Services\Import;

/** Finds places and people inside the free-text remarks of the old workbook. */
class Names
{
    /** Towns and named places are tried first; the offices are the fallback. [pattern, English, Hindi, type] */
    private const PLACES = [
        ['lalit?t?pu[rt]|lalipur', 'Lalitpur', 'ललितपुर', 'town'],
        ['mauranipur', 'Mauranipur', 'मऊरानीपुर', 'town'],
        ['babina', 'Babina', 'बबीना', 'town'],
        ['chirgao?n?|chirgao', 'Chirgaon', 'चिरगांव', 'town'],
        ['man?galam|manglam', 'Manglam', 'मंगलम', 'office'],
        ['te?h?a?h?roli', 'Tehroli', 'टहरौली', 'town'],
        ['talb[eh]+t', 'Talbehat', 'तालबेहट', 'town'],
        ['barua ?sagar', 'Baruasagar', 'बरुआसागर', 'town'],
        ['ba[dr]a ?gao?n?', 'Baragaon', 'बड़ागांव', 'town'],
        ['bangra', 'Bangra', 'बंगरा', 'town'],
        ['\branipur', 'Ranipur', 'रानीपुर', 'town'],
        ['is[ah]+gad|isagarh', 'Isagarh', 'ईसागढ़', 'town'],
        ['mandavra', 'Madawara', 'मड़ावरा', 'town'],
        ['bijoli', 'Bijoli', 'बिजौली', 'town'],
        ['virdha', 'Birdha', 'बिरधा', 'town'],
        ['gusianpura', 'Gusainpura', 'गुसाईंपुरा', 'town'],
        ['trust temples?', 'Trust temples', 'ट्रस्ट मंदिर', 'temple'],
        ['stadium', 'Stadium', 'स्टेडियम', 'other'],
        ['delhi', 'Delhi office', 'दिल्ली कार्यालय', 'office'],
        ['factory', 'Baidyanath Factory', 'बैद्यनाथ फैक्टरी', 'office'],
        ['jhansi trust', 'Jhansi Trust Office', 'झांसी ट्रस्ट कार्यालय', 'office'],
    ];

    private const OFFICE = ['san[sc]?s?ad', 'Sansadiya Karyalay', 'सांसदीय कार्यालय', 'office'];

    private const JHANSI = ['jhansi', 'Jhansi', 'झांसी', 'town'];

    private const UNKNOWN = ['', 'Not recorded', 'दर्ज नहीं', 'other'];

    /** [pattern, spelling as written, correct name, Hindi] */
    private const PEOPLE = [
        ['manish\s+dikhit', 'Manish Dikhit', 'Manish Dixit', 'मनीष दीक्षित'],
        ['manish(\s+ji)?(\s+dixit)?', 'Manish Dixit', 'Manish Dixit', 'मनीष दीक्षित'],
        ['rakesh\s+bhodoriya', 'Rakesh Bhodoriya', 'Rakesh Bhadoriya', 'राकेश भदौरिया'],
        ['badhoriya', 'Rakesh Badhoriya', 'Rakesh Bhadoriya', 'राकेश भदौरिया'],
        ['rakesh|bhadoriya', 'Rakesh Bhadoriya', 'Rakesh Bhadoriya', 'राकेश भदौरिया'],
        ['birendra', 'Birendra Divedi', 'Virendra Divedi', 'वीरेंद्र द्विवेदी'],
        ['virendra', 'Virendra Divedi', 'Virendra Divedi', 'वीरेंद्र द्विवेदी'],
        ['atul\s+agr?a[gr]?r?wal|atul', 'Atul Agrawal', 'Atul Agrawal', 'अतुल अग्रवाल'],
        ['devendra', 'Devendra Gupta', 'Devendra Gupta', 'देवेंद्र गुप्ता'],
        ['poonam', 'Poonam Sharma', 'Poonam Sharma', 'पूनम शर्मा'],
        ['neelash', 'Neelash Sharma', 'Neelash Sharma', 'नीलेश शर्मा'],
        ['ravi\s?kant', 'Ravikant Mishra', 'Ravikant Mishra', 'रविकांत मिश्रा'],
        ['ashlesh', 'Ashlesh Pandaya', 'Ashlesh Pandaya', 'अश्लेष पांड्या'],
        ['vivek', 'Vivek Gupta', 'Vivek Gupta', 'विवेक गुप्ता'],
        ['ramesh', 'Ramesh Savita', 'Ramesh Savita', 'रमेश सविता'],
        ['vinod', 'Vinod Kushwaha', 'Vinod Kushwaha', 'विनोद कुशवाहा'],
        ['mithlesh', 'Mithlesh Trivedi', 'Mithlesh Trivedi', 'मिथलेश त्रिवेदी'],
        ['varshney', 'Varshney', 'Varshney', 'वार्ष्णेय'],
        ['dharam', 'Dharam Kishore', 'Dharam Kishore', 'धरम किशोर'],
        ['tiwari', 'Tiwari', 'Tiwari', 'तिवारी'],
        ['chaturvedi', 'J.K. Chaturvedi', 'J.K. Chaturvedi', 'जे.के. चतुर्वेदी'],
        ['anurag', 'Anurag Sharma', 'Anurag Sharma', 'अनुराग शर्मा'],
    ];

    public static function place(?string $text): string
    {
        $best = self::earliest(self::PLACES, (string) $text);
        foreach ([self::OFFICE, self::JHANSI] as $p) {
            $best ??= preg_match("/$p[0]/i", (string) $text) ? $p : null;
        }

        return ($best ?? self::UNKNOWN)[1];
    }

    /** For a column that holds only the place name: keep unknown names as they are written. */
    public static function placeColumn(string $text): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text));
        foreach ([...self::PLACES, self::OFFICE] as $p) {
            if (preg_match("/^($p[0])\w*( ka?ra?ya?lay\w*| karalay)?$/i", $text)) {
                return $p[1];
            }
        }
        if (preg_match('/^sansadiya\s+karalay/i', $text)) {
            return self::OFFICE[1];
        }

        return mb_convert_case($text, MB_CASE_TITLE);
    }

    /** @return array{raw: string, name: string}|null */
    public static function person(?string $text): ?array
    {
        $p = self::earliest(self::PEOPLE, (string) $text);

        return $p ? ['raw' => $p[1], 'name' => $p[2]] : null;
    }

    public static function placeInfo(string $name): array
    {
        foreach ([...self::PLACES, self::OFFICE, self::JHANSI, self::UNKNOWN] as $p) {
            if ($p[1] === $name) {
                return ['name_hi' => $p[2], 'type' => $p[3]];
            }
        }

        return ['name_hi' => null, 'type' => 'other'];
    }

    public static function personHindi(string $name): ?string
    {
        foreach (self::PEOPLE as $p) {
            if ($p[1] === $name) {
                return $p[1] === $p[2] ? $p[3] : null;
            }
        }

        return null;
    }

    private static function earliest(array $list, string $text): ?array
    {
        $best = null;
        $at = PHP_INT_MAX;
        foreach ($list as $p) {
            if (preg_match("/$p[0]/iu", $text, $m, PREG_OFFSET_CAPTURE) && $m[0][1] < $at) {
                [$best, $at] = [$p, $m[0][1]];
            }
        }

        return $best;
    }
}
