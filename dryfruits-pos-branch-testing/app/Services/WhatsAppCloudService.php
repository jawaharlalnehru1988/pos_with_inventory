<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\WhatsAppMessage;
use Closure;
use PDO;
use Throwable;

/**
 * Official Meta WhatsApp Cloud API integration.
 *
 * Sends approved utility templates for completed sale and purchase bills,
 * records every attempt in whatsapp_messages and processes delivery webhooks.
 */
final class WhatsAppCloudService
{
    public const TOKEN_PREFIX = 'ENC1:';

    private PDO $pdo;
    private ?string $cryptoKey = null;
    private ?array $cachedConfig = null;
    /** @var Closure(string,array<string,mixed>,string):array{0:int,1:string}|null */
    private ?Closure $httpClient;

    /**
     * @param (Closure(string,array<string,mixed>,string):array{0:int,1:string})|null $httpClient
     *        Injectable only for tests; production always uses the real Graph API.
     */
    public function __construct(PDO $pdo, ?Closure $httpClient = null)
    {
        $this->pdo = $pdo;
        $this->httpClient = $httpClient;
    }

    /** @return array<string,string> */
    public function config(): array
    {
        if ($this->cachedConfig !== null) {
            return $this->cachedConfig;
        }

        $this->cachedConfig = [
            'enabled' => settings_get($this->pdo, 'whatsapp_enabled', '1') === '1' ? '1' : '0',
            'access_token' => settings_get($this->pdo, 'whatsapp_access_token', ''),
            'phone_number_id' => trim(settings_get($this->pdo, 'whatsapp_phone_number_id', '')),
            'business_account_id' => trim(settings_get($this->pdo, 'whatsapp_business_account_id', '')),
            'api_version' => trim(settings_get($this->pdo, 'whatsapp_api_version', 'v24.0')) ?: 'v24.0',
            'webhook_verify_token' => settings_get($this->pdo, 'whatsapp_webhook_verify_token', ''),
            'app_secret' => settings_get($this->pdo, 'whatsapp_app_secret', ''),
            'sale_template' => trim(settings_get($this->pdo, 'whatsapp_sale_template', 'sale_bill')) ?: 'sale_bill',
            'purchase_template' => trim(settings_get($this->pdo, 'whatsapp_purchase_template', 'purchase_bill')) ?: 'purchase_bill',
            'offer_template' => trim(settings_get($this->pdo, 'whatsapp_offer_template', 'product_offer')) ?: 'product_offer',
            'language_code' => trim(settings_get($this->pdo, 'whatsapp_language_code', 'en')) ?: 'en',
            'require_opt_in' => settings_get($this->pdo, 'whatsapp_require_opt_in', '1') === '1' ? '1' : '0',
            'auto_send_sale' => settings_get($this->pdo, 'whatsapp_auto_send_sale', '1') === '1' ? '1' : '0',
            'auto_send_purchase' => settings_get($this->pdo, 'whatsapp_auto_send_purchase', '1') === '1' ? '1' : '0',
            'shop_name' => (string) ($this->shop()['shop_name'] ?? ''),
        ];
        return $this->cachedConfig;
    }

    public function isConfigured(): bool
    {
        $config = $this->config();
        return $config['enabled'] === '1'
            && $config['phone_number_id'] !== ''
            && $this->decryptToken($config['access_token']) !== '';
    }

    public function maskedToken(): string
    {
        $token = $this->decryptToken($this->config()['access_token']);
        if ($token === '') {
            return '';
        }
        return whatsapp_cloud_mask_token($token);
    }

    public function encryptToken(string $plain): string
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

    public function decryptToken(string $stored): string
    {
        if ($stored === '') {
            return '';
        }
        if (!str_starts_with($stored, self::TOKEN_PREFIX)) {
            return $stored;
        }
        $encoded = substr($stored, strlen(self::TOKEN_PREFIX));
        $raw = base64_decode($encoded, true);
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
            $stored = settings_get($this->pdo, 'whatsapp_crypto_key', '');
        }
        if ($stored === '') {
            $stored = base64_encode(random_bytes(32));
            settings_set($this->pdo, 'whatsapp_crypto_key', $stored, 'whatsapp');
        }
        $decoded = base64_decode($stored, true);
        $this->cryptoKey = $decoded !== false && strlen($decoded) === 32
            ? $decoded
            : hash('sha256', $stored, true);
        return $this->cryptoKey;
    }

    /** @return array<string,mixed>|null */
    private function shop(): ?array
    {
        $row = $this->pdo->query('SELECT * FROM shop_settings WHERE id = 1')->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Send a completed sale bill. Returns a result array instead of throwing so
     * a messaging failure can never roll back or block a completed POS sale.
     *
     * @return array{ok:bool,skipped?:bool,message?:string,error?:string,log_id?:int,message_id?:string}
     */
    public function sendSaleBill(int $saleId, ?int $userId, bool $force = false): array
    {
        $sale = Sale::find($this->pdo, $saleId);
        if ($sale === null) {
            return $this->result(false, 'Sale bill not found.');
        }
        if (!$force && (string) $sale['status'] !== 'completed') {
            return $this->skip('Only completed sale bills are sent automatically.');
        }
        if (!$force && $this->config()['auto_send_sale'] !== '1') {
            return $this->skip('Automatic sale bill sending is disabled.');
        }
        if (!$this->recipientAllowed((int) ($sale['customer_id'] ?? 0), (string) ($sale['customer_phone'] ?? ''))) {
            return $this->skip('Recipient has no usable WhatsApp number or has not opted in.');
        }
        if (!$this->isConfigured()) {
            return $this->result(false, 'WhatsApp Cloud API is not configured. Add the access token and phone number ID in settings.');
        }

        $date = !empty($sale['sale_date']) ? date('d M Y', strtotime((string) $sale['sale_date'])) : date('d M Y');
        $parameters = [
            (string) ($sale['invoice_no'] ?? ''),
            $date,
            (string) ($sale['customer_name'] ?? 'Customer'),
            $this->amount($sale['total'] ?? 0),
            $this->amount($sale['paid_amount'] ?? 0),
            $this->amount($sale['balance'] ?? 0),
            $this->config()['shop_name'],
        ];

        $result = $this->sendTemplate(
            (string) ($sale['customer_phone'] ?? ''),
            $this->config()['sale_template'],
            $parameters,
            'sale',
            $saleId,
            (int) ($sale['customer_id'] ?? 0) > 0 ? (int) $sale['customer_id'] : null,
            null,
            $userId
        );
        $this->audit($userId, 'sale', $saleId, $result, (string) ($sale['invoice_no'] ?? ''));
        return $result;
    }

    /**
     * Send a recorded purchase bill to the supplier.
     *
     * @return array{ok:bool,skipped?:bool,message?:string,error?:string,log_id?:int,message_id?:string}
     */
    public function sendPurchaseBill(int $purchaseId, ?int $userId, bool $force = false): array
    {
        $purchase = Purchase::find($this->pdo, $purchaseId);
        if ($purchase === null) {
            return $this->result(false, 'Purchase bill not found.');
        }
        if (!$force && $this->config()['auto_send_purchase'] !== '1') {
            return $this->skip('Automatic purchase bill sending is disabled.');
        }
        if (!$this->recipientAllowed((int) ($purchase['supplier_id'] ?? 0), (string) ($purchase['supplier_phone'] ?? ''), 'supplier')) {
            return $this->skip('Supplier has no usable WhatsApp number or has not opted in.');
        }
        if (!$this->isConfigured()) {
            return $this->result(false, 'WhatsApp Cloud API is not configured. Add the access token and phone number ID in settings.');
        }

        $date = !empty($purchase['purchase_date']) ? date('d M Y', strtotime((string) $purchase['purchase_date'])) : date('d M Y');
        $parameters = [
            (string) ($purchase['purchase_no'] ?? ''),
            $date,
            (string) ($purchase['supplier_name'] ?? 'Supplier'),
            (string) ($purchase['supplier_bill_no'] ?? '-'),
            $this->amount($purchase['total'] ?? 0),
            $this->amount($purchase['paid_amount'] ?? 0),
            $this->amount($purchase['balance'] ?? 0),
            $this->config()['shop_name'],
        ];

        $result = $this->sendTemplate(
            (string) ($purchase['supplier_phone'] ?? ''),
            $this->config()['purchase_template'],
            $parameters,
            'purchase',
            $purchaseId,
            null,
            (int) ($purchase['supplier_id'] ?? 0) > 0 ? (int) $purchase['supplier_id'] : null,
            $userId
        );
        $this->audit($userId, 'purchase', $purchaseId, $result, (string) ($purchase['purchase_no'] ?? ''));
        return $result;
    }

    /** @return array{ok:bool,skipped?:bool,message?:string,error?:string,log_id?:int,message_id?:string} */
    public function sendProductOffer(array $product, float $regularPrice, float $offerPrice, string $phone, ?int $userId): array
    {
        if (!$this->isConfigured()) {
            return $this->result(false, 'WhatsApp Cloud API is not configured.');
        }
        if (whatsapp_number($phone) === '') {
            return $this->result(false, 'Enter a valid WhatsApp number for the offer.');
        }
        if (!$this->phoneOptedIn($phone)) {
            return $this->skip('This number is not an opted-in customer, so no offer was sent.');
        }
        $parameters = [
            (string) ($product['name'] ?? 'Product'),
            (string) ($product['sku'] ?? '-'),
            $this->amount($regularPrice),
            $this->amount($offerPrice),
            $this->config()['shop_name'],
        ];
        $result = $this->sendTemplate($phone, $this->config()['offer_template'], $parameters, 'offer', 0, null, null, $userId);
        $this->audit($userId, 'offer', 0, $result, (string) ($product['name'] ?? 'Product'));
        return $result;
    }

    /**
     * Send a sale invoice PDF directly as a WhatsApp document via Meta Cloud API.
     *
     * @return array{ok:bool,skipped?:bool,message?:string,error?:string,log_id?:int,message_id?:string}
     */
    public function sendSaleDocument(int $saleId, string $pdfUrl, ?int $userId): array
    {
        $sale = Sale::find($this->pdo, $saleId);
        if ($sale === null) {
            return $this->result(false, 'Sale bill not found.');
        }
        if (!$this->isConfigured()) {
            return $this->result(false, 'WhatsApp Cloud API is not configured.');
        }
        $number = whatsapp_number((string) ($sale['customer_phone'] ?? ''));
        if ($number === '') {
            return $this->skip('No valid customer WhatsApp number is available.');
        }

        $config = $this->config();
        $invoiceNo = (string) ($sale['invoice_no'] ?? ('INV-' . $saleId));
        $filename = preg_replace('/[^A-Za-z0-9._-]+/', '-', $invoiceNo) . '.pdf';
        $caption = $config['shop_name'] . ' — Invoice ' . $invoiceNo . ' (Total: Rs ' . $this->amount($sale['total'] ?? 0) . ')';

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $number,
            'type' => 'document',
            'document' => [
                'link' => $pdfUrl,
                'filename' => $filename,
                'caption' => $caption,
            ],
        ];
        $requestJson = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $logId = WhatsAppMessage::create($this->pdo, [
            'direction' => 'outbound',
            'recipient' => $number,
            'reference_type' => 'sale',
            'reference_id' => $saleId,
            'customer_id' => (int) ($sale['customer_id'] ?? 0) > 0 ? (int) $sale['customer_id'] : null,
            'supplier_id' => null,
            'template_name' => 'document_pdf',
            'status' => 'queued',
            'request_payload' => $requestJson === false ? null : $requestJson,
            'sent_by' => $userId,
            'sent_at' => date('Y-m-d H:i:s'),
        ]);

        $url = whatsapp_cloud_graph_url($config['api_version'], $config['phone_number_id']);
        [$httpStatus, $responseBody] = $this->postJson($url, $payload, $this->decryptToken($config['access_token']));
        $responseJson = json_decode($responseBody, true);
        $responseForLog = $responseBody !== '' ? mb_substr($responseBody, 0, 8000) : null;
        $messageId = is_array($responseJson) ? (string) ($responseJson['messages'][0]['id'] ?? '') : '';
        $error = '';
        if ($httpStatus < 200 || $httpStatus >= 300) {
            $error = is_array($responseJson)
                ? (string) ($responseJson['error']['message'] ?? 'Meta API returned HTTP ' . $httpStatus)
                : 'Meta API returned HTTP ' . $httpStatus . ': ' . mb_substr($responseBody, 0, 300);
        } elseif ($messageId === '') {
            $error = 'Meta API accepted the request but returned no message ID.';
        }

        if ($error === '') {
            WhatsAppMessage::markStatus($this->pdo, $logId, 'sent', null, $messageId, $responseForLog);
            $result = [
                'ok' => true,
                'message' => 'PDF invoice sent to customer WhatsApp via Cloud API.',
                'log_id' => $logId,
                'message_id' => $messageId,
            ];
            $this->audit($userId, 'sale', $saleId, $result, $invoiceNo);
            return $result;
        }

        WhatsAppMessage::markStatus($this->pdo, $logId, 'failed', $error, null, $responseForLog);
        return [
            'ok' => false,
            'error' => $error,
            'log_id' => $logId,
        ];
    }

    /** @return array{ok:bool,skipped?:bool,message?:string,error?:string,log_id?:int,message_id?:string} */
    public function sendTest(string $phone, ?int $userId): array
    {
        if (!$this->isConfigured()) {
            return $this->result(false, 'WhatsApp Cloud API is not configured.');
        }
        if (whatsapp_number($phone) === '') {
            return $this->result(false, 'Enter a valid WhatsApp number.');
        }
        $parameters = [
            'Test message',
            'TEST-' . date('YmdHis'),
            $this->amount(0),
            $this->amount(0),
            $this->config()['shop_name'],
        ];
        $result = $this->sendTemplate($phone, $this->config()['offer_template'], $parameters, 'test', 0, null, null, $userId);
        $this->audit($userId, 'test', 0, $result, whatsapp_number($phone));
        return $result;
    }

    /**
     * @param array<int,string> $parameters
     * @return array{ok:bool,skipped?:bool,message?:string,error?:string,log_id?:int,message_id?:string}
     */
    private function sendTemplate(
        string $recipient,
        string $template,
        array $parameters,
        string $referenceType,
        int $referenceId,
        ?int $customerId,
        ?int $supplierId,
        ?int $userId
    ): array {
        $number = whatsapp_number($recipient);
        if ($number === '') {
            return $this->result(false, 'No valid recipient number is available.');
        }

        $config = $this->config();
        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $number,
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => $config['language_code']],
                'components' => [[
                    'type' => 'body',
                    'parameters' => array_map(static fn (string $value): array => [
                        'type' => 'text',
                        'text' => $value,
                    ], $parameters),
                ]],
            ],
        ];
        $requestJson = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $logId = WhatsAppMessage::create($this->pdo, [
            'direction' => 'outbound',
            'recipient' => $number,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'customer_id' => $customerId,
            'supplier_id' => $supplierId,
            'template_name' => $template,
            'status' => 'queued',
            'request_payload' => $requestJson === false ? null : $requestJson,
            'sent_by' => $userId,
            'sent_at' => date('Y-m-d H:i:s'),
        ]);

        $url = whatsapp_cloud_graph_url($config['api_version'], $config['phone_number_id']);
        [$httpStatus, $responseBody] = $this->postJson($url, $payload, $this->decryptToken($config['access_token']));
        $responseJson = json_decode($responseBody, true);
        $responseForLog = $responseBody !== '' ? mb_substr($responseBody, 0, 8000) : null;
        $messageId = is_array($responseJson) ? (string) ($responseJson['messages'][0]['id'] ?? '') : '';
        $error = '';
        if ($httpStatus < 200 || $httpStatus >= 300) {
            $error = is_array($responseJson)
                ? (string) ($responseJson['error']['message'] ?? 'Meta API returned HTTP ' . $httpStatus)
                : 'Meta API returned HTTP ' . $httpStatus . ': ' . mb_substr($responseBody, 0, 300);
        } elseif ($messageId === '') {
            $error = 'Meta API accepted the request but returned no message ID.';
        }

        if ($error === '') {
            WhatsAppMessage::markStatus($this->pdo, $logId, 'sent', null, $messageId, $responseForLog);
            return [
                'ok' => true,
                'message' => 'WhatsApp bill sent successfully.',
                'log_id' => $logId,
                'message_id' => $messageId,
            ];
        }

        WhatsAppMessage::markStatus($this->pdo, $logId, 'failed', $error, null, $responseForLog);
        return [
            'ok' => false,
            'error' => $error,
            'log_id' => $logId,
        ];
    }

    /** @param array<string,mixed> $payload @return array{0:int,1:string} */
    private function postJson(string $url, array $payload, string $token): array
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $json = $json === false ? '{}' : $json;
        if ($this->httpClient !== null) {
            $response = ($this->httpClient)($url, $payload, $token);
            if (is_array($response)) {
                return [(int) ($response[0] ?? 0), (string) ($response[1] ?? '')];
            }
            return [0, 'Invalid injected WhatsApp HTTP client response.'];
        }

        $headers = [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json',
        ];

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $json,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 25,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);
            return [$status, $body === false ? $curlError : (string) $body];
        }

        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $headers) . "\r\n",
            'content' => $json,
            'timeout' => 25,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($url, false, $context);
        $status = 0;
        if (isset($http_response_header[0]) && preg_match('/HTTP\/\S+\s+(\d{3})/', $http_response_header[0], $match)) {
            $status = (int) $match[1];
        }
        return [$status, $body === false ? '' : $body];
    }

    private function recipientAllowed(int $partyId, string $phone, string $type = 'customer'): bool
    {
        if (whatsapp_number($phone) === '') {
            return false;
        }
        if ($this->config()['require_opt_in'] !== '1') {
            return true;
        }
        if ($partyId <= 0) {
            return $this->phoneOptedIn($phone);
        }
        $table = $type === 'supplier' ? 'suppliers' : 'customers';
        $stmt = $this->pdo->prepare('SELECT whatsapp_opt_in FROM ' . $table . ' WHERE id = ? LIMIT 1');
        $stmt->execute([$partyId]);
        return (int) $stmt->fetchColumn() === 1;
    }

    /** Match a manually entered offer number against an opted-in customer. */
    private function phoneOptedIn(string $phone): bool
    {
        if ($this->config()['require_opt_in'] !== '1') {
            return true;
        }
        $number = whatsapp_number($phone);
        if ($number === '') {
            return false;
        }
        $digits = substr($number, -10);
        $stmt = $this->pdo->prepare(
            "SELECT whatsapp_opt_in FROM customers
             WHERE status = 1
               AND REPLACE(REPLACE(REPLACE(COALESCE(phone,''),' ',''),'-',''),'+','') LIKE ?
             ORDER BY whatsapp_opt_in DESC, id ASC LIMIT 1"
        );
        $stmt->execute(['%' . $digits]);
        return (int) $stmt->fetchColumn() === 1;
    }

    private function amount(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }

    /** @param array{ok:bool,error?:string} $result */
    private function audit(?int $userId, string $type, int $referenceId, array $result, string $reference): void
    {
        if (!empty($result['skipped']) || (!$result['ok'] && !isset($result['log_id']))) {
            return;
        }
        try {
            AuditLog::log(
                $this->pdo,
                $userId,
                $result['ok'] ? 'whatsapp_sent' : 'whatsapp_failed',
                'whatsapp',
                (string) $referenceId,
                ucfirst($type) . ' ' . $reference . ': ' . ($result['ok'] ? 'delivered to Meta' : ($result['error'] ?? 'failed'))
            );
        } catch (Throwable) {
            // Delivery logging must never affect the bill save flow.
        }
    }

    public function verifyWebhook(string $mode, string $verifyToken, string $challenge): ?string
    {
        $expected = $this->config()['webhook_verify_token'];
        if ($expected !== '' && $mode === 'subscribe' && hash_equals($expected, $verifyToken)) {
            return $challenge;
        }
        return null;
    }

    /** Verify Meta's X-Hub-Signature-256 header when an app secret is configured. */
    public function webhookSignatureValid(string $rawBody, string $signature): bool
    {
        $secret = $this->config()['app_secret'];
        if ($secret === '') {
            return true;
        }
        $expected = 'sha256=' . hash_hmac('sha256', $rawBody, $secret);
        return hash_equals($expected, $signature);
    }

    /** @param array<string,mixed> $payload */
    public function handleWebhook(array $payload): void
    {
        $entries = $payload['entry'] ?? [];
        if (!is_array($entries)) {
            return;
        }
        foreach ($entries as $entry) {
            if (!is_array($entry) || !is_array($entry['changes'] ?? null)) {
                continue;
            }
            foreach ($entry['changes'] as $change) {
                if (!is_array($change) || !is_array($change['value'] ?? null)) {
                    continue;
                }
                $value = $change['value'];
                if (!is_array($value['statuses'] ?? null)) {
                    continue;
                }
                foreach ($value['statuses'] as $status) {
                    if (!is_array($status)) {
                        continue;
                    }
                    $messageId = (string) ($status['id'] ?? '');
                    if ($messageId === '') {
                        continue;
                    }
                    $state = strtolower((string) ($status['status'] ?? ''));
                    $allowed = ['sent', 'delivered', 'read', 'failed'];
                    if (!in_array($state, $allowed, true)) {
                        continue;
                    }
                    $errors = $status['errors'] ?? [];
                    if (!is_array($errors)) {
                        $errors = [];
                    }
                    $error = '';
                    foreach ($errors as $err) {
                        if (is_array($err) && isset($err['title'])) {
                            $error .= (string) $err['title'] . ' ';
                        }
                    }
                    WhatsAppMessage::updateStatusByMessageId(
                        $this->pdo,
                        $messageId,
                        $state,
                        trim($error) !== '' ? trim($error) : null,
                        json_encode($status, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: null
                    );
                }
            }
        }
    }

    /** @return array{ok:bool,skipped?:bool,message?:string,error?:string} */
    private function skip(string $message): array
    {
        return ['ok' => true, 'skipped' => true, 'message' => $message];
    }

    /** @return array{ok:bool,error?:string} */
    private function result(bool $ok, string $message): array
    {
        return $ok
            ? ['ok' => true, 'message' => $message]
            : ['ok' => false, 'error' => $message];
    }
}
