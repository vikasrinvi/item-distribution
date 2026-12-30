<?php

namespace App\Services;

use App\Models\FinancialYear;
use App\Models\Issue;
use App\Models\Item;
use App\Models\Receipt;
use App\Models\StockCorrection;
use App\Models\User;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlsDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Writes the register back in the layout of "FREE CLOTH DISTRIBUTION GIFT DETAILS":
 * the same tabs, order, headings, columns, widths and colours, with working formulas for every total.
 */
class SheetExporter
{
    private const PLAIN = ['pant_shirt', 'ladies_suit', 'sari', 'children_cloth', 'sanitary_napkin'];

    private const WOOL = ['gents_woolen', 'ladies_woolen', 'shawl', 'coat', 'children_woolen'];

    private const BAG_AS = 'SHRI ANURAG SHARMA PHOTO PRINTED BAG MRP - Rs. ';

    private const BAG_TRUST = 'Pt. VISHWANATH SHARMA DHARMATH & SHRI ANURAG SHARMA PHOTO PRINTED BAG MRP - Rs. 200';

    private Spreadsheet $book;

    /** @var Collection<int, array> every movement: date, code, in, out, cartons, doc */
    private Collection $moves;

    private ?string $from = null;

    private ?string $to = null;

    /** Write VR numbers in notes on the date cells, so the layout stays the same. */
    private bool $vr = false;

    /** code => item */
    private Collection $items;

    public function build(?User $user, ?string $from = null, ?string $to = null, bool $vr = false): Spreadsheet
    {
        $ids = $user?->itemIds();
        $this->items = Item::with('category')->visibleTo($user)->get()->sortBy(fn ($i) => [$i->category->sort_order, $i->sort_order])->keyBy(fn ($i) => $i->code ?? 'new'.$i->id);
        [$this->from, $this->to, $this->vr] = [$from, $to, $vr];
        $this->load($ids);
        $this->book = new Spreadsheet();
        $this->book->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);
        $this->book->removeSheetByIndex(0);

        $this->clothes('plain clothes', 'Ready Stock for clothes for Distribution Purpose', self::PLAIN, ['Pant & Shirt', 'Ladies Suit', 'Sari', 'Children Clothes', 'Sanitary Napkin'], 8, 14);
        $this->clothes('woolen clothes', 'Ready Stock for Woolen clothes for Distribution Purpose', self::WOOL, ['Gents woolen', 'Ladies woolen ', 'Shawl', 'Coat', 'Children woolen'], 7, 12);
        $this->gangaJal();
        $this->noteBooks();
        $this->tiles();
        $s = $this->tab('ANAND TEE SHIRT', ['B' => 11, 'D' => 11, 'G' => 40]);
        $this->register($s, 't_shirt', 1, 1, 'DETAILS OF T SHIRT');
        $this->medical();
        $this->blankets('kambal');
        $s = $this->tab('anand bag', ['A' => 9, 'B' => 12, 'D' => 11, 'G' => 38]);
        $r = $this->register($s, 'bag_425', 1, 1, 'DETAILS OF BAG', self::BAG_AS.'425');
        $r = $this->register($s, 'bag_200_anurag', $r + 1, 1, 'DETAILS OF BAG', self::BAG_AS.'200');
        $this->register($s, 'bag_200_trust', $r + 1, 1, 'DETAILS OF BAG', self::BAG_TRUST);
        if (! $user || $user->allows('values.view')) {
            $this->summary();
        }
        $s = $this->tab('Sheet1', ['A' => 1.5, 'B' => 9, 'C' => 11, 'E' => 11, 'H' => 42]);
        $this->register($s, 'bag_200_anurag', 1, 2, 'DETAILS OF BAG', self::BAG_AS.'200');
        $s = $this->tab('Sheet2', ['A' => 1.7, 'B' => 9, 'C' => 11, 'D' => 11, 'E' => 11, 'G' => 11, 'H' => 36]);
        $this->register($s, 'bag_200_trust', 1, 2, 'DETAILS OF BAG', self::BAG_TRUST);
        $this->blankets('mukesh kambal- OK');
        $this->newItems();
        $this->book->setActiveSheetIndex(0);

        return $this->book;
    }

    private function load(?array $ids): void
    {
        $code = $this->items->mapWithKeys(fn ($i, $k) => [$i->id => $k]);
        $m = [];
        $add = function ($lines, array $base, string $side) use (&$m, $code) {
            $q = [];
            foreach ($lines as $l) {
                if (isset($code[$l->item_id])) {
                    // The same item may stand on two lines of one bill.
                    $k = $code[$l->item_id];
                    $old = $q[$k] ?? ['q' => 0, 'c' => 0];
                    $q[$k] = ['q' => round($old['q'] + $l->quantity, 2), 'c' => $old['c'] === null || $l->cartons === null ? null : $old['c'] + $l->cartons, 'v' => [...$old['v'] ?? [], $l->vr_no ?? null]];
                }
            }
            $q && $m[] = $base + ['side' => $side, 'lines' => $q];
        };
        foreach (Receipt::with('lines', 'supplier', 'destination')->where('status', 'posted')->get() as $r) {
            $add($r->lines, ['date' => $r->received_on->toDateString(), 'id' => $r->id, 'type' => $r->type, 'invoice' => $r->invoice_no, 'gate' => null, 'place' => $r->destination?->name_en,
                'remark' => trim($r->remark ?? ($r->type === 'return' ? 'Returned from '.$r->destination?->name_en : ($r->type === 'opening' ? 'Opening stock' : '')))], 'in');
        }
        foreach (Issue::with('lines', 'destination', 'requester', 'receiver')->where('status', 'approved')->get() as $i) {
            $who = $i->requester?->name_en ?? $i->receiver?->name_en;
            $add($i->lines, ['date' => $i->issued_on->toDateString(), 'id' => $i->id, 'type' => 'issue', 'invoice' => null, 'gate' => $i->gate_pass_no, 'place' => $i->destination->name_en,
                'who' => $who, 'remark' => trim((string) $i->remark) ?: trim($who.' '.$i->destination->name_en)], 'out');
        }
        foreach (StockCorrection::where('status', 'approved')->where('quantity', '!=', 0)->get() as $c) {
            $add([(object) ['vr_no' => $c->vr_no, 'item_id' => $c->item_id, 'quantity' => abs($c->quantity), 'cartons' => null]], ['date' => $c->corrected_on->toDateString(), 'id' => $c->id, 'type' => 'count', 'invoice' => null,
                'gate' => null, 'place' => null, 'remark' => 'Stock count: '.$c->reason], $c->quantity > 0 ? 'in' : 'out');
        }
        $m = $this->inPeriod($m);
        $this->moves = collect($m)->sortBy(fn ($x) => [$x['date'], $x['side'] === 'out', $x['id']])->values();
    }

    /** Keeps the chosen dates; what was in stock before them becomes one opening line. */
    private function inPeriod(array $m): array
    {
        if ($this->to) {
            $m = array_filter($m, fn ($x) => $x['date'] <= $this->to);
        }
        if (! $this->from) {
            return $m;
        }
        $open = [];
        foreach ($m as $k => $x) {
            if ($x['date'] >= $this->from) {
                continue;
            }
            foreach ($x['lines'] as $code => $l) {
                if ($this->items[$code]->is_stock_tracked) {
                    $open[$code] = round(($open[$code] ?? 0) + ($x['side'] === 'in' ? 1 : -1) * $l['q'], 2);
                }
            }
            unset($m[$k]);
        }
        foreach (array_filter($open) as $code => $q) {
            $lines[$code] = ['q' => $q, 'c' => null];
        }
        if (isset($lines)) {
            $m[] = ['date' => $this->from, 'id' => 0, 'type' => 'opening', 'invoice' => null, 'gate' => null, 'place' => null, 'remark' => 'Opening balance', 'side' => 'in', 'lines' => $lines];
        }

        return $m;
    }

    /** Movements that have at least one of the items. */
    private function of(array $codes, ?string $side = null): Collection
    {
        return $this->moves->filter(fn ($m) => (! $side || $m['side'] === $side) && array_intersect_key($m['lines'], array_flip($codes)))->values();
    }

    private function tab(string $name, array $widths): Worksheet
    {
        $s = new Worksheet($this->book, $name);
        $this->book->addSheet($s);
        foreach ($widths as $c => $w) {
            $s->getColumnDimension($c)->setWidth($w);
        }
        $s->getPageSetup()->setPaperSize(9)->setFitToWidth(1)->setFitToHeight(0);

        return $s;
    }

    private function put(Worksheet $s, int $c, int $r, $v, bool $bold = false): void
    {
        if ($v === null || $v === '') {
            return;
        }
        if (is_string($v) && ! str_starts_with($v, '=')) {
            $s->setCellValueExplicit([$c, $r], $v, DataType::TYPE_STRING);
        } else {
            $s->setCellValue([$c, $r], $v);
        }
        $bold && $s->getStyle([$c, $r])->getFont()->setBold(true);
    }

    /** Remarks typed by people are always text, even when they begin with "=". */
    private function say(Worksheet $s, int $c, int $r, ?string $v): void
    {
        $v !== null && $v !== '' && $s->setCellValueExplicit([$c, $r], $v, DataType::TYPE_STRING);
    }

    private function day(Worksheet $s, int $c, int $r, string $date, string $format = 'dd-mm-yyyy'): void
    {
        $s->setCellValue([$c, $r], XlsDate::PHPToExcel(new \DateTime($date)));
        $s->getStyle([$c, $r])->getNumberFormat()->setFormatCode($format);
    }

    private function number(Worksheet $s, int $c, int $r, array $m, array $codes): void
    {
        $n = array_filter(array_merge(...array_values(array_map(fn ($l) => $l['v'] ?? [], array_intersect_key($m['lines'], array_flip($codes)))) ?: [[]]));
        if (! $this->vr || ! $n) {
            return;
        }
        $text = $s->getComment([$c, $r])->getText();
        $text->createText(($text->getPlainText() === '' ? '' : "\n").implode(', ', $n));
    }

    private function box(Worksheet $s, string $range, bool $centre = true): void
    {
        $s->getStyle($range)->applyFromArray(['borders' => ['allBorders' => ['borderStyle' => 'thin']]] + ($centre ? ['alignment' => ['horizontal' => 'center', 'vertical' => 'center']] : []));
    }

    private function title(Worksheet $s, string $range, string $text, int $size): void
    {
        $s->mergeCells($range);
        $at = explode(':', $range)[0];
        $s->setCellValueExplicit($at, $text, DataType::TYPE_STRING);
        $s->getStyle($range)->applyFromArray(['font' => ['bold' => true, 'size' => $size], 'alignment' => ['horizontal' => 'center', 'vertical' => 'center', 'wrapText' => true]]);
    }

    private function heads(Worksheet $s, int $row, int $col, array $heads, ?int $height = 30): void
    {
        foreach ($heads as $i => $h) {
            $this->put($s, $col + $i, $row, $h, true);
        }
        $s->getStyle([$col, $row, $col + count($heads) - 1, $row])->getAlignment()->setWrapText(true)->setHorizontal('center')->setVertical('center');
        $height && $s->getRowDimension($row)->setRowHeight($height);
    }

    private static function col(int $c): string
    {
        return Coordinate::stringFromColumnIndex($c);
    }

    /** Received on the left, sent on the right, then TOTAL and BALANCE. */
    private function clothes(string $name, string $title, array $codes, array $heads, int $out, int $size): void
    {
        $s = $this->tab($name, []);
        $end = $out + 5;
        for ($c = 1; $c <= $end; $c++) {
            $s->getColumnDimensionByColumn($c)->setWidth(in_array($c, [1, $out], true) ? 12.5 : ($c === 7 && $out === 8 ? 2.5 : 10));
        }
        $this->title($s, 'A1:F1', $title, $size);
        $this->title($s, self::col($out).'1:'.self::col($end).'1', 'Sent to Sansadiya Karyalay', $size);
        $this->heads($s, 2, 1, ['Date', ...$heads]);
        $this->heads($s, 2, $out, ['Date', ...$heads]);
        $s->freezePane('A3');

        // As in the workbook: an empty row between years, a line for the latest year, then TOTAL and BALANCE.
        // TOTAL stops above that line, otherwise the latest year would be counted twice.
        $end = ['in' => 3, 'out' => 3];
        foreach (['in' => 1, 'out' => $out] as $side => $c0) {
            $r = $from = 3;
            $fy = null;
            foreach ($this->of($codes, $side) as $m) {
                $y = FinancialYear::nameFor($m['date']);
                if ($side === 'out' && $fy !== null && $y !== $fy) {
                    $from = ++$r;
                }
                $fy = $y;
                $this->day($s, $c0, $r, $m['date'], 'd-mmm-yy');
                foreach ($codes as $i => $code) {
                    $this->put($s, $c0 + 1 + $i, $r, $m['lines'][$code]['q'] ?? null);
                }
                // This tab has no place column, so anything that did not go to the office is written in a note.
                $note = $m['type'] === 'issue' ? ($m['place'] !== 'Sansadiya Karyalay' ? 'Sent to '.$m['place'] : '') : ($m['type'] === 'purchase' ? '' : $m['remark']);
                if ($note) {
                    $s->getComment([$c0, $r])->getText()->createText($note);
                }
                $this->number($s, $c0, $r, $m, $codes);
                $end[$side] = $r++;
            }
        }
        $year = $end['out'] + 1;
        $t = max($end['in'], $year) + 1;
        $this->put($s, 1, $t, 'TOTAL', true);
        $this->put($s, 1, $t + 1, 'BALANCE', true);
        for ($i = 1; $i <= 5; $i++) {
            [$a, $b] = [self::col(1 + $i), self::col($out + $i)];
            $this->put($s, $out + $i, $year, "=SUM($b$from:$b{$end['out']})", true);
            $this->put($s, 1 + $i, $t, "=SUM({$a}3:$a{$end['in']})", true);
            $this->put($s, $out + $i, $t, "=SUM({$b}3:$b{$end['out']})", true);
            $this->put($s, $out + $i, $t + 1, "=$a$t-$b$t", true);
        }
        $this->box($s, 'A2:F'.($t + 1));
        $this->box($s, self::col($out).'2:'.self::col($out + 5).($t + 1));
    }

    /**
     * S.NO., DATE, RECEIVED, DATE, ISSUED, BALANCE, REMARK with a line after each year.
     *
     * @return int the first free row
     */
    private function register(Worksheet $s, string $code, int $row, int $c, string $title, ?string $sub = null, ?callable $only = null, ?string $label = null, bool $yearly = true): int
    {
        $L = fn ($i) => self::col($c + $i);
        $this->title($s, $L(0).$row.':'.$L($label ? 5 : 6).$row, $title, $label ? 14 : 12);
        $label && $this->put($s, $c + 6, $row, $label);
        $top = $row + 1;
        if ($sub) {
            $this->title($s, $L(0).$top.':'.$L(6).$top, $sub, 10);
            $top++;
        }
        $this->heads($s, $top, $c, ['S.NO.', 'DATE', 'RECEIVED', 'DATE', 'ISSUED', 'BALANCE', 'REMARK'], null);
        if ($sub) {
            $s->getStyle($L(0).($top - 1).':'.$L(6).$top)->applyFromArray(['fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '0066CC']]]);
        }
        $r = $from = $top + 1;
        $n = 0;
        $prev = $fy = null;
        $sums = [];
        $close = function () use (&$r, &$from, &$sums, &$fy, $s, $c, $L) {
            if ($r > $from) {
                $this->put($s, $c, $r, $fy, true);
                foreach ([2, 4] as $i) {
                    $this->put($s, $c + $i, $r, '=SUM('.$L($i).$from.':'.$L($i).($r - 1).')', true);
                }
                $sums[] = $r;
                $r++;
                $from = $r;
            }
        };
        foreach ($this->of([$code]) as $m) {
            $y = FinancialYear::nameFor($m['date']);
            if ($only && ! $only($y)) {
                continue;
            }
            if ($yearly && $fy !== null && $y !== $fy) {
                $close();
            }
            $fy = $y;
            $in = $m['side'] === 'in';
            $this->put($s, $c, $r, ++$n);
            $this->day($s, $c + ($in ? 1 : 3), $r, $m['date']);
            $this->number($s, $c + ($in ? 1 : 3), $r, $m, [$code]);
            $this->put($s, $c + ($in ? 2 : 4), $r, $m['lines'][$code]['q']);
            // The balance is written the way each tab of the workbook writes it.
            [$got, $gave, $was] = [$L(2).$r, $L(4).$r, $L(5).$prev];
            $this->put($s, $c + 5, $r, $sub ? ($prev ? "=$got+($was-$gave)" : ($in ? "=$got" : "=$got-$gave")) : ($prev ? "=($was+$got)-$gave" : "=$got-$gave"), (bool) $sub);
            $this->say($s, $c + 6, $r, $m['remark']);
            $prev = $r;
            $r++;
        }
        $yearly && $close();
        $this->put($s, $c, $r, 'TOTAL', true);
        foreach ([2, 4] as $i) {
            $all = $r > $from ? '=SUM('.$L($i).$from.':'.$L($i).($r - 1).')' : 0;
            $this->put($s, $c + $i, $r, $sums ? '='.implode('+', array_map(fn ($x) => $L($i).$x, $sums)) : $all, true);
        }
        $this->put($s, $c + 5, $r, '='.$L(2).$r.'-'.$L(4).$r, true);
        $this->box($s, $L(0).$top.':'.$L(6).$r);
        $s->getStyle($L(6).($top + 1).':'.$L(6).$r)->getAlignment()->setHorizontal('left')->setWrapText(true);

        return $r + 1;
    }

    private function gangaJal(): void
    {
        $s = $this->tab('GANGA JAL', ['A' => 15.5, 'B' => 12.5, 'C' => 12, 'D' => 42]);
        $this->title($s, 'A1:B1', 'DETAILS FOR FREE DISTRIBUTION OF GANGA JAL -200 Ml', 16);
        $pack = $this->items->get('ganga_jal')?->pack_size ?: 60;
        $this->put($s, 3, 1, 'PCS. IN EACH CARTON', true);
        $this->put($s, 4, 1, $pack, true);
        $this->heads($s, 2, 1, ['Date', 'Quantity in C/s ', 'Total Qty. in Pcs', 'Remark']);
        $this->issueOnly($s, 3, ['ganga_jal'], function ($m, $r) use ($pack) {
            ['q' => $q, 'c' => $c] = $m['lines']['ganga_jal'];
            $c ??= $q / $pack;

            // Cartons x pieces in a carton; where another number was counted, the count is kept.
            return [2 => $c, 3 => abs($c * $pack - $q) < 0.01 ? "=B$r*\$D\$1" : $q, 4 => ['say' => $m['remark']]];
        }, [2, 3], 4, 2);
        $s->getRowDimension(1)->setRowHeight(62);
        $s->getStyle('C1')->getAlignment()->setWrapText(true);
    }

    private function tiles(): void
    {
        $s = $this->tab('TILES DETAIL', ['A' => 14.5, 'B' => 14.5, 'C' => 12, 'D' => 56]);
        $this->title($s, 'A1:C1', 'DETAILS FOR FREE DISTRIBUTION OF TILES', 16);
        $s->getRowDimension(1)->setRowHeight(42);
        $this->heads($s, 2, 1, ['Date', 'Quantity in Sq. Ft.', 'Quantity in Sq. Ft.', 'Remark']);
        $this->heads($s, 3, 2, ['TILES', 'GRANITES'], null);
        $this->issueOnly($s, 4, ['tiles', 'granite'], fn ($m, $r) => [2 => $m['lines']['tiles']['q'] ?? null, 3 => $m['lines']['granite']['q'] ?? null, 4 => ['say' => $m['remark']]], [2, 3], 4, 2);
    }

    /** Date, figures, remark; a line after each year; TOTAL ISSUED at the end. */
    private function issueOnly(Worksheet $s, int $r, array $codes, callable $cells, array $sumCols, int $end, int $headRow): void
    {
        $from = $r;
        $fy = null;
        $sums = [];
        $close = function () use (&$r, &$from, &$sums, $s, $sumCols) {
            if ($r > $from) {
                foreach ($sumCols as $c) {
                    $L = self::col($c);
                    $this->put($s, $c, $r, "=SUM($L$from:$L".($r - 1).')', true);
                }
                $sums[] = $r;
                $r++;
                $from = $r;
            }
        };
        foreach ($this->of($codes, 'out') as $m) {
            $y = FinancialYear::nameFor($m['date']);
            if ($fy !== null && $y !== $fy) {
                $close();
            }
            $fy = $y;
            $this->day($s, 1, $r, $m['date']);
            $this->number($s, 1, $r, $m, $codes);
            foreach ($cells($m, $r) as $c => $v) {
                is_array($v) ? $this->say($s, $c, $r, $v['say']) : $this->put($s, $c, $r, $v);
            }
            $r++;
        }
        $sums && $close();
        $this->put($s, 1, $r, 'TOTAL  ISSUED', true);
        foreach ($sumCols as $c) {
            $L = self::col($c);
            $this->put($s, $c, $r, $sums ? '='.implode('+', array_map(fn ($x) => "$L$x", $sums)) : ($r > $from ? "=SUM($L$from:$L".($r - 1).')' : 0), true);
        }
        $this->box($s, "A$headRow:".self::col($end).$r);
        $s->getStyle(self::col($end).$headRow.':'.self::col($end).$r)->getAlignment()->setWrapText(true);
    }

    /** The newer register on the left, 2023-24 and before on the right, as in the workbook. */
    private function noteBooks(): void
    {
        $s = $this->tab('ANAND NOTE BOOK ITEMS', ['A' => 9, 'B' => 11, 'C' => 10, 'D' => 11, 'E' => 9, 'F' => 10, 'G' => 35, 'I' => 9, 'J' => 12, 'K' => 10, 'L' => 12, 'M' => 9, 'N' => 11.5, 'O' => 40]);
        $end = FinancialYear::nameFor(now());
        $this->register($s, 'note_book', 1, 1, 'DETAILS OF NOTEBOOK', null, fn ($y) => $y > '2023-24', '2024-2025 to '.substr($end, 0, 4).'-20'.substr($end, 5));
        $this->register($s, 'note_book', 1, 9, 'DETAILS OF NOTEBOOK', null, fn ($y) => $y <= '2023-24', '2023-2024', false);
    }

    private function medical(): void
    {
        $s = $this->tab('mukesh  items', ['A' => 12, 'B' => 28, 'C' => 14.5, 'D' => 9, 'E' => 11, 'F' => 9, 'G' => 11, 'H' => 34]);
        $this->title($s, 'A1:H2', 'SUPPLY TO : PT. VISHWANATH SHARMA DHARMARTH TRUST, JHANSI', 12);
        $this->heads($s, 3, 1, ['SUPPLY', 'DESTINATION', 'AYUSH KWATH LIQUID 450 ML', 'MASK', 'OXIMETER', 'B-PEP M/c', 'Blanket (WRONG ENTRY)', 'REMARK'], 51);
        $this->heads($s, 4, 1, ['DATE', '', 'QTY IN C/s', 'Nos.', 'Nos.', 'Nos.', 'Nos.'], null);
        $s->mergeCells('B3:B5');
        $s->mergeCells('H3:H4');
        $pack = $this->items->get('ayush_kwath')?->pack_size ?: 24;
        $this->put($s, 3, 5, "1 C/s = $pack PCS", true);
        $this->put($s, 8, 5, 'Order By', true);
        $track = [4 => 'mask', 5 => 'oximeter', 6 => 'bpep'];
        $in = $this->of(array_values($track), 'in');
        foreach ($track as $c => $code) {
            $this->put($s, $c, 5, $in->sum(fn ($m) => $m['lines'][$code]['q'] ?? 0), true);
        }
        $r = 6;
        foreach ($this->of(['ayush_kwath', ...array_values($track)], 'out') as $m) {
            $this->day($s, 1, $r, $m['date']);
            $this->number($s, 1, $r, $m, ['ayush_kwath', ...array_values($track)]);
            $this->say($s, 2, $r, mb_strtoupper((string) $m['place']));
            isset($m['lines']['ayush_kwath']) && $this->put($s, 3, $r, $m['lines']['ayush_kwath']['c'] ?? round($m['lines']['ayush_kwath']['q'] / $pack, 2));
            foreach ($track as $c => $code) {
                $this->put($s, $c, $r, $m['lines'][$code]['q'] ?? null);
            }
            $this->say($s, 8, $r, $m['remark']);
            $r++;
        }
        $end = max(6, $r - 1);
        $this->put($s, 2, $end + 1, 'Total', true);
        $this->put($s, 2, $end + 2, 'Balance', true);
        foreach (['C', 'D', 'E', 'F', 'G'] as $L) {
            $s->setCellValue($L.($end + 1), "=SUM({$L}6:$L$end)");
            $L !== 'C' && $s->setCellValue($L.($end + 2), "={$L}5-$L".($end + 1));
        }
        $s->getStyle('C'.($end + 1).':G'.($end + 2))->getFont()->setBold(true);
        $this->box($s, 'A3:H'.($end + 2));
        $s->getStyle("H6:H$end")->getAlignment()->setHorizontal('left')->setWrapText(true);
        $s->getStyle('G3')->applyFromArray(['fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => 'FFCC00']]]);
    }

    private function blankets(string $name): void
    {
        $s = $this->tab($name, ['A' => 13, 'B' => 15, 'C' => 11, 'D' => 12, 'E' => 2.4, 'F' => 12, 'G' => 10, 'H' => 10, 'I' => 10, 'J' => 24, 'K' => 11, 'L' => 11]);
        $this->title($s, 'A1:D1', 'Ready Stock for Blanket for Distribution Purpose', 9);
        $this->title($s, 'F1:J1', 'Sent to Sansadiya Karyalay', 9);
        $this->heads($s, 2, 1, ['Date', 'Invoice No.', 'Blanket received from panipat', 'Blanket Printed received from Savita Ji'], 75);
        $this->heads($s, 2, 6, ['Date', 'Blanket supplied ', 'Blanket Printed Supplied', 'Supply Gate Pass No.', 'Remark', 'Balance Blanket of  panipat', 'Balance Blanket Printed of Savita Ji'], 75);
        $codes = ['blanket_plain', 'blanket_printed'];
        $r = 3;
        foreach ($this->of($codes, 'in')->sortBy(fn ($m) => $m['type'] !== 'opening') as $m) {
            $this->day($s, 1, $r, $m['date']);
            $this->number($s, 1, $r, $m, $codes);
            $this->say($s, 2, $r, $m['type'] === 'opening' ? 'Balance Stock' : ($m['invoice'] ?: $m['remark']));
            $this->put($s, 3, $r, $m['lines']['blanket_plain']['q'] ?? null);
            $this->put($s, 4, $r, $m['lines']['blanket_printed']['q'] ?? null);
            $r++;
        }
        // Received is totalled right under the receipts, and the running balance starts from there.
        $in = $r;
        $this->put($s, 1, $in, 'TOTAL ', true);
        foreach (['C', 'D'] as $L) {
            $s->setCellValue("$L$in", $in > 3 ? "=SUM({$L}3:$L".($in - 1).')' : 0);
        }
        $o = 4;
        $out = $this->of($codes, 'out');
        foreach ($out as $m) {
            $this->day($s, 6, $o, $m['date']);
            $this->number($s, 6, $o, $m, $codes);
            $this->put($s, 7, $o, $m['lines']['blanket_plain']['q'] ?? null);
            $this->put($s, 8, $o, $m['lines']['blanket_printed']['q'] ?? null);
            $this->put($s, 9, $o, $m['gate']);
            $this->say($s, 10, $o, $m['remark']);
            $this->put($s, 11, $o, ($o === 4 ? "=C$in" : '=K'.($o - 1))."-G$o");
            $this->put($s, 12, $o, ($o === 4 ? "=D$in" : '=L'.($o - 1))."-H$o");
            $o++;
        }
        $t = max($o, $in + 1, 5);
        $this->put($s, 1, $t, 'total ', true);
        foreach (['G', 'H'] as $L) {
            $s->setCellValue("$L$t", "=SUM({$L}4:$L".($t - 1).')');
        }
        $s->getStyle("C$in:D$in")->getFont()->setBold(true);
        $s->getStyle("G$t:H$t")->getFont()->setBold(true);
        $this->box($s, "A2:D$in");
        $this->box($s, "F2:L$t");
        $s->freezePane('A3');
    }

    private function summary(): void
    {
        $s = $this->tab('SUMMARY', ['A' => 5.5, 'B' => 30]);
        $now = FinancialYear::nameFor(now());
        $years = [];
        $now = $this->to ? min($now, FinancialYear::nameFor($this->to)) : $now;
        $first = $this->from ? min((int) $now, max(2023, (int) FinancialYear::nameFor($this->from))) : 2023;
        for ($y = $first; ($n = $y.'-'.substr((string) ($y + 1), 2)) <= $now; $y++) {
            $years[] = $n;
        }
        $prices = new Prices;
        $last = min(now()->toDateString(), $this->to ?? now()->toDateString());
        // Quantity per item and year, and the part of it that went out at each price.
        $qty = $parts = [];
        foreach ($this->moves->where('type', 'issue') as $m) {
            $fy = FinancialYear::nameFor($m['date']);
            foreach ($m['lines'] as $code => $l) {
                $qty[$code][$fy] = ($qty[$code][$fy] ?? 0) + $l['q'];
                $rate = ($i = $this->items->get($code)) ? $prices->on($i->id, substr((string) $m['date'], 0, 10)) : null;
                $parts[$code][$fy][(string) $rate] = ($parts[$code][$fy][(string) $rate] ?? 0) + $l['q'];
            }
        }
        $s->getColumnDimension('C')->setWidth(9);
        foreach ($years as $i => $_) {
            $s->getColumnDimensionByColumn(4 + 2 * $i)->setWidth(10);
            $s->getColumnDimensionByColumn(5 + 2 * $i)->setWidth(13);
        }
        $endCol = 3 + 2 * count($years);
        $end = self::col($endCol);
        $this->title($s, 'B1:F1', 'FREE DISTRIBUTION ITEM DETAILS', 11);
        $head = ['RATE                 (Rs.)'];
        foreach ($years as $y) {
            array_push($head, $y, 'AMOUNT           (Rs.)');
        }
        $this->heads($s, 2, 1, ['S.NO', 'ITEM NAME', ...$head]);

        $line = function (int $r, $no, string $name, string $code, bool $cloth = false) use ($s, $years, $prices, $last, $qty, $parts): void {
            $item = $this->items->get($code);
            $this->put($s, 1, $r, $no);
            $this->put($s, 2, $r, $name);
            if (! $item) {
                return;
            }
            $main = $prices->latest($item->id, $last);
            $this->put($s, 3, $r, $main);
            foreach ($years as $i => $y) {
                $q = $qty[$code][$y] ?? null;
                if ($q === null) {
                    continue;
                }
                $c = self::col(4 + 2 * $i);
                $this->put($s, 4 + 2 * $i, $r, $q);
                $known = array_diff_key($parts[$code][$y], ['' => 1]);
                if (count($parts[$code][$y]) > 1) {
                    // The price changed during the year: every part counts with its own price.
                    $known && $this->put($s, 5 + 2 * $i, $r, '='.implode('+', array_map(fn ($p, $n) => round($n, 2).'*'.$p, array_keys($known), $known)));

                    continue;
                }
                $rate = $known ? (float) array_key_first($known) : null;
                $rate !== null && $this->put($s, 5 + 2 * $i, $r, $rate != $main ? "=$c$r*$rate" : ($cloth && $i ? "=$c$r*C$r" : "=C$r*$c$r"));
            }
        };
        $total = function (int $r, string $a, string $b, callable $formula) use ($s, $years): void {
            $this->put($s, 1, $r, $a, true);
            $this->put($s, 2, $r, $b, true);
            foreach ($years as $i => $_) {
                $c = self::col(5 + 2 * $i);
                $this->put($s, 5 + 2 * $i, $r, $formula($c), true);
            }
        };

        $r = 3;
        $n = 0;
        foreach (['dental_chair' => 'DENTAL CHAIR', 'ganga_jal' => 'GANGA JAL', 'note_book' => 'NOTE BOOK', 't_shirt' => 'T - SHIRT', 'blanket_plain' => 'BLANKETS (with gst)', 'blanket_printed' => 'BLANKETS (Printed)', 'tiles' => 'TILES (In Sq. Ft.)', 'granite' => 'GRANITE(In Sq. Ft.)'] as $code => $name) {
            $line($r++, ++$n, $name, $code);
        }
        $this->put($s, 1, $r, ++$n);
        $this->put($s, 2, $r++, 'BAG', true);
        foreach (['bag_425' => ['I', self::BAG_AS.'425'], 'bag_200_anurag' => ['ii', self::BAG_AS.'200'], 'bag_200_trust' => ['iii', self::BAG_TRUST]] as $code => [$no, $name]) {
            $s->getRowDimension($r)->setRowHeight($code === 'bag_200_trust' ? 60 : 34);
            $line($r++, $no, $name, $code);
        }
        // Items added in the application after the workbook was retired
        foreach ($this->items->filter(fn ($i, $k) => str_starts_with($k, 'new')) as $code => $item) {
            $line($r++, ++$n, mb_strtoupper($item->name_en), $code);
        }
        $r++;
        $a = $r;
        $total($a, 'A', 'TOTAL  VALUE', fn ($c) => "=SUM({$c}3:$c".($a - 1).')');
        $r += 2;
        $b0 = $r;
        $this->heads($s, $r++, 2, ['PLAIN CLOTH ', ...$head]);
        foreach (['pant_shirt' => 'PANT & SHIRT', 'ladies_suit' => 'LADIES SUIT', 'sari' => 'SARI', 'children_cloth' => 'CHILDREN CLOTH'] as $code => $name) {
            $line($r, $r - $b0, $name, $code, true);
            $r++;
        }
        $w0 = $r;
        $this->put($s, 2, $r++, 'WOOLEN CLOTH', true);
        foreach (['gents_woolen' => 'GENTS WOOLEN', 'ladies_woolen' => 'LADIES WOOLEN', 'shawl' => 'SHAWL', 'coat' => 'COAT', 'children_woolen' => 'CHILDREN WOOLEN'] as $code => $name) {
            $line($r, $r - $w0, $name, $code, true);
            $r++;
        }
        $b = $r;
        $total($b, 'B', 'TOTAL  VALUE', fn ($c) => "=SUM($c".($b0 + 1).":$c".($b - 1).')');
        $this->box($s, "A2:$end$b");
        $t = $b + 2;
        $total($t, '', 'TOTAL (A + B)', fn ($c) => "=$c$a+$c$b");
        $this->box($s, "B$t:$end$t");
        $this->put($s, 2, $t + 2, 'TOTAL  DONATION AMOUNT', true);
        $this->put($s, 5, $t + 2, '='.implode('+', array_map(fn ($i) => self::col(5 + 2 * $i).$t, array_keys($years))), true);
        $this->box($s, 'B'.($t + 2).':E'.($t + 2));
        $s->getStyle("B3:B$b")->getAlignment()->setWrapText(true);
        $s->getPageSetup()->setOrientation('landscape');
    }

    /** Items that never were in the workbook get the same register form on one more tab. */
    private function newItems(): void
    {
        $new = $this->items->filter(fn ($i, $k) => str_starts_with($k, 'new') && $this->of([$k])->isNotEmpty());
        if ($new->isEmpty()) {
            return;
        }
        $s = $this->tab('OTHER ITEMS', ['A' => 9, 'B' => 12, 'D' => 12, 'G' => 40]);
        $r = 1;
        foreach ($new as $code => $item) {
            $r = $this->register($s, $code, $r, 1, 'DETAILS OF '.mb_strtoupper($item->name_en)) + 1;
        }
    }
}
