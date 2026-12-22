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

    public static function pdfSignature(int $saleId, string $invoiceNo): string
    {
        $secret = (string) config('app', 'key');
        if ($secret === '') {
            $secret = 'dryfruits-pos-pdf-key';
        }
        return hash_hmac('sha256', 'sale-pdf:' . $saleId . ':' . $invoiceNo, $secret);
    }

    public function pdf(Request $request, array $params): void
    {
        $pdo = $this->db();
        $saleId = (int) ($params['id'] ?? 0);
        if ($saleId < 1) {
            http_response_code(404);
            echo 'Sale not found.';
            return;
        }

        $stmt = $pdo->prepare(
            'SELECT s.*,
                    COALESCE(NULLIF(s.customer_name, \'\'), c.name, \'Cash Sales\') AS customer_name,
                    COALESCE(NULLIF(s.customer_phone, \'\'), c.phone) AS customer_phone,
                    c.gstin AS customer_gstin
             FROM sales s
             LEFT JOIN customers c ON c.id = s.customer_id
             WHERE s.id = ? AND s.deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([$saleId]);
        $sale = $stmt->fetch();
        if (!$sale) {
            http_response_code(404);
            echo 'Sale not found.';
            return;
        }

        $sig = trim((string) $request->input('sig', ''));
        $expectedSig = self::pdfSignature($saleId, (string) ($sale['invoice_no'] ?? ''));
        $validSig = $sig !== '' && hash_equals($expectedSig, $sig);
        if (!$validSig) {
            $this->authorize($pdo, 'sales.print');
        }

        $items = Sale::items($pdo, $saleId);
        $payments = Sale::payments($pdo, $saleId);
        $shop = $pdo->query('SELECT * FROM shop_settings WHERE id = 1')->fetch() ?: [];
        $showGstin = settings_get($pdo, 'show_gstin_on_invoice', '1') === '1';
        $showLogo = settings_get($pdo, 'invoice_show_logo', '1') === '1';
        $logoHtml = '';
        $logoRel = trim((string) ($shop['logo_path'] ?? ''));
        if ($showLogo && $logoRel !== '') {
            $logoFull = dirname(__DIR__, 2) . '/public/assets/' . ltrim($logoRel, '/');
            if (is_file($logoFull)) {
                $finfo = new \finfo(FILEINFO_MIME_TYPE);
                $mime = (string) $finfo->file($logoFull);
                $rawBytes = @file_get_contents($logoFull);
                if ($rawBytes !== false && str_starts_with($mime, 'image/')) {
                    if ($mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
                        $im = @imagecreatefromwebp($logoFull);
                        if ($im !== false) {
                            ob_start();
                            imagepng($im);
                            $pngBytes = ob_get_clean();
                            imagedestroy($im);
                            if (is_string($pngBytes) && $pngBytes !== '') {
                                $rawBytes = $pngBytes;
                                $mime = 'image/png';
                            }
                        }
                    }
                    $dataUri = 'data:' . $mime . ';base64,' . base64_encode($rawBytes);
                    $logoHtml = '<div style="margin-bottom:6px;"><img src="' . $dataUri . '" alt="Logo" style="max-height:52px;max-width:140px;"></div>';
                }
            }
        }
        $terms = settings_get($pdo, 'invoice_terms', '');
        $note = settings_get($pdo, 'invoice_note', '');
        $nonGst = strtolower((string) ($sale['gst_mode'] ?? '')) === 'none';
        $customerName = !empty($sale['customer_name']) ? (string) $sale['customer_name'] : 'Cash Sales';
        $customerPhone = trim((string) ($sale['customer_phone'] ?? ''));
        $shopAddrParts = array_filter([
            trim((string) ($shop['address'] ?? '')),
            trim((string) ($shop['city'] ?? '')),
            trim((string) ($shop['state'] ?? '')),
            trim((string) ($shop['pincode'] ?? '')),
        ]);

        $itemRowsHtml = '';
        foreach ($items as $idx => $item) {
            $taxRate = (float) ($item['cgst_rate'] ?? 0) + (float) ($item['sgst_rate'] ?? 0) + (float) ($item['igst_rate'] ?? 0);
            $qty = rtrim(rtrim(number_format((float) $item['quantity'], 3, '.', ''), '0'), '.');
            $subParts = [];
            if (!empty($item['unit_name'])) {
                $subParts[] = e((string) $item['unit_name']);
            }
            if (!$nonGst && !empty($item['hsn_code'])) {
                $subParts[] = 'HSN ' . e((string) $item['hsn_code']);
            }
            if (!$nonGst && $taxRate > 0) {
                $subParts[] = 'GST ' . rtrim(rtrim(number_format($taxRate, 2, '.', ''), '0'), '.') . '%';
            }
            $subHtml = $subParts !== [] ? '<div class="sub">' . implode(' &middot; ', $subParts) . '</div>' : '';
            $itemRowsHtml .= '<tr>'
                . '<td class="c">' . ($idx + 1) . '</td>'
                . '<td><div class="item-name">' . e((string) $item['product_name']) . '</div>' . $subHtml . '</td>'
                . '<td class="r">' . e($qty) . '</td>'
                . '<td class="r">' . e(money((float) $item['unit_price'])) . '</td>'
                . '<td class="r"><strong>' . e(money((float) $item['total'])) . '</strong></td>'
                . '</tr>';
        }

        $totalsHtml = '<tr><td>Subtotal</td><td class="r">' . e(money((float) $sale['subtotal'])) . '</td></tr>';
        if ((float) ($sale['discount_amount'] ?? 0) > 0) {
            $totalsHtml .= '<tr><td>Discount</td><td class="r">- ' . e(money((float) $sale['discount_amount'])) . '</td></tr>';
        }
        if (!$nonGst && (float) ($sale['cgst_amount'] ?? 0) > 0) {
            $totalsHtml .= '<tr><td>CGST</td><td class="r">' . e(money((float) $sale['cgst_amount'])) . '</td></tr>';
        }
        if (!$nonGst && (float) ($sale['sgst_amount'] ?? 0) > 0) {
            $totalsHtml .= '<tr><td>SGST</td><td class="r">' . e(money((float) $sale['sgst_amount'])) . '</td></tr>';
        }
        if (!$nonGst && (float) ($sale['igst_amount'] ?? 0) > 0) {
            $totalsHtml .= '<tr><td>IGST</td><td class="r">' . e(money((float) $sale['igst_amount'])) . '</td></tr>';
        }
        if ((float) ($sale['round_off'] ?? 0) != 0.0) {
            $totalsHtml .= '<tr><td>Round Off</td><td class="r">' . e(money((float) $sale['round_off'])) . '</td></tr>';
        }
        $totalsHtml .= '<tr class="grand"><td>GRAND TOTAL</td><td class="r">' . e(money((float) $sale['total'])) . '</td></tr>';

        $paymentsHtml = '';
        if ($payments !== []) {
            $pRows = '';
            foreach ($payments as $p) {
                $pRows .= '<tr><td>' . e(ucfirst((string) $p['payment_method'])) . '</td><td class="r">' . e(money((float) $p['amount'])) . '</td></tr>';
            }
            $pRows .= '<tr><td><strong>Paid</strong></td><td class="r"><strong>' . e(money((float) $sale['paid_amount'])) . '</strong></td></tr>';
            if ((float) ($sale['balance'] ?? 0) > 0) {
                $pRows .= '<tr><td><strong>Balance</strong></td><td class="r"><strong>' . e(money((float) $sale['balance'])) . '</strong></td></tr>';
            }
            $paymentsHtml = '<div class="box"><div class="box-title">Payment Summary</div><table class="totals">' . $pRows . '</table></div>';
        }

        $footerNotes = array_filter([
            trim($note),
            trim($terms),
            trim((string) ($shop['invoice_footer'] ?? '')),
        ]);
        $notesHtml = $footerNotes !== []
            ? '<div class="notes">' . implode('<br>', array_map(static fn (string $n): string => e($n), $footerNotes)) . '</div>'
            : '';

        $html = '<!doctype html><html><head><meta charset="UTF-8"><style>'
            . 'body{font-family:DejaVu Sans,Arial,sans-serif;font-size:12px;color:#1f2937;margin:0;padding:18px;}'
            . '.head{text-align:center;border-bottom:2px solid #8a4b18;padding-bottom:10px;margin-bottom:14px;}'
            . '.shop{font-size:19px;font-weight:700;color:#4b260d;text-transform:uppercase;letter-spacing:0.5px;}'
            . '.meta-sub{font-size:11px;color:#4b5563;margin-top:3px;}'
            . '.info{width:100%;border-collapse:collapse;margin-bottom:14px;background:#faf8f5;border:1px solid #e5ddd5;}'
            . '.info td{padding:7px 10px;font-size:11.5px;vertical-align:top;}'
            . '.info .r{text-align:right;}'
            . 'table.items{width:100%;border-collapse:collapse;margin-bottom:14px;}'
            . 'table.items th{background:#4b260d;color:#fff;padding:7px 8px;font-size:11px;text-align:left;text-transform:uppercase;}'
            . 'table.items td{padding:7px 8px;border-bottom:1px solid #e5e7eb;vertical-align:top;}'
            . 'table.items .r,table.totals .r{text-align:right;white-space:nowrap;}'
            . 'table.items .c{text-align:center;width:28px;}'
            . '.item-name{font-weight:700;color:#111827;}'
            . '.sub{font-size:10px;color:#6b7280;margin-top:2px;}'
            . '.summary-grid{width:100%;border-collapse:collapse;}'
            . '.summary-grid td.col{width:50%;vertical-align:top;padding:0 6px 0 0;}'
            . '.summary-grid td.col:last-child{padding:0 0 0 6px;}'
            . '.box{border:1px solid #e5e7eb;border-radius:4px;padding:8px 10px;}'
            . '.box-title{font-size:10.5px;font-weight:700;text-transform:uppercase;color:#8a4b18;margin-bottom:5px;}'
            . 'table.totals{width:100%;border-collapse:collapse;font-size:11.5px;}'
            . 'table.totals td{padding:3px 0;}'
            . 'table.totals tr.grand td{border-top:1.5px solid #4b260d;padding-top:6px;margin-top:4px;font-size:13.5px;font-weight:700;color:#4b260d;}'
            . '.notes{margin-top:14px;padding-top:8px;border-top:1px dashed #d1d5db;font-size:10.5px;color:#4b5563;}'
            . '.thanks{text-align:center;margin-top:16px;font-size:12px;font-weight:700;color:#8a4b18;}'
            . '</style></head><body>'
            . '<div class="head">'
            . $logoHtml
            . '<div class="shop">' . e((string) ($shop['shop_name'] ?? 'Sri Raani Dry Fruits Traders')) . '</div>'
            . (!$nonGst && $showGstin && !empty($shop['gstin']) ? '<div class="meta-sub"><strong>GSTIN:</strong> ' . e((string) $shop['gstin']) . '</div>' : '')
            . ($nonGst ? '<div class="meta-sub">Non-GST Bill</div>' : '')
            . ($shopAddrParts !== [] ? '<div class="meta-sub">' . e(implode(', ', $shopAddrParts)) . '</div>' : '')
            . (!empty($shop['phone']) ? '<div class="meta-sub">Phone: ' . e((string) $shop['phone']) . '</div>' : '')
            . '</div>'
            . '<table class="info"><tr>'
            . '<td><strong>Customer:</strong> ' . e($customerName)
            . ($customerPhone !== '' ? '<br><strong>Phone:</strong> ' . e($customerPhone) : '')
            . (!$nonGst && !empty($sale['customer_gstin']) ? '<br><strong>GSTIN:</strong> ' . e((string) $sale['customer_gstin']) : '')
            . '</td>'
            . '<td class="r"><strong>Invoice:</strong> ' . e((string) $sale['invoice_no'])
            . '<br><strong>Date:</strong> ' . e(date('d/m/Y h:i A', strtotime((string) $sale['sale_date'])))
            . '<br><strong>Type:</strong> ' . e(ucfirst((string) $sale['sale_type']))
            . '</td></tr></table>'
            . '<table class="items"><thead><tr>'
            . '<th class="c">#</th><th>Item</th><th class="r">Qty</th><th class="r">Rate</th><th class="r">Amount</th>'
            . '</tr></thead><tbody>' . $itemRowsHtml . '</tbody></table>'
            . '<table class="summary-grid"><tr>'
            . '<td class="col">' . $paymentsHtml . '</td>'
            . '<td class="col"><div class="box"><div class="box-title">Bill Totals</div><table class="totals">' . $totalsHtml . '</table></div></td>'
            . '</tr></table>'
            . $notesHtml
            . '<div class="thanks">Thank you for shopping with us!</div>'
            . '</body></html>';

        $filename = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) $sale['invoice_no']) . '.pdf';
        $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false]);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A5', 'portrait');
        $dompdf->render();

        $disposition = (string) $request->input('download', '0') === '1' ? 'attachment' : 'inline';
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disposition . '; filename="' . $filename . '"');
        header('Cache-Control: private, max-age=300');
        echo $dompdf->output();
        exit;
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
