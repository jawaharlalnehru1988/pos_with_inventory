<?php
declare(strict_types=1);

/**
 * Provider-neutral GSTIN lookup test.
 *
 * Uses a dedicated database and an injected fake HTTPS client. No external
 * provider is contacted and no shop data is modified:
 *   DB_NAME=dryfruits_pos_gstin_test (default)
 */
putenv('DB_NAME=dryfruits_pos_gstin_test');

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

use App\Services\GstinLookupService;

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
    check(GstinLookupService::isValidGstin('33AGTPP2979G2ZR'), 'Valid GSTIN is accepted');
    check(!GstinLookupService::isValidGstin('33AGT2979G2R'), 'Short GSTIN is rejected');
    check(GstinLookupService::stateCodeFromGstin('33agtpp2979g2zr') === '33', 'GSTIN state code is normalized to 33');
    check(GstinLookupService::stateName('33') === 'Tamil Nadu', 'State code 33 maps to Tamil Nadu');
    check(GstinLookupService::stateCodeFromName('Tamil Nadu') === '33', 'Tamil Nadu maps back to state code 33');

    $service = new GstinLookupService($pdo);
    $plainSecret = 'topsecret123456';
    $encrypted = $service->encryptSecret($plainSecret);
    check(str_starts_with($encrypted, GstinLookupService::TOKEN_PREFIX), 'API key is encrypted with the ENC1 prefix');
    check(!str_contains($encrypted, $plainSecret), 'Encrypted API key does not expose the plain secret');

    settings_set($pdo, 'gstin_lookup_enabled', '1', 'gst_lookup');
    settings_set($pdo, 'gstin_lookup_url', 'https://api.example.test/gstin/{gstin}', 'gst_lookup');
    settings_set($pdo, 'gstin_lookup_api_key', $encrypted, 'gst_lookup');
    settings_set($pdo, 'gstin_lookup_auth_header', 'X-API-Key', 'gst_lookup');
    settings_set($pdo, 'gstin_lookup_auth_prefix', 'Bearer', 'gst_lookup');

    $calls = 0;
    $lastUrl = '';
    $lastHeaders = [];
    $payload = [
        'status' => true,
        'data' => [
            'result' => [
                'legalName' => 'Sri Raani Dry Fruits Traders',
                'address' => 'NO.29C, Karukinil Amarnthaval Koil Street',
                'city' => 'Kancheepuram',
                'state' => 'Tamil Nadu',
                'stateCode' => '33',
                'pincode' => '631501',
            ],
        ],
    ];
    $client = function (string $url, array $headers) use (&$calls, &$lastUrl, &$lastHeaders, $payload): array {
        $calls++;
        $lastUrl = $url;
        $lastHeaders = $headers;
        return [200, json_encode($payload, JSON_THROW_ON_ERROR)];
    };

    $result = (new GstinLookupService($pdo, $client))->lookup(' 33agtpp2979g2zr ');
    check($calls === 1, 'Configured lookup makes exactly one HTTPS request');
    check(str_contains($lastUrl, 'https://api.example.test/gstin/33AGTPP2979G2ZR'), 'GSTIN is substituted into the HTTPS URL');
    check(in_array('X-API-Key: Bearer ' . $plainSecret, $lastHeaders, true), 'Configured header and prefix carry the decrypted key');
    check(!str_contains($lastUrl, $plainSecret), 'API key is not appended to the provider URL');
    check($result['name'] === 'Sri Raani Dry Fruits Traders', 'Nested legal name is extracted');
    check($result['address'] === 'NO.29C, Karukinil Amarnthaval Koil Street', 'Nested address is extracted');
    check($result['city'] === 'Kancheepuram', 'Nested city is extracted');
    check($result['state'] === 'Tamil Nadu', 'Nested state is extracted');
    check($result['state_code'] === '33', 'State code comes from the GSTIN');
    check($result['pincode'] === '631501', 'Nested pincode is extracted');

    $configured = new GstinLookupService($pdo);
    check($configured->isConfigured(), 'Provider is reported as configured');
    check(str_contains($configured->maskedSecret(), '123456'), 'Masked key keeps only the last six characters');
    check(!str_contains($configured->maskedSecret(), $plainSecret), 'Masked key hides the full secret');

    $errorCalls = 0;
    $errorClient = function (string $url, array $headers) use (&$errorCalls): array {
        $errorCalls++;
        return [500, 'provider error'];
    };
    settings_set($pdo, 'gstin_lookup_url', 'http://api.example.test/gstin/{gstin}', 'gst_lookup');
    try {
        (new GstinLookupService($pdo, $errorClient))->lookup('33AGTPP2979G2ZR');
        check(false, 'Insecure provider URL is rejected');
    } catch (RuntimeException $exception) {
        check(str_contains($exception->getMessage(), 'HTTPS'), 'Insecure provider URL is rejected');
    }
    check($errorCalls === 0, 'Invalid provider URL does not make an HTTP request');

    settings_set($pdo, 'gstin_lookup_url', 'https://api.example.test/gstin/{gstin}', 'gst_lookup');
    settings_set($pdo, 'gstin_lookup_enabled', '0', 'gst_lookup');
    try {
        (new GstinLookupService($pdo, $errorClient))->lookup('33AGTPP2979G2ZR');
        check(false, 'Disabled lookup reports that it is not configured');
    } catch (RuntimeException $exception) {
        check(str_contains($exception->getMessage(), 'not configured'), 'Disabled lookup reports that it is not configured');
    }

    settings_set($pdo, 'gstin_lookup_enabled', '1', 'gst_lookup');
    try {
        (new GstinLookupService($pdo, $errorClient))->lookup('BADGSTIN');
        check(false, 'Invalid GSTIN is rejected before any request');
    } catch (RuntimeException $exception) {
        check(str_contains($exception->getMessage(), 'valid 15-character GSTIN'), 'Invalid GSTIN is rejected before any request');
    }
    check($errorCalls === 0, 'Invalid GSTIN does not make an HTTP request');

    settings_set($pdo, 'gstin_lookup_auth_prefix', 'None', 'gst_lookup');
    settings_set($pdo, 'gstin_lookup_api_key', '', 'gst_lookup');
    $noAuthHeaders = [];
    $noAuthClient = function (string $url, array $headers) use (&$noAuthHeaders, $payload): array {
        $noAuthHeaders = $headers;
        return [200, json_encode($payload, JSON_THROW_ON_ERROR)];
    };
    $noAuthResult = (new GstinLookupService($pdo, $noAuthClient))->lookup('33AGTPP2979G2ZR');
    check($noAuthResult['state_code'] === '33', 'Keyless provider still resolves the GSTIN state');
    check(!array_filter($noAuthHeaders, static fn(string $header): bool => str_starts_with($header, 'X-API-Key:')), 'Keyless provider sends no API key header');
} catch (Throwable $exception) {
    $failures[] = 'Unexpected exception: ' . $exception->getMessage();
    echo 'FAIL: Unexpected exception: ' . $exception->getMessage() . "\n";
}

echo "\nChecks: {$checks}, failures: " . count($failures) . "\n";
foreach ($failures as $failure) {
    echo " - {$failure}\n";
}
exit($failures === [] ? 0 : 1);
