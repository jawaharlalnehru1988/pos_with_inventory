<?php
declare(strict_types=1);

namespace App\Services;

use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

final class ReportExportService
{
    /**
     * @param array<int,array<string,mixed>> $columns
     * @param array<int,array<string,mixed>> $rows
     */
    public static function download(
        string $format,
        string $title,
        array $columns,
        array $rows,
        string $filename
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

        $bufferLevel = ob_get_level();

        if ($format === 'xlsx') {
            try {
                $spreadsheet = new Spreadsheet();
                $sheet = $spreadsheet->getActiveSheet();
                $sheet->setTitle('Report');
                $sheet->setCellValue('A1', $title);
                $sheet->getStyle('A1')->getFont()->setBold(true);

                $columnIndex = 1;
                foreach ($columns as $column) {
                    $sheet->setCellValue([$columnIndex, 3], (string) ($column['label'] ?? ''));
                    $sheet->getStyle([$columnIndex, 3])->getFont()->setBold(true);
                    $columnIndex++;
                }

                $rowIndex = 4;
                foreach ($rows as $row) {
                    $columnIndex = 1;
                    foreach ($columns as $column) {
                        $sheet->setCellValue([$columnIndex, $rowIndex], self::value($row, $column));
                        $columnIndex++;
                    }
                    $rowIndex++;
                }

                $lastColumn = max(1, count($columns));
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
            } catch (Throwable) {
                while (ob_get_level() > $bufferLevel) {
                    ob_end_clean();
                }
                self::download('csv', $title, $columns, $rows, $filename);
            }
        }

        if ($format === 'pdf') {
            try {
                $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $html = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
                    . '<title>' . $escape($title) . '</title>'
                    . '<style>body{font-family:DejaVu Sans,Arial,sans-serif;font-size:10px;color:#222;}'
                    . 'h1{font-size:16px;margin:0 0 4px;}.meta{color:#555;margin-bottom:12px;}'
                    . 'table{width:100%;border-collapse:collapse;}'
                    . 'th,td{border:1px solid #777;padding:5px;text-align:left;vertical-align:top;}'
                    . 'th{background:#f2f2f2;}</style></head><body>'
                    . '<h1>' . $escape($title) . '</h1>'
                    . '<div class="meta">Generated: ' . $escape(date('Y-m-d H:i:s')) . '</div>'
                    . '<table><thead><tr>';
                foreach ($columns as $column) {
                    $html .= '<th>' . $escape((string) ($column['label'] ?? '')) . '</th>';
                }
                $html .= '</tr></thead><tbody>';
                foreach ($rows as $row) {
                    $html .= '<tr>';
                    foreach ($columns as $column) {
                        $html .= '<td>' . $escape(self::value($row, $column)) . '</td>';
                    }
                    $html .= '</tr>';
                }
                $html .= '</tbody></table></body></html>';

                $dompdf = new Dompdf();
                $dompdf->loadHtml($html, 'UTF-8');
                $dompdf->setPaper('A4', 'portrait');
                $dompdf->render();
                $content = $dompdf->output();

                self::headers($filename . '.pdf', 'application/pdf');
                file_put_contents('php://output', $content);
                exit;
            } catch (Throwable) {
                while (ob_get_level() > $bufferLevel) {
                    ob_end_clean();
                }
                self::download('csv', $title, $columns, $rows, $filename);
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
