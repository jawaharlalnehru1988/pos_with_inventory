<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Reward;
use App\Models\Sale;
use App\Models\User;
use Throwable;

final class SaleController extends Controller
{
    public function index(Request $request): void
    {
        $this->renderSalesList($request, '', 'Sale Invoices', 'sales-history');
    }

    public function retail(Request $request): void
    {
        $this->renderSalesList($request, 'retail', 'Sale Invoices', 'retail-sales');
    }

    public function wholesale(Request $request): void
    {
        $this->renderSalesList($request, 'wholesale', 'Sale Invoices', 'wholesale-sales');
    }

    public function holdBills(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'hold_bills.view');
        $this->view('sales/hold_bills', $this->pageData($pdo, 'Hold Bills', 'hold-bills', [
            'rows' => Sale::heldBills($pdo),
        ]));
    }

    public function show(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'sales.view');
        $saleId = (int) ($params['id'] ?? 0);
        $sale = Sale::find($pdo, $saleId);
        if (!$sale) {
            flash('Sale not found.', 'error');
            $this->redirect('sales');
        }

        $shop = $pdo->query('SELECT * FROM shop_settings WHERE id = 1')->fetch() ?: [];
        $this->view('sales/show', $this->pageData($pdo, 'Sale ' . $sale['invoice_no'], 'sales-history', [
            'sale' => $sale,
            'items' => Sale::items($pdo, $saleId),
            'payments' => Sale::payments($pdo, $saleId),
            'shop' => $shop,
            'canPrint' => Auth::hasPermission($pdo, 'sales.print'),
            'canWhatsappSend' => Auth::hasPermission($pdo, 'whatsapp.send'),
            'canEdit' => Auth::hasPermission($pdo, 'sales.edit') && $sale['status'] === 'completed',
            'canCancel' => Auth::hasPermission($pdo, 'sales.cancel') && $sale['status'] === 'completed',
            'canDelete' => Auth::hasPermission($pdo, 'sales.cancel')
                && in_array($sale['status'], ['completed', 'cancelled'], true),
        ]));
    }

    public function edit(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'sales.edit');
        $saleId = (int) ($params['id'] ?? 0);
        $sale = Sale::find($pdo, $saleId);
        if (!$sale || $sale['status'] !== 'completed') {
            flash('Only completed sales can be edited.', 'error');
            $this->redirect($saleId > 0 ? 'sales/' . $saleId : 'sales');
        }
        $returnStmt = $pdo->prepare("SELECT COUNT(*) FROM sales_returns WHERE sale_id = ? AND status <> 'cancelled'");
        $returnStmt->execute([$saleId]);
        if ((int) $returnStmt->fetchColumn() > 0) {
            flash('A sale with returns cannot be edited.', 'error');
            $this->redirect('sales/' . $saleId);
        }
        $pos = new PosController();
        $pos->renderForm($pdo, $pos->existingSaleValues($pdo, $sale, true), [], 'Edit Sale');
    }

    public function update(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'sales.edit');
        $saleId = (int) ($params['id'] ?? 0);
        $sale = Sale::find($pdo, $saleId);
        if (!$sale || $sale['status'] !== 'completed') {
            flash('Only completed sales can be edited.', 'error');
            $this->redirect('sales/' . $saleId);
        }

        $pos = new PosController();
        [$values, $errors] = $pos->postedValues($request, $pdo, true);
        $values['edit_sale_id'] = $saleId;
        $values['invoice_no'] = (string) $sale['invoice_no'];
        $values['payment_total'] = round(array_sum(array_column($values['payments'], 'amount')), 2);
        $allowCredit = Auth::hasPermission($pdo, 'sales.credit');

        if ($errors === []) {
            try {
                $customer = \App\Models\Customer::resolveForPos(
                    $pdo,
                    $values['customer_name'],
                    $values['customer_phone'],
                    $values['sale_type'],
                    Auth::id(),
                    $values['customer_id']
                );
                $values['customer_id'] = $customer['id'];
                $values['customer_name'] = $customer['name'];
                $values['customer_phone'] = $customer['phone'];
                $values['customer_state_code'] = $customer['state_code'];

                Sale::createFromPos($pdo, $values, Auth::id(), $allowCredit);
                AuditLog::log($pdo, Auth::id(), 'update', 'sales', (string) $saleId, 'Sale bill updated');
                flash('Sale bill updated successfully. Stock and payments were adjusted.');
                $this->redirect('sales/' . $saleId);
            } catch (Throwable $exception) {
                $errors[] = 'Sale bill could not be updated: ' . $exception->getMessage();
            }
        }

        $pos->renderForm($pdo, $values, $errors, 'Edit Sale');
    }

    public function print(Request $request, array $params): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'sales.print');
        $saleId = (int) ($params['id'] ?? 0);
        $sale = Sale::find($pdo, $saleId);
        if (!$sale) {
            http_response_code(404);
            echo 'Sale not found.';
            return;
        }

        $shop = $pdo->query('SELECT * FROM shop_settings WHERE id = 1')->fetch() ?: [];
        $printData = [
            'sale' => $sale,
            'items' => Sale::items($pdo, $saleId),
            'payments' => Sale::payments($pdo, $saleId),
            'shop' => $shop,
            'showGstin' => settings_get($pdo, 'show_gstin_on_invoice', '1') === '1',
            'invoice_show_logo' => settings_get($pdo, 'invoice_show_logo', '1') === '1',
            'terms' => settings_get($pdo, 'invoice_terms', ''),
            'note' => settings_get($pdo, 'invoice_note', ''),
            'format' => settings_get($pdo, 'invoice_print_format', 'thermal'),
            'copies' => max(1, min(3, (int) settings_get($pdo, 'invoice_print_copies', '1'))),
            'invoice_right_margin_mm' => settings_get($pdo, 'invoice_right_margin_mm', '5'),
            'canWhatsappSend' => Auth::hasPermission($pdo, 'whatsapp.send'),
        ];
        $this->view('sales/print', $printData, 'print');
    }

    public function cancel(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'sales.cancel');
        $saleId = (int) ($params['id'] ?? 0);
        $reason = trim((string) $request->input('reason', ''));
        if ($reason === '') {
            flash('Enter a reason for cancelling this sale.', 'error');
            $this->redirect('sales/' . $saleId);
        }

        try {
            Sale::cancel($pdo, $saleId, $reason, Auth::id());
            AuditLog::log($pdo, Auth::id(), 'cancel', 'sales', (string) $saleId, 'Cancelled sale: ' . $reason);
            flash('Sale cancelled. Stock and payments were reversed.');
        } catch (Throwable $exception) {
            flash('Sale could not be cancelled: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('sales');
    }

    public function delete(Request $request, array $params): void
    {
        csrf_check();
        $pdo = $this->db();
        $this->authorize($pdo, 'sales.cancel');
        $saleId = (int) ($params['id'] ?? 0);
        $reason = trim((string) $request->input('reason', ''));
        if ($reason === '') {
            flash('Enter a reason for deleting this sale bill.', 'error');
            $this->redirect('sales/' . $saleId);
        }

        try {
            Sale::softDelete($pdo, $saleId, $reason, Auth::id());
            AuditLog::log(
                $pdo,
                Auth::id(),
                'delete',
                'sales',
                (string) $saleId,
                'Sale bill deleted: ' . $reason
            );
            flash('Sale bill deleted and hidden from normal screens.');
        } catch (Throwable $exception) {
            flash('Sale bill could not be deleted: ' . $exception->getMessage(), 'error');
        }
        $this->redirect('sales');
    }

    private function renderSalesList(
        Request $request,
        string $fixedSaleType,
        string $title,
        string $activeMenu
    ): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'sales.view');
        $filters = $this->salesFilters($request, $fixedSaleType);

        $listArgs = [
            $pdo,
            $filters['sale_type'],
            $filters['status'],
            $filters['payment_status'],
            $filters['from'],
            $filters['to'],
            $filters['user_id'],
        ];
        $shop = $pdo->query('SELECT shop_name FROM shop_settings WHERE id = 1')->fetch() ?: [];

        $this->view('sales/index', $this->pageData($pdo, $title, $activeMenu, [
            'rows' => Sale::all(...$listArgs),
            'summary' => Sale::summary(...$listArgs),
            'redeemedValue' => Reward::redeemedValue(
                $pdo,
                $filters['from'],
                $filters['to'],
                $filters['user_id']
            ),
            'users' => User::all($pdo),
            'shopName' => (string) ($shop['shop_name'] ?? 'Dry Fruits POS'),
            'filters' => $filters,
            'saleType' => $filters['sale_type'],
            'status' => $filters['status'],
            'paymentStatus' => $filters['payment_status'],
            'canCreate' => Auth::hasPermission($pdo, 'sales.create')
                || Auth::hasPermission($pdo, 'pos.create'),
            'canPrint' => Auth::hasPermission($pdo, 'sales.print'),
            'canWhatsappSend' => Auth::hasPermission($pdo, 'whatsapp.send'),
            'canDelete' => Auth::hasPermission($pdo, 'sales.cancel'),
            'canEdit' => Auth::hasPermission($pdo, 'sales.edit'),
        ]));
    }

    /** @return array<string,mixed> */
    private function salesFilters(Request $request, string $fixedSaleType): array
    {
        $saleType = $fixedSaleType !== ''
            ? $fixedSaleType
            : trim((string) $request->input('sale_type', ''));
        if (!in_array($saleType, ['', 'retail', 'wholesale'], true)) {
            $saleType = '';
        }

        $status = trim((string) $request->input('status', 'completed'));
        if (!in_array($status, ['completed', 'cancelled', 'held', ''], true)) {
            $status = 'completed';
        }

        $paymentStatus = $this->paymentFilter($request);
        $userId = (int) $request->input('user_id', 0);
        if ($userId < 1) {
            $userId = 0;
        }

        $from = $this->validDate((string) $request->input('from', ''));
        $to = $this->validDate((string) $request->input('to', ''));
        $period = trim((string) $request->input('period', ''));
        if (!in_array($period, ['custom', 'today', 'last7', 'month', 'all'], true)) {
            $period = '';
        }
        if ($period === '') {
            $explicit = $paymentStatus !== ''
                || array_key_exists('status', $_GET)
                || array_key_exists('from', $_GET)
                || array_key_exists('to', $_GET)
                || array_key_exists('user_id', $_GET);
            $period = $explicit ? 'all' : 'month';
        }

        if ($period === 'today') {
            $from = $to = date('Y-m-d');
        } elseif ($period === 'last7') {
            $from = date('Y-m-d', strtotime('-6 days'));
            $to = date('Y-m-d');
        } elseif ($period === 'month') {
            $from = date('Y-m-01');
            $to = date('Y-m-d');
        } elseif ($period === 'all' || ($period === 'custom' && $from === '' && $to === '')) {
            $from = $to = '';
        }

        return [
            'sale_type' => $saleType,
            'status' => $status,
            'payment_status' => $paymentStatus,
            'user_id' => $userId,
            'period' => $period,
            'from' => $from,
            'to' => $to,
        ];
    }

    private function validDate(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        $parts = explode('-', $value);
        if (count($parts) !== 3 || !checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
            return '';
        }
        return $value;
    }

    private function paymentFilter(Request $request): string
    {
        $paymentStatus = trim((string) $request->input('payment_status', ''));
        return in_array($paymentStatus, ['credit', 'paid', 'partial', 'unpaid'], true) ? $paymentStatus : '';
    }
}
