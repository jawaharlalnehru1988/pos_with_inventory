<?php
declare(strict_types=1);

namespace App\Services;

use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

final class ReportExportService
{
    /**
     * @param array<int,array<string,mixed>> $columns
     * @param array<int,array<string,mixed>> $rows
     * @param array<string,mixed> $totals
     * @param array<string,mixed> $meta
     */
    public static function download(
        string $format,
        string $title,
        array $columns,
        array $rows,
        string $filename,
        array $totals = [],
        array $meta = []
    ): void {
        $format = strtolower(trim($format));
        if (!in_array($format, ['csv', 'xlsx', 'pdf'], true)) {
            $format = 'csv';
        }

        $filename = preg_replace('/[^A-Za-z0-9_-]/', '_', $filename) ?? '';
        $filename = trim($filename, '_-');
        if ($filename === '') {
            $filename = 'report';
        }

        $shop = is_array($meta['shop'] ?? null) ? $meta['shop'] : [];
        $shopName = trim((string) ($shop['shop_name'] ?? '')) ?: 'Sri Raani Dry Fruits Traders';
        $shopGstin = trim((string) ($shop['gstin'] ?? ''));
        $from = trim((string) ($meta['from'] ?? ''));
        $to = trim((string) ($meta['to'] ?? ''));
        $periodLabel = '';
        if ($from !== '' && $to !== '') {
            $periodLabel = "Period: {$from} to {$to}";
        } elseif ($from !== '') {
            $periodLabel = "From: {$from}";
        } elseif ($to !== '') {
            $periodLabel = "Up to: {$to}";
        }

        if (
            $columns !== []
            && (string) ($columns[0]['key'] ?? '') !== '__sno__'
            && strtolower(trim((string) ($columns[0]['label'] ?? ''))) !== 's.no'
        ) {
            array_unshift($columns, ['key' => '__sno__', 'label' => 'S.No', 'format' => 'text']);
            foreach ($rows as $rIndex => &$rData) {
                $rData['__sno__'] = (string) ($rIndex + 1);
            }
            unset($rData);
        }

        $hasTotals = false;
        foreach ($columns as $col) {
            $k = (string) ($col['key'] ?? '');
            if ($k !== '' && array_key_exists($k, $totals)) {
                $hasTotals = true;
                break;
            }
        }

        $bufferLevel = ob_get_level();

        if ($format === 'xlsx') {
            try {
                $spreadsheet = new Spreadsheet();
                $sheet = $spreadsheet->getActiveSheet();
                $sheet->setTitle('Report');
                $lastColumn = max(1, count($columns));
                $lastColLetter = Coordinate::stringFromColumnIndex($lastColumn);

                $sheet->setCellValue('A1', $shopName . ($shopGstin !== '' ? " (GSTIN: {$shopGstin})" : ''));
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

                $subtitle = $title . ($periodLabel !== '' ? "  |  {$periodLabel}" : '') . '  |  Generated: ' . date('Y-m-d H:i');
                $sheet->setCellValue('A2', $subtitle);
                $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(10);

                $headerRow = 4;
                $columnIndex = 1;
                foreach ($columns as $column) {
                    $colFmt = (string) ($column['format'] ?? 'text');
                    $isNum = $colFmt === 'money' || $colFmt === 'number';
                    $sheet->setCellValue([$columnIndex, $headerRow], (string) ($column['label'] ?? ''));
                    $cellStyle = $sheet->getStyle([$columnIndex, $headerRow]);
                    $cellStyle->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
                    $cellStyle->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF4B260D');
                    if ($isNum) {
                        $cellStyle->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    }
                    $columnIndex++;
                }

                $rowIndex = $headerRow + 1;
                foreach ($rows as $row) {
                    $columnIndex = 1;
                    foreach ($columns as $column) {
                        $colFmt = (string) ($column['format'] ?? 'text');
                        if ($colFmt === 'money' || $colFmt === 'number') {
                            $rawVal = $row[(string) ($column['key'] ?? '')] ?? 0;
                            $numVal = is_numeric($rawVal) ? (float) $rawVal : 0.0;
                            $sheet->setCellValueExplicit([$columnIndex, $rowIndex], $numVal, DataType::TYPE_NUMERIC);
                            $sheet->getStyle([$columnIndex, $rowIndex])
                                ->getNumberFormat()
                                ->setFormatCode($colFmt === 'money' ? '#,##0.00' : '#,##0.##');
                        } else {
                            $sheet->setCellValueExplicit(
                                [$columnIndex, $rowIndex],
                                self::value($row, $column),
                                DataType::TYPE_STRING
                            );
                        }
                        $columnIndex++;
                    }
                    $rowIndex++;
                }

                if ($hasTotals && $rows !== []) {
                    $columnIndex = 1;
                    foreach ($columns as $idx => $column) {
                        $k = (string) ($column['key'] ?? '');
                        $colFmt = (string) ($column['format'] ?? 'text');
                        if ($idx === 0) {
                            $sheet->setCellValue([$columnIndex, $rowIndex], 'Total');
                        } elseif (array_key_exists($k, $totals)) {
                            $numVal = is_numeric($totals[$k]) ? (float) $totals[$k] : 0.0;
                            $sheet->setCellValueExplicit([$columnIndex, $rowIndex], $numVal, DataType::TYPE_NUMERIC);
                            $sheet->getStyle([$columnIndex, $rowIndex])
                                ->getNumberFormat()
                                ->setFormatCode($colFmt === 'money' ? '#,##0.00' : '#,##0.##');
                        }
                        $columnIndex++;
                    }
                    $totRange = "A{$rowIndex}:{$lastColLetter}{$rowIndex}";
                    $sheet->getStyle($totRange)->getFont()->setBold(true);
                    $sheet->getStyle($totRange)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF3EFEA');
                    $sheet->getStyle($totRange)->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
                    $sheet->getStyle($totRange)->getBorders()->getBottom()->setBorderStyle(Border::BORDER_DOUBLE);
                }

                for ($columnIndex = 1; $columnIndex <= $lastColumn; $columnIndex++) {
                    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($columnIndex))->setAutoSize(true);
                }

                $writer = new Xlsx($spreadsheet);
                ob_start();
                $writer->save('php://output');
                $content = (string) ob_get_clean();

                self::headers(
                    $filename . '.xlsx',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                );
                echo $content;
                exit;
            } catch (Throwable $e) {
                error_log('XLSX report export failed: ' . $e->getMessage());
                while (ob_get_level() > $bufferLevel) {
                    ob_end_clean();
                }
                self::download('csv', $title, $columns, $rows, $filename, $totals, $meta);
            }
        }

        if ($format === 'pdf') {
            try {
                $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $orientation = count($columns) > 8 ? 'landscape' : 'portrait';
                $html = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
                    . '<title>' . $escape($title) . '</title>'
                    . '<style>'
                    . 'body{font-family:DejaVu Sans,Arial,sans-serif;font-size:9.5px;color:#1f2937;margin:0;padding:12px;}'
                    . '.brand{font-size:14px;font-weight:700;color:#4b260d;text-transform:uppercase;}'
                    . 'h1{font-size:13px;margin:3px 0 2px;color:#111827;}'
                    . '.meta{color:#4b5563;font-size:9px;margin-bottom:10px;padding-bottom:6px;border-bottom:1.5px solid #8a4b18;}'
                    . 'table{width:100%;border-collapse:collapse;}'
                    . 'th,td{border:1px solid #d1d5db;padding:4.5px 5px;text-align:left;vertical-align:top;}'
                    . 'th{background:#4b260d;color:#ffffff;font-weight:700;font-size:9px;}'
                    . '.r{text-align:right;white-space:nowrap;}'
                    . 'tr.even td{background:#faf8f5;}'
                    . 'tfoot th{background:#f3e5d8;color:#111827;border-top:1.5px solid #4b260d;font-weight:700;}'
                    . '</style></head><body>'
                    . '<div class="brand">' . $escape($shopName) . ($shopGstin !== '' ? ' &middot; GSTIN: ' . $escape($shopGstin) : '') . '</div>'
                    . '<h1>' . $escape($title) . '</h1>'
                    . '<div class="meta">'
                    . ($periodLabel !== '' ? $escape($periodLabel) . ' &nbsp;|&nbsp; ' : '')
                    . 'Records: ' . count($rows) . ' &nbsp;|&nbsp; Generated: ' . $escape(date('d M Y, h:i A'))
                    . '</div>'
                    . '<table><thead><tr>';
                foreach ($columns as $column) {
                    $colFmt = (string) ($column['format'] ?? 'text');
                    $cls = ($colFmt === 'money' || $colFmt === 'number') ? ' class="r"' : '';
                    $html .= '<th' . $cls . '>' . $escape((string) ($column['label'] ?? '')) . '</th>';
                }
                $html .= '</tr></thead><tbody>';
                if ($rows === []) {
                    $html .= '<tr><td colspan="' . max(1, count($columns)) . '" style="text-align:center;padding:14px;color:#6b7280;">No records found for the selected period.</td></tr>';
                } else {
                    foreach ($rows as $rIdx => $row) {
                        $rowCls = $rIdx % 2 === 1 ? ' class="even"' : '';
                        $html .= '<tr' . $rowCls . '>';
                        foreach ($columns as $column) {
                            $colFmt = (string) ($column['format'] ?? 'text');
                            $cls = ($colFmt === 'money' || $colFmt === 'number') ? ' class="r"' : '';
                            $html .= '<td' . $cls . '>' . $escape(self::pdfDisplayValue($row, $column)) . '</td>';
                        }
                        $html .= '</tr>';
                    }
                }
                $html .= '</tbody>';

                if ($hasTotals && $rows !== []) {
                    $html .= '<tfoot><tr>';
                    foreach ($columns as $idx => $column) {
                        $k = (string) ($column['key'] ?? '');
                        $colFmt = (string) ($column['format'] ?? 'text');
                        $cls = ($colFmt === 'money' || $colFmt === 'number') ? ' class="r"' : '';
                        if ($idx === 0) {
                            $html .= '<th>Total</th>';
                        } elseif (array_key_exists($k, $totals)) {
                            $html .= '<th' . $cls . '>' . $escape(self::pdfDisplayValue([$k => $totals[$k]], $column)) . '</th>';
                        } else {
                            $html .= '<th></th>';
                        }
                    }
                    $html .= '</tr></tfoot>';
                }

                $html .= '</table></body></html>';

                $dompdf = new Dompdf(['isRemoteEnabled' => false]);
                $dompdf->loadHtml($html, 'UTF-8');
                $dompdf->setPaper('A4', $orientation);
                $dompdf->render();
                $content = $dompdf->output();

                self::headers($filename . '.pdf', 'application/pdf');
                file_put_contents('php://output', $content);
                exit;
            } catch (Throwable $e) {
                error_log('PDF report export failed: ' . $e->getMessage());
                while (ob_get_level() > $bufferLevel) {
                    ob_end_clean();
                }
                self::download('csv', $title, $columns, $rows, $filename, $totals, $meta);
            }
        }

        self::headers($filename . '.csv', 'text/csv; charset=UTF-8');
        $handle = fopen('php://output', 'wb');
        if ($handle === false) {
            exit;
        }
        fwrite($handle, "\xEF\xBB\xBF");
        $headings = [];
        foreach ($columns as $column) {
            $headings[] = (string) ($column['label'] ?? '');
        }
        fputcsv($handle, $headings);
        foreach ($rows as $row) {
            $values = [];
            foreach ($columns as $column) {
                $values[] = self::value($row, $column);
            }
            fputcsv($handle, $values);
        }
        if ($hasTotals && $rows !== []) {
            $totValues = [];
            foreach ($columns as $idx => $column) {
                $k = (string) ($column['key'] ?? '');
                if ($idx === 0) {
                    $totValues[] = 'Total';
                } elseif (array_key_exists($k, $totals)) {
                    $totValues[] = self::value([$k => $totals[$k]], $column);
                } else {
                    $totValues[] = '';
                }
            }
            fputcsv($handle, $totValues);
        }
        fclose($handle);
        exit;
    }

    /** @param array<string,mixed> $row @param array<string,mixed> $column */
    private static function value(array $row, array $column): string
    {
        $key = (string) ($column['key'] ?? '');
        $raw = $row[$key] ?? '';
        if (is_bool($raw)) {
            return $raw ? '1' : '0';
        }
        $text = is_scalar($raw) ? (string) $raw : '';
        $format = (string) ($column['format'] ?? 'text');
        if ($format === 'money' || $format === 'number') {
            return number_format(
                is_numeric($text) ? (float) $text : 0.0,
                $format === 'money' ? 2 : 4,
                '.',
                ''
            );
        }
        return $text;
    }

    /** @param array<string,mixed> $row @param array<string,mixed> $column */
    private static function pdfDisplayValue(array $row, array $column): string
    {
        $key = (string) ($column['key'] ?? '');
        $raw = $row[$key] ?? '';
        if ($raw === null || $raw === '') {
            return '-';
        }
        $text = is_scalar($raw) ? (string) $raw : '';
        $format = (string) ($column['format'] ?? 'text');
        if ($format === 'money') {
            return 'Rs ' . number_format(is_numeric($text) ? (float) $text : 0.0, 2);
        }
        if ($format === 'number') {
            $num = is_numeric($text) ? (float) $text : 0.0;
            $formatted = number_format($num, 2);
            return rtrim(rtrim($formatted, '0'), '.');
        }
        return $text;
    }

    private static function headers(string $filename, string $contentType): void
    {
        if (headers_sent()) {
            return;
        }
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
        header('Cache-Control: no-store');
    }
}
