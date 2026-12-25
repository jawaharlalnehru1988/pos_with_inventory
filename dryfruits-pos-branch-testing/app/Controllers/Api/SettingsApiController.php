<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\BranchContext;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Backup;
use App\Models\BestBefore;
use App\Models\PaymentMethod;
use App\Models\Reward;
use App\Models\TaxRate;
use App\Models\WhatsAppMessage;
use App\Services\AiBillReaderService;
use App\Services\BackupService;
use App\Services\FinancialYearService;
use App\Services\GstinLookupService;
use App\Services\MailService;
use App\Services\WhatsAppCloudService;
use App\Validators\Validator;
use PDOException;
use Throwable;

final class SettingsApiController extends ApiController
{
    private const WHATSAPP_KEYS = [
        'whatsapp_enabled',
        'whatsapp_phone_number_id',
        'whatsapp_business_account_id',
        'whatsapp_api_version',
        'whatsapp_webhook_verify_token',
        'whatsapp_app_secret',
        'whatsapp_sale_template',
        'whatsapp_purchase_template',
        'whatsapp_offer_template',
        'whatsapp_language_code',
        'whatsapp_require_opt_in',
        'whatsapp_auto_send_sale',
        'whatsapp_auto_send_purchase',
    ];

    // -------------------------------------------------------------------------
    // 1. SHOP PROFILE
    // -------------------------------------------------------------------------

    public function shop(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.view');

        $row = $pdo->query('SELECT * FROM shop_settings WHERE id = 1')->fetch() ?: [];
        if (!empty($row['logo_path'])) {
            $logoFile = dirname(__DIR__, 3) . '/public/assets/' . ltrim((string) $row['logo_path'], '/');
            if (!is_file($logoFile)) {
                $row['logo_path'] = null;
            }
        }
        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'row' => $row,
                'can_edit' => Auth::hasPermission($pdo, 'settings.edit') && BranchContext::support($pdo) === null,
                'can_change_fy' => Auth::hasPermission($pdo, 'financial_year.change') && BranchContext::isHub($pdo),
            ],
        ]);
    }

    public function uploadShopLogo(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.edit');

        $existing = $pdo->query('SELECT logo_path FROM shop_settings WHERE id = 1')->fetch() ?: [];
        $oldPath = trim((string) ($existing['logo_path'] ?? ''));

        $body = $this->jsonBody();
        if (!empty($body['remove'])) {
            $pdo->prepare('UPDATE shop_settings SET logo_path = NULL WHERE id = 1')->execute();
            if ($oldPath !== '' && str_starts_with($oldPath, 'uploads/shop/')) {
                $oldFull = dirname(__DIR__, 3) . '/public/assets/' . ltrim($oldPath, '/');
                if (is_file($oldFull)) {
                    @unlink($oldFull);
                }
            }
            AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'shop_logo', 'Shop logo removed');
            $this->jsonResponse(['ok' => true, 'message' => 'Shop logo removed successfully.', 'logo_path' => null]);
        }

        $file = $_FILES['logo'] ?? null;
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $this->jsonResponse(['ok' => false, 'message' => 'Select a logo image file to upload.'], 422);
        }
        if ((int) ($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            $this->jsonResponse(['ok' => false, 'message' => 'Logo upload failed.'], 422);
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > 2 * 1024 * 1024) {
            $this->jsonResponse(['ok' => false, 'message' => 'Logo must be 2 MB or smaller.'], 422);
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $tmpName !== '' ? (string) $finfo->file($tmpName) : '';
        $extMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        ];
        if (!isset($extMap[$mime]) || @getimagesize($tmpName) === false) {
            $this->jsonResponse(['ok' => false, 'message' => 'Only valid JPG, PNG, GIF or WebP logos are allowed.'], 422);
        }

        $directory = dirname(__DIR__, 3) . '/public/assets/uploads/shop';
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Upload directory could not be created.'], 500);
        }

        $filename = 'shop_logo_' . bin2hex(random_bytes(8)) . '.' . $extMap[$mime];
        $target = $directory . '/' . $filename;
        if (!move_uploaded_file($tmpName, $target)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Logo could not be stored.'], 500);
        }
        @chmod($target, 0644);

        $newRelativePath = 'uploads/shop/' . $filename;
        $pdo->prepare('UPDATE shop_settings SET logo_path = ? WHERE id = 1')->execute([$newRelativePath]);

        if ($oldPath !== '' && str_starts_with($oldPath, 'uploads/shop/')) {
            $oldFull = dirname(__DIR__, 3) . '/public/assets/' . ltrim($oldPath, '/');
            if (is_file($oldFull) && realpath($oldFull) !== realpath($target)) {
                @unlink($oldFull);
            }
        }

        AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'shop_logo', 'Shop logo updated');
        $this->jsonResponse([
            'ok' => true,
            'message' => 'Shop logo uploaded successfully.',
            'logo_path' => $newRelativePath,
        ]);
    }

    public function saveShop(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.edit');

        $body = $this->jsonBody();
        $values = [
            'shop_name' => trim((string) ($body['shop_name'] ?? '')),
            'legal_name' => trim((string) ($body['legal_name'] ?? '')),
            'gstin' => strtoupper(trim((string) ($body['gstin'] ?? ''))),
            'phone' => trim((string) ($body['phone'] ?? '')),
            'email' => trim((string) ($body['email'] ?? '')),
            'address' => trim((string) ($body['address'] ?? '')),
            'city' => trim((string) ($body['city'] ?? '')),
            'state' => trim((string) ($body['state'] ?? '')),
            'state_code' => strtoupper(trim((string) ($body['state_code'] ?? ''))),
            'pincode' => trim((string) ($body['pincode'] ?? '')),
            'invoice_footer' => trim((string) ($body['invoice_footer'] ?? '')),
            'return_policy' => trim((string) ($body['return_policy'] ?? '')),
        ];

        $validator = (new Validator())
            ->required($values, 'shop_name', 'Shop name')
            ->email((string) $values['email'], 'Email')
            ->gstin((string) $values['gstin'], 'GSTIN')
            ->regex((string) $values['phone'], '/^[0-9+\-\s]{7,20}$/', 'Phone', 'Phone number is invalid.');
        $errors = $validator->errors();
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        try {
            $sql = 'UPDATE shop_settings SET shop_name=?, legal_name=?, gstin=?, phone=?, email=?, address=?,
                    city=?, state=?, state_code=?, pincode=?, invoice_footer=?, return_policy=? WHERE id=1';
            $pdo->prepare($sql)->execute([
                $values['shop_name'], $values['legal_name'], $values['gstin'], $values['phone'],
                $values['email'], $values['address'], $values['city'], $values['state'],
                $values['state_code'], $values['pincode'], $values['invoice_footer'], $values['return_policy'],
            ]);
            AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'shop_profile', 'Shop profile updated');
            $this->jsonResponse(['ok' => true, 'message' => 'Shop profile saved successfully.']);
        } catch (PDOException $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Shop profile could not be saved.'], 422);
        }
    }

    // -------------------------------------------------------------------------
    // 2. FINANCIAL YEAR
    // -------------------------------------------------------------------------

    public function financialYear(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'financial_year.change');
        if (!BranchContext::isHub($pdo)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Financial year can only be managed from the head office.'], 403);
        }

        $service = new FinancialYearService();
        $preview = $service->preview($pdo);
        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'current' => $preview['current'],
                'next' => $preview['next'],
                'preview_rows' => $preview['rows'],
                'years' => $service->years($pdo),
            ],
        ]);
    }

    public function changeFinancialYear(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'financial_year.change');
        if (!BranchContext::isHub($pdo)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Financial year can only be changed from the head office.'], 403);
        }

        $body = $this->jsonBody();
        if (empty($body['confirm'])) {
            $this->jsonResponse(['ok' => false, 'message' => 'Tick the confirmation box before starting the next financial year.'], 422);
        }

        try {
            $service = new FinancialYearService();
            $current = $service->current($pdo);
            $result = $service->rollover($pdo, Auth::id(), FinancialYearService::nextBoundaries($current));
            if (!empty($result['already'])) {
                $this->jsonResponse(['ok' => false, 'message' => $result['message']], 422);
            }
            $this->jsonResponse(['ok' => true, 'message' => $result['message']]);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Financial year could not be changed: ' . $e->getMessage()], 422);
        }
    }

    // -------------------------------------------------------------------------
    // 3. EMAIL SETTINGS
    // -------------------------------------------------------------------------

    public function email(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'mail.view');

        $defaults = [
            'app_public_url' => '',
            'mail_transport' => 'smtp',
            'mail_from_address' => '',
            'mail_from_name' => 'Dry Fruits POS',
            'mail_smtp_host' => '',
            'mail_smtp_port' => '587',
            'mail_smtp_security' => 'tls',
            'mail_smtp_auth' => '1',
            'mail_smtp_username' => '',
            'password_reset_ttl' => '30',
        ];
        $values = [];
        foreach ($defaults as $key => $default) {
            $values[$key] = settings_get($pdo, $key, $default);
        }
        $values['has_smtp_password'] = settings_get($pdo, 'mail_smtp_password', '') !== '';

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'values' => $values,
                'can_edit' => Auth::hasPermission($pdo, 'mail.configure'),
            ],
        ]);
    }

    public function saveEmail(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'mail.configure');

        $body = $this->jsonBody();
        $values = [
            'app_public_url' => trim((string) ($body['app_public_url'] ?? '')),
            'mail_transport' => trim((string) ($body['mail_transport'] ?? 'smtp')),
            'mail_from_address' => trim((string) ($body['mail_from_address'] ?? '')),
            'mail_from_name' => trim((string) ($body['mail_from_name'] ?? 'Dry Fruits POS')),
            'mail_smtp_host' => trim((string) ($body['mail_smtp_host'] ?? '')),
            'mail_smtp_port' => trim((string) ($body['mail_smtp_port'] ?? '587')),
            'mail_smtp_security' => trim((string) ($body['mail_smtp_security'] ?? 'tls')),
            'mail_smtp_auth' => !empty($body['mail_smtp_auth']) && (string) $body['mail_smtp_auth'] !== '0' ? '1' : '0',
            'mail_smtp_username' => trim((string) ($body['mail_smtp_username'] ?? '')),
            'password_reset_ttl' => trim((string) ($body['password_reset_ttl'] ?? '30')),
        ];
        $passwordInput = trim((string) ($body['mail_smtp_password'] ?? ''));

        $validator = (new Validator())
            ->inArray($values['mail_transport'], ['smtp', 'log'], 'Transport')
            ->inArray($values['mail_smtp_security'], ['none', 'tls', 'ssl'], 'SMTP security')
            ->inArray($values['mail_smtp_auth'], ['0', '1'], 'SMTP authentication');

        if ($values['mail_transport'] === 'smtp') {
            if ($values['mail_smtp_host'] === '') {
                $validator->add('SMTP host is required when SMTP transport is selected.');
            }
            if (!filter_var($values['mail_from_address'], FILTER_VALIDATE_EMAIL)) {
                $validator->add('Enter a valid sender email address.');
            }
            if ((int) $values['mail_smtp_port'] < 1 || (int) $values['mail_smtp_port'] > 65535) {
                $validator->add('SMTP port must be between 1 and 65535.');
            }
            if ($values['mail_smtp_auth'] === '1' && $values['mail_smtp_username'] === '' && $passwordInput === '') {
                $validator->add('Enter SMTP username and password, or turn authentication off.');
            }
        }
        if ($values['app_public_url'] !== '' && filter_var($values['app_public_url'], FILTER_VALIDATE_URL) === false) {
            $validator->add('Public application URL must be a valid URL.');
        }
        $ttl = (int) $values['password_reset_ttl'];
        if ($ttl < 5 || $ttl > 120) {
            $validator->add('Reset link lifetime must be between 5 and 120 minutes.');
        }

        $errors = $validator->errors();
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        foreach ($values as $key => $value) {
            settings_set($pdo, $key, $value, 'email');
        }
        if ($passwordInput !== '') {
            settings_set($pdo, 'mail_smtp_password', (new MailService($pdo))->encryptSecret($passwordInput), 'email');
        }
        AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'email_settings', 'Email settings updated');
        $this->jsonResponse(['ok' => true, 'message' => 'Email settings saved successfully.']);
    }

    public function testEmail(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'mail.configure');

        $body = $this->jsonBody();
        $recipient = strtolower(trim((string) ($body['test_email'] ?? '')));
        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            $this->jsonResponse(['ok' => false, 'message' => 'Enter a valid test recipient email address.'], 422);
        }

        $result = (new MailService($pdo))->send(
            $recipient,
            'Dry Fruits POS test email',
            "This is a test message from Dry Fruits POS.\n\nIf you received it, email delivery is working.",
            'test',
            Auth::id()
        );
        AuditLog::log(
            $pdo,
            Auth::id(),
            $result['ok'] ? 'email_test_sent' : 'email_test_failed',
            'settings',
            $recipient,
            $result['message']
        );
        if (!$result['ok']) {
            $this->jsonResponse(['ok' => false, 'message' => $result['message']], 422);
        }
        $this->jsonResponse(['ok' => true, 'message' => $result['message']]);
    }

    // -------------------------------------------------------------------------
    // 4. INVOICE SETTINGS
    // -------------------------------------------------------------------------

    public function invoice(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.view');

        $keys = [
            'invoice_prefix', 'purchase_prefix', 'quotation_prefix', 'expense_prefix',
            'income_prefix', 'invoice_terms', 'invoice_note', 'show_gstin_on_invoice',
        ];
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = settings_get($pdo, $key, '');
        }
        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'values' => $values,
                'can_edit' => Auth::hasPermission($pdo, 'settings.edit'),
            ],
        ]);
    }

    public function saveInvoice(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.edit');

        $body = $this->jsonBody();
        $keys = [
            'invoice_prefix' => 'Invoice prefix',
            'purchase_prefix' => 'Purchase prefix',
            'quotation_prefix' => 'Quotation prefix',
            'expense_prefix' => 'Expense prefix',
            'income_prefix' => 'Income prefix',
            'invoice_terms' => 'Invoice terms',
            'invoice_note' => 'Invoice note',
        ];
        $values = [];
        $errors = [];
        foreach ($keys as $key => $label) {
            $values[$key] = trim((string) ($body[$key] ?? ''));
            if (str_contains($key, 'prefix')) {
                if ($values[$key] === '' || !preg_match('/^[A-Za-z0-9-]{1,12}$/', $values[$key])) {
                    $errors[] = $label . ' must be 1-12 letters, numbers or hyphens.';
                }
                $values[$key] = strtoupper($values[$key]);
            }
        }
        $values['show_gstin_on_invoice'] = !empty($body['show_gstin_on_invoice']) ? '1' : '0';

        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        try {
            $pdo->beginTransaction();
            foreach ($values as $key => $value) {
                settings_set($pdo, $key, $value, 'invoicing');
            }
            $pdo->prepare('UPDATE shop_settings SET invoice_prefix=?, purchase_prefix=? WHERE id=1')
                ->execute([$values['invoice_prefix'], $values['purchase_prefix']]);

            $sequenceMap = [
                'sale' => $values['invoice_prefix'],
                'purchase' => $values['purchase_prefix'],
                'quotation' => $values['quotation_prefix'],
                'expense' => $values['expense_prefix'],
                'income' => $values['income_prefix'],
            ];
            $updateSeq = $pdo->prepare('UPDATE document_sequences SET prefix=? WHERE document_type=? AND sequence_year=YEAR(CURDATE())');
            foreach ($sequenceMap as $type => $prefix) {
                $updateSeq->execute([$prefix, $type]);
            }
            $pdo->commit();

            AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'invoice', 'Invoice settings updated');
            $this->jsonResponse(['ok' => true, 'message' => 'Invoice settings saved successfully.']);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->jsonResponse(['ok' => false, 'message' => 'Invoice settings could not be saved: ' . $e->getMessage()], 422);
        }
    }

    // -------------------------------------------------------------------------
    // 5. GST SETTINGS & HSN TAX RATES
    // -------------------------------------------------------------------------

    public function gst(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.view');

        $values = [
            'gst_enabled' => settings_get($pdo, 'gst_enabled', '1') === '1',
            'gst_inclusive_pricing' => settings_get($pdo, 'gst_inclusive_pricing', '0') === '1',
            'retail_hike_percent' => settings_get($pdo, 'retail_hike_percent', '25'),
            'shop_state_code' => settings_get($pdo, 'shop_state_code', 'KA'),
            'gstin_lookup_enabled' => settings_get($pdo, 'gstin_lookup_enabled', '0') === '1',
            'gstin_lookup_url' => settings_get($pdo, 'gstin_lookup_url', ''),
            'gstin_lookup_auth_header' => settings_get($pdo, 'gstin_lookup_auth_header', 'Authorization') ?: 'Authorization',
            'gstin_lookup_auth_prefix' => settings_get($pdo, 'gstin_lookup_auth_prefix', 'Bearer'),
            'gstin_lookup_api_key' => (new GstinLookupService($pdo))->maskedSecret(),
        ];

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'values' => $values,
                'tax_rows' => TaxRate::all($pdo),
                'can_edit' => Auth::hasPermission($pdo, 'settings.edit'),
            ],
        ]);
    }

    public function saveGst(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.edit');

        $body = $this->jsonBody();
        $service = new GstinLookupService($pdo);
        $currentSecret = settings_get($pdo, 'gstin_lookup_api_key', '');
        $currentMasked = $service->maskedSecret();
        $postedSecret = trim((string) ($body['gstin_lookup_api_key'] ?? ''));
        $clearSecret = !empty($body['clear_gstin_lookup_api_key']);

        if ($clearSecret) {
            $storedSecret = '';
        } elseif ($postedSecret === '' || $postedSecret === $currentMasked) {
            $storedSecret = $currentSecret;
        } else {
            $storedSecret = $service->encryptSecret($postedSecret);
        }

        $values = [
            'gst_enabled' => !empty($body['gst_enabled']) ? '1' : '0',
            'gst_inclusive_pricing' => !empty($body['gst_inclusive_pricing']) ? '1' : '0',
            'retail_hike_percent' => trim((string) ($body['retail_hike_percent'] ?? '25')),
            'shop_state_code' => strtoupper(trim((string) ($body['shop_state_code'] ?? ''))),
            'gstin_lookup_enabled' => !empty($body['gstin_lookup_enabled']) ? '1' : '0',
            'gstin_lookup_url' => trim((string) ($body['gstin_lookup_url'] ?? '')),
            'gstin_lookup_auth_header' => trim((string) ($body['gstin_lookup_auth_header'] ?? 'Authorization')) ?: 'Authorization',
            'gstin_lookup_auth_prefix' => trim((string) ($body['gstin_lookup_auth_prefix'] ?? 'Bearer')),
        ];

        $errors = [];
        if (!is_numeric($values['retail_hike_percent']) || (float) $values['retail_hike_percent'] < 0 || (float) $values['retail_hike_percent'] > 1000) {
            $errors[] = 'Retail hike percent must be a number between 0 and 1000.';
        } else {
            $values['retail_hike_percent'] = number_format((float) $values['retail_hike_percent'], 2, '.', '');
        }
        if ($values['shop_state_code'] !== '' && !preg_match('/^[0-9A-Z]{2}$/', $values['shop_state_code'])) {
            $errors[] = 'State code must be two digits or uppercase letters, for example KA or 29.';
        }
        $lookupUrl = $values['gstin_lookup_url'];
        if ($lookupUrl !== '') {
            $probeUrl = str_replace('{gstin}', '33ABCDE1234F1Z5', $lookupUrl);
            if (!str_starts_with(strtolower($lookupUrl), 'https://') || !str_contains($lookupUrl, '{gstin}') || filter_var($probeUrl, FILTER_VALIDATE_URL) === false) {
                $errors[] = 'GSTIN lookup URL must be an HTTPS address containing the {gstin} placeholder.';
            }
        } elseif ($values['gstin_lookup_enabled'] === '1') {
            $errors[] = 'Enter the GSTIN lookup provider URL before enabling the feature.';
        }
        if (!preg_match('/^[A-Za-z0-9-]{1,64}$/', $values['gstin_lookup_auth_header'])) {
            $errors[] = 'GSTIN lookup auth header may contain letters, digits and hyphens only.';
        }
        if ($values['gstin_lookup_enabled'] === '1' && $storedSecret === '' && strtolower($values['gstin_lookup_auth_prefix']) !== 'none') {
            $errors[] = 'Add a GSTIN lookup API key, or set the auth prefix to None if the provider needs no key.';
        }
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        try {
            $pdo->beginTransaction();
            settings_set($pdo, 'gst_enabled', $values['gst_enabled'], 'gst');
            settings_set($pdo, 'gst_inclusive_pricing', $values['gst_inclusive_pricing'], 'gst');
            settings_set($pdo, 'retail_hike_percent', $values['retail_hike_percent'], 'pricing');
            settings_set($pdo, 'shop_state_code', $values['shop_state_code'], 'gst');
            settings_set($pdo, 'gstin_lookup_enabled', $values['gstin_lookup_enabled'], 'gst_lookup');
            settings_set($pdo, 'gstin_lookup_url', $values['gstin_lookup_url'], 'gst_lookup');
            settings_set($pdo, 'gstin_lookup_api_key', $storedSecret, 'gst_lookup');
            settings_set($pdo, 'gstin_lookup_auth_header', $values['gstin_lookup_auth_header'], 'gst_lookup');
            settings_set($pdo, 'gstin_lookup_auth_prefix', $values['gstin_lookup_auth_prefix'], 'gst_lookup');
            if ($values['shop_state_code'] !== '') {
                $pdo->prepare('UPDATE shop_settings SET state_code=? WHERE id=1')->execute([$values['shop_state_code']]);
            }
            $pdo->commit();
            AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'gst', 'GST settings updated');
            $this->jsonResponse(['ok' => true, 'message' => 'GST settings saved successfully.']);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->jsonResponse(['ok' => false, 'message' => 'GST settings could not be saved: ' . $e->getMessage()], 422);
        }
    }

    public function saveTaxRate(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.edit');

        $id = (int) ($params['id'] ?? 0);
        $isEdit = $id > 0;
        if ($isEdit && !TaxRate::find($pdo, $id)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Tax rate not found.'], 404);
        }

        $body = $this->jsonBody();
        $values = [
            'hsn_code' => strtoupper(trim((string) ($body['hsn_code'] ?? ''))),
            'description' => trim((string) ($body['description'] ?? '')),
            'gst_percent' => trim((string) ($body['gst_percent'] ?? '0')),
            'cgst_percent' => trim((string) ($body['cgst_percent'] ?? '0')),
            'sgst_percent' => trim((string) ($body['sgst_percent'] ?? '0')),
            'igst_percent' => trim((string) ($body['igst_percent'] ?? '0')),
            'effective_from' => trim((string) ($body['effective_from'] ?? date('Y-m-d'))),
            'status' => (int) ($body['status'] ?? 1) === 1 ? 1 : 0,
        ];

        $v = (new Validator())
            ->required($values, 'hsn_code', 'HSN code')
            ->regex((string) $values['hsn_code'], '/^[0-9A-Z-]{2,20}$/', 'HSN code', 'HSN code may contain digits, uppercase letters and hyphens only.')
            ->numeric((string) $values['gst_percent'], 'GST percent')
            ->numeric((string) $values['cgst_percent'], 'CGST percent')
            ->numeric((string) $values['sgst_percent'], 'SGST percent')
            ->numeric((string) $values['igst_percent'], 'IGST percent')
            ->date((string) $values['effective_from'], 'Effective from');

        $gst = (float) $values['gst_percent'];
        if (abs(((float) $values['cgst_percent'] + (float) $values['sgst_percent']) - $gst) > 0.01) {
            $v->add('CGST plus SGST must equal the GST percent.');
        }
        if (abs((float) $values['igst_percent'] - $gst) > 0.01) {
            $v->add('IGST must equal the GST percent.');
        }
        if ($v->hasErrors()) {
            $this->jsonResponse(['ok' => false, 'message' => $v->first(), 'errors' => $v->errors()], 422);
        }

        try {
            if ($isEdit) {
                TaxRate::update($pdo, $id, $values);
                AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'tax_rate', 'Tax rate updated for HSN ' . $values['hsn_code']);
                $this->jsonResponse(['ok' => true, 'message' => 'Tax rate updated successfully.']);
            } else {
                TaxRate::create($pdo, $values);
                AuditLog::log($pdo, Auth::id(), 'create', 'settings', 'tax_rate', 'Tax rate created for HSN ' . $values['hsn_code']);
                $this->jsonResponse(['ok' => true, 'message' => 'Tax rate added successfully.']);
            }
        } catch (PDOException $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Tax rate could not be saved.'], 422);
        }
    }

    public function deleteTaxRate(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.edit');

        $id = (int) ($params['id'] ?? 0);
        $row = TaxRate::find($pdo, $id);
        if (!$row) {
            $this->jsonResponse(['ok' => false, 'message' => 'Tax rate not found.'], 404);
        }
        TaxRate::delete($pdo, $id);
        AuditLog::log($pdo, Auth::id(), 'delete', 'settings', 'tax_rate', 'Tax rate deleted for HSN ' . $row['hsn_code']);
        $this->jsonResponse(['ok' => true, 'message' => 'Tax rate deleted successfully.']);
    }

    // -------------------------------------------------------------------------
    // 7. BEST BEFORE ALERTS
    // -------------------------------------------------------------------------

    public function bestBefore(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.view');

        $settings = BestBefore::settings($pdo);
        $summary = BestBefore::summary(BestBefore::watch($pdo, $settings));
        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'values' => [
                    'best_before_alert_enabled' => !empty($settings['enabled']),
                    'best_before_alert_days' => (string) ($settings['days'] ?? 30),
                    'best_before_critical_days' => (string) ($settings['critical_days'] ?? 7),
                    'best_before_alert_pos' => !empty($settings['pos']),
                    'best_before_include_expired' => !empty($settings['include_expired']),
                    'best_before_alert_message' => (string) ($settings['message'] ?? ''),
                ],
                'summary' => $summary,
                'can_edit' => Auth::hasPermission($pdo, 'settings.edit'),
            ],
        ]);
    }

    public function saveBestBefore(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.edit');

        $body = $this->jsonBody();
        $values = [
            'best_before_alert_enabled' => !empty($body['best_before_alert_enabled']) ? '1' : '0',
            'best_before_alert_days' => trim((string) ($body['best_before_alert_days'] ?? '30')),
            'best_before_critical_days' => trim((string) ($body['best_before_critical_days'] ?? '7')),
            'best_before_alert_pos' => !empty($body['best_before_alert_pos']) ? '1' : '0',
            'best_before_include_expired' => !empty($body['best_before_include_expired']) ? '1' : '0',
            'best_before_alert_message' => trim((string) ($body['best_before_alert_message'] ?? '')),
        ];

        $errors = [];
        if (!ctype_digit($values['best_before_alert_days']) || (int) $values['best_before_alert_days'] < 1 || (int) $values['best_before_alert_days'] > 365) {
            $errors[] = 'Alert window must be a number between 1 and 365 days.';
        }
        if (!ctype_digit($values['best_before_critical_days']) || (int) $values['best_before_critical_days'] < 0 || (int) $values['best_before_critical_days'] > 365) {
            $errors[] = 'Critical days must be a number between 0 and 365.';
        }
        if ($errors === [] && (int) $values['best_before_critical_days'] > (int) $values['best_before_alert_days']) {
            $errors[] = 'Critical days cannot be greater than the alert window.';
        }
        if (mb_strlen($values['best_before_alert_message']) > 255) {
            $errors[] = 'Custom alert message must be 255 characters or fewer.';
        }
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        foreach ($values as $key => $value) {
            settings_set($pdo, $key, $value, 'best_before');
        }
        AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'best_before', 'Best-before alert settings updated');
        $this->jsonResponse(['ok' => true, 'message' => 'Best Before alert settings saved successfully.']);
    }

    // -------------------------------------------------------------------------
    // 8. REWARD POINTS
    // -------------------------------------------------------------------------

    public function rewards(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.view');

        $settings = Reward::settings($pdo);
        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'values' => [
                    'reward_points_enabled' => !empty($settings['enabled']),
                    'reward_points_rate' => (string) $settings['rate'],
                    'reward_point_value' => (string) $settings['value'],
                    'reward_points_expiry_days' => (string) $settings['expiry_days'],
                    'reward_claim_prefix' => (string) $settings['claim_prefix'],
                ],
                'can_edit' => Auth::hasPermission($pdo, 'settings.edit'),
            ],
        ]);
    }

    public function saveRewards(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.edit');

        $body = $this->jsonBody();
        $values = [
            'reward_points_enabled' => !empty($body['reward_points_enabled']) ? '1' : '0',
            'reward_points_rate' => trim((string) ($body['reward_points_rate'] ?? '100')),
            'reward_point_value' => trim((string) ($body['reward_point_value'] ?? '1')),
            'reward_points_expiry_days' => trim((string) ($body['reward_points_expiry_days'] ?? '365')),
            'reward_claim_prefix' => strtoupper(trim((string) ($body['reward_claim_prefix'] ?? 'RCL'))),
        ];

        $errors = [];
        if (!is_numeric($values['reward_points_rate']) || (float) $values['reward_points_rate'] <= 0 || (float) $values['reward_points_rate'] > 1000000) {
            $errors[] = 'Rupees per point must be greater than zero and at most 1,000,000.';
        }
        if (!is_numeric($values['reward_point_value']) || (float) $values['reward_point_value'] < 0 || (float) $values['reward_point_value'] > 1000000) {
            $errors[] = 'Point value must be between 0 and 1,000,000.';
        }
        if (!ctype_digit($values['reward_points_expiry_days']) || (int) $values['reward_points_expiry_days'] < 1 || (int) $values['reward_points_expiry_days'] > 3650) {
            $errors[] = 'Expiry period must be a whole number between 1 and 3650 days.';
        }
        if (!preg_match('/^[A-Z0-9]{2,10}$/', $values['reward_claim_prefix'])) {
            $errors[] = 'Claim prefix must be 2 to 10 letters or numbers.';
        }
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        foreach ($values as $key => $value) {
            settings_set($pdo, $key, $value, 'rewards');
        }
        Reward::syncAllCustomers($pdo);
        AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'rewards', 'Reward point settings updated');
        $this->jsonResponse(['ok' => true, 'message' => 'Reward point settings saved successfully.']);
    }

    // -------------------------------------------------------------------------
    // 9. PRINTER SETTINGS
    // -------------------------------------------------------------------------

    public function printer(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.view');

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'values' => [
                    'thermal_paper_size' => settings_get($pdo, 'thermal_paper_size', '80mm') ?: '80mm',
                    'invoice_print_format' => settings_get($pdo, 'invoice_print_format', 'thermal') ?: 'thermal',
                    'invoice_print_copies' => settings_get($pdo, 'invoice_print_copies', '1') ?: '1',
                    'invoice_show_logo' => settings_get($pdo, 'invoice_show_logo', '1') === '1',
                    'invoice_right_margin_mm' => settings_get($pdo, 'invoice_right_margin_mm', '5') ?: '5',
                ],
                'can_edit' => Auth::hasPermission($pdo, 'settings.edit'),
            ],
        ]);
    }

    public function savePrinter(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.edit');

        $body = $this->jsonBody();
        $values = [
            'thermal_paper_size' => trim((string) ($body['thermal_paper_size'] ?? '80mm')),
            'invoice_print_format' => trim((string) ($body['invoice_print_format'] ?? 'thermal')),
            'invoice_print_copies' => trim((string) ($body['invoice_print_copies'] ?? '1')),
            'invoice_show_logo' => !empty($body['invoice_show_logo']) ? '1' : '0',
            'invoice_right_margin_mm' => trim((string) ($body['invoice_right_margin_mm'] ?? '5')),
        ];

        $errors = [];
        if (!in_array($values['thermal_paper_size'], ['58mm', '80mm', 'a4'], true)) {
            $errors[] = 'Select a supported paper size.';
        }
        if (!in_array($values['invoice_print_format'], ['thermal', 'a4'], true)) {
            $errors[] = 'Select a supported invoice print format.';
        }
        if (!ctype_digit($values['invoice_print_copies']) || (int) $values['invoice_print_copies'] < 1 || (int) $values['invoice_print_copies'] > 3) {
            $errors[] = 'Invoice copies must be between 1 and 3.';
        }
        if (!is_numeric($values['invoice_right_margin_mm']) || (float) $values['invoice_right_margin_mm'] < 0 || (float) $values['invoice_right_margin_mm'] > 20) {
            $errors[] = 'Invoice right margin must be between 0 and 20 mm.';
        } else {
            $values['invoice_right_margin_mm'] = (string) ((float) $values['invoice_right_margin_mm']);
        }
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        foreach ($values as $key => $value) {
            settings_set($pdo, $key, $value, 'printer');
        }
        AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'printer', 'Printer settings updated');
        $this->jsonResponse(['ok' => true, 'message' => 'Printer settings saved successfully.']);
    }

    // -------------------------------------------------------------------------
    // 10. PAYMENT METHODS
    // -------------------------------------------------------------------------

    public function paymentMethods(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.view');

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => PaymentMethod::all($pdo),
                'can_edit' => Auth::hasPermission($pdo, 'settings.edit'),
            ],
        ]);
    }

    public function savePaymentMethod(Request $request, array $params = []): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.edit');

        $id = (int) ($params['id'] ?? 0);
        $isEdit = $id > 0;
        if ($isEdit && !PaymentMethod::find($pdo, $id)) {
            $this->jsonResponse(['ok' => false, 'message' => 'Payment method not found.'], 404);
        }

        $body = $this->jsonBody();
        $values = [
            'code' => strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['code'] ?? ''))),
            'name' => trim((string) ($body['name'] ?? '')),
            'requires_reference' => !empty($body['requires_reference']) ? 1 : 0,
            'is_active' => isset($body['is_active']) ? (!empty($body['is_active']) ? 1 : 0) : 1,
        ];

        $errors = [];
        if (!preg_match('/^[a-z0-9]{2,30}$/', $values['code'])) {
            $errors[] = 'Code must be 2 to 30 lowercase letters or digits.';
        }
        if ($values['name'] === '') {
            $errors[] = 'Enter a payment method name.';
        }
        if (PaymentMethod::codeExists($pdo, $values['code'], $id)) {
            $errors[] = 'This payment method code already exists.';
        }
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        if ($isEdit) {
            PaymentMethod::update($pdo, $id, $values);
            AuditLog::log($pdo, Auth::id(), 'update', 'payment_methods', (string) $id, 'Payment method updated: ' . $values['code']);
            $this->jsonResponse(['ok' => true, 'message' => 'Payment method updated successfully.']);
        } else {
            $newId = PaymentMethod::create($pdo, $values);
            AuditLog::log($pdo, Auth::id(), 'create', 'payment_methods', (string) $newId, 'Payment method created: ' . $values['code']);
            $this->jsonResponse(['ok' => true, 'id' => $newId, 'message' => 'Payment method added successfully.']);
        }
    }

    // -------------------------------------------------------------------------
    // 11. WHATSAPP CLOUD API SETTINGS
    // -------------------------------------------------------------------------

    public function whatsappSettings(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'whatsapp.configure');

        $service = new WhatsAppCloudService($pdo);
        $values = [];
        foreach (self::WHATSAPP_KEYS as $key) {
            $values[$key] = settings_get($pdo, $key, '');
        }
        $values['whatsapp_access_token'] = $service->maskedToken();

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'values' => $values,
                'configured' => $service->isConfigured(),
            ],
        ]);
    }

    public function saveWhatsappSettings(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'whatsapp.configure');

        $service = new WhatsAppCloudService($pdo);
        $body = $this->jsonBody();
        $values = [];
        foreach (self::WHATSAPP_KEYS as $key) {
            $values[$key] = trim((string) ($body[$key] ?? ''));
        }
        foreach (['whatsapp_enabled', 'whatsapp_require_opt_in', 'whatsapp_auto_send_sale', 'whatsapp_auto_send_purchase'] as $flag) {
            $values[$flag] = !empty($body[$flag]) && (string) $body[$flag] !== '0' ? '1' : '0';
        }
        $values['whatsapp_api_version'] = $values['whatsapp_api_version'] !== '' ? $values['whatsapp_api_version'] : 'v24.0';
        $values['whatsapp_language_code'] = $values['whatsapp_language_code'] !== '' ? $values['whatsapp_language_code'] : 'en';

        $errors = [];
        if (!preg_match('/^v\d+(?:\.\d+)?$/', $values['whatsapp_api_version'])) {
            $errors[] = 'Graph API version must look like v24.0.';
        }
        if ($values['whatsapp_phone_number_id'] !== '' && !preg_match('/^\d{5,25}$/', $values['whatsapp_phone_number_id'])) {
            $errors[] = 'Enter the numeric WhatsApp phone number ID from Meta Business Suite.';
        }
        foreach (['whatsapp_sale_template' => 'Sale bill', 'whatsapp_purchase_template' => 'Purchase bill', 'whatsapp_offer_template' => 'Offer/test'] as $tk => $tl) {
            if ($values[$tk] !== '' && !preg_match('/^[a-z0-9_]{1,100}$/', $values[$tk])) {
                $errors[] = $tl . ' template name is invalid.';
            }
        }
        if (!preg_match('/^[a-z]{2}(?:_[A-Za-z]{2})?$/', $values['whatsapp_language_code'])) {
            $errors[] = 'Template language code is invalid.';
        }

        $tokenInput = trim((string) ($body['whatsapp_access_token'] ?? ''));
        $clearToken = !empty($body['clear_whatsapp_token']);
        $existingToken = settings_get($pdo, 'whatsapp_access_token', '');
        $newToken = $existingToken;
        if ($clearToken) {
            $newToken = '';
        } elseif ($tokenInput !== '' && !str_starts_with($tokenInput, '•') && !str_starts_with($tokenInput, WhatsAppCloudService::TOKEN_PREFIX)) {
            $newToken = $service->encryptToken($tokenInput);
            if ($newToken === '') {
                $errors[] = 'The access token could not be encrypted.';
            }
        }

        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        foreach ($values as $key => $value) {
            settings_set($pdo, $key, $value, 'whatsapp');
        }
        settings_set($pdo, 'whatsapp_access_token', $newToken, 'whatsapp');
        AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'whatsapp', 'WhatsApp Cloud API settings updated');
        $this->jsonResponse(['ok' => true, 'message' => 'WhatsApp Cloud API settings saved successfully.']);
    }

    // -------------------------------------------------------------------------
    // 12. WHATSAPP DELIVERY LOGS
    // -------------------------------------------------------------------------

    public function whatsappLogs(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'whatsapp.view');

        $status = trim((string) $request->input('status', ''));
        $type = trim((string) $request->input('type', ''));

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => WhatsAppMessage::all($pdo, $status, $type, 200),
                'filters' => ['status' => $status, 'type' => $type],
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // 13. BACKUP AND RESTORE
    // -------------------------------------------------------------------------

    public function backups(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.view');

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => Backup::all($pdo),
                'can_create' => Auth::hasPermission($pdo, 'backup.create'),
                'can_download' => Auth::hasPermission($pdo, 'backup.download'),
                'can_restore' => Auth::hasPermission($pdo, 'backup.restore'),
                'retention_days' => (int) settings_get($pdo, 'backup_retention_days', '30'),
                'auto_backup' => settings_get($pdo, 'auto_backup', '0') === '1',
            ],
        ]);
    }

    public function createBackup(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'backup.create');

        $body = $this->jsonBody();
        try {
            $meta = BackupService::create($pdo, Auth::id(), 'manual', trim((string) ($body['notes'] ?? '')));
            $id = Backup::record($pdo, $meta);
            AuditLog::log($pdo, Auth::id(), 'create', 'backup', (string) $id, 'Manual database backup created: ' . $meta['filename']);
            $this->jsonResponse(['ok' => true, 'id' => $id, 'message' => 'Backup created successfully.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Backup could not be created: ' . $e->getMessage()], 422);
        }
    }

    public function uploadBackup(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'backup.restore');

        $restoreNow = (string) ($_POST['restore_now'] ?? '0') === '1';
        if ($restoreNow && (string) ($_POST['confirm'] ?? '') !== 'yes') {
            $this->jsonResponse(['ok' => false, 'message' => 'Restore was not confirmed.'], 422);
        }

        try {
            $meta = BackupService::importUpload(
                $_FILES['backup_file'] ?? null,
                Auth::id(),
                mb_substr(trim((string) ($_POST['notes'] ?? '')), 0, 255),
                trim((string) ($_POST['expected_checksum'] ?? ''))
            );

            if ($restoreNow) {
                $path = BackupService::absolutePath((string) $meta['file_path']);
                if ($path === null) {
                    throw new \RuntimeException('Uploaded backup file could not be located on disk.');
                }
                BackupService::restore($pdo, $path, (string) $meta['checksum']);
                $meta['status'] = 'restored';
                try {
                    $id = Backup::record($pdo, $meta);
                } catch (Throwable) {
                    $id = 0;
                }
                try {
                    AuditLog::log($pdo, Auth::id(), 'restore', 'backup', (string) $id, 'Database restored from uploaded SQL file: ' . $meta['filename']);
                } catch (Throwable) {
                    // Ignore if restored users table does not contain current session user id.
                }
                $this->jsonResponse([
                    'ok' => true,
                    'id' => $id,
                    'restored' => true,
                    'message' => 'Database restored successfully from ' . $meta['filename'] . '.',
                ]);
            }

            $id = Backup::record($pdo, $meta);
            AuditLog::log($pdo, Auth::id(), 'create', 'backup', (string) $id, 'Backup uploaded for restore (React): ' . $meta['filename']);
            $this->jsonResponse([
                'ok' => true,
                'id' => $id,
                'restored' => false,
                'message' => 'Backup uploaded successfully. Click Restore on its row to restore the database.',
            ]);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => 'Backup restore failed: ' . $e->getMessage()], 422);
        }
    }

    public function restoreBackup(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'backup.restore');

        $id = (int) ($params['id'] ?? 0);
        $row = Backup::find($pdo, $id);
        if (!$row) {
            $this->jsonResponse(['ok' => false, 'message' => 'Backup record not found.'], 404);
        }
        $body = $this->jsonBody();
        if (($body['confirm'] ?? '') !== 'yes') {
            $this->jsonResponse(['ok' => false, 'message' => 'Restore was not confirmed.'], 422);
        }
        $path = BackupService::absolutePath((string) ($row['file_path'] ?? ''));
        if ($path === null) {
            $this->jsonResponse(['ok' => false, 'message' => 'Backup file not found on disk.'], 404);
        }
        try {
            BackupService::restore($pdo, $path, (string) ($row['checksum'] ?? ''));
            AuditLog::log($pdo, Auth::id(), 'restore', 'backup', (string) $id, 'Database restored from ' . $row['filename']);
            $this->jsonResponse(['ok' => true, 'message' => 'Database restored successfully.']);
        } catch (Throwable $e) {
            Backup::markFailed($pdo, $id, mb_substr($e->getMessage(), 0, 255));
            AuditLog::log($pdo, Auth::id(), 'restore_failed', 'backup', (string) $id, $e->getMessage());
            $this->jsonResponse(['ok' => false, 'message' => 'Restore failed: ' . $e->getMessage()], 422);
        }
    }

    // -------------------------------------------------------------------------
    // 14. AUDIT LOGS
    // -------------------------------------------------------------------------

    public function auditLogs(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'audit.view');

        $filters = [
            'user_id' => trim((string) $request->input('user_id', '')),
            'action' => trim((string) $request->input('action', '')),
            'module' => trim((string) $request->input('module', '')),
            'from' => trim((string) $request->input('from', '')),
            'to' => trim((string) $request->input('to', '')),
        ];

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'rows' => AuditLog::search($pdo, $filters),
                'users' => AuditLog::users($pdo),
                'actions' => AuditLog::distinct($pdo, 'action'),
                'modules' => AuditLog::distinct($pdo, 'module'),
                'filters' => $filters,
            ],
        ]);
    }

    // -------------------------------------------------------------------------
    // 15. AI BILL READER (GPT-6.1 TERRA)
    // -------------------------------------------------------------------------

    public function aiBillReader(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.view');

        $service = new AiBillReaderService($pdo);
        $cfg = $service->config();
        $models = [];
        foreach (AiBillReaderService::SUPPORTED_MODELS as $code => $label) {
            $models[] = ['id' => $code, 'label' => $label];
        }

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'enabled' => $cfg['enabled'] === '1',
                'model' => $cfg['model'],
                'has_key' => $cfg['api_key'] !== '',
                'masked_key' => $service->maskedKey(),
                'models' => $models,
                'can_edit' => Auth::hasPermission($pdo, 'settings.edit') && BranchContext::support($pdo) === null,
            ],
        ]);
    }

    public function saveAiBillReader(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.edit');

        $body = $this->jsonBody();
        $enabled = !empty($body['enabled']);
        $model = trim((string) ($body['model'] ?? AiBillReaderService::DEFAULT_MODEL));
        $apiKey = isset($body['api_key']) ? trim((string) $body['api_key']) : null;
        $clearKey = !empty($body['clear_key']);

        $service = new AiBillReaderService($pdo);
        $service->saveConfig($enabled, $model, $apiKey, $clearKey);

        AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'ai_bill_reader', 'AI Bill Reader settings updated (' . $model . ')');
        $this->jsonResponse([
            'ok' => true,
            'message' => 'AI Bill Reader settings saved successfully.',
            'data' => [
                'has_key' => $service->config()['api_key'] !== '',
                'masked_key' => $service->maskedKey(),
                'model' => $service->config()['model'],
                'enabled' => $service->config()['enabled'] === '1',
            ],
        ]);
    }

    public function testAiBillReader(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.edit');

        $body = $this->jsonBody();
        $overrideKey = isset($body['api_key']) ? trim((string) $body['api_key']) : null;
        $overrideModel = isset($body['model']) ? trim((string) $body['model']) : null;

        try {
            $service = new AiBillReaderService($pdo);
            $res = $service->testConnection($overrideKey, $overrideModel);
            $this->jsonResponse([
                'ok' => true,
                'message' => 'Connected to OpenAI (' . $res['model'] . ') in ' . $res['latency_ms'] . ' ms.',
                'data' => $res,
            ]);
        } catch (Throwable $e) {
            $this->jsonResponse([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
