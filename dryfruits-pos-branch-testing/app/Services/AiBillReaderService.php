<?php
declare(strict_types=1);

namespace App\Services;

use Closure;
use PDO;
use RuntimeException;

/**
 * Extracts structured supplier and line-item data from supplier purchase bills
 * (PDFs and bill images) using OpenAI's Responses API (/v1/responses) with
 * GPT-6.1 Terra and Strict JSON Schema Structured Outputs.
 */
final class AiBillReaderService
{
    public const TOKEN_PREFIX = 'ENC1:';
    public const ENDPOINT = 'https://api.openai.com/v1/responses';
    public const DEFAULT_MODEL = 'gpt-6.1-terra';

    /** @var array<string,string> */
    public const SUPPORTED_MODELS = [
        'gpt-6.1-terra' => 'GPT-6.1 Terra (Recommended — Best for PDF & scanned bill tables)',
        'gpt-6-luna' => 'GPT-6 Luna (Economy — 10x cheaper for clean digital PDFs)',
        'gpt-6.2-sol' => 'GPT-6.2 Sol (General agentic tier)',
        'gpt-6.3-astra' => 'GPT-6.3 Astra (Flagship tier)',
    ];

    private PDO $pdo;
    private ?string $cryptoKey = null;
    /** @var (Closure(string,array<int,string>,string):array{0:int,1:string})|null */
    private ?Closure $httpClient;

    /**
     * @param (Closure(string,array<int,string>,string):array{0:int,1:string})|null $httpClient
     */
    public function __construct(PDO $pdo, ?Closure $httpClient = null)
    {
        $this->pdo = $pdo;
        $this->httpClient = $httpClient;
    }

    /** @return array{enabled:string,model:string,api_key:string} */
    public function config(): array
    {
        $model = trim(settings_get($this->pdo, 'ai_bill_reader_model', self::DEFAULT_MODEL));
        if (!isset(self::SUPPORTED_MODELS[$model])) {
            $model = self::DEFAULT_MODEL;
        }
        $storedKey = settings_get($this->pdo, 'ai_bill_reader_api_key', '');
        $plainKey = $this->decryptSecret($storedKey);
        if ($plainKey === '') {
            $envKey = trim((string) (getenv('OPENAI_API_KEY') ?: ''));
            if ($envKey !== '') {
                $plainKey = $envKey;
            }
        }

        return [
            'enabled' => settings_get($this->pdo, 'ai_bill_reader_enabled', '1') === '1' ? '1' : '0',
            'model' => $model,
            'api_key' => $plainKey,
        ];
    }

    public function isConfigured(): bool
    {
        $cfg = $this->config();
        return $cfg['enabled'] === '1' && $cfg['api_key'] !== '';
    }

    public function maskedKey(): string
    {
        $key = $this->config()['api_key'];
        if ($key === '') {
            return '';
        }
        $len = strlen($key);
        if ($len <= 10) {
            return str_repeat('*', $len);
        }
        return substr($key, 0, 7) . str_repeat('*', max(4, min(16, $len - 11))) . substr($key, -4);
    }

    public function saveConfig(bool $enabled, string $model, ?string $newApiKey = null, bool $clearKey = false): void
    {
        if (!isset(self::SUPPORTED_MODELS[$model])) {
            $model = self::DEFAULT_MODEL;
        }
        settings_set($this->pdo, 'ai_bill_reader_enabled', $enabled ? '1' : '0', 'ai_bill_reader');
        settings_set($this->pdo, 'ai_bill_reader_model', $model, 'ai_bill_reader');

        if ($clearKey) {
            settings_set($this->pdo, 'ai_bill_reader_api_key', '', 'ai_bill_reader');
        } elseif ($newApiKey !== null && trim($newApiKey) !== '') {
            $encrypted = $this->encryptSecret(trim($newApiKey));
            settings_set($this->pdo, 'ai_bill_reader_api_key', $encrypted, 'ai_bill_reader');
        }
    }

    /** @return array{model:string,latency_ms:int,reply:string} */
    public function testConnection(?string $overrideKey = null, ?string $overrideModel = null): array
    {
        $cfg = $this->config();
        $apiKey = ($overrideKey !== null && trim($overrideKey) !== '') ? trim($overrideKey) : $cfg['api_key'];
        $model = ($overrideModel !== null && isset(self::SUPPORTED_MODELS[$overrideModel])) ? $overrideModel : $cfg['model'];

        if ($apiKey === '') {
            throw new RuntimeException('Enter your OpenAI API key (sk-...) before testing the connection.');
        }

        $payload = [
            'model' => $model,
            'input' => [
                [
                    'role' => 'user',
                    'content' => [
                        ['type' => 'input_text', 'text' => 'Reply with the single word READY.'],
                    ],
                ],
            ],
        ];

        $started = microtime(true);
        [$status, $rawBody] = $this->postJson(self::ENDPOINT, $apiKey, $payload, 25);
        $latencyMs = (int) round((microtime(true) - $started) * 1000);

        $decoded = json_decode($rawBody, true);
        if ($status < 200 || $status >= 300 || !is_array($decoded)) {
            throw new RuntimeException($this->extractApiError($status, $rawBody, $decoded));
        }

        $reply = trim($this->extractOutputText($decoded));
        return [
            'model' => (string) ($decoded['model'] ?? $model),
            'latency_ms' => $latencyMs,
            'reply' => $reply !== '' ? $reply : 'READY',
        ];
    }

    /**
     * @return array{
     *   model:string,
     *   supplier:array<string,string>,
     *   bill:array<string,mixed>,
     *   items:array<int,array<string,mixed>>,
     *   warnings:array<int,string>
     * }
     */
    public function extractFromFile(string $filePath, string $originalName, string $mimeType): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException('Uploaded bill file could not be read.');
        }

        $cfg = $this->config();
        if ($cfg['enabled'] !== '1' || $cfg['api_key'] === '') {
            throw new RuntimeException('AI Bill Reader is not configured yet. Add your OpenAI API key in Settings → AI Bill Reader.');
        }

        $bytes = file_get_contents($filePath);
        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('Uploaded bill file is empty.');
        }

        $shopRow = $this->pdo->query('SELECT shop_name, legal_name, gstin FROM shop_settings WHERE id = 1')->fetch() ?: [];
        $buyerName = trim((string) ($shopRow['shop_name'] ?? 'Sri Raani Dry Fruits Traders'));
        $buyerGstin = trim((string) ($shopRow['gstin'] ?? ''));

        $base64 = base64_encode($bytes);
        $safeFilename = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($originalName)) ?: 'supplier_bill.pdf';

        $contentBlocks = [];
        if ($mimeType === 'application/pdf') {
            $contentBlocks[] = [
                'type' => 'input_file',
                'filename' => $safeFilename,
                'file_data' => 'data:application/pdf;base64,' . $base64,
            ];
        } elseif (in_array($mimeType, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            $contentBlocks[] = [
                'type' => 'input_image',
                'image_url' => 'data:' . $mimeType . ';base64,' . $base64,
                'detail' => 'high',
            ];
        } else {
            throw new RuntimeException('Unsupported file format for AI extraction. Upload a PDF, JPG, PNG, or WebP file.');
        }

        $contentBlocks[] = [
            'type' => 'input_text',
            'text' => $this->buildPrompt($buyerName, $buyerGstin),
        ];

        $payload = [
            'model' => $cfg['model'],
            'input' => [
                [
                    'role' => 'user',
                    'content' => $contentBlocks,
                ],
            ],
            'text' => [
                'format' => [
                    'type' => 'json_schema',
                    'name' => 'purchase_bill_extraction',
                    'strict' => true,
                    'schema' => $this->responseJsonSchema(),
                ],
            ],
        ];

        [$status, $rawBody] = $this->postJson(self::ENDPOINT, $cfg['api_key'], $payload, 90);
        $decoded = json_decode($rawBody, true);
        if ($status < 200 || $status >= 300 || !is_array($decoded)) {
            throw new RuntimeException($this->extractApiError($status, $rawBody, $decoded));
        }

        $jsonText = trim($this->extractOutputText($decoded));
        if ($jsonText === '') {
            throw new RuntimeException('AI model returned an empty response for this bill.');
        }

        $parsed = json_decode($jsonText, true);
        if (!is_array($parsed)) {
            throw new RuntimeException('AI model response could not be parsed as structured JSON.');
        }

        return $this->normalizeExtractedData($parsed, (string) ($decoded['model'] ?? $cfg['model']));
    }

    private function buildPrompt(string $buyerName, string $buyerGstin): string
    {
        $buyerContext = "The BUYER (our shop receiving the goods) is \"{$buyerName}\""
            . ($buyerGstin !== '' ? " with GSTIN \"{$buyerGstin}\"" : '')
            . '. Do NOT put the buyer details as the supplier; extract the SELLER / VENDOR / SUPPLIER who issued this invoice.';

        return <<<PROMPT
Extract all purchase invoice details and line items from this supplier bill accurately.
{$buyerContext}

Rules for Indian GST & Dry Fruits / Wholesale Bills:
1. Supplier details: Extract seller business name, seller 15-character GSTIN (if printed), phone number, address, state name, and 2-digit Indian GST state code (e.g., "33" for Tamil Nadu, "29" for Karnataka; derive from first 2 digits of seller GSTIN if available).
2. Bill metadata:
   - supplier_bill_no: Invoice number / Bill number printed on the bill.
   - purchase_date: Invoice date converted strictly to YYYY-MM-DD (if missing, return "").
   - gst_applicable: true if this is a Tax/GST invoice or has CGST/SGST/IGST; false for pure cash/estimate/non-GST bills with zero tax.
   - bill_discount: Overall bill-level discount in INR (0 if discounts are already per line item or none).
   - freight: Freight, transport, shipping, delivery, or hamali charges in INR (0 if none).
   - additional_charges: Packing, forwarding, or other extra charges in INR excluding tax and round-off (0 if none).
3. Line items:
   - Extract every purchased product row in order. Do NOT include subtotal, tax summary, total, or transport rows as product items.
   - name: Clean product name (e.g., "CASHEW W320", "ALMOND CALIFORNIA", "PISTA GREEN"). Strip row serial numbers like "1." or "S.No".
   - hsn_code: HSN code string (e.g., "0801", "0802") or "".
   - quantity: Exact numeric quantity purchased (e.g., if "25 Kg" -> quantity 25, unit "kg"; if "10 Bags x 10 Kg = 100 Kg" and rate is per Kg -> quantity 100, unit "kg").
   - unit: Unit symbol matching the rate basis ("kg", "g", "100g", "250g", "500g", "pkt", "box", "pc"). Use "kg" for KGS/KILOGRAM, "g" for GMS/GRAM, "pc" for PCS/NOS, "pkt" for PACK/PACKET, "box" for BOX/CTN/TIN.
   - unit_price: Numeric unit rate matching the quantity & unit.
   - price_inclusive: false if GST (CGST+SGST or IGST) is added on top of taxable value (standard Indian B2B GST invoice); true ONLY if the printed unit rate explicitly includes GST.
   - discount_percent: Line discount percentage (0 to 100). If a line discount is given as a flat rupee amount, convert it to a percentage of (quantity * unit_price).
   - gst_percent: Total GST percentage on that item (must be one of 0, 5, 12, 18, 28). IMPORTANT: If the bill shows CGST 2.5% + SGST 2.5%, the total gst_percent is 5 (sum of CGST% + SGST%). If CGST 6% + SGST 6%, gst_percent is 12.
   - batch_no: Batch or lot number if printed, else "".
   - expiry_date: Expiry or best-before date in YYYY-MM-DD if printed, else "".
PROMPT;
    }

    /** @return array<string,mixed> */
    private function responseJsonSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'supplier_name' => ['type' => 'string'],
                'supplier_gstin' => ['type' => 'string'],
                'supplier_phone' => ['type' => 'string'],
                'supplier_address' => ['type' => 'string'],
                'supplier_state' => ['type' => 'string'],
                'supplier_state_code' => ['type' => 'string'],
                'supplier_bill_no' => ['type' => 'string'],
                'purchase_date' => ['type' => 'string'],
                'gst_applicable' => ['type' => 'boolean'],
                'bill_discount' => ['type' => 'number'],
                'freight' => ['type' => 'number'],
                'additional_charges' => ['type' => 'number'],
                'notes' => ['type' => 'string'],
                'items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'name' => ['type' => 'string'],
                            'hsn_code' => ['type' => 'string'],
                            'quantity' => ['type' => 'number'],
                            'unit' => ['type' => 'string'],
                            'unit_price' => ['type' => 'number'],
                            'price_inclusive' => ['type' => 'boolean'],
                            'discount_percent' => ['type' => 'number'],
                            'gst_percent' => ['type' => 'number'],
                            'batch_no' => ['type' => 'string'],
                            'expiry_date' => ['type' => 'string'],
                        ],
                        'required' => [
                            'name',
                            'hsn_code',
                            'quantity',
                            'unit',
                            'unit_price',
                            'price_inclusive',
                            'discount_percent',
                            'gst_percent',
                            'batch_no',
                            'expiry_date',
                        ],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => [
                'supplier_name',
                'supplier_gstin',
                'supplier_phone',
                'supplier_address',
                'supplier_state',
                'supplier_state_code',
                'supplier_bill_no',
                'purchase_date',
                'gst_applicable',
                'bill_discount',
                'freight',
                'additional_charges',
                'notes',
                'items',
            ],
            'additionalProperties' => false,
        ];
    }

    /**
     * @param array<string,mixed> $parsed
     * @return array{
     *   model:string,
     *   supplier:array<string,string>,
     *   bill:array<string,mixed>,
     *   items:array<int,array<string,mixed>>,
     *   warnings:array<int,string>
     * }
     */
    private function normalizeExtractedData(array $parsed, string $modelUsed): array
    {
        $warnings = [];
        $gstin = GstinLookupService::normalizeGstin((string) ($parsed['supplier_gstin'] ?? ''));
        $stateCode = strtoupper(trim((string) ($parsed['supplier_state_code'] ?? '')));
        if ($stateCode === '' && $gstin !== '' && preg_match('/^\d{2}/', $gstin)) {
            $stateCode = substr($gstin, 0, 2);
        }
        $stateName = trim((string) ($parsed['supplier_state'] ?? ''));
        if ($stateCode === '' && $stateName !== '') {
            $stateCode = GstinLookupService::stateCodeFromName($stateName);
        }
        if ($stateName === '' && $stateCode !== '') {
            $stateName = GstinLookupService::stateName($stateCode);
        }

        $rawDate = trim((string) ($parsed['purchase_date'] ?? ''));
        $purchaseDate = '';
        if ($rawDate !== '') {
            $ts = strtotime($rawDate);
            if ($ts !== false) {
                $purchaseDate = date('Y-m-d', $ts);
            }
        }

        $allowedGst = [0, 5, 12, 18, 28];
        $items = [];
        foreach ((array) ($parsed['items'] ?? []) as $rawItem) {
            if (!is_array($rawItem)) {
                continue;
            }
            $name = trim((string) ($rawItem['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $qty = max(0.0001, round((float) ($rawItem['quantity'] ?? 1), 4));
            $price = max(0.0, round((float) ($rawItem['unit_price'] ?? 0), 2));
            $disc = max(0.0, min(100.0, round((float) ($rawItem['discount_percent'] ?? 0), 2)));

            $rawGst = (float) ($rawItem['gst_percent'] ?? 0);
            $nearestGst = 0;
            $bestDiff = 999.0;
            foreach ($allowedGst as $rate) {
                $diff = abs($rawGst - $rate);
                if ($diff < $bestDiff) {
                    $bestDiff = $diff;
                    $nearestGst = $rate;
                }
            }

            $expiry = '';
            $rawExpiry = trim((string) ($rawItem['expiry_date'] ?? ''));
            if ($rawExpiry !== '') {
                $expTs = strtotime($rawExpiry);
                if ($expTs !== false) {
                    $expiry = date('Y-m-d', $expTs);
                }
            }

            $items[] = [
                'name' => $name,
                'hsn_code' => trim((string) ($rawItem['hsn_code'] ?? '')),
                'quantity' => $qty,
                'unit' => trim((string) ($rawItem['unit'] ?? '')),
                'unit_price' => $price,
                'price_inclusive' => !empty($rawItem['price_inclusive']) ? '1' : '0',
                'discount_percent' => $disc,
                'gst_percent' => (string) $nearestGst,
                'batch_no' => trim((string) ($rawItem['batch_no'] ?? '')),
                'expiry_date' => $expiry,
            ];
        }

        if ($items === []) {
            $warnings[] = 'No line items were detected in the uploaded bill. Please verify the document is legible.';
        }

        return [
            'model' => $modelUsed,
            'supplier' => [
                'name' => trim((string) ($parsed['supplier_name'] ?? '')),
                'gstin' => $gstin,
                'phone' => trim((string) ($parsed['supplier_phone'] ?? '')),
                'address' => trim((string) ($parsed['supplier_address'] ?? '')),
                'state' => $stateName,
                'state_code' => $stateCode,
            ],
            'bill' => [
                'supplier_bill_no' => trim((string) ($parsed['supplier_bill_no'] ?? '')),
                'purchase_date' => $purchaseDate,
                'gst_applicable' => array_key_exists('gst_applicable', $parsed)
                    ? (!empty($parsed['gst_applicable']) ? '1' : '0')
                    : '1',
                'bill_discount' => max(0.0, round((float) ($parsed['bill_discount'] ?? 0), 2)),
                'freight' => max(0.0, round((float) ($parsed['freight'] ?? 0), 2)),
                'additional_charges' => max(0.0, round((float) ($parsed['additional_charges'] ?? 0), 2)),
                'notes' => trim((string) ($parsed['notes'] ?? '')),
            ],
            'items' => $items,
            'warnings' => $warnings,
        ];
    }

    /** @param array<string,mixed> $decoded */
    private function extractOutputText(array $decoded): string
    {
        if (isset($decoded['output_text']) && is_string($decoded['output_text']) && trim($decoded['output_text']) !== '') {
            return $decoded['output_text'];
        }
        $chunks = [];
        foreach ((array) ($decoded['output'] ?? []) as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (($item['type'] ?? '') === 'output_text' && isset($item['text']) && is_string($item['text'])) {
                $chunks[] = $item['text'];
                continue;
            }
            foreach ((array) ($item['content'] ?? []) as $block) {
                if (!is_array($block)) {
                    continue;
                }
                if (in_array((string) ($block['type'] ?? ''), ['output_text', 'text'], true) && isset($block['text']) && is_string($block['text'])) {
                    $chunks[] = $block['text'];
                }
            }
        }
        return implode("\n", $chunks);
    }

    /** @param mixed $decoded */
    private function extractApiError(int $status, string $rawBody, mixed $decoded): string
    {
        if ($status === 0) {
            return 'Could not connect to OpenAI API (network timeout or DNS failure).';
        }
        $msg = '';
        if (is_array($decoded) && isset($decoded['error'])) {
            if (is_array($decoded['error']) && isset($decoded['error']['message'])) {
                $msg = trim((string) $decoded['error']['message']);
            } elseif (is_string($decoded['error'])) {
                $msg = trim($decoded['error']);
            }
        }
        if ($status === 401) {
            return 'Invalid OpenAI API key (HTTP 401). Check your sk-... secret key in Settings → AI Bill Reader.';
        }
        if ($status === 429) {
            return 'OpenAI rate limit or credit balance reached (HTTP 429): ' . ($msg !== '' ? $msg : 'Check your OpenAI Billing balance.');
        }
        return 'OpenAI API error (HTTP ' . $status . ')' . ($msg !== '' ? ': ' . $msg : '.');
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{0:int,1:string}
     */
    private function postJson(string $url, string $apiKey, array $payload, int $timeoutSeconds): array
    {
        $jsonBody = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($jsonBody === false) {
            throw new RuntimeException('Could not encode AI request payload.');
        }

        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Bearer ' . $apiKey,
        ];

        if ($this->httpClient !== null) {
            $res = ($this->httpClient)($url, $headers, $jsonBody);
            return [(int) ($res[0] ?? 0), (string) ($res[1] ?? '')];
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $jsonBody,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HEADER => false,
                CURLOPT_TIMEOUT => $timeoutSeconds,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            return [$status, $body === false ? '' : (string) $body];
        }

        $context = stream_context_create(['https' => [
            'method' => 'POST',
            'header' => implode("\r\n", $headers) . "\r\n",
            'content' => $jsonBody,
            'timeout' => $timeoutSeconds,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($url, false, $context);
        $status = 0;
        if (isset($http_response_header[0]) && preg_match('/HTTP\/\S+\s+(\d{3})/', $http_response_header[0], $match)) {
            $status = (int) $match[1];
        }
        return [$status, $body === false ? '' : $body];
    }

    public function encryptSecret(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plain, 'aes-256-cbc', $this->cryptoKey(), 0, $iv);
        if ($cipher === false) {
            return '';
        }
        return self::TOKEN_PREFIX . base64_encode($iv . $cipher);
    }

    public function decryptSecret(string $stored): string
    {
        if ($stored === '') {
            return '';
        }
        if (!str_starts_with($stored, self::TOKEN_PREFIX)) {
            return $stored;
        }
        $raw = base64_decode(substr($stored, strlen(self::TOKEN_PREFIX)), true);
        if ($raw === false || strlen($raw) <= 16) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 16), 'aes-256-cbc', $this->cryptoKey(), 0, substr($raw, 0, 16));
        return $plain === false ? '' : $plain;
    }

    private function cryptoKey(): string
    {
        if ($this->cryptoKey !== null) {
            return $this->cryptoKey;
        }
        $stored = (string) config('app', 'key');
        if ($stored === '') {
            $stored = settings_get($this->pdo, 'ai_bill_reader_crypto_key', '');
        }
        if ($stored === '') {
            $stored = base64_encode(random_bytes(32));
            settings_set($this->pdo, 'ai_bill_reader_crypto_key', $stored, 'ai_bill_reader');
        }
        $decoded = base64_decode($stored, true);
        $this->cryptoKey = $decoded !== false && strlen($decoded) === 32
            ? $decoded
            : hash('sha256', $stored, true);
        return $this->cryptoKey;
    }
}
