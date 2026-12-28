<?php

namespace App\Services\Import;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlsDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads the "FREE CLOTH DISTRIBUTION GIFT DETAILS" workbook, tab by tab.
 * Returns plain rows: ['sheet','row','kind','payload','level','problem','include'].
 */
class WorkbookReader
{
    private const LEVELS = ['ok' => 0, 'fixed' => 1, 'check' => 2, 'error' => 3];

    private Spreadsheet $book;

    private array $out = [];

    public function __construct(private DateFixer $dates)
    {
    }

    public static function recognises(Spreadsheet $book): bool
    {
        return $book->sheetNameExists('plain clothes') && $book->sheetNameExists('woolen clothes') && $book->sheetNameExists('SUMMARY');
    }

    public function read(Spreadsheet $book, string $today): array
    {
        $this->book = $book;
        $this->out = [];

        $plain = ['pant_shirt', 'ladies_suit', 'sari', 'children_cloth', 'sanitary_napkin'];
        $wool = ['gents_woolen', 'ladies_woolen', 'shawl', 'coat', 'children_woolen'];
        $this->clothes('plain clothes', 1, $plain, 8, $today);
        $this->clothes('woolen clothes', 1, $wool, 7, $today);
        $this->blankets($today);
        $this->register('ANAND NOTE BOOK ITEMS', 3, 999, 2, 'note_book', $today);
        $this->register('ANAND NOTE BOOK ITEMS', 3, 999, 10, 'note_book', $today);
        $this->register('ANAND TEE SHIRT', 3, 999, 2, 't_shirt', $today);
        $this->register('anand bag', 4, 37, 2, 'bag_425', $today);
        $this->register('anand bag', 41, 134, 2, 'bag_200_anurag', $today);
        $this->register('anand bag', 138, 999, 2, 'bag_200_trust', $today);
        $this->gangaJal($today);
        $this->tiles($today);
        $this->medical($today);
        $this->summary();

        return $this->out;
    }

    private function sheet(string $name): ?Worksheet
    {
        return $this->book->sheetNameExists($name) ? $this->book->getSheetByName($name) : null;
    }

    private function text(Worksheet $s, int $c, int $r): string
    {
        $v = $s->getCell([$c, $r])->getValue();
        if (is_string($v) && str_starts_with($v, '=')) {
            return '';
        }

        return trim(preg_replace('/\s+/u', ' ', (string) $v));
    }

    /** Typed numbers only. Formulas are totals, so they are ignored. */
    private function number(Worksheet $s, int $c, int $r): float
    {
        $v = $s->getCell([$c, $r])->getValue();
        $v = is_string($v) ? str_replace([',', ' '], '', $v) : $v;

        return is_numeric($v) ? (float) $v : 0.0;
    }

    private function isTextNumber(Worksheet $s, int $c, int $r): bool
    {
        return is_string($s->getCell([$c, $r])->getValue());
    }

    /** @return array{0: string, 1: mixed} */
    private function dateCell(Worksheet $s, int $c, int $r): array
    {
        $cell = $s->getCell([$c, $r]);
        $v = $cell->getValue();
        if ($v === null || trim((string) $v) === '') {
            return ['blank', null];
        }
        if (is_numeric($v) && XlsDate::isDateTime($cell)) {
            return ['real', XlsDate::excelToDateTimeObject($v)->format('Y-m-d')];
        }

        return ['text', (string) $v];
    }

    private function add(string $sheet, int $row, string $kind, array $payload, array $problems = [], bool $include = true): void
    {
        $level = 'ok';
        foreach ($problems as [$l]) {
            $level = self::LEVELS[$l] > self::LEVELS[$level] ? $l : $level;
        }
        $this->out[] = [
            'sheet' => $sheet, 'row' => $row, 'kind' => $kind, 'payload' => $payload, 'level' => $level,
            'problem' => array_values(array_filter(array_column($problems, 1))), 'include' => $include && $level !== 'error',
        ];
    }

    private function clothes(string $sheet, int $in, array $codes, int $out, string $today): void
    {
        if (! $s = $this->sheet($sheet)) {
            return;
        }
        foreach ([['receipt', $in], ['issue', $out]] as [$kind, $c]) {
            $rows = $cells = [];
            for ($r = 3; $r <= $s->getHighestDataRow(); $r++) {
                $cell = $this->dateCell($s, $c, $r);
                if ($cell[0] === 'blank' || ! preg_match('/\d/', (string) $cell[1])) {
                    continue; // separators, totals and balances have no date
                }
                $lines = [];
                foreach ($codes as $i => $code) {
                    if (($q = $this->number($s, $c + 1 + $i, $r)) > 0) {
                        $lines[$code] = $q;
                    }
                }
                if ($lines) {
                    $rows[$r] = $lines;
                    $cells[$r] = $cell;
                }
            }
            foreach ($this->dates->fix($cells, $today) as $r => $d) {
                $p = ['date' => $d['date'], 'lines' => $rows[$r]];
                $p += $kind === 'issue' ? ['destination' => 'Sansadiya Karyalay'] : ['type' => 'purchase'];
                $this->add($sheet, $r, $kind, $p, [[$d['level'], $d['note']]]);
            }
        }
    }

    private function blankets(string $today): void
    {
        $name = $this->sheet('mukesh kambal- OK') ? 'mukesh kambal- OK' : 'kambal';
        if (! $s = $this->sheet($name)) {
            return;
        }
        $in = $out = [];
        $inDates = $outDates = [];
        for ($r = 3; $r <= $s->getHighestDataRow(); $r++) {
            $lines = array_filter(['blanket_plain' => $this->number($s, 3, $r), 'blanket_printed' => $this->number($s, 4, $r)]);
            $cell = $this->dateCell($s, 1, $r);
            if ($lines && $cell[0] !== 'blank' && preg_match('/\d/', (string) $cell[1])) {
                $inv = $this->text($s, 2, $r);
                $opening = stripos($inv, 'balance') !== false;
                $in[$r] = ['lines' => $lines, 'type' => $opening ? 'opening' : 'purchase', 'invoice' => $opening ? null : $inv,
                    'supplier' => $opening ? null : (isset($lines['blanket_printed']) ? 'Savita Ji' : 'Panipat blanket supplier')];
                $inDates[$r] = $cell;
            }
            $lines = array_filter(['blanket_plain' => $this->number($s, 7, $r), 'blanket_printed' => $this->number($s, 8, $r)]);
            $cell = $this->dateCell($s, 6, $r);
            if ($lines && $cell[0] !== 'blank') {
                $who = $this->text($s, 10, $r);
                $out[$r] = ['lines' => $lines, 'gate_pass' => (int) $this->number($s, 9, $r) ?: null, 'remark' => $who,
                    'destination' => preg_match('/lalitpur/i', $who) ? 'Lalitpur' : 'Sansadiya Karyalay', 'person' => Names::person($who)];
                $outDates[$r] = $cell;
            }
        }
        // Stock is listed in the order it was booked in, not by date, so these are read one by one.
        foreach ($in as $r => $p) {
            $d = $this->dates->fix([$r => $inDates[$r]], $today)[$r];
            $this->add($name, $r, 'receipt', $p + ['date' => $d['date']], [[$d['level'], $d['note']]]);
        }
        foreach ($this->dates->fix($outDates, $today) as $r => $d) {
            $this->add($name, $r, 'issue', $out[$r] + ['date' => $d['date']], [[$d['level'], $d['note']]]);
        }
    }

    /** One-item register: date received, received, date issued, issued, balance, remark. */
    private function register(string $sheet, int $from, int $to, int $c, string $code, string $today): void
    {
        if (! $s = $this->sheet($sheet)) {
            return;
        }
        $rows = $cells = [];
        $to = min($to, $s->getHighestDataRow());
        for ($r = $from; $r <= $to; $r++) {
            $inDate = $this->dateCell($s, $c, $r);
            $outDate = $this->dateCell($s, $c + 2, $r);
            $serial = $this->text($s, $c - 1, $r);
            if (stripos($serial, 'total') !== false || preg_match('/^20\d\d/', $serial)) {
                continue;
            }
            $remark = $this->text($s, $c + 5, $r);
            foreach ([['receipt', $c + 1, $inDate, $outDate], ['issue', $c + 3, $outDate, $inDate]] as [$kind, $qc, $date, $other]) {
                $q = $this->number($s, $qc, $r);
                if ($q <= 0) {
                    continue;
                }
                $p = ['lines' => [$code => $q], 'remark' => $remark];
                $problems = [];
                if ($this->isTextNumber($s, $qc, $r)) {
                    $problems[] = ['fixed', ['Quantity was stored as text.', []]];
                }
                if ($kind === 'issue') {
                    $p += ['destination' => Names::place($remark), 'person' => Names::person($remark)];
                } elseif (preg_match('/return|va(ps|psh)i/i', $remark)) {
                    $p += ['type' => 'return', 'destination' => Names::place($remark)];
                } else {
                    $p += ['type' => 'purchase'];
                }
                $key = "$r-$kind";
                $rows[$key] = [$r, $kind, $p, $problems];
                $cells[$key] = $date[0] === 'blank' ? $other : $date;
            }
        }
        foreach ($this->dates->fix($cells, $today) as $key => $d) {
            [$r, $kind, $p, $problems] = $rows[$key];
            $problems[] = [$d['level'], $d['note']];
            $this->add($sheet, $r, $kind, $p + ['date' => $d['date']], $problems);
        }
    }

    private function gangaJal(string $today): void
    {
        if (! $s = $this->sheet('GANGA JAL')) {
            return;
        }
        $rows = $cells = [];
        for ($r = 3; $r <= $s->getHighestDataRow(); $r++) {
            $cell = $this->dateCell($s, 1, $r);
            $cartons = $this->number($s, 2, $r);
            if ($cartons > 0 && $cell[0] !== 'blank' && preg_match('/\d/', (string) $cell[1])) {
                $rows[$r] = [$cartons, $this->text($s, 4, $r)];
                $cells[$r] = $cell;
            }
        }
        foreach ($this->dates->fix($cells, $today) as $r => $d) {
            [$cartons, $remark] = $rows[$r];
            $pieces = round($cartons * 60);
            $problems = [[$d['level'], $d['note']]];
            if (preg_match('/actual\D*([\d,]+)/i', $remark, $m)) {
                $actual = (float) str_replace(',', '', $m[1]);
                $problems[] = ['check', ['Cartons give :cartons pieces, but the remark says :actual. The remark is used.', ['cartons' => $pieces, 'actual' => $actual]]];
                $pieces = $actual;
            }
            $this->add('GANGA JAL', $r, 'issue', ['date' => $d['date'], 'lines' => ['ganga_jal' => $pieces], 'cartons' => ['ganga_jal' => $cartons],
                'destination' => Names::place($remark), 'person' => Names::person($remark), 'remark' => $remark], $problems);
        }
    }

    private function tiles(string $today): void
    {
        if (! $s = $this->sheet('TILES DETAIL')) {
            return;
        }
        $rows = $cells = $undated = [];
        for ($r = 4; $r <= $s->getHighestDataRow(); $r++) {
            $lines = array_filter(['tiles' => $this->number($s, 2, $r), 'granite' => $this->number($s, 3, $r)]);
            if (! $lines) {
                continue;
            }
            $cell = $this->dateCell($s, 1, $r);
            if ($cell[0] === 'blank') {
                $undated[$r] = $lines;
            } else {
                $rows[$r] = $lines;
                $cells[$r] = $cell;
            }
        }
        $last = null;
        $seen = [];
        foreach ($this->dates->fix($cells, $today) as $r => $d) {
            $remark = $this->text($s, 4, $r);
            $this->add('TILES DETAIL', $r, 'issue', ['date' => $last = $d['date'], 'lines' => $rows[$r], 'destination' => $this->tilePlace($remark), 'person' => Names::person($remark), 'remark' => $remark], [[$d['level'], $d['note']]]);
            $seen[] = $rows[$r];
        }
        foreach ($undated as $r => $lines) {
            $remark = $this->text($s, 4, $r);
            $repeat = in_array($lines, $seen, true);
            $this->add('TILES DETAIL', $r, 'issue', ['date' => $last, 'lines' => $lines, 'destination' => $this->tilePlace($remark), 'person' => Names::person($remark), 'remark' => $remark],
                [['check', $repeat ? ['This looks like a repeat of an entry above, so it is left out.', []] : ['Date is missing. The date of the entry above is used.', []]]], ! $repeat);
        }
    }

    private function tilePlace(string $remark): string
    {
        return match (true) {
            stripos($remark, 'hanuman') !== false => 'Panchmukhi Hanuman Temple, Sayawali',
            stripos($remark, 'ravidas') !== false => 'Ravidas Dharmshala, Nainagarh, Jhansi',
            stripos($remark, 'mahroni') !== false => 'Mahroni',
            default => Names::place($remark),
        };
    }

    private function medical(string $today): void
    {
        $sheet = 'mukesh  items';
        if (! $s = $this->sheet($sheet)) {
            return;
        }
        $opening = array_filter(['mask' => $this->number($s, 4, 5), 'oximeter' => $this->number($s, 5, 5), 'bpep' => $this->number($s, 6, 5)]);
        $rows = $cells = [];
        for ($r = 6; $r <= $s->getHighestDataRow(); $r++) {
            $cell = $this->dateCell($s, 1, $r);
            $cartons = $this->number($s, 3, $r);
            $lines = array_filter(['ayush_kwath' => round($cartons * 24), 'mask' => $this->number($s, 4, $r), 'oximeter' => $this->number($s, 5, $r), 'bpep' => $this->number($s, 6, $r)]);
            if ($lines && $cell[0] !== 'blank' && preg_match('/\d/', (string) $cell[1])) {
                $rows[$r] = [$lines, $cartons];
                $cells[$r] = $cell;
            }
        }
        $dates = $this->dates->fix($cells, $today);
        $first = min(array_filter(array_column($dates, 'date')) ?: [$today]);
        $this->add($sheet, 5, 'receipt', ['date' => $first, 'type' => 'opening', 'lines' => $opening]);
        foreach ($dates as $r => $d) {
            [$lines, $cartons] = $rows[$r];
            $by = $this->text($s, 8, $r);
            $p = ['date' => $d['date'], 'lines' => $lines, 'destination' => Names::placeColumn($this->text($s, 2, $r)), 'person' => Names::person($by), 'remark' => $by];
            if ($cartons > 0) {
                $p['cartons'] = ['ayush_kwath' => $cartons];
            }
            $this->add($sheet, $r, 'issue', $p, [[$d['level'], $d['note']]]);
        }
    }

    /** SUMMARY gives the rates. Its quantities are kept only to compare with the imported entries. */
    private function summary(): void
    {
        $s = $this->sheet('SUMMARY');
        $codes = [3 => 'dental_chair', 4 => 'ganga_jal', 5 => 'note_book', 6 => 't_shirt', 7 => 'blanket_plain', 8 => 'blanket_printed', 9 => 'tiles', 10 => 'granite',
            12 => 'bag_425', 13 => 'bag_200_anurag', 14 => 'bag_200_trust', 19 => 'pant_shirt', 20 => 'ladies_suit', 21 => 'sari', 22 => 'children_cloth',
            24 => 'gents_woolen', 25 => 'ladies_woolen', 26 => 'shawl', 27 => 'coat', 28 => 'children_woolen'];
        foreach ($codes as $r => $code) {
            $qty = [];
            foreach ([4 => '2023-24', 6 => '2024-25', 8 => '2025-26', 10 => '2026-27'] as $c => $fy) {
                $qty[$fy] = $this->number($s, $c, $r);
            }
            $this->add('SUMMARY', $r, 'rate', ['code' => $code, 'rate' => $this->number($s, 3, $r), 'summary' => $qty]);
        }
    }
}
