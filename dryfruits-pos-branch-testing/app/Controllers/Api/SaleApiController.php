<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Core\BranchContext;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Reward;
use App\Models\Sale;
use App\Models\User;
use App\Services\WhatsAppCloudService;
use Throwable;

final class SaleApiController extends ApiController
{
    public function index(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'sales.view');

        $saleType = (string) $request->input('sale_type', '');
        $status = (string) $request->input('status', 'completed');
        if (!in_array($status, ['completed', 'cancelled', 'held', ''], true)) {
            $status = 'completed';
        }
        $paymentStatus = (string) $request->input('payment_status', '');
        $from = (string) $request->input('from', '');
        $to = (string) $request->input('to', '');
        $userId = max(0, (int) $request->input('user_id', 0));

        $shop = $pdo->query('SELECT shop_name FROM shop_settings WHERE id = 1')->fetch() ?: [];
        $locationId = BranchContext::isHub($pdo) ? null : BranchContext::locationId($pdo);
        $users = array_map(
            static fn (array $u): array => ['id' => (int) $u['id'], 'name' => (string) $u['name']],
            User::all($pdo, $locationId)
        );

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'sales' => Sale::all($pdo, $saleType, $status, $paymentStatus, $from, $to, $userId),
                'summary' => Sale::summary($pdo, $saleType, $status, $paymentStatus, $from, $to, $userId),
                'redeemed_value' => Reward::redeemedValue($pdo, $from, $to),
                'held' => Sale::heldBills($pdo),
                'users' => $users,
                'shop_name' => (string) ($shop['shop_name'] ?? 'Sri Raani Dry Fruits Traders'),
                'permissions' => [
                    'create' => Auth::hasPermission($pdo, 'pos.create'),
                    'edit' => Auth::hasPermission($pdo, 'sales.edit'),
                    'delete' => Auth::hasPermission($pdo, 'sales.cancel'),
                    'print' => Auth::hasPermission($pdo, 'sales.print'),
                    'whatsapp' => Auth::hasPermission($pdo, 'whatsapp.send'),
                ],
            ],
        ]);
    }

    public function held(Request $request): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'hold_bills.view');
        $this->jsonResponse([
            'ok' => true,
            'data' => ['held' => Sale::heldBills($pdo)],
        ]);
    }

    public function show(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'sales.view');

        $id = (int) ($params['id'] ?? 0);
        $sale = Sale::find($pdo, $id);
        if (!$sale) {
            $this->jsonResponse(['ok' => false, 'message' => 'Sale not found.'], 404);
        }

        $this->jsonResponse([
            'ok' => true,
            'data' => [
                'sale' => $sale,
                'items' => Sale::items($pdo, $id),
                'payments' => Sale::payments($pdo, $id),
            ],
        ]);
    }

    public function discardHold(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'pos.create');

        $id = (int) ($params['id'] ?? 0);
        $sale = Sale::find($pdo, $id);
        if (!$sale || ($sale['status'] ?? '') !== 'held') {
            $this->jsonResponse(['ok' => false, 'message' => 'Held bill not found.'], 404);
        }
        Sale::deleteHeld($pdo, $id, Auth::id());
        AuditLog::log($pdo, Auth::id(), 'delete', 'sales', (string) $id, 'Held bill discarded (React)');
        $this->jsonResponse(['ok' => true, 'message' => 'Held bill discarded.']);
    }

    public function deleteSale(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'sales.cancel');

        $id = (int) ($params['id'] ?? 0);
        $body = $this->jsonBody();
        $reason = trim((string) ($body['reason'] ?? 'Deleted from sales list'));
        try {
            Sale::softDelete($pdo, $id, $reason, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'soft_delete', 'sales', (string) $id, $reason);
            $this->jsonResponse(['ok' => true, 'message' => 'Sale bill deleted.']);
        } catch (Throwable $e) {
            $this->jsonResponse(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function sendWhatsapp(Request $request, array $params): void
    {
        $this->verifyApiCsrf();
        $pdo = $this->db();
        $this->requireApiPermission($pdo, 'whatsapp.send');

        $id = (int) ($params['id'] ?? 0);
        $sale = Sale::find($pdo, $id);
        if (!$sale) {
            $this->jsonResponse(['ok' => false, 'message' => 'Sale bill not found.'], 404);
        }

        $shop = $pdo->query('SELECT shop_name, phone FROM shop_settings WHERE id = 1')->fetch() ?: [];
        $shopName = (string) ($shop['shop_name'] ?? 'Sri Raani Dry Fruits Traders');
        $shopPhone = trim((string) ($shop['phone'] ?? ''));
        $items = Sale::items($pdo, $id);
        $date = !empty($sale['sale_date']) ? date('d M Y, h:i A', strtotime((string) $sale['sale_date'])) : date('d M Y');
        $customerName = (string) ($sale['customer_name'] ?? '') !== '' ? (string) $sale['customer_name'] : 'Cash Sales';
        $customerPhone = trim((string) ($sale['customer_phone'] ?? ''));

        $invoiceNo = (string) ($sale['invoice_no'] ?? ('INV-' . $id));
        $sig = \App\Controllers\SaleController::pdfSignature($id, $invoiceNo);
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $host = (string) ($_SERVER['HTTP_HOST'] ?? 'pos.asknehru.com');
        $pdfUrl = ($isHttps ? 'https' : 'http') . '://' . $host . '/sales/' . $id . '/pdf?sig=' . $sig;
        $pdfDownloadUrl = $pdfUrl . '&download=1';

        $lines = [
            '*' . $shopName . '*',
        ];
        if ($shopPhone !== '') {
            $lines[] = 'Contact: ' . $shopPhone;
        }
        $lines[] = 'Invoice: ' . $invoiceNo;
        $lines[] = 'Date: ' . $date;
        $lines[] = 'Customer: ' . $customerName . ($customerPhone !== '' ? ' (' . $customerPhone . ')' : '');
        $lines[] = '*Total:* Rs ' . number_format((float) ($sale['total'] ?? 0), 2) . ' | Paid: Rs ' . number_format((float) ($sale['paid_amount'] ?? 0), 2);
        $balance = (float) ($sale['balance'] ?? 0);
        if ($balance > 0) {
            $lines[] = 'Balance: Rs ' . number_format($balance, 2);
        }
        $lines[] = '';
        $lines[] = 'View / Download PDF Bill:';
        $lines[] = $pdfUrl;
        $lines[] = '';
        $lines[] = 'Thank you for shopping with us!';

        $digits = preg_replace('/\D+/', '', $customerPhone) ?? '';
        if (strlen($digits) === 10) {
            $digits = '91' . $digits;
        }
        $waUrl = ($digits !== '' ? 'https://wa.me/' . $digits : 'https://wa.me/') . '?text=' . rawurlencode(implode("\n", $lines));

        $service = new WhatsAppCloudService($pdo);
        if ($service->isConfigured()) {
            $result = $service->sendSaleDocument($id, $pdfUrl, Auth::id());
            if (!empty($result['ok'])) {
                $this->jsonResponse([
                    'ok' => true,
                    'mode' => 'cloud',
                    'wa_url' => $waUrl,
                    'pdf_url' => $pdfUrl,
                    'pdf_download_url' => $pdfDownloadUrl,
                    'customer_phone' => $customerPhone,
                    'message' => (string) ($result['message'] ?? 'PDF invoice sent via WhatsApp Cloud API.'),
                ]);
            }
        }

        AuditLog::log($pdo, Auth::id(), 'whatsapp_share', 'sales', (string) $id, 'Opened WhatsApp PDF share for invoice ' . $invoiceNo . ($customerPhone !== '' ? ' to ' . $customerPhone : ''));

        $this->jsonResponse([
            'ok' => true,
            'mode' => 'web',
            'wa_url' => $waUrl,
            'pdf_url' => $pdfUrl,
            'pdf_download_url' => $pdfDownloadUrl,
            'customer_phone' => $customerPhone,
            'message' => $customerPhone !== ''
                ? 'Opening WhatsApp with PDF bill link for ' . $customerPhone . '...'
                : 'No customer phone on bill — opening WhatsApp with PDF bill link...',
        ]);
    }
}
