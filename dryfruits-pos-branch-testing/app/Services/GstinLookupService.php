<?php
declare(strict_types=1);

namespace App\Services;

use Closure;
use PDO;
use RuntimeException;

/**
 * Provider-neutral GSTIN address lookup.
 *
 * The provider is configured in Settings -> GST. Its URL must be HTTPS and
 * contain the {gstin} placeholder. Any JSON shape is accepted: common fields
 * such as legalName, address, city, state and pincode are extracted from the
 * response, including nested data/result wrappers.
 */
final class GstinLookupService
{
    public const TOKEN_PREFIX = 'ENC1:';

    private PDO $pdo;
    private ?string $cryptoKey = null;
    private ?array $cachedConfig = null;
    /** @var Closure(string,array<int,string>):array{0:int,1:string}|null */
    private ?Closure $httpClient;

    /**
     * @param (Closure(string,array<int,string>):array{0:int,1:string})|null $httpClient
     *        Injectable only for tests; production always uses the configured HTTPS provider.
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
            'enabled' => settings_get($this->pdo, 'gstin_lookup_enabled', '0') === '1' ? '1' : '0',
            'url' => trim(settings_get($this->pdo, 'gstin_lookup_url', '')),
            'api_key' => settings_get($this->pdo, 'gstin_lookup_api_key', ''),
            'auth_header' => trim(settings_get($this->pdo, 'gstin_lookup_auth_header', 'Authorization')) ?: 'Authorization',
            'auth_prefix' => trim(settings_get($this->pdo, 'gstin_lookup_auth_prefix', 'Bearer')),
        ];
        return $this->cachedConfig;
    }

    public function isConfigured(): bool
    {
        $config = $this->config();
        if ($config['enabled'] !== '1' || !$this->validUrl($config['url'])) {
            return false;
        }
        return $this->decryptSecret($config['api_key']) !== ''
            || strtolower($config['auth_prefix']) === 'none';
    }

    public static function normalizeGstin(string $gstin): string
    {
        return strtoupper(preg_replace('/[\s-]+/', '', trim($gstin)) ?? '');
    }

    public static function isValidGstin(string $gstin): bool
    {
        return (bool) preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $gstin);
    }

    public static function stateCodeFromGstin(string $gstin): string
    {
        $gstin = self::normalizeGstin($gstin);
        return self::isValidGstin($gstin) ? substr($gstin, 0, 2) : '';
    }

    public static function stateName(string $code): string
    {
        return self::stateNames()[strtoupper(trim($code))] ?? '';
    }

    public static function stateCodeFromName(string $name): string
    {
        $needle = strtoupper(preg_replace('/[^A-Za-z ]+/', ' ', trim($name)) ?? '');
        $needle = preg_replace('/\s+/', ' ', $needle) ?? '';
        if ($needle === '') {
            return '';
        }
        foreach (self::stateNames() as $code => $state) {
            $candidate = strtoupper(preg_replace('/[^A-Za-z ]+/', ' ', $state) ?? '');
            $candidate = preg_replace('/\s+/', ' ', $candidate) ?? '';
            if ($candidate === $needle) {
                return (string) $code;
            }
        }
        return '';
    }

    /** @return array<string,string> */
    public static function stateNames(): array
    {
        return [
            '01' => 'Jammu and Kashmir',
            '02' => 'Himachal Pradesh',
            '03' => 'Punjab',
            '04' => 'Chandigarh',
            '05' => 'Uttarakhand',
            '06' => 'Haryana',
            '07' => 'Delhi',
            '08' => 'Rajasthan',
            '09' => 'Uttar Pradesh',
            '10' => 'Bihar',
            '11' => 'Jharkhand',
            '12' => 'Sikkim',
            '13' => 'Arunachal Pradesh',
            '14' => 'Nagaland',
            '15' => 'Manipur',
            '16' => 'Mizoram',
            '17' => 'Tripura',
            '18' => 'Meghalaya',
            '19' => 'West Bengal',
            '20' => 'Assam',
            '21' => 'Odisha',
            '22' => 'Chhattisgarh',
            '23' => 'Madhya Pradesh',
            '24' => 'Gujarat',
            '26' => 'Dadra and Nagar Haveli and Daman and Diu',
            '27' => 'Maharashtra',
            '29' => 'Karnataka',
            '30' => 'Goa',
            '31' => 'Lakshadweep',
            '32' => 'Kerala',
            '33' => 'Tamil Nadu',
            '34' => 'Puducherry',
            '35' => 'Andaman and Nicobar Islands',
            '36' => 'Telangana',
            '37' => 'Andhra Pradesh',
            '38' => 'Ladakh',
        ];
    }

    /**
     * @return array{gstin:string,name:string,address:string,city:string,state:string,state_code:string,pincode:string}
     */
    public function lookup(string $gstin): array
    {
        $gstin = self::normalizeGstin($gstin);
        if (!self::isValidGstin($gstin)) {
            throw new RuntimeException('Enter a valid 15-character GSTIN.');
        }

        $config = $this->config();
        if ($config['url'] === '') {
            throw new RuntimeException('GSTIN lookup is not configured. Add the provider URL and API key in Settings → GST.');
        }
        if (!$this->validUrl($config['url'])) {
            throw new RuntimeException('GSTIN lookup provider must use an HTTPS URL containing {gstin}.');
        }
        if ($config['enabled'] !== '1'
            || ($this->decryptSecret($config['api_key']) === '' && strtolower($config['auth_prefix']) !== 'none')) {
            throw new RuntimeException('GSTIN lookup is not configured. Add the provider URL and API key in Settings → GST.');
        }

        $url = str_replace('{gstin}', rawurlencode($gstin), $config['url']);

        $headers = ['Accept: application/json'];
        $secret = $this->decryptSecret($config['api_key']);
        $prefix = strtolower($config['auth_prefix']) === 'none' ? '' : trim($config['auth_prefix']);
        if ($secret !== '' && $prefix !== 'none') {
            $headerName = preg_match('/^[A-Za-z0-9-]+$/', $config['auth_header'])
                ? $config['auth_header']
                : 'Authorization';
            $headers[] = $headerName . ': ' . ($prefix === '' ? $secret : $prefix . ' ' . $secret);
        }

        [$status, $body] = $this->getJson($url, $headers);
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException('GSTIN lookup provider returned HTTP ' . $status . '.');
        }
        $payload = json_decode($body, true);
        if (!is_array($payload)) {
            throw new RuntimeException('GSTIN lookup provider did not return valid JSON.');
        }
        if (isset($payload[0]) && is_array($payload[0])) {
            $payload = $payload[0];
        }
        return $this->normalizePayload($payload, $gstin);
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

    public function maskedSecret(): string
    {
        return gstin_lookup_mask_secret($this->decryptSecret($this->config()['api_key']));
    }

    private function validUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        return strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && !in_array($host, ['localhost', '127.0.0.1', '::1'], true)
            && !str_ends_with($host, '.local');
    }

    /** @param array<int,string> $headers @return array{0:int,1:string} */
    private function getJson(string $url, array $headers): array
    {
        if ($this->httpClient !== null) {
            $response = ($this->httpClient)($url, $headers);
            if (is_array($response)) {
                return [(int) ($response[0] ?? 0), (string) ($response[1] ?? '')];
            }
            return [0, 'Invalid injected GSTIN HTTP client response.'];
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_HTTPGET => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HEADER => false,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_CONNECTTIMEOUT => 5,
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
            'method' => 'GET',
            'header' => implode("\r\n", $headers) . "\r\n",
            'timeout' => 15,
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($url, false, $context);
        $status = 0;
        if (isset($http_response_header[0]) && preg_match('/HTTP\/\S+\s+(\d{3})/', $http_response_header[0], $match)) {
            $status = (int) $match[1];
        }
        return [$status, $body === false ? '' : $body];
    }

    /**
     * @param array<string,mixed> $payload
     * @return array{gstin:string,name:string,address:string,city:string,state:string,state_code:string,pincode:string}
     */
    private function normalizePayload(array $payload, string $gstin): array
    {
        $flat = $this->flatten($payload);
        $stateCode = $this->pick($flat, ['statecode', 'state_code', 'stcd']);
        if ($stateCode === '') {
            $stateCode = self::stateCodeFromGstin($gstin);
        }
        $state = $this->pick($flat, ['state', 'statename', 'state_name', 'st']);
        if ($state === '' && $stateCode !== '') {
            $state = self::stateName($stateCode);
        }

        $line1 = $this->pick($flat, ['address', 'address1', 'addressline1', 'addr', 'premises', 'street', 'building', 'flatno']);
        $line2 = $this->pick($flat, ['address2', 'addressline2', 'landmark']);
        $address = trim($line1 . ($line1 !== '' && $line2 !== '' ? ', ' : '') . $line2);

        return [
            'gstin' => $gstin,
            'name' => $this->pick($flat, ['legalname', 'tradename', 'trader_name', 'taxpayer_name', 'businessname', 'name']),
            'address' => $address,
            'city' => $this->pick($flat, ['city', 'cityname', 'town', 'district', 'location']),
            'state' => $state,
            'state_code' => $stateCode,
            'pincode' => $this->pick($flat, ['pincode', 'pin', 'postalcode', 'zipcode', 'zip']),
        ];
    }

    /** @param array<string,mixed> $data @return array<string,string> */
    private function flatten(array $data, string $prefix = '', int $depth = 0): array
    {
        $flat = [];
        if ($depth > 5) {
            return $flat;
        }
        foreach ($data as $key => $value) {
            $normalized = preg_replace('/[^a-z0-9]/', '', strtolower((string) $key)) ?? '';
            if ($normalized === '') {
                continue;
            }
            $path = $prefix === '' ? $normalized : $prefix . '.' . $normalized;
            if (is_array($value)) {
                $flat = array_merge($flat, $this->flatten($value, $path, $depth + 1));
                continue;
            }
            if ($value === null || is_bool($value)) {
                continue;
            }
            $text = trim((string) $value);
            if ($text === '') {
                continue;
            }
            $flat[$path] = $text;
            $flat[$normalized] = $text;
        }
        return $flat;
    }

    /** @param array<string,string> $flat @param array<int,string> $keys */
    private function pick(array $flat, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($flat[$key]) && trim($flat[$key]) !== '') {
                return trim($flat[$key]);
            }
        }
        return '';
    }

    private function cryptoKey(): string
    {
        if ($this->cryptoKey !== null) {
            return $this->cryptoKey;
        }
        $stored = (string) config('app', 'key');
        if ($stored === '') {
            $stored = settings_get($this->pdo, 'gstin_lookup_crypto_key', '');
        }
        if ($stored === '') {
            $stored = base64_encode(random_bytes(32));
            settings_set($this->pdo, 'gstin_lookup_crypto_key', $stored, 'gst_lookup');
        }
        $decoded = base64_decode($stored, true);
        $this->cryptoKey = $decoded !== false && strlen($decoded) === 32
            ? $decoded
            : hash('sha256', $stored, true);
        return $this->cryptoKey;
    }
}
