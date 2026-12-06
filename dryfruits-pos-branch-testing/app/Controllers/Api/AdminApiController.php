<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\BranchContext;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\User;
use App\Services\ProductPricingService;

final class AdminApiController extends ApiController
{
    public function overview(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiAuth();

        $locationId = BranchContext::isHub($pdo) ? null : BranchContext::locationId($pdo);

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'employees' => Auth::hasPermission($pdo, 'employees.view') ? Employee::all($pdo) : [],
                'users' => Auth::hasPermission($pdo, 'users.view') ? User::all($pdo, $locationId) : [],
                'branches' => Branch::overview($pdo, $locationId),
                'audit_logs' => Auth::hasPermission($pdo, 'audit.view')
                    ? array_slice(AuditLog::search($pdo, []), 0, 80)
                    : [],
            ],
        ]);
    }

    public function settings(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiAuth();

        $shop = $pdo->query('SELECT * FROM shop_settings WHERE id = 1')->fetch() ?: [];
        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'shop' => $shop,
                'gst_enabled' => settings_get($pdo, 'gst_enabled', '1') === '1',
                'gst_inclusive_pricing' => settings_get($pdo, 'gst_inclusive_pricing', '0') === '1',
                'shop_state_code' => settings_get($pdo, 'shop_state_code', 'KA'),
                'retail_hike_percent' => ProductPricingService::hikePercent($pdo),
                'sale_round_off' => settings_get($pdo, 'sale_round_off', '1') === '1',
                'default_sale_type' => settings_get($pdo, 'default_sale_type', 'retail'),
                'barcode' => [
                    'barcode_prefix' => settings_get($pdo, 'barcode_prefix', '890') ?: '890',
                    'barcode_symbology' => settings_get($pdo, 'barcode_symbology', 'C128') ?: 'C128',
                    'barcode_label_size' => settings_get($pdo, 'barcode_label_size', '50x25') ?: '50x25',
                    'barcode_label_copies' => settings_get($pdo, 'barcode_label_copies', '1') ?: '1',
                    'barcode_show_name' => settings_get($pdo, 'barcode_show_name', '1') === '1',
                    'barcode_show_price' => settings_get($pdo, 'barcode_show_price', '1') === '1',
                ],
                'can_edit' => Auth::hasPermission($pdo, 'settings.edit') && BranchContext::support($pdo) === null,
            ],
        ]);
    }

    public function saveSettings(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.edit');

        $body = $this->jsonBody();
        $shopName = trim((string) ($body['shop_name'] ?? ''));
        if ($shopName !== '') {
            $stmt = $pdo->prepare('UPDATE shop_settings SET shop_name=?, gstin=?, phone=?, email=?, address=? WHERE id=1');
            $stmt->execute([
                $shopName,
                strtoupper(trim((string) ($body['gstin'] ?? ''))),
                trim((string) ($body['phone'] ?? '')),
                trim((string) ($body['email'] ?? '')),
                trim((string) ($body['address'] ?? '')),
            ]);
        }

        $hike = round(max(0.0, min(1000.0, (float) ($body['retail_hike_percent'] ?? 25))), 2);
        settings_set($pdo, 'retail_hike_percent', (string) $hike);
        settings_set($pdo, 'gst_enabled', !empty($body['gst_enabled']) ? '1' : '0');
        settings_set($pdo, 'gst_inclusive_pricing', !empty($body['gst_inclusive_pricing']) ? '1' : '0');
        settings_set($pdo, 'sale_round_off', !empty($body['sale_round_off']) ? '1' : '0');
        settings_set($pdo, 'shop_state_code', strtoupper(trim((string) ($body['shop_state_code'] ?? 'KA'))));

        AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'shop_gst', 'Updated shop & GST settings (React)');
        $this->jsonResponse(['ok' => true, 'message' => 'Settings saved successfully.']);
    }

    public function saveBarcodeSettings(Request $request): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'settings.edit');

        $body = $this->jsonBody();
        $symbology = (string) ($body['barcode_symbology'] ?? 'C128');
        $labelSize = strtolower(trim((string) ($body['barcode_label_size'] ?? '50x25')));
        $prefix = trim((string) ($body['barcode_prefix'] ?? '890'));
        $copies = trim((string) ($body['barcode_label_copies'] ?? '1'));
        $showName = !empty($body['barcode_show_name']) ? '1' : '0';
        $showPrice = !empty($body['barcode_show_price']) ? '1' : '0';

        $errors = [];
        if (!in_array($symbology, ['C128', 'C39', 'EAN13', 'EAN8', 'UPCA'], true)) {
            $errors[] = 'Select a supported barcode symbology.';
        }
        if (!preg_match('/^\d{2,3}x\d{2,3}$/', $labelSize)) {
            $errors[] = 'Label size must use the format widthxheight in millimetres, for example 50x25.';
        }
        if (!preg_match('/^\d{3}$/', $prefix)) {
            $errors[] = 'Auto barcode prefix must be exactly three digits.';
        }
        if (!ctype_digit($copies) || (int) $copies < 1 || (int) $copies > 10) {
            $errors[] = 'Label copies must be a number between 1 and 10.';
        }
        if ($errors !== []) {
            $this->jsonResponse(['ok' => false, 'message' => $errors[0], 'errors' => $errors], 422);
        }

        settings_set($pdo, 'barcode_symbology', $symbology);
        settings_set($pdo, 'barcode_label_size', $labelSize);
        settings_set($pdo, 'barcode_prefix', $prefix);
        settings_set($pdo, 'barcode_label_copies', $copies);
        settings_set($pdo, 'barcode_show_name', $showName);
        settings_set($pdo, 'barcode_show_price', $showPrice);

        AuditLog::log($pdo, Auth::id(), 'update', 'settings', 'barcode', 'Updated barcode settings (React)');
        $this->jsonResponse(['ok' => true, 'message' => 'Barcode settings saved successfully.']);
    }
}
