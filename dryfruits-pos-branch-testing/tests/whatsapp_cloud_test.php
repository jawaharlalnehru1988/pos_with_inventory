<?php
declare(strict_types=1);

/**
 * Official WhatsApp Cloud API integration test.
 *
 * Uses a dedicated database and an injected fake Graph HTTP client, so no
 * live Meta request is made and no shop data is modified:
 *   DB_NAME=dryfruits_pos_cloud_test (default)
 */
putenv('DB_NAME=dryfruits_pos_cloud_test');

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use App\Models\WhatsAppMessage;
use App\Services\WhatsAppCloudService;

$config = require $root . '/config/database.php';
$dsn = "mysql:host={$config['host']};port={$config['port']};charset={$config['charset']}";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];
$dbName = (string) $config['name'];

$admin = new PDO($dsn, $config['user'], $config['pass'], $options);
$admin->exec("DROP DATABASE IF EXISTS `{$dbName}`");
$admin->exec("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$admin->exec("USE `{$dbName}`");
$admin->exec((string) file_get_contents($root . '/database/schema.sql'));
$admin->exec((string) file_get_contents($root . '/database/seeders/seed.sql'));

$pdo = new PDO(
    "mysql:host={$config['host']};port={$config['port']};dbname={$dbName};charset={$config['charset']}",
    $config['user'],
    $config['pass'],
    $options
);

$checks = 0;
$failures = [];

function check(bool $condition, string $message): void
{
    global $checks, $failures;
    $checks++;
    if ($condition) {
        echo "ok: {$message}\n";
        return;
    }
    $failures[] = $message;
    echo "FAIL: {$message}\n";
}

try {
    // The migration must be safe to run on a fresh schema and again on upgrade.
    $migration = (string) file_get_contents($root . '/database/migrations/phase10_whatsapp_cloud.sql');
    $pdo->exec($migration);
    $pdo->exec($migration);
    check(true, 'Cloud migration is idempotent');

    $permissionCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM permissions WHERE name IN ('whatsapp.view','whatsapp.send','whatsapp.configure')"
    )->fetchColumn();
    check($permissionCount === 3, 'Cloud permissions are installed by seed data');

    check(whatsapp_cloud_graph_url('v24.0', '123456789012345')
        === 'https://graph.facebook.com/v24.0/123456789012345/messages', 'Graph messages URL is built correctly');
    $masked = whatsapp_cloud_mask_token('EAABlongsecrettoken123456');
    check(!str_contains($masked, 'EAABlongsecrettoken123456') && str_ends_with($masked, '123456'),
        'Access token is masked for display');

    $plainToken = 'EAABcloudTestToken987654321';
    $setup = new WhatsAppCloudService($pdo);
    $storedToken = $setup->encryptToken($plainToken);
    check(str_starts_with($storedToken, WhatsAppCloudService::TOKEN_PREFIX), 'Token is stored with encryption marker');
    check(!str_contains($storedToken, $plainToken), 'Plain token is not present in the encrypted value');
    check($setup->decryptToken($storedToken) === $plainToken, 'Encrypted token round-trips correctly');

    settings_set($pdo, 'whatsapp_enabled', '1', 'whatsapp');
    settings_set($pdo, 'whatsapp_access_token', $storedToken, 'whatsapp');
    settings_set($pdo, 'whatsapp_phone_number_id', '123456789012345', 'whatsapp');
    settings_set($pdo, 'whatsapp_api_version', 'v24.0', 'whatsapp');
    settings_set($pdo, 'whatsapp_language_code', 'en', 'whatsapp');
    settings_set($pdo, 'whatsapp_sale_template', 'sale_bill', 'whatsapp');
    settings_set($pdo, 'whatsapp_purchase_template', 'purchase_bill', 'whatsapp');
    settings_set($pdo, 'whatsapp_offer_template', 'product_offer', 'whatsapp');
    settings_set($pdo, 'whatsapp_require_opt_in', '1', 'whatsapp');
    settings_set($pdo, 'whatsapp_auto_send_sale', '1', 'whatsapp');
    settings_set($pdo, 'whatsapp_auto_send_purchase', '1', 'whatsapp');
    settings_set($pdo, 'whatsapp_webhook_verify_token', 'cloud_verify_token', 'whatsapp');
    settings_set($pdo, 'whatsapp_app_secret', 'cloud_test_app_secret', 'whatsapp');
    settings_set($pdo, 'shop_name', 'Cloud Test Shop', 'general');

    $calls = [];
    $httpClient = static function (string $url, array $payload, string $token) use (&$calls): array {
        $calls[] = ['url' => $url, 'payload' => $payload, 'token' => $token];
        return [200, json_encode(['messages' => [['id' => 'wamid.test.' . count($calls)]]]) ?: '{}'];
    };

    $service = new WhatsAppCloudService($pdo, $httpClient);
    check($service->isConfigured(), 'Service reports configured when token and phone number ID are present');
    check($service->maskedToken() === whatsapp_cloud_mask_token($plainToken), 'Settings never render the full token');

    $pdo->exec("INSERT INTO customers(id,name,phone,whatsapp_opt_in,status,created_at)
                VALUES(1,'Cloud Customer','9876543210',1,1,NOW())");
    $pdo->exec("INSERT INTO suppliers(id,name,phone,whatsapp_opt_in,status,created_at)
                VALUES(1,'Cloud Supplier','9876500000',0,1,NOW())");
    $pdo->exec("INSERT INTO sales(id,invoice_no,sale_date,status,customer_id,customer_name,customer_phone,
                subtotal,taxable_amount,total,paid_amount,balance,payment_status,gst_mode,created_at)
                VALUES(1,'CLOUD-INV-1',NOW(),'completed',1,'Cloud Customer','9876543210',
                125.00,125.00,125.00,125.00,0.00,'paid','intra',NOW())");
    $pdo->exec("INSERT INTO purchases(id,purchase_no,supplier_bill_no,supplier_id,purchase_date,status,
                subtotal,taxable_amount,total,paid_amount,balance,payment_status,gst_mode,created_at)
                VALUES(1,'CLOUD-PUR-1','SB-77',1,CURDATE(),'received',
                500.00,500.00,500.00,0.00,500.00,'unpaid','intra',NOW())");

    $saleResult = $service->sendSaleBill(1, null);
    check(!empty($saleResult['ok']) && empty($saleResult['skipped']), 'Completed sale bill is sent automatically');
    check(count($calls) === 1, 'Sale send performs exactly one Graph request');
    $saleCall = $calls[0] ?? [];
    check(($saleCall['url'] ?? '') === whatsapp_cloud_graph_url('v24.0', '123456789012345'),
        'Graph request targets the configured phone number ID');
    check(($saleCall['token'] ?? '') === $plainToken, 'Graph request receives the decrypted bearer token');
    $salePayload = $saleCall['payload'] ?? [];
    check(($salePayload['messaging_product'] ?? '') === 'whatsapp', 'Payload declares WhatsApp messaging product');
    check(($salePayload['to'] ?? '') === '919876543210', 'Recipient number is normalized');
    check(($salePayload['template']['name'] ?? '') === 'sale_bill', 'Configured sale template is used');
    check(($salePayload['template']['language']['code'] ?? '') === 'en', 'Configured template language is used');
    $saleParams = $salePayload['template']['components'][0]['parameters'] ?? [];
    check(count($saleParams) === 7, 'Sale template receives seven ordered parameters');
    check(($saleParams[0]['text'] ?? '') === 'CLOUD-INV-1', 'Sale template starts with the invoice number');

    $saleLog = WhatsAppMessage::findByMessageId($pdo, 'wamid.test.1');
    check($saleLog !== null && $saleLog['status'] === 'sent', 'Successful send is logged as sent');
    $loggedRequest = (string) ($saleLog['request_payload'] ?? '');
    check(str_contains($loggedRequest, 'sale_bill') && !str_contains($loggedRequest, $plainToken),
        'Delivery log stores the payload but never the access token');

    $before = count($calls);
    $skippedPurchase = (new WhatsAppCloudService($pdo, $httpClient))->sendPurchaseBill(1, null);
    check(!empty($skippedPurchase['skipped']) && count($calls) === $before,
        'Purchase to an opted-out supplier is skipped without a Graph request');

    $pdo->exec('UPDATE suppliers SET whatsapp_opt_in = 1 WHERE id = 1');
    $purchaseResult = (new WhatsAppCloudService($pdo, $httpClient))->sendPurchaseBill(1, null);
    check(!empty($purchaseResult['ok']) && count($calls) === $before + 1, 'Opted-in supplier bill is sent');
    $purchasePayload = $calls[$before]['payload'] ?? [];
    $purchaseParams = $purchasePayload['template']['components'][0]['parameters'] ?? [];
    check(count($purchaseParams) === 8, 'Purchase template receives eight ordered parameters');
    check(($purchaseParams[3]['text'] ?? '') === 'SB-77', 'Purchase template includes supplier bill number');

    $before = count($calls);
    $offer = ['name' => 'Almond', 'sku' => 'ALM-1'];
    $offerResult = (new WhatsAppCloudService($pdo, $httpClient))->sendProductOffer(
        $offer, 125.0, 100.0, '9876543210', null
    );
    check(!empty($offerResult['ok']) && count($calls) === $before + 1, 'Offer to an opted-in customer is sent');
    $offerParams = $calls[$before]['payload']['template']['components'][0]['parameters'] ?? [];
    check(count($offerParams) === 5, 'Offer template receives five ordered parameters');

    $pdo->exec('UPDATE customers SET whatsapp_opt_in = 0 WHERE id = 1');
    $before = count($calls);
    $blockedOffer = (new WhatsAppCloudService($pdo, $httpClient))->sendProductOffer(
        $offer, 125.0, 100.0, '9876543210', null
    );
    check(!empty($blockedOffer['skipped']) && count($calls) === $before,
        'Offer to an opted-out number is skipped');

    settings_set($pdo, 'whatsapp_auto_send_sale', '0', 'whatsapp');
    $before = count($calls);
    $autoOff = (new WhatsAppCloudService($pdo, $httpClient))->sendSaleBill(1, null);
    check(!empty($autoOff['skipped']) && count($calls) === $before, 'Automatic sale sending respects its switch');
    settings_set($pdo, 'whatsapp_auto_send_sale', '1', 'whatsapp');

    $service = new WhatsAppCloudService($pdo, $httpClient);
    $rawBody = '{"object":"whatsapp_business_account","entry":[]}';
    check($service->webhookSignatureValid($rawBody, 'sha256=' . hash_hmac('sha256', $rawBody, 'cloud_test_app_secret')),
        'Valid webhook signature is accepted');
    check(!$service->webhookSignatureValid($rawBody, 'sha256=bad'), 'Invalid webhook signature is rejected');
    check($service->verifyWebhook('subscribe', 'cloud_verify_token', 'challenge-123') === 'challenge-123',
        'Webhook GET verification returns the challenge');
    check($service->verifyWebhook('subscribe', 'wrong-token', 'challenge-123') === null,
        'Webhook GET verification rejects an invalid token');

    WhatsAppMessage::create($pdo, [
        'recipient' => '919876543210',
        'reference_type' => 'sale',
        'reference_id' => 1,
        'template_name' => 'sale_bill',
        'status' => 'sent',
        'message_id' => 'wamid.webhook.test',
        'sent_at' => date('Y-m-d H:i:s'),
    ]);
    $service->handleWebhook([
        'entry' => [[
            'changes' => [[
                'value' => [
                    'statuses' => [[
                        'id' => 'wamid.webhook.test',
                        'status' => 'delivered',
                        'errors' => [],
                    ]],
                ],
            ]],
        ]],
    ]);
    $webhookLog = WhatsAppMessage::findByMessageId($pdo, 'wamid.webhook.test');
    check($webhookLog !== null && $webhookLog['status'] === 'delivered', 'Webhook status updates the delivery log');

    set_error_handler(static function (int $severity, string $message): bool {
        throw new ErrorException($message, 0, $severity);
    });
    try {
        $service->handleWebhook([
            'entry' => [
                null,
                ['changes' => [null, ['value' => ['statuses' => [null, 'bad', ['id' => '']]]]]],
            ],
        ]);
        check(true, 'Malformed webhook payload is ignored without warnings');
    } catch (Throwable $exception) {
        check(false, 'Malformed webhook payload is ignored without warnings: ' . $exception->getMessage());
    } finally {
        restore_error_handler();
    }
} catch (Throwable $exception) {
    $failures[] = 'Exception: ' . $exception->getMessage();
}

echo "\nChecks: {$checks}, failures: " . count($failures) . "\n";
foreach ($failures as $failure) {
    echo " - {$failure}\n";
}
if ($failures === []) {
    echo "PASS - WhatsApp Cloud API integration verified.\n";
    exit(0);
}
exit(1);
