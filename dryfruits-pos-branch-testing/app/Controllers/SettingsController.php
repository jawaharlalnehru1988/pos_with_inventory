<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\BranchContext;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\BestBefore;
use App\Models\PaymentMethod;
use App\Models\Reward;
use App\Models\TaxRate;
use App\Services\FinancialYearService;
use App\Services\GstinLookupService;
use App\Services\MailService;
use App\Validators\Validator;
use PDO;
use PDOException;

final class SettingsController extends Controller
{
    public function shop(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.view');
        $row = $pdo->query('SELECT * FROM shop_settings WHERE id = 1')->fetch() ?: [];
        $this->view('settings/shop', $this->pageData($pdo, 'Shop Profile', 'shop-profile', [
            'row' => $row,
            'errors' => [],
        ]));
    }

    public function shopUpdate(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.edit');
        $existing = $pdo->query('SELECT * FROM shop_settings WHERE id = 1')->fetch() ?: [];

        $values = [
            'shop_name' => trim((string) $request->input('shop_name', '')),
            'legal_name' => trim((string) $request->input('legal_name', '')),
            'gstin' => strtoupper(trim((string) $request->input('gstin', ''))),
            'phone' => trim((string) $request->input('phone', '')),
            'email' => trim((string) $request->input('email', '')),
            'address' => trim((string) $request->input('address', '')),
            'city' => trim((string) $request->input('city', '')),
            'state' => trim((string) $request->input('state', '')),
            'state_code' => strtoupper(trim((string) $request->input('state_code', ''))),
            'pincode' => trim((string) $request->input('pincode', '')),
            'invoice_footer' => trim((string) $request->input('invoice_footer', '')),
            'return_policy' => trim((string) $request->input('return_policy', '')),
        ];

        $validator = (new Validator())
            ->required($values, 'shop_name', 'Shop name')
            ->email((string) $values['email'], 'Email')
            ->gstin((string) $values['gstin'], 'GSTIN')
            ->regex((string) $values['phone'], '/^[0-9+\-\s]{7,20}$/', 'Phone', 'Phone number is invalid.');
        $errors = $validator->errors();

        [$logo, $logoError] = $this->handleLogo();
        if ($logoError !== '') {
            $errors[] = $logoError;
        }
        if ($errors !== []) {
            $this->view('settings/shop', $this->pageData($pdo, 'Shop Profile', 'shop-profile', [
                'row' => array_merge($existing, $values),
                'errors' => $errors,
            ]));
            return;
        }

        try {
            $sql = 'UPDATE shop_settings SET shop_name=?, legal_name=?, gstin=?, phone=?, email=?, address=?,
                    city=?, state=?, state_code=?, pincode=?, invoice_footer=?, return_policy=?';
            $params = [
                $values['shop_name'], $values['legal_name'], $values['gstin'], $values['phone'],
                $values['email'], $values['address'], $values['city'], $values['state'],
                $values['state_code'], $values['pincode'], $values['invoice_footer'], $values['return_policy'],
            ];
            if ($logo !== null) {
                $sql .= ', logo_path=?';
                $params[] = $logo;
            }
            $sql .= ' WHERE id=1';
            $pdo->prepare($sql)->execute($params);

            if ($logo !== null && !empty($existing['logo_path'])) {
                $this->deleteUpload((string) $existing['logo_path']);
            }
            AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'shop_profile', 'Shop profile updated');
            flash('Shop profile saved successfully.');
            $this->redirect('settings/shop');
        } catch (PDOException) {
            if ($logo !== null) {
                $this->deleteUpload($logo);
            }
            flash('Shop profile could not be saved.', 'error');
            $this->redirect('settings/shop');
        }
    }

    public function financialYear(Request $request): void
    {
        $pdo = $this->db();
        $this->assertFinancialYearAdmin($pdo);
        $service = new FinancialYearService();
        $preview = $service->preview($pdo);
        $this->view('settings/financial_year', $this->pageData($pdo, 'Financial Year', 'financial-year', [
            'current' => $preview['current'],
            'next' => $preview['next'],
            'previewRows' => $preview['rows'],
            'years' => $service->years($pdo),
            'errors' => [],
        ]));
    }

    public function financialYearChange(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->assertFinancialYearAdmin($pdo);

        if ((int) $request->input('confirm', 0) !== 1) {
            flash('Tick the confirmation box before starting the next financial year.', 'error');
            $this->redirect('settings/financial-year');
        }

        try {
            $service = new FinancialYearService();
            $current = $service->current($pdo);
            $result = $service->rollover($pdo, Auth::id(), FinancialYearService::nextBoundaries($current));
            flash($result['message'], $result['already'] ? 'error' : 'success');
        } catch (\Throwable $exception) {
            flash('Financial year could not be changed: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('settings/financial-year');
    }

    private function assertFinancialYearAdmin(PDO $pdo): void
    {
        $this->authorize($pdo, 'financial_year.change');
        if (!BranchContext::isHub($pdo)) {
            http_response_code(403);
            echo '403 Forbidden - the financial year can only be changed from the head office.';
            exit;
        }
    }

    public function email(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'mail.view');
        $this->view('settings/email', $this->pageData($pdo, 'Email Settings', 'email-settings', [
            'values' => $this->emailValues($pdo),
            'errors' => [],
        ]));
    }

    public function emailUpdate(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'mail.configure');

        $values = $this->emailValues($pdo);
        foreach (array_keys($values) as $key) {
            if ($key !== 'mail_smtp_password') {
                $values[$key] = trim((string) $request->input($key, $values[$key]));
            }
        }
        $passwordInput = trim((string) $request->input('mail_smtp_password', ''));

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
            $this->view('settings/email', $this->pageData($pdo, 'Email Settings', 'email-settings', [
                'values' => $values,
                'errors' => $errors,
            ]));
            return;
        }

        foreach ($values as $key => $value) {
            settings_set($pdo, $key, $value, 'email');
        }
        if ($passwordInput !== '') {
            settings_set($pdo, 'mail_smtp_password', (new MailService($pdo))->encryptSecret($passwordInput), 'email');
        }

        AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'email_settings', 'Email settings updated');
        flash('Email settings saved successfully.');
        $this->redirect('settings/email');
    }

    public function emailTest(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'mail.configure');
        $recipient = strtolower(trim((string) $request->input('test_email', '')));

        if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
            flash('Enter a valid test recipient email address.', 'error');
            $this->redirect('settings/email');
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
        flash($result['message'], $result['ok'] ? 'success' : 'error');
        $this->redirect('settings/email');
    }

    /** @return array<string,string> */
    private function emailValues(PDO $pdo): array
    {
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
            'mail_smtp_password' => '',
            'password_reset_ttl' => '30',
        ];
        $values = [];
        foreach ($defaults as $key => $default) {
            $values[$key] = settings_get($pdo, $key, $default);
        }
        return $values;
    }

    public function invoice(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.view');
        $this->view('settings/invoice', $this->pageData($pdo, 'Invoice Settings', 'invoice-settings', [
            'values' => $this->settingValues($pdo),
            'errors' => [],
        ]));
    }

    public function invoiceUpdate(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.edit');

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
            $values[$key] = trim((string) $request->input($key, ''));
            if (str_contains($key, 'prefix')) {
                if ($values[$key] === '' || !preg_match('/^[A-Za-z0-9-]{1,12}$/', $values[$key])) {
                    $errors[] = $label . ' must be 1-12 letters, numbers or hyphens.';
                }
                $values[$key] = strtoupper($values[$key]);
            }
        }
        $values['show_gstin_on_invoice'] = (int) $request->input('show_gstin_on_invoice', 0) === 1 ? '1' : '0';

        if ($errors !== []) {
            $this->view('settings/invoice', $this->pageData($pdo, 'Invoice Settings', 'invoice-settings', [
                'values' => $values,
                'errors' => $errors,
            ]));
            return;
        }

        try {
            $pdo->beginTransaction();
            foreach ($values as $key => $value) {
                $group = str_contains($key, 'prefix') ? 'invoicing' : 'invoicing';
                settings_set($pdo, $key, $value, $group);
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
            flash('Invoice settings saved successfully.');
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('Invoice settings could not be saved: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('settings/invoice');
    }

    public function gst(Request $request, array $params = []): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.view');
        $editing = [];
        if (isset($params['taxId'])) {
            $found = TaxRate::find($pdo, (int) $params['taxId']);
            if ($found) {
                $editing = $found;
            }
        }
        $values = $this->settingValues($pdo);
        $values['gstin_lookup_api_key'] = (new GstinLookupService($pdo))->maskedSecret();
        $this->view('settings/gst', $this->pageData($pdo, 'GST Settings', 'gst-settings', [
            'values' => $values,
            'taxRows' => TaxRate::all($pdo),
            'editing' => $editing,
            'errors' => [],
        ]));
    }

    public function taxEdit(Request $request, array $params): void
    {
        $this->gst($request, ['taxId' => (int) $params['id']]);
    }

    public function gstUpdate(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.edit');

        $service = new GstinLookupService($pdo);
        $currentSecret = settings_get($pdo, 'gstin_lookup_api_key', '');
        $currentPlain = $service->decryptSecret($currentSecret);
        $currentMasked = $currentPlain !== '' ? gstin_lookup_mask_secret($currentPlain) : '';
        $postedSecret = trim((string) $request->input('gstin_lookup_api_key', ''));
        $clearSecret = (int) $request->input('clear_gstin_lookup_api_key', 0) === 1;

        if ($clearSecret) {
            $storedSecret = '';
        } elseif ($postedSecret === '' || $postedSecret === $currentMasked) {
            $storedSecret = $currentSecret;
        } else {
            $storedSecret = $service->encryptSecret($postedSecret);
        }
        $displayPlain = $service->decryptSecret($storedSecret);
        $displaySecret = $displayPlain !== '' ? gstin_lookup_mask_secret($displayPlain) : '';

        $values = [
            'gst_enabled' => (int) $request->input('gst_enabled', 0) === 1 ? '1' : '0',
            'gst_inclusive_pricing' => (int) $request->input('gst_inclusive_pricing', 0) === 1 ? '1' : '0',
            'retail_hike_percent' => trim((string) $request->input('retail_hike_percent', '25')),
            'shop_state_code' => strtoupper(trim((string) $request->input('shop_state_code', ''))),
            'gstin_lookup_enabled' => (int) $request->input('gstin_lookup_enabled', 0) === 1 ? '1' : '0',
            'gstin_lookup_url' => trim((string) $request->input('gstin_lookup_url', '')),
            'gstin_lookup_auth_header' => trim((string) $request->input('gstin_lookup_auth_header', 'Authorization')) ?: 'Authorization',
            'gstin_lookup_auth_prefix' => trim((string) $request->input('gstin_lookup_auth_prefix', 'Bearer')),
            'gstin_lookup_api_key' => $displaySecret,
        ];
        $errors = [];
        if (!is_numeric($values['retail_hike_percent'])
            || (float) $values['retail_hike_percent'] < 0
            || (float) $values['retail_hike_percent'] > 1000) {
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
            if (!str_starts_with(strtolower($lookupUrl), 'https://')
                || !str_contains($lookupUrl, '{gstin}')
                || filter_var($probeUrl, FILTER_VALIDATE_URL) === false) {
                $errors[] = 'GSTIN lookup URL must be an HTTPS address containing the {gstin} placeholder.';
            }
        } elseif ($values['gstin_lookup_enabled'] === '1') {
            $errors[] = 'Enter the GSTIN lookup provider URL before enabling the feature.';
        }
        if (!preg_match('/^[A-Za-z0-9-]{1,64}$/', $values['gstin_lookup_auth_header'])) {
            $errors[] = 'GSTIN lookup auth header may contain letters, digits and hyphens only.';
        }
        if (strlen($values['gstin_lookup_auth_prefix']) > 40) {
            $errors[] = 'GSTIN lookup auth prefix is too long.';
        }
        if ($values['gstin_lookup_enabled'] === '1'
            && $storedSecret === ''
            && strtolower($values['gstin_lookup_auth_prefix']) !== 'none') {
            $errors[] = 'Add a GSTIN lookup API key, or set the auth prefix to None if the provider needs no key.';
        }
        if ($errors !== []) {
            $this->view('settings/gst', $this->pageData($pdo, 'GST Settings', 'gst-settings', [
                'values' => $values,
                'taxRows' => TaxRate::all($pdo),
                'editing' => [],
                'errors' => $errors,
            ]));
            return;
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
            $lookupState = $values['gstin_lookup_enabled'] === '1' ? 'enabled' : 'disabled';
            AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'gst', 'GST settings updated (GSTIN lookup ' . $lookupState . ')');
            flash('GST settings saved successfully.');
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('GST settings could not be saved: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('settings/gst');
    }

    public function taxStore(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.edit');
        $values = $this->taxValues($request);
        $validator = $this->taxValidator($values);
        if ($validator->hasErrors()) {
            $this->renderGstWithErrors($pdo, $values, $validator->errors());
            return;
        }
        try {
            TaxRate::create($pdo, $values);
            AuditLog::log($pdo, Auth::id(), 'create', 'settings', 'tax_rate', 'Tax rate created for HSN ' . $values['hsn_code']);
            flash('Tax rate added successfully.');
        } catch (PDOException) {
            flash('Tax rate could not be added.', 'error');
        }
        $this->redirect('settings/gst');
    }

    public function taxUpdate(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.edit');
        $id = (int) $params['id'];
        if (!TaxRate::find($pdo, $id)) {
            $this->redirect('settings/gst');
        }
        $values = $this->taxValues($request);
        $validator = $this->taxValidator($values);
        if ($validator->hasErrors()) {
            $values['id'] = $id;
            $this->renderGstWithErrors($pdo, $values, $validator->errors());
            return;
        }
        try {
            TaxRate::update($pdo, $id, $values);
            AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'tax_rate', 'Tax rate updated for HSN ' . $values['hsn_code']);
            flash('Tax rate updated successfully.');
        } catch (PDOException) {
            flash('Tax rate could not be updated.', 'error');
        }
        $this->redirect('settings/gst');
    }

    public function taxDelete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.edit');
        $id = (int) $params['id'];
        $row = TaxRate::find($pdo, $id);
        if ($row) {
            TaxRate::delete($pdo, $id);
            AuditLog::log($pdo, Auth::id(), 'delete', 'settings', 'tax_rate', 'Tax rate deleted for HSN ' . $row['hsn_code']);
            flash('Tax rate deleted successfully.');
        }
        $this->redirect('settings/gst');
    }

    public function barcode(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.view');
        $this->view('settings/barcode', $this->pageData($pdo, 'Barcode Settings', 'barcode-settings', [
            'values' => $this->barcodeValues($pdo),
            'errors' => [],
        ]));
    }

    public function barcodeUpdate(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.edit');

        $values = [
            'barcode_symbology' => (string) $request->input('barcode_symbology', 'C128'),
            'barcode_label_size' => strtolower(trim((string) $request->input('barcode_label_size', '50x25'))),
            'barcode_prefix' => trim((string) $request->input('barcode_prefix', '890')),
            'barcode_show_name' => (int) $request->input('barcode_show_name', 0) === 1 ? '1' : '0',
            'barcode_show_price' => (int) $request->input('barcode_show_price', 0) === 1 ? '1' : '0',
            'barcode_label_copies' => trim((string) $request->input('barcode_label_copies', '1')),
        ];
        $errors = [];

        if (!in_array($values['barcode_symbology'], ['C128', 'C39', 'EAN13', 'EAN8', 'UPCA'], true)) {
            $errors[] = 'Select a supported barcode symbology.';
        }
        if (!preg_match('/^\d{2,3}x\d{2,3}$/', $values['barcode_label_size'])) {
            $errors[] = 'Label size must use the format widthxheight in millimetres, for example 50x25.';
        }
        if (!preg_match('/^\d{3}$/', $values['barcode_prefix'])) {
            $errors[] = 'Auto barcode prefix must be exactly three digits.';
        }
        if (!ctype_digit($values['barcode_label_copies']) || (int) $values['barcode_label_copies'] < 1 || (int) $values['barcode_label_copies'] > 10) {
            $errors[] = 'Label copies must be a number between 1 and 10.';
        }

        if ($errors !== []) {
            $this->view('settings/barcode', $this->pageData($pdo, 'Barcode Settings', 'barcode-settings', [
                'values' => $values,
                'errors' => $errors,
            ]));
            return;
        }

        try {
            $pdo->beginTransaction();
            foreach ($values as $key => $value) {
                settings_set($pdo, $key, $value, 'barcode');
            }
            $pdo->commit();
            AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'barcode', 'Barcode settings updated');
            flash('Barcode settings saved successfully.');
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('Barcode settings could not be saved: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('settings/barcode');
    }

    public function rewards(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.view');
        $settings = Reward::settings($pdo);
        $this->view('settings/rewards', $this->pageData($pdo, 'Reward Points', 'reward-settings', [
            'values' => [
                'reward_points_enabled' => $settings['enabled'] ? '1' : '0',
                'reward_points_rate' => (string) $settings['rate'],
                'reward_point_value' => (string) $settings['value'],
                'reward_points_expiry_days' => (string) $settings['expiry_days'],
                'reward_claim_prefix' => $settings['claim_prefix'],
            ],
            'errors' => [],
        ]));
    }

    public function rewardsUpdate(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.edit');

        $values = [
            'reward_points_enabled' => (int) $request->input('reward_points_enabled', 0) === 1 ? '1' : '0',
            'reward_points_rate' => trim((string) $request->input('reward_points_rate', '100')),
            'reward_point_value' => trim((string) $request->input('reward_point_value', '1')),
            'reward_points_expiry_days' => trim((string) $request->input('reward_points_expiry_days', '365')),
            'reward_claim_prefix' => strtoupper(trim((string) $request->input('reward_claim_prefix', 'RCL'))),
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
            $this->view('settings/rewards', $this->pageData($pdo, 'Reward Points', 'reward-settings', [
                'values' => $values,
                'errors' => $errors,
            ]));
            return;
        }

        try {
            $pdo->beginTransaction();
            foreach ($values as $key => $value) {
                settings_set($pdo, $key, $value, 'rewards');
            }
            $pdo->commit();
            Reward::syncAllCustomers($pdo);
            AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'rewards', 'Reward point settings updated');
            flash('Reward point settings saved successfully.');
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('Reward point settings could not be saved: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('settings/rewards');
    }

    public function bestBefore(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.view');
        $settings = BestBefore::settings($pdo);
        $this->view('settings/best_before', $this->pageData($pdo, 'Best Before Alerts', 'best-before-alerts', [
            'values' => $this->bestBeforeValues($settings),
            'errors' => [],
            'summary' => BestBefore::summary(BestBefore::watch($pdo, $settings)),
            'settings' => $settings,
        ]));
    }

    public function bestBeforeUpdate(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.edit');

        $values = [
            'best_before_alert_enabled' => (int) $request->input('best_before_alert_enabled', 0) === 1 ? '1' : '0',
            'best_before_alert_days' => trim((string) $request->input('best_before_alert_days', '30')),
            'best_before_critical_days' => trim((string) $request->input('best_before_critical_days', '7')),
            'best_before_alert_pos' => (int) $request->input('best_before_alert_pos', 0) === 1 ? '1' : '0',
            'best_before_include_expired' => (int) $request->input('best_before_include_expired', 0) === 1 ? '1' : '0',
            'best_before_alert_message' => trim((string) $request->input('best_before_alert_message', '')),
        ];
        $errors = [];

        if (!ctype_digit($values['best_before_alert_days'])
            || (int) $values['best_before_alert_days'] < 1
            || (int) $values['best_before_alert_days'] > 365) {
            $errors[] = 'Alert window must be a number between 1 and 365 days.';
        }
        if (!ctype_digit($values['best_before_critical_days'])
            || (int) $values['best_before_critical_days'] < 0
            || (int) $values['best_before_critical_days'] > 365) {
            $errors[] = 'Critical days must be a number between 0 and 365.';
        }
        if ($errors === []
            && (int) $values['best_before_critical_days'] > (int) $values['best_before_alert_days']) {
            $errors[] = 'Critical days cannot be greater than the alert window.';
        }
        if (mb_strlen($values['best_before_alert_message']) > 255) {
            $errors[] = 'Custom alert message must be 255 characters or fewer.';
        }

        if ($errors !== []) {
            $settings = BestBefore::settings($pdo);
            $this->view('settings/best_before', $this->pageData($pdo, 'Best Before Alerts', 'best-before-alerts', [
                'values' => $values,
                'errors' => $errors,
                'summary' => BestBefore::summary(BestBefore::watch($pdo, $settings)),
                'settings' => $settings,
            ]));
            return;
        }

        try {
            $pdo->beginTransaction();
            foreach ($values as $key => $value) {
                settings_set($pdo, $key, $value, 'best_before');
            }
            $pdo->commit();
            AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'best_before', 'Best-before alert settings updated');
            flash('Best Before alert settings saved successfully.');
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('Best Before alert settings could not be saved: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('settings/best-before');
    }

    public function printer(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.view');
        $this->view('settings/printer', $this->pageData($pdo, 'Printer Settings', 'printer-settings', [
            'values' => $this->printerValues($pdo),
            'errors' => [],
        ]));
    }

    public function printerUpdate(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.edit');

        $values = [
            'thermal_paper_size' => trim((string) $request->input('thermal_paper_size', '80mm')),
            'invoice_print_format' => trim((string) $request->input('invoice_print_format', 'thermal')),
            'invoice_print_copies' => trim((string) $request->input('invoice_print_copies', '1')),
            'invoice_show_logo' => (int) $request->input('invoice_show_logo', 0) === 1 ? '1' : '0',
            'invoice_right_margin_mm' => trim((string) $request->input('invoice_right_margin_mm', '5')),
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
        if (!is_numeric($values['invoice_right_margin_mm'])
            || (float) $values['invoice_right_margin_mm'] < 0
            || (float) $values['invoice_right_margin_mm'] > 20) {
            $errors[] = 'Invoice right margin must be between 0 and 20 mm.';
        } else {
            $values['invoice_right_margin_mm'] = (string) ((float) $values['invoice_right_margin_mm']);
        }

        if ($errors !== []) {
            $this->view('settings/printer', $this->pageData($pdo, 'Printer Settings', 'printer-settings', [
                'values' => $values,
                'errors' => $errors,
            ]));
            return;
        }

        try {
            $pdo->beginTransaction();
            foreach ($values as $key => $value) {
                settings_set($pdo, $key, $value, 'printer');
            }
            $pdo->commit();
            AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'printer', 'Printer settings updated');
            flash('Printer settings saved successfully.');
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            flash('Printer settings could not be saved: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('settings/printer');
    }

    public function paymentMethods(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.view');
        $this->view('settings/payment_methods', $this->pageData($pdo, 'Payment Methods', 'payment-methods', [
            'rows' => PaymentMethod::all($pdo),
            'errors' => [],
        ]));
    }

    public function paymentMethodStore(Request $request): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.edit');
        $values = $this->paymentMethodValues($request);
        $errors = $this->paymentMethodValidator($pdo, $values, 0);

        if ($errors !== []) {
            $this->view('settings/payment_methods', $this->pageData($pdo, 'Payment Methods', 'payment-methods', [
                'rows' => PaymentMethod::all($pdo),
                'errors' => $errors,
            ]));
            return;
        }

        $id = PaymentMethod::create($pdo, $values);
        AuditLog::log($pdo, Auth::id(), 'create', 'payment_methods', (string) $id, 'Payment method created: ' . $values['code']);
        flash('Payment method added successfully.');
        $this->redirect('settings/payment-methods');
    }

    public function paymentMethodUpdate(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'settings.edit');
        $id = (int) ($params['id'] ?? 0);
        $existing = PaymentMethod::find($pdo, $id);
        if (!$existing) {
            flash('Payment method not found.', 'error');
            $this->redirect('settings/payment-methods');
        }
        $values = $this->paymentMethodValues($request);
        $errors = $this->paymentMethodValidator($pdo, $values, $id);

        if ($errors !== []) {
            $this->view('settings/payment_methods', $this->pageData($pdo, 'Payment Methods', 'payment-methods', [
                'rows' => PaymentMethod::all($pdo),
                'errors' => $errors,
            ]));
            return;
        }

        PaymentMethod::update($pdo, $id, $values);
        AuditLog::log($pdo, Auth::id(), 'update', 'payment_methods', (string) $id, 'Payment method updated: ' . $values['code']);
        flash('Payment method updated successfully.');
        $this->redirect('settings/payment-methods');
    }

    /** @return array<string,string> */
    private function printerValues(\PDO $pdo): array
    {
        $keys = ['thermal_paper_size', 'invoice_print_format', 'invoice_print_copies', 'invoice_show_logo', 'invoice_right_margin_mm'];
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = settings_get($pdo, $key, '');
        }
        return $values;
    }

    /** @return array<string,mixed> */
    private function paymentMethodValues(Request $request): array
    {
        return [
            'code' => strtolower(preg_replace('/[^A-Za-z0-9]/', '', (string) $request->input('code', ''))),
            'name' => trim((string) $request->input('name', '')),
            'requires_reference' => (int) $request->input('requires_reference', 0) === 1 ? 1 : 0,
            'is_active' => (int) $request->input('is_active', 1) === 1 ? 1 : 0,
        ];
    }

    /** @param array<string,mixed> $values @return array<int,string> */
    private function paymentMethodValidator(\PDO $pdo, array $values, int $excludeId): array
    {
        $errors = [];
        if (!preg_match('/^[a-z0-9]{2,30}$/', (string) $values['code'])) {
            $errors[] = 'Code must be 2 to 30 lowercase letters or digits.';
        }
        if ((string) $values['name'] === '') {
            $errors[] = 'Enter a payment method name.';
        }
        if (PaymentMethod::codeExists($pdo, (string) $values['code'], $excludeId)) {
            $errors[] = 'This payment method code already exists.';
        }
        return $errors;
    }

    /** @param array<string,mixed> $settings @return array<string,string> */
    private function bestBeforeValues(array $settings): array
    {
        return [
            'best_before_alert_enabled' => !empty($settings['enabled']) ? '1' : '0',
            'best_before_alert_days' => (string) ($settings['days'] ?? 30),
            'best_before_critical_days' => (string) ($settings['critical_days'] ?? 7),
            'best_before_alert_pos' => !empty($settings['pos']) ? '1' : '0',
            'best_before_include_expired' => !empty($settings['include_expired']) ? '1' : '0',
            'best_before_alert_message' => (string) ($settings['message'] ?? ''),
        ];
    }

    /** @return array<string,string> */
    private function barcodeValues(\PDO $pdo): array
    {
        $keys = [
            'barcode_symbology', 'barcode_label_size', 'barcode_prefix',
            'barcode_show_name', 'barcode_show_price', 'barcode_label_copies',
        ];
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = settings_get($pdo, $key, '');
        }
        return $values;
    }

    /** @return array<string,string> */
    private function settingValues(\PDO $pdo): array
    {
        $keys = [
            'invoice_prefix', 'purchase_prefix', 'quotation_prefix', 'expense_prefix', 'income_prefix',
            'invoice_terms', 'invoice_note', 'show_gstin_on_invoice',
            'gst_enabled', 'gst_inclusive_pricing', 'retail_hike_percent', 'shop_state_code',
            'gstin_lookup_enabled', 'gstin_lookup_url', 'gstin_lookup_auth_header', 'gstin_lookup_auth_prefix',
        ];
        $defaults = ['retail_hike_percent' => '25'];
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = settings_get($pdo, $key, $defaults[$key] ?? '');
        }
        return $values;
    }

    /** @return array<string,mixed> */
    private function taxValues(Request $request): array
    {
        return [
            'hsn_code' => strtoupper(trim((string) $request->input('hsn_code', ''))),
            'description' => trim((string) $request->input('description', '')),
            'gst_percent' => trim((string) $request->input('gst_percent', '0')),
            'cgst_percent' => trim((string) $request->input('cgst_percent', '0')),
            'sgst_percent' => trim((string) $request->input('sgst_percent', '0')),
            'igst_percent' => trim((string) $request->input('igst_percent', '0')),
            'effective_from' => (string) $request->input('effective_from', date('Y-m-d')),
            'status' => (int) $request->input('status', 1),
        ];
    }

    /** @param array<string,mixed> $values */
    private function taxValidator(array $values): Validator
    {
        $validator = (new Validator())
            ->required($values, 'hsn_code', 'HSN code')
            ->regex((string) $values['hsn_code'], '/^[0-9A-Z-]{2,20}$/', 'HSN code', 'HSN code may contain digits, uppercase letters and hyphens only.')
            ->numeric((string) $values['gst_percent'], 'GST percent')
            ->numeric((string) $values['cgst_percent'], 'CGST percent')
            ->numeric((string) $values['sgst_percent'], 'SGST percent')
            ->numeric((string) $values['igst_percent'], 'IGST percent')
            ->date((string) $values['effective_from'], 'Effective from')
            ->inArray((string) $values['status'], [0, 1], 'Status');

        $gst = (float) $values['gst_percent'];
        $cgst = (float) $values['cgst_percent'];
        $sgst = (float) $values['sgst_percent'];
        $igst = (float) $values['igst_percent'];
        if (abs(($cgst + $sgst) - $gst) > 0.01) {
            $validator->add('CGST plus SGST must equal the GST percent.');
        }
        if (abs($igst - $gst) > 0.01) {
            $validator->add('IGST must equal the GST percent.');
        }
        return $validator;
    }

    /** @param array<string,mixed> $values @param array<int,string> $errors */
    private function renderGstWithErrors(\PDO $pdo, array $values, array $errors): void
    {
        $settingsValues = $this->settingValues($pdo);
        $settingsValues['gstin_lookup_api_key'] = (new GstinLookupService($pdo))->maskedSecret();
        $this->view('settings/gst', $this->pageData($pdo, 'GST Settings', 'gst-settings', [
            'values' => $settingsValues,
            'taxRows' => TaxRate::all($pdo),
            'editing' => $values,
            'errors' => $errors,
        ]));
    }

    /** @return array{0:?string,1:string} */
    private function handleLogo(): array
    {
        if (!isset($_FILES['logo']) || (int) ($_FILES['logo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return [null, ''];
        }
        if ((int) $_FILES['logo']['error'] !== UPLOAD_ERR_OK) {
            return [null, 'Logo upload failed.'];
        }
        if ((int) $_FILES['logo']['size'] > 2 * 1024 * 1024) {
            return [null, 'Logo must be 2 MB or smaller.'];
        }
        $tmp = (string) $_FILES['logo']['tmp_name'];
        $info = @getimagesize($tmp);
        if ($info === false) {
            return [null, 'Uploaded logo is not a valid image.'];
        }
        $extension = match ((int) ($info[2] ?? 0)) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_GIF => 'gif',
            IMAGETYPE_WEBP => 'webp',
            default => '',
        };
        if ($extension === '') {
            return [null, 'Only JPG, PNG, GIF and WebP logos are allowed.'];
        }
        $directory = dirname(__DIR__, 2) . '/public/assets/uploads/shop';
        if (!is_dir($directory) && !mkdir($directory, 0755, true)) {
            return [null, 'Upload directory could not be created.'];
        }
        $filename = 'shop_logo_' . bin2hex(random_bytes(8)) . '.' . $extension;
        if (!move_uploaded_file($tmp, $directory . '/' . $filename)) {
            return [null, 'Logo could not be stored.'];
        }
        return ['uploads/shop/' . $filename, ''];
    }

    private function deleteUpload(string $path): void
    {
        $full = dirname(__DIR__, 2) . '/public/assets/' . ltrim($path, '/');
        if (is_file($full)) {
            @unlink($full);
        }
    }
}
