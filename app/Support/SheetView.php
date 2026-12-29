<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlsDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** One Excel tab as rows of cells for the screen, with its joined cells, colours and worked-out totals. */
class SheetView
{
    /** @return array<int, array<int, array{text: string, col: int, row: int, class: string, fill: ?string, note: ?string, width: ?float}>> */
    public static function rows(Worksheet $s): array
    {
        [$w, $h] = [Coordinate::columnIndexFromString($s->getHighestDataColumn()), $s->getHighestDataRow()];
        $notes = $s->getComments();
        $span = $skip = [];
        foreach ($s->getMergeCells() as $range) {
            [[$c1, $r1], [$c2, $r2]] = Coordinate::rangeBoundaries($range);
            [$c1, $c2] = [(int) $c1, min((int) $c2, $w)];
            $span["$r1.$c1"] = [$c2 - $c1 + 1, $r2 - $r1 + 1];
            for ($r = $r1; $r <= $r2; $r++) {
                for ($c = $c1; $c <= $c2; $c++) {
                    $skip["$r.$c"] = true;
                }
            }
            unset($skip["$r1.$c1"]);
        }
        $rows = [];
        for ($r = 1; $r <= $h; $r++) {
            $row = [];
            for ($c = 1; $c <= $w; $c++) {
                if (isset($skip["$r.$c"])) {
                    continue;
                }
                $cell = $s->getCell([$c, $r]);
                $style = $cell->getStyle();
                $isText = $cell->getDataType() === DataType::TYPE_STRING;
                $v = $isText ? $cell->getValue() : $cell->getCalculatedValue();
                $date = ! $isText && is_numeric($v) && XlsDate::isDateTime($cell);
                $number = ! $isText && ! $date && is_numeric($v);
                $fill = $style->getFill()->getFillType() === 'solid' ? $style->getFill()->getStartColor()->getRGB() : null;
                $note = isset($notes[$cell->getCoordinate()]) ? trim($notes[$cell->getCoordinate()]->getText()->getPlainText()) : null;
                $row[] = [
                    'text' => $date ? $cell->getFormattedValue() : ($number ? (string) (round((float) $v, 2) + 0) : (string) $v),
                    'col' => $span["$r.$c"][0] ?? 1, 'row' => $span["$r.$c"][1] ?? 1,
                    'class' => implode(' ', array_keys(array_filter(['n' => $number, 'nw' => $date, 'b' => $style->getFont()->getBold(), 'c' => isset($span["$r.$c"]), 'x' => $style->getBorders()->getBottom()->getBorderStyle() !== 'none',
                        'neg' => $number && $v < 0]))),
                    'fill' => $fill, 'note' => $note ?: null,
                ];
            }
            $rows[] = $row;
        }

        return $rows;
    }
}
