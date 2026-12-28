<?php

namespace App\Services;

use App\Models\Setting;
use App\Support\Chart;
use App\Support\Table;
use Illuminate\Support\Carbon;
use Mpdf\Config\ConfigVariables;
use Mpdf\Mpdf;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlsDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class Exporter
{
    private const QTY = '[>=10000000]##\,##\,##\,##0.##;[>=100000]##\,##\,##0.##;#,##0.##';

    private const MONEY = '[>=10000000]##\,##\,##\,##0.00;[>=100000]##\,##\,##0.00;#,##0.00';

    /** Send one table in the asked format, or null when it should be shown on screen. */
    public function respond(Table $table, ?string $format, ?Chart $chart = null)
    {
        abort_if($format && auth()->user() && ! auth()->user()->allows('data.export'), 403);

        return match ($format) {
            'xlsx' => $this->xlsx([$table], $table->file),
            'pdf' => $this->pdf(view('pdf.table', ['table' => $table, 'chart' => $chart])->render(), $table->file, count($table->columns) > 7),
            default => null,
        };
    }

    /** @param Table[] $tables */
    public function xlsx(array $tables, string $name)
    {
        $path = tempnam(sys_get_temp_dir(), 'xls');
        (new Xlsx($this->workbook($tables)))->save($path);

        return response()->download($path, $name.'-'.now()->format('Y-m-d').'.xlsx')->deleteFileAfterSend();
    }

    /** @param Table[] $tables */
    public function workbook(array $tables, bool $plain = false): Spreadsheet
    {
        $book = new Spreadsheet();
        $book->removeSheetByIndex(0);
        $book->getDefaultStyle()->getFont()->setName('Nirmala UI')->setSize(11);
        foreach ($tables as $t) {
            $sheet = new Worksheet($book, mb_substr(str_replace(['*', ':', '/', '\\', '?', '[', ']'], ' ', $t->title), 0, 31));
            $book->addSheet($sheet);
            $this->fill($sheet, $t, $plain);
        }
        $book->setActiveSheetIndex(0);

        return $book;
    }

    private function fill(Worksheet $s, Table $t, bool $plain): void
    {
        $r = 1;
        $last = Coordinate::stringFromColumnIndex(max(1, count($t->columns)));
        if (! $plain) {
            foreach (array_filter([Setting::organisation(), $t->title, $t->subtitle]) as $i => $line) {
                $s->setCellValueExplicit("A$r", $line, DataType::TYPE_STRING);
                $s->getStyle("A$r")->getFont()->setBold($i < 2)->setSize($i < 2 ? 13 : 10);
                $r++;
            }
        }
        $head = $r;
        foreach ($t->columns as $i => $c) {
            $s->setCellValueExplicit([$i + 1, $r], $c['label'], DataType::TYPE_STRING);
            $width = match ($c['type']) {
                'text' => max(12, min(42, mb_strlen($c['label']) + 4)), 'date' => 13, default => max(12, mb_strlen($c['label']) + 3)
            };
            foreach ($c['type'] === 'text' ? $t->rows : [] as $row) {
                $width = max($width, min(42, mb_strlen((string) ($row[$c['key']] ?? '')) + 2));
            }
            $s->getColumnDimensionByColumn($i + 1)->setWidth($width);
        }
        $s->getStyle("A$r:$last$r")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '27408B']],
            'alignment' => ['wrapText' => true, 'vertical' => 'center'],
        ]);
        foreach ($t->rows as $row) {
            $r++;
            foreach ($t->columns as $i => $c) {
                $v = $row[$c['key']] ?? null;
                if ($v === null || $v === '') {
                    continue;
                }
                $at = [$i + 1, $r];
                if ($c['type'] === 'date') {
                    $s->setCellValue($at, XlsDate::PHPToExcel(Carbon::parse($v)->startOfDay()));
                    $s->getStyle($at)->getNumberFormat()->setFormatCode('dd-mm-yyyy');
                } elseif ($c['type'] !== 'text' && is_numeric($v)) {
                    $s->setCellValueExplicit($at, (float) $v, DataType::TYPE_NUMERIC);
                    $whole = floor((float) $v) == (float) $v;
                    $s->getStyle($at)->getNumberFormat()->setFormatCode($c['type'] === 'money' ? self::MONEY : ($whole ? str_replace('0.##', '0', self::QTY) : self::QTY));
                } else {
                    $s->setCellValueExplicit($at, (string) $v, DataType::TYPE_STRING);
                }
            }
            if (isset($row['_kind'])) {
                $s->getStyle("A$r:$last$r")->applyFromArray(['font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E6EAF4']]]);
            }
        }
        $s->getStyle("A$head:$last$r")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('C5CCDD');
        $s->freezePane('A'.($head + 1));
        $s->getPageSetup()->setPaperSize(9)->setOrientation(count($t->columns) > 6 ? 'landscape' : 'portrait')->setFitToWidth(1)->setFitToHeight(0);
        foreach ($t->notes as $n) {
            $r += 1;
            $s->setCellValueExplicit('A'.($r + 1), $n, DataType::TYPE_STRING);
        }
    }

    public function pdf(string $html, string $name, bool $landscape = false)
    {
        $tmp = storage_path('app/mpdf');
        is_dir($tmp) || mkdir($tmp, 0775, true);
        $dirs = (new ConfigVariables())->getDefaults()['fontDir'];
        $mpdf = new Mpdf([
            'format' => $landscape ? 'A4-L' : 'A4', 'tempDir' => $tmp, 'default_font' => 'mukta',
            'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 14,
            'fontDir' => array_merge($dirs, [resource_path('fonts')]),
            'fontdata' => ['mukta' => ['R' => 'Mukta-Regular.ttf', 'B' => 'Mukta-Bold.ttf', 'useOTL' => 0xFF]],
        ]);
        $mpdf->SetFooter('{PAGENO} / {nbpg}');
        $mpdf->shrink_tables_to_fit = 1.6;
        foreach (str_split($html, 900000) as $part) {
            $mpdf->WriteHTML($part);
        }

        return response($mpdf->Output('', 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$name.'-'.now()->format('Y-m-d').'.pdf"',
        ]);
    }
}
