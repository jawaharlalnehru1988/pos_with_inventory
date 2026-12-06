<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use PhpOffice\PhpSpreadsheet\IOFactory;

final class PurchaseImportService
{
    /** @return array{supplier:array<string,string>,items:array<int,array<string,string>>,warnings:array<int,string>,text:string} */
    public static function parse(string $path, string $ext): array
    {
        $ext = strtolower($ext);
        if (in_array($ext, ['csv', 'xls', 'xlsx'], true)) {
            return self::parseSpreadsheet($path);
        }
        if ($ext === 'pdf') {
            return self::parsePdf($path);
        }
        throw new \RuntimeException('Unsupported file type for import.');
    }

    /** @return array{supplier:array<string,string>,items:array<int,array<string,string>>,warnings:array<int,string>,text:string} */
    private static function parseSpreadsheet(string $path): array
    {
        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, true);
        if ($rows === []) {
            throw new \RuntimeException('The uploaded file is empty.');
        }
        $headers = [];
        $items = [];
        $supplier = self::emptySupplier();
        $warnings = [];
        $headerRow = null;
        foreach ($rows as $i => $row) {
            $vals = array_map(fn($v) => trim((string) ($v ?? '')), array_values($row));
            if (count(array_filter($vals, fn($v) => $v !== '')) === 0) { continue; }
            $joined = strtolower(implode(' ', $vals));
            if ($headerRow === null && (str_contains($joined, 'item') || str_contains($joined, 'product') || str_contains($joined, 'sku') || str_contains($joined, 'barcode')) && (str_contains($joined, 'qty') || str_contains($joined, 'quantity') || str_contains($joined, 'amount') || str_contains($joined, 'price'))) {
                $headerRow = $i;
                foreach ($row as $col => $value) {
                    $headers[$col] = self::normalizeHeader((string) $value);
                }
                continue;
            }
            if ($headerRow === null) {
                self::extractSupplierMeta($supplier, $vals);
                continue;
            }
            $mapped = [];
            foreach ($row as $col => $value) {
                $key = $headers[$col] ?? '';
                if ($key !== '') { $mapped[$key] = trim((string) ($value ?? '')); }
            }
            $item = self::mapItem($mapped);
            if ($item !== null) { $items[] = $item; }
        }
        if ($headerRow === null) {
            // fallback: try to interpret columns by position
            foreach ($rows as $row) {
                $vals = array_values(array_map(fn($v) => trim((string) ($v ?? '')), $row));
                if (count(array_filter($vals, fn($v) => $v !== '')) < 2) { continue; }
                self::extractSupplierMeta($supplier, $vals);
                if (count($vals) >= 3 && is_numeric(str_replace(',', '', $vals[1] ?? ''))) {
                    $items[] = [
                        'name' => $vals[0] ?? '',
                        'sku' => '', 'barcode' => '', 'hsn_code' => '',
                        'quantity' => self::num($vals[1] ?? '1'),
                        'unit_price' => self::num($vals[2] ?? '0'),
                        'discount_percent' => self::num($vals[3] ?? '0'),
                        'gst_percent' => self::num($vals[4] ?? '0'),
                        'batch_no' => '', 'expiry_date' => '', 'unit' => '',
                    ];
                }
            }
        }
        if ($items === []) {
            $warnings[] = 'No line items were detected. You can add items manually in the preview.';
        }
        return ['supplier' => $supplier, 'items' => $items, 'warnings' => $warnings, 'text' => ''];
    }

    /** @return array{supplier:array<string,string>,items:array<int,array<string,string>>,warnings:array<int,string>,text:string} */
    private static function parsePdf(string $path): array
    {
        $warnings = [];
        $text = '';
        $pdftotext = self::findCommand('pdftotext');
        if ($pdftotext) {
            $out = [];
            $code = 0;
            $cmd = escapeshellarg($pdftotext) . ' -layout ' . escapeshellarg($path) . ' -';
            @exec($cmd, $out, $code);
            if ($code === 0) { $text = trim(implode("\n", $out)); }
        }
        if ($text === '' && class_exists(\Smalot\PdfParser\Parser::class)) {
            try {
                $parser = new \Smalot\PdfParser\Parser();
                $pdf = $parser->parseFile($path);
                $text = trim((string) $pdf->getText());
            } catch (\Throwable $e) {
                $warnings[] = 'PDF text extraction failed: ' . $e->getMessage();
            }
        }
        $needsOcr = $text === '' || strlen(preg_replace('/\s+/', '', $text)) < 30;
        if ($needsOcr) {
            $ocr = self::ocrPdf($path);
            if ($ocr['text'] !== '') { $text = $ocr['text']; }
            $warnings = array_merge($warnings, $ocr['warnings']);
        }
        $supplier = self::emptySupplier();
        $items = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') { continue; }
            self::extractSupplierMeta($supplier, [$line]);
        }
        $items = self::extractItemsFromText($text);
        if ($items === []) { $items = self::extractItemsByLooseNumbers($text); }
        if ($text === '') {
            $warnings[] = 'Could not extract text from PDF. Install Poppler (pdftotext) for digital PDFs or Tesseract+Imagick/GS for scanned PDFs, or upload CSV/XLSX.';
        } elseif ($items === []) {
            $warnings[] = 'PDF text was extracted, but line items could not be reliably detected. Please review and fill items manually. You can see extracted text below for debugging.';
        }
        return ['supplier' => $supplier, 'items' => $items, 'warnings' => array_values(array_unique($warnings)), 'text' => mb_substr($text, 0, 20000)];
    }

    /** @return array{text:string,warnings:array<int,string>} */
    private static function ocrPdf(string $path): array
    {
        $warnings = [];
        $tesseract = self::findCommand('tesseract');
        if (!$tesseract) {
            return ['text' => '', 'warnings' => ['Scanned PDF/OCR not available: Tesseract is not installed on this server.']];
        }
        $tmp = rtrim(sys_get_temp_dir(), '\\/') . '/pos_ocr_' . bin2hex(random_bytes(4));
        @mkdir($tmp, 0775, true);
        $text = '';
        try {
            $images = [];
            $magick = self::findCommand('magick');
            $gs = self::findCommand('gswin64c') ?: self::findCommand('gs');
            if ($magick) {
                $outPattern = $tmp . '/page.png';
                $cmd = escapeshellarg($magick) . ' -density 200 ' . escapeshellarg($path) . ' -quality 90 ' . escapeshellarg($outPattern);
                @exec($cmd, $o, $code);
                foreach (glob($tmp . '/page*.png') ?: [] as $img) { $images[] = $img; }
            } elseif ($gs) {
                $outPattern = $tmp . '/page-%03d.png';
                $cmd = escapeshellarg($gs) . ' -dSAFER -dBATCH -dNOPAUSE -sDEVICE=png16m -r200 -sOutputFile=' . escapeshellarg($outPattern) . ' ' . escapeshellarg($path);
                @exec($cmd, $o, $code);
                foreach (glob($tmp . '/page-*.png') ?: [] as $img) { $images[] = $img; }
            } else {
                $warnings[] = 'Scanned PDF/OCR requires ImageMagick (magick) or Ghostscript (gswin64c/gs) to rasterize PDF pages.';
                return ['text' => '', 'warnings' => $warnings];
            }
            sort($images);
            $chunks = [];
            foreach (array_slice($images, 0, 5) as $img) {
                $base = $img . '_ocr';
                $cmd = escapeshellarg($tesseract) . ' ' . escapeshellarg($img) . ' ' . escapeshellarg($base) . ' -l eng 2>&1';
                @exec($cmd, $o2, $code2);
                $txtFile = $base . '.txt';
                if (is_file($txtFile)) { $chunks[] = trim((string) file_get_contents($txtFile)); @unlink($txtFile); }
                @unlink($img);
            }
            $text = trim(implode("\n", array_filter($chunks)));
            if ($text === '') { $warnings[] = 'OCR ran but produced no readable text.'; }
        } finally {
            foreach (glob($tmp . '/*') ?: [] as $f) { @unlink($f); }
            @rmdir($tmp);
        }
        return ['text' => $text, 'warnings' => $warnings];
    }

    /** @return array<int,array<string,string>> */
    private static function extractItemsFromText(string $text): array
    {
        $items = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim(preg_replace('/\s+/', ' ', $line));
            if ($line === '' || strlen($line) < 5) { continue; }
            if (preg_match('/^(invoice|bill|gstin|date|total|subtotal|grand total|tax|amount|hsn|sac|cgst|sgst|igst)/i', $line)) { continue; }
            // heuristic: name ... qty price amount or name qty price
            if (preg_match('/^(.+?)\s+(\d+(?:\.\d+)?)\s+(?:[A-Za-z%]{1,10}\s+)?(\d+(?:[.,]\d+)?)\s+(?:(\d+(?:[.,]\d+)?)\s+)?(\d+(?:[.,]\d+)?)$/', $line, $m)) {
                $name = trim(preg_replace('/^\d+[\.\)\- ]+/', '', $m[1]));
                if ($name === '' || is_numeric($name) || strlen($name) < 2) { continue; }
                $items[] = [
                    'name' => $name, 'sku' => '', 'barcode' => '', 'hsn_code' => '',
                    'quantity' => self::num($m[2]), 'unit_price' => self::num($m[3]),
                    'discount_percent' => '0', 'gst_percent' => '0', 'batch_no' => '', 'expiry_date' => '', 'unit' => '',
                ];
            }
        }
        return $items;
    }

    /** @return array<int,array<string,string>> */
    private static function extractItemsByLooseNumbers(string $text): array
    {
        $items = [];
        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $raw = trim(preg_replace('/\s+/', ' ', $line));
            if ($raw === '' || strlen($raw) < 6) { continue; }
            if (preg_match('/\b(total|subtotal|grand total|gstin|invoice|bill no|date|cgst|sgst|igst|tax amount|balance)\b/i', $raw)) { continue; }
            if (!preg_match_all('/\d{1,3}(?:,\d{3})*(?:\.\d+)?|\d+(?:\.\d+)?/', $raw, $m)) { continue; }
            $nums = $m[0];
            if (count($nums) < 2) { continue; }
            $name = trim(preg_replace('/\d{1,3}(?:,\d{3})*(?:\.\d+)?|\d+(?:\.\d+)?/', ' ', $raw));
            $name = trim(preg_replace('/[|:;\-]+/', ' ', $name));
            $name = trim(preg_replace('/\s+/', ' ', $name));
            $name = preg_replace('/^\d+\s*[\.\)\-]\s*/', '', $name);
            if ($name === '' || strlen($name) < 2 || is_numeric($name)) { continue; }
            $qty = self::num($nums[0]);
            $price = self::num($nums[1] ?? $nums[0]);
            $gst = '0';
            foreach ($nums as $n) { $f=(float)str_replace(',','',$n); if ($f>0 && $f<=28 && strpos($n,'.')!==false) { $gst=(string)$f; break; } }
            $items[] = [
                'name' => $name, 'sku'=>'', 'barcode'=>'', 'hsn_code'=>'',
                'quantity' => $qty !== '0' ? $qty : '1', 'unit_price' => $price,
                'discount_percent'=>'0', 'gst_percent'=>$gst, 'batch_no'=>'', 'expiry_date'=>'', 'unit'=>''
            ];
        }
        return $items;
    }

    private static function extractSupplierMeta(array &$supplier, array $vals): void
    {
        $line = implode(' ', $vals);
        if ($supplier['gstin'] === '' && preg_match('/\b([0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z])\b/i', $line, $m)) {
            $supplier['gstin'] = strtoupper($m[1]);
        }
        if ($supplier['phone'] === '' && preg_match('/\b(\+?\d[\d\s\-]{8,14}\d)\b/', $line, $m)) {
            $supplier['phone'] = trim($m[1]);
        }
        if ($supplier['name'] === '' && preg_match('/(?:supplier|vendor|party|from)\s*[:\-]\s*(.+)$/i', $line, $m)) {
            $supplier['name'] = trim($m[1]);
        }
        if ($supplier['bill_no'] === '' && preg_match('/(?:\b(?:supplier|vendor)\s*)?\b(?:bill|invoice)\s*(?:no\.?|number|#)\s*[:\-]?\s*([A-Za-z0-9][A-Za-z0-9\-\/]{0,49})/i', $line, $m)) {
            $supplier['bill_no'] = trim($m[1]);
        }
    }

    /** @param array<string,string> $mapped */
    private static function mapItem(array $mapped): ?array
    {
        $name = trim((string) ($mapped['name'] ?? $mapped['product'] ?? $mapped['item'] ?? $mapped['description'] ?? ''));
        $qty = self::num((string) ($mapped['quantity'] ?? $mapped['qty'] ?? ''));
        $price = self::num((string) ($mapped['unit_price'] ?? $mapped['price'] ?? $mapped['purchase_price'] ?? $mapped['rate'] ?? ''));
        if ($name === '' && $qty === '0' && $price === '0') { return null; }
        if ($name === '') { return null; }
        return [
            'name' => $name,
            'sku' => trim((string) ($mapped['sku'] ?? '')),
            'barcode' => trim((string) ($mapped['barcode'] ?? '')),
            'hsn_code' => trim((string) ($mapped['hsn'] ?? $mapped['hsn_code'] ?? '')),
            'quantity' => $qty !== '0' ? $qty : '1',
            'unit_price' => $price,
            'discount_percent' => self::num((string) ($mapped['discount_percent'] ?? $mapped['discount'] ?? '0')),
            'gst_percent' => self::num((string) ($mapped['gst_percent'] ?? $mapped['gst'] ?? $mapped['tax'] ?? '0')),
            'batch_no' => trim((string) ($mapped['batch'] ?? $mapped['batch_no'] ?? '')),
            'expiry_date' => trim((string) ($mapped['expiry'] ?? $mapped['expiry_date'] ?? '')),
            'unit' => trim((string) ($mapped['unit'] ?? '')),
        ];
    }

    private static function normalizeHeader(string $h): string
    {
        $h = strtolower(trim(preg_replace('/[^a-z0-9]+/', '_', $h), '_'));
        return match (true) {
            in_array($h, ['item','item_name','product','product_name','description','name'], true) => 'name',
            in_array($h, ['qty','quantity'], true) => 'quantity',
            in_array($h, ['rate','price','unit_price','purchase_price','cost','cost_price'], true) => 'unit_price',
            in_array($h, ['gst','gst_percent','tax','tax_percent'], true) => 'gst_percent',
            in_array($h, ['discount','disc','discount_percent'], true) => 'discount_percent',
            in_array($h, ['hsn','hsn_code','hsn_sac'], true) => 'hsn_code',
            in_array($h, ['batch','batch_no','lot'], true) => 'batch_no',
            in_array($h, ['expiry','expiry_date','exp','best_before'], true) => 'expiry_date',
            default => $h,
        };
    }

    private static function num(string $v): string
    {
        $v = str_replace([',', '₹', 'Rs.', 'INR', ' '], '', trim($v));
        if ($v === '' || !is_numeric($v)) { return '0'; }
        return (string) (float) $v;
    }

    /** @return array<string,string> */
    private static function emptySupplier(): array
    {
        return ['name' => '', 'phone' => '', 'gstin' => '', 'address' => '', 'state' => '', 'state_code' => '', 'email' => '', 'bill_no' => ''];
    }

    private static function findCommand(string $cmd): ?string
    {
        $where = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' ? 'where ' : 'command -v ';
        $out = []; $code = 0;
        @exec($where . escapeshellarg($cmd) . ' 2>&1', $out, $code);
        if ($code === 0 && !empty($out[0])) {
            $path = trim((string) $out[0]);
            if ($path !== '' && is_file($path)) { return $path; }
        }
        if (strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
            $candidates = [];
            $env = getenv('PDFTOTEXT_PATH');
            if ($cmd === 'pdftotext' && is_string($env) && trim($env) !== '') { $candidates[] = trim($env); }
            $pf = (string) (getenv('ProgramFiles') ?: 'C:\\Program Files');
            $pf86 = (string) (getenv('ProgramFiles(x86)') ?: 'C:\\Program Files (x86)');
            $local = (string) (getenv('LOCALAPPDATA') ?: '');
            $patterns = [
                $pf . '\\poppler*\\Library\\bin\\' . $cmd . '.exe',
                $pf . '\\poppler*\\bin\\' . $cmd . '.exe',
                $pf86 . '\\poppler*\\Library\\bin\\' . $cmd . '.exe',
                'C:\\poppler*\\Library\\bin\\' . $cmd . '.exe',
                'C:\\tools\\poppler*\\Library\\bin\\' . $cmd . '.exe',
            ];
            if ($local !== '' && $cmd === 'pdftotext') {
                $patterns[] = $local . '\\Microsoft\\WinGet\\Packages\\*Poppler*\\poppler*\\Library\\bin\\pdftotext.exe';
            }
            foreach ($patterns as $pattern) {
                foreach (glob($pattern) ?: [] as $found) { $candidates[] = $found; }
            }
            // common explicit names
            if ($cmd === 'pdftotext') { $candidates[] = 'C:\\xampp\\poppler\\Library\\bin\\pdftotext.exe'; }
            foreach ($candidates as $candidate) {
                if (is_string($candidate) && $candidate !== '' && is_file($candidate)) { return $candidate; }
            }
        }
        return null;
    }
}
