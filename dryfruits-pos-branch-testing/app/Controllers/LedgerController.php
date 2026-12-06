<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\Customer;
use App\Models\Ledger;
use App\Models\Supplier;
use App\Services\FinancialYearService;

final class LedgerController extends Controller
{
    public function customer(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'reports.view');
        $customerId = (int) $request->input('customer_id', 0);
        $service = new FinancialYearService();
        $financialYear = $this->selectedYear($pdo, $service, (int) $request->input('financial_year_id', 0));
        $from = trim((string) $request->input('from', ''));
        $to = trim((string) $request->input('to', ''));
        if ($from === '' && $to === '') {
            $from = (string) $financialYear['start_date'];
            $to = (string) $financialYear['end_date'];
        }
        $rows = Ledger::customerLedger($pdo, $customerId, $from, $to, (int) $financialYear['id']);
        $this->view('ledgers/customer', $this->pageData($pdo, 'Customer Ledger', 'customer-ledger', [
            'rows' => $rows, 'customers' => Customer::all($pdo),
            'customerId' => $customerId, 'from' => $from, 'to' => $to,
            'years' => $service->years($pdo), 'financialYearId' => (int) $financialYear['id'],
            'financialYear' => $financialYear,
        ]));
    }

    public function supplier(Request $request): void
    {
        $pdo = $this->db();
        $this->authorize($pdo, 'reports.view');
        $supplierId = (int) $request->input('supplier_id', 0);
        $service = new FinancialYearService();
        $financialYear = $this->selectedYear($pdo, $service, (int) $request->input('financial_year_id', 0));
        $from = trim((string) $request->input('from', ''));
        $to = trim((string) $request->input('to', ''));
        if ($from === '' && $to === '') {
            $from = (string) $financialYear['start_date'];
            $to = (string) $financialYear['end_date'];
        }
        $rows = Ledger::supplierLedger($pdo, $supplierId, $from, $to, (int) $financialYear['id']);
        $this->view('ledgers/supplier', $this->pageData($pdo, 'Supplier Ledger', 'supplier-ledger', [
            'rows' => $rows, 'suppliers' => Supplier::all($pdo),
            'supplierId' => $supplierId, 'from' => $from, 'to' => $to,
            'years' => $service->years($pdo), 'financialYearId' => (int) $financialYear['id'],
            'financialYear' => $financialYear,
        ]));
    }

    /** @return array<string,mixed> */
    private function selectedYear(\PDO $pdo, FinancialYearService $service, int $requested): array
    {
        if ($requested > 0) {
            $year = $service->find($pdo, $requested);
            if ($year !== []) {
                return $year;
            }
        }
        return $service->current($pdo);
    }
}
