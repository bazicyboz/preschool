<?php

namespace App\Modules\Reports\Exports;

use App\Modules\Reports\Reports\Report;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Writes a report to CSV, Excel or PDF with plain PHP libraries, so it runs
 * on shared hosting (no headless browser or other system programs).
 */
class ExportWriter
{
    public const FORMATS = ['csv' => 'text/csv', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'pdf' => 'application/pdf'];

    /** Writes the file and returns its contents. */
    public function write(Report $report, array $rows, string $format, string $locale, array $meta): string
    {
        return match ($format) {
            'csv' => $this->csv($report, $rows, $locale),
            'xlsx' => $this->xlsx($report, $rows, $locale, $meta),
            'pdf' => $this->pdf($report, $rows, $locale, $meta),
        };
    }

    private function headers(Report $report, string $locale): array
    {
        return array_map(fn ($c) => $c[$locale] ?? $c['en'], $report->columns());
    }

    private function csv(Report $report, array $rows, string $locale): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF"); // BOM so Excel opens Arabic text correctly
        fputcsv($out, array_values($this->headers($report, $locale)), escape: '');
        foreach ($rows as $row) {
            fputcsv($out, array_map(fn ($k) => self::safeCell($row[$k] ?? ''), array_keys($report->columns())), escape: '');
        }
        rewind($out);

        return stream_get_contents($out);
    }

    private function xlsx(Report $report, array $rows, string $locale, array $meta): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr($report::title()[$locale] ?? $report::title()['en'], 0, 31));
        $sheet->setRightToLeft($locale === 'ar');
        $columns = $report->columns();
        $keys = array_keys($columns);

        $sheet->setCellValue('A1', $report::title()[$locale] ?? $report::title()['en']);
        $sheet->setCellValue('A2', $meta['subtitle']);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->fromArray(array_values($this->headers($report, $locale)), null, 'A4');
        $sheet->getStyle('A4:'.self::col(count($keys)).'4')->getFont()->setBold(true);

        $r = 5;
        foreach ($rows as $row) {
            foreach ($keys as $i => $key) {
                $value = $row[$key] ?? null;
                $sheet->setCellValueExplicit(self::col($i + 1).$r, $columns[$key]['type'] === 'text' || $columns[$key]['type'] === 'date' ? (string) $value : $value,
                    $columns[$key]['type'] === 'text' || $columns[$key]['type'] === 'date' ? DataType::TYPE_STRING : ($value === null ? DataType::TYPE_NULL : DataType::TYPE_NUMERIC));
            }
            $r++;
        }
        $totals = $report->totals($rows);
        if ($totals) {
            $sheet->setCellValue('A'.$r, $locale === 'ar' ? 'الإجمالي' : 'Total');
            foreach ($keys as $i => $key) {
                if (array_key_exists($key, $totals)) {
                    $sheet->setCellValueExplicit(self::col($i + 1).$r, $totals[$key], DataType::TYPE_NUMERIC);
                }
            }
            $sheet->getStyle('A'.$r.':'.self::col(count($keys)).$r)->getFont()->setBold(true);
        }
        foreach ($keys as $i => $key) {
            $letter = self::col($i + 1);
            $sheet->getColumnDimension($letter)->setAutoSize(true);
            if ($columns[$key]['type'] === 'money') {
                $sheet->getStyle("{$letter}5:{$letter}{$r}")->getNumberFormat()->setFormatCode('#,##0.00');
            }
        }

        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        (new Xlsx($book))->save($file);
        $content = file_get_contents($file);
        @unlink($file);
        $book->disconnectWorksheets();

        return $content;
    }

    private function pdf(Report $report, array $rows, string $locale, array $meta): string
    {
        $columns = $report->columns();
        $rtl = $locale === 'ar';
        $title = e($report::title()[$locale] ?? $report::title()['en']);
        $th = implode('', array_map(fn ($c) => '<th>'.e($c[$locale] ?? $c['en']).'</th>', $columns));
        $body = '';
        foreach ($rows as $row) {
            $body .= '<tr>'.implode('', array_map(fn ($k) => self::td($row[$k] ?? null, $columns[$k]['type']), array_keys($columns))).'</tr>';
        }
        $totals = $report->totals($rows);
        if ($totals) {
            $first = true;
            $body .= '<tr class="total">'.implode('', array_map(function ($k) use ($totals, $columns, $rtl, &$first) {
                $cell = array_key_exists($k, $totals) ? self::td($totals[$k], $columns[$k]['type']) : '<td>'.($first ? ($rtl ? 'الإجمالي' : 'Total') : '').'</td>';
                $first = false;

                return $cell;
            }, array_keys($columns))).'</tr>';
        }
        $empty = $rows ? '' : '<p>'.($rtl ? 'لا توجد بيانات لهذه الفترة.' : 'No data for this period.').'</p>';

        $html = '<html dir="'.($rtl ? 'rtl' : 'ltr').'"><head><style>
            body { font-family: dejavusans; font-size: 9pt; color: #1e293b; }
            h1 { font-size: 15pt; color: #0f766e; margin: 0 0 2mm 0; }
            .meta { color: #64748b; margin-bottom: 5mm; }
            table { width: 100%; border-collapse: collapse; }
            th { background: #f1f5f9; text-align: '.($rtl ? 'right' : 'left').'; padding: 2mm; border-bottom: 0.3mm solid #cbd5e1; }
            td { padding: 1.6mm 2mm; border-bottom: 0.2mm solid #e2e8f0; }
            td.num { text-align: '.($rtl ? 'left' : 'right').'; }
            tr.total td { font-weight: bold; border-top: 0.4mm solid #94a3b8; }
        </style></head><body>
            <h1>'.$title.'</h1><div class="meta">'.e($meta['subtitle']).'</div>
            <table><thead><tr>'.$th.'</tr></thead><tbody>'.$body.'</tbody></table>'.$empty.'
        </body></html>';

        $tempDir = storage_path('framework/cache/mpdf');
        is_dir($tempDir) || mkdir($tempDir, 0775, true);
        $mpdf = new Mpdf([
            'mode' => 'utf-8', 'format' => 'A4-L', 'tempDir' => $tempDir,
            'margin_left' => 10, 'margin_right' => 10, 'margin_top' => 12, 'margin_bottom' => 14,
            'autoScriptToLang' => true, 'autoLangToFont' => true, 'autoArabic' => true,
        ]);
        $mpdf->SetDirectionality($rtl ? 'rtl' : 'ltr');
        $mpdf->setFooter('{PAGENO} / {nbpg}');
        $mpdf->SetTitle($report::title()[$locale] ?? $report::title()['en']);
        $mpdf->WriteHTML($html);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    private static function td(mixed $value, string $type): string
    {
        if ($value === null || $value === '') {
            return '<td></td>';
        }

        return match ($type) {
            'money' => '<td class="num">'.number_format((float) $value, 2).'</td>',
            'int' => '<td class="num">'.number_format((float) $value).'</td>',
            'percent' => '<td class="num">'.number_format((float) $value, 1).'%</td>',
            default => '<td>'.e((string) $value).'</td>',
        };
    }

    /** Stops a spreadsheet from treating a cell that starts with = + - @ as a formula. */
    private static function safeCell(mixed $value): mixed
    {
        return is_string($value) && $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    private static function col(int $n): string
    {
        return Coordinate::stringFromColumnIndex($n);
    }
}
