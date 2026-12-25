import React from 'react';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { AuthProvider, useAuth } from '@/contexts/AuthContext';
import { AppLayout } from '@/components/AppLayout';
import { LoginPage } from '@/pages/LoginPage';
import { DashboardPage } from '@/pages/DashboardPage';
import { ProductsPage } from '@/pages/ProductsPage';
import { ProductFormPage } from '@/pages/ProductFormPage';
import { PosPage } from '@/pages/PosPage';
import { CustomersPage } from '@/pages/CustomersPage';
import { SuppliersPage } from '@/pages/SuppliersPage';
import { CustomerLedgerPage } from '@/pages/CustomerLedgerPage';
import { SupplierLedgerPage } from '@/pages/SupplierLedgerPage';
import { MasterDataPage } from '@/pages/MasterDataPage';
import { CategoriesPage } from '@/pages/CategoriesPage';
import { CategoryFormPage } from '@/pages/CategoryFormPage';
import { BrandsPage } from '@/pages/BrandsPage';
import { BrandFormPage } from '@/pages/BrandFormPage';
import { UnitsPage } from '@/pages/UnitsPage';
import { UnitFormPage } from '@/pages/UnitFormPage';
import { StockPage } from '@/pages/StockPage';
import { StockOpeningPage } from '@/pages/StockOpeningPage';
import { StockAdjustmentsPage } from '@/pages/StockAdjustmentsPage';
import { StockAdjustmentFormPage } from '@/pages/StockAdjustmentFormPage';
import { StockPackingPage } from '@/pages/StockPackingPage';
import { StockPackingFormPage } from '@/pages/StockPackingFormPage';
import { StockTransfersPage } from '@/pages/StockTransfersPage';
import { StockTransferFormPage } from '@/pages/StockTransferFormPage';
import { StockTransferViewPage } from '@/pages/StockTransferViewPage';
import { StockWastagePage } from '@/pages/StockWastagePage';
import { StockWastageFormPage } from '@/pages/StockWastageFormPage';
import { StockExpiryPage } from '@/pages/StockExpiryPage';
import { StockValuationPage } from '@/pages/StockValuationPage';
import { StockBatchFormPage } from '@/pages/StockBatchFormPage';
import { StockMovementFormPage } from '@/pages/StockMovementFormPage';
import { PurchasesPage } from '@/pages/PurchasesPage';
import { PurchaseCreatePage } from '@/pages/PurchaseCreatePage';
import { PurchaseOrdersPage } from '@/pages/PurchaseOrdersPage';
import { PurchaseOrderCreatePage } from '@/pages/PurchaseOrderCreatePage';
import { PurchaseReturnsPage } from '@/pages/PurchaseReturnsPage';
import { PurchaseReturnCreatePage } from '@/pages/PurchaseReturnCreatePage';
import { SupplierPaymentsPage } from '@/pages/SupplierPaymentsPage';
import { SupplierPaymentCreatePage } from '@/pages/SupplierPaymentCreatePage';
import { SalesHistoryPage } from '@/pages/SalesHistoryPage';
import { HoldBillsPage } from '@/pages/HoldBillsPage';
import { FinancePage } from '@/pages/FinancePage';
import { ExpensesPage } from '@/pages/ExpensesPage';
import { ExpenseCategoriesPage } from '@/pages/ExpenseCategoriesPage';
import { IncomePage } from '@/pages/IncomePage';
import { CashAccountsPage } from '@/pages/CashAccountsPage';
import { BankAccountsPage } from '@/pages/BankAccountsPage';
import { PaymentsPage } from '@/pages/PaymentsPage';
import { ReceiptsPage } from '@/pages/ReceiptsPage';
import { DayBookPage } from '@/pages/DayBookPage';
import { GeneralLedgerPage } from '@/pages/GeneralLedgerPage';
import { ProfitLossPage } from '@/pages/ProfitLossPage';
import { BalanceSheetPage } from '@/pages/BalanceSheetPage';
import { ReportsPage } from '@/pages/ReportsPage';
import { GstReturnsPage } from '@/pages/GstReturnsPage';
import { AdminPage } from '@/pages/AdminPage';
import { EmployeesPage } from '@/pages/EmployeesPage';
import { AttendancePage } from '@/pages/AttendancePage';
import { SalaryPage } from '@/pages/SalaryPage';
import { UsersPage } from '@/pages/UsersPage';
import { RolesPage } from '@/pages/RolesPage';
import { BranchOperationsPage } from '@/pages/BranchOperationsPage';
import { BranchTransfersPage } from '@/pages/BranchTransfersPage';
import { BranchLocationsPage } from '@/pages/BranchLocationsPage';
import { SettingsPage } from '@/pages/SettingsPage';
import { WhatsAppLogsPage } from '@/pages/WhatsAppLogsPage';
import { BackupRestorePage } from '@/pages/BackupRestorePage';
import { AuditLogsPage } from '@/pages/AuditLogsPage';
import { QuotationsPage } from '@/pages/QuotationsPage';
import { QuotationFormPage } from '@/pages/QuotationFormPage';
import { SalesReturnsPage } from '@/pages/SalesReturnsPage';
import { SalesReturnCreatePage } from '@/pages/SalesReturnCreatePage';
import { CreditNotesPage } from '@/pages/CreditNotesPage';
import { CreditNoteCreatePage } from '@/pages/CreditNoteCreatePage';
import { CustomerPaymentsPage } from '@/pages/CustomerPaymentsPage';
import { CustomerPaymentCreatePage } from '@/pages/CustomerPaymentCreatePage';
import { RewardClaimsPage } from '@/pages/RewardClaimsPage';
import { RewardClaimCreatePage } from '@/pages/RewardClaimCreatePage';
import { BarcodesPage } from '@/pages/BarcodesPage';
import { BarcodeCreatePage } from '@/pages/BarcodeCreatePage';
import { TransfersPage } from '@/pages/TransfersPage';
import { PurchaseExtrasPage } from '@/pages/PurchaseExtrasPage';
import { AccountingPage } from '@/pages/AccountingPage';
import { GstAndFyPage } from '@/pages/GstAndFyPage';
import { HrAndSystemPage } from '@/pages/HrAndSystemPage';

const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      refetchOnWindowFocus: false,
      retry: 1,
    },
  },
});

function ProtectedRoutes() {
  const { loading, authenticated } = useAuth();

  if (loading) {
    return (
      <div className="min-h-screen flex items-center justify-center bg-[#f4f6f9] dark:bg-gray-900">
        <div className="text-sm font-medium text-gray-500">Loading Dry Fruits POS...</div>
      </div>
    );
  }

  return (
    <Routes>
      <Route
        path="/login"
        element={authenticated ? <Navigate to="/dashboard" replace /> : <LoginPage />}
      />
      <Route element={authenticated ? <AppLayout /> : <Navigate to="/login" replace />}>
        <Route path="/dashboard" element={<DashboardPage dailyOnly={false} />} />
        <Route path="/dashboard/daily" element={<DashboardPage dailyOnly={true} />} />
        <Route path="/pos" element={<PosPage />} />
        <Route path="/sales/:id/edit" element={<PosPage />} />
        <Route path="/sales" element={<SalesHistoryPage initialTab="sales" lockedSaleType="" />} />
        <Route path="/sales/retail" element={<SalesHistoryPage initialTab="sales" lockedSaleType="retail" />} />
        <Route path="/sales/wholesale" element={<SalesHistoryPage initialTab="sales" lockedSaleType="wholesale" />} />
        <Route path="/hold-bills" element={<HoldBillsPage />} />
        <Route path="/quotations" element={<QuotationsPage />} />
        <Route path="/quotations/create" element={<QuotationFormPage />} />
        <Route path="/quotations/:id/edit" element={<QuotationFormPage />} />
        <Route path="/sales-returns" element={<SalesReturnsPage />} />
        <Route path="/sales-returns/create" element={<SalesReturnCreatePage />} />
        <Route path="/credit-notes" element={<CreditNotesPage />} />
        <Route path="/credit-notes/create" element={<CreditNoteCreatePage />} />
        <Route path="/customer-payments" element={<CustomerPaymentsPage />} />
        <Route path="/customer-payments/create" element={<CustomerPaymentCreatePage />} />
        <Route path="/reward-claims" element={<RewardClaimsPage />} />
        <Route path="/reward-claims/create" element={<RewardClaimCreatePage />} />
        <Route path="/products" element={<ProductsPage />} />
        <Route path="/products/create" element={<ProductFormPage />} />
        <Route path="/products/:id/edit" element={<ProductFormPage />} />
        <Route path="/categories" element={<CategoriesPage />} />
        <Route path="/categories/create" element={<CategoryFormPage />} />
        <Route path="/categories/:id/edit" element={<CategoryFormPage />} />
        <Route path="/brands" element={<BrandsPage />} />
        <Route path="/brands/create" element={<BrandFormPage />} />
        <Route path="/brands/:id/edit" element={<BrandFormPage />} />
        <Route path="/units" element={<UnitsPage />} />
        <Route path="/units/create" element={<UnitFormPage />} />
        <Route path="/units/:id/edit" element={<UnitFormPage />} />
        <Route path="/master-data" element={<MasterDataPage initialTab="categories" />} />
        <Route path="/barcodes" element={<BarcodesPage />} />
        <Route path="/barcodes/create" element={<BarcodeCreatePage />} />
        <Route path="/stock" element={<StockPage initialTab="summary" />} />
        <Route path="/stock/batches" element={<StockPage initialTab="batches" />} />
        <Route path="/stock/batches/:id/edit" element={<StockBatchFormPage />} />
        <Route path="/stock/movements" element={<StockPage initialTab="movements" />} />
        <Route path="/stock/movements/:id/edit" element={<StockMovementFormPage />} />
        <Route path="/stock/low-stock" element={<StockPage initialTab="low" />} />
        <Route path="/stock/expiry" element={<StockExpiryPage />} />
        <Route path="/stock/valuation" element={<StockValuationPage />} />
        <Route path="/stock/wastage" element={<StockWastagePage />} />
        <Route path="/stock/wastage/create" element={<StockWastageFormPage />} />
        <Route path="/stock/wastage/:id/edit" element={<StockWastageFormPage />} />
        <Route path="/stock/opening" element={<StockOpeningPage />} />
        <Route path="/stock/adjustments" element={<StockAdjustmentsPage />} />
        <Route path="/stock/adjustments/create" element={<StockAdjustmentFormPage />} />
        <Route path="/stock/adjustments/:id/edit" element={<StockAdjustmentFormPage />} />
        <Route path="/stock/packing" element={<StockPackingPage />} />
        <Route path="/stock/packing/create" element={<StockPackingFormPage />} />
        <Route path="/stock/packing/:id/edit" element={<StockPackingFormPage />} />
        <Route path="/stock/transfers" element={<StockTransfersPage />} />
        <Route path="/stock/transfers/create" element={<StockTransferFormPage />} />
        <Route path="/stock/transfers/:id" element={<StockTransferViewPage />} />
        <Route path="/stock/transfers/:id/edit" element={<StockTransferFormPage />} />
        <Route path="/transfers" element={<TransfersPage />} />
        <Route path="/purchases" element={<PurchasesPage initialView="list" />} />
        <Route path="/purchases/new" element={<PurchaseCreatePage />} />
        <Route path="/purchases/create" element={<PurchaseCreatePage />} />
        <Route path="/purchases/import" element={<PurchaseCreatePage importFocus={true} />} />
        <Route path="/purchases/:id/edit" element={<PurchaseCreatePage />} />
        <Route path="/purchase-orders" element={<PurchaseOrdersPage />} />
        <Route path="/purchase-order" element={<PurchaseOrdersPage />} />
        <Route path="/purchase-orders/create" element={<PurchaseOrderCreatePage />} />
        <Route path="/purchase-returns" element={<PurchaseReturnsPage />} />
        <Route path="/purchase-returns/create" element={<PurchaseReturnCreatePage />} />
        <Route path="/supplier-payments" element={<SupplierPaymentsPage />} />
        <Route path="/supplier-payments/create" element={<SupplierPaymentCreatePage />} />
        <Route path="/purchase-extras" element={<PurchaseExtrasPage />} />
        <Route path="/customers" element={<CustomersPage />} />
        <Route path="/suppliers" element={<SuppliersPage />} />
        <Route path="/customer-ledger" element={<CustomerLedgerPage />} />
        <Route path="/supplier-ledger" element={<SupplierLedgerPage />} />
        <Route path="/finance" element={<FinancePage />} />
        <Route path="/accounting" element={<AccountingPage />} />
        <Route path="/expenses" element={<ExpensesPage />} />
        <Route path="/expense-categories" element={<ExpenseCategoriesPage />} />
        <Route path="/income" element={<IncomePage />} />
        <Route path="/cash-accounts" element={<CashAccountsPage />} />
        <Route path="/bank-accounts" element={<BankAccountsPage />} />
        <Route path="/payments" element={<PaymentsPage />} />
        <Route path="/receipts" element={<ReceiptsPage />} />
        <Route path="/day-book" element={<DayBookPage />} />
        <Route path="/general-ledger" element={<GeneralLedgerPage />} />
        <Route path="/profit-loss" element={<ProfitLossPage />} />
        <Route path="/balance-sheet" element={<BalanceSheetPage />} />
        <Route path="/reports" element={<ReportsPage reportType="sales" />} />
        <Route path="/report-sales" element={<ReportsPage reportType="sales" />} />
        <Route path="/report-purchase" element={<ReportsPage reportType="purchases" />} />
        <Route path="/report-retail" element={<ReportsPage reportType="retail" />} />
        <Route path="/report-wholesale" element={<ReportsPage reportType="wholesale" />} />
        <Route path="/report-products" element={<ReportsPage reportType="products" />} />
        <Route path="/report-profit" element={<ReportsPage reportType="profit" />} />
        <Route path="/report-bill-profit" element={<ReportsPage reportType="bill-profit" />} />
        <Route path="/report-inventory" element={<ReportsPage reportType="inventory" />} />
        <Route path="/report-gst" element={<ReportsPage reportType="gst" />} />
        <Route path="/report-expense" element={<ReportsPage reportType="expenses" />} />
        <Route path="/report-customer-outstanding" element={<ReportsPage reportType="customer_outstanding" />} />
        <Route path="/report-supplier-outstanding" element={<ReportsPage reportType="supplier_outstanding" />} />
        <Route path="/report-cash-flow" element={<ReportsPage reportType="cash_flow" />} />
        <Route path="/gst-returns" element={<GstReturnsPage />} />
        <Route path="/financial-year" element={<GstAndFyPage initialTab="fy" />} />
        <Route path="/employees" element={<EmployeesPage />} />
        <Route path="/attendance" element={<AttendancePage />} />
        <Route path="/salary" element={<SalaryPage />} />
        <Route path="/users" element={<UsersPage />} />
        <Route path="/roles" element={<RolesPage />} />
        <Route path="/admin" element={<AdminPage initialTab="users" />} />
        <Route path="/branches" element={<BranchOperationsPage />} />
        <Route path="/branches/transfers" element={<BranchTransfersPage />} />
        <Route path="/branches/locations" element={<BranchLocationsPage />} />
        <Route path="/branches/:id" element={<BranchOperationsPage />} />
        <Route path="/hr-system" element={<HrAndSystemPage />} />
        <Route path="/settings" element={<SettingsPage initialTab="shop" />} />
        <Route path="/settings/shop" element={<SettingsPage initialTab="shop" />} />
        <Route path="/settings/financial-year" element={<SettingsPage initialTab="financial-year" />} />
        <Route path="/settings/email" element={<SettingsPage initialTab="email" />} />
        <Route path="/settings/invoice" element={<SettingsPage initialTab="invoice" />} />
        <Route path="/settings/gst" element={<SettingsPage initialTab="gst" />} />
        <Route path="/settings/barcode" element={<SettingsPage initialTab="barcode" />} />
        <Route path="/settings/best-before" element={<SettingsPage initialTab="best-before" />} />
        <Route path="/settings/rewards" element={<SettingsPage initialTab="rewards" />} />
        <Route path="/settings/printer" element={<SettingsPage initialTab="printer" />} />
        <Route path="/settings/payment-methods" element={<SettingsPage initialTab="payment-methods" />} />
        <Route path="/settings/ai" element={<SettingsPage initialTab="ai" />} />
        <Route path="/whatsapp/settings" element={<SettingsPage initialTab="whatsapp" />} />
        <Route path="/whatsapp/logs" element={<WhatsAppLogsPage />} />
        <Route path="/backup" element={<BackupRestorePage />} />
        <Route path="/audit-logs" element={<AuditLogsPage />} />
      </Route>
      <Route
        path="*"
        element={<Navigate to={authenticated ? '/dashboard' : '/login'} replace />}
      />
    </Routes>
  );
}

class ErrorBoundary extends React.Component<
  { children: React.ReactNode },
  { hasError: boolean; message: string }
> {
  constructor(props: { children: React.ReactNode }) {
    super(props);
    this.state = { hasError: false, message: '' };
  }
  static getDerivedStateFromError(error: Error) {
    return { hasError: true, message: error?.message || 'Unexpected rendering error.' };
  }
  render() {
    if (this.state.hasError) {
      return (
        <div className="min-h-screen flex items-center justify-center p-6 bg-[#f4f6f9] dark:bg-gray-900">
          <div className="max-w-md w-full bg-white dark:bg-gray-800 rounded-2xl p-6 border border-red-200 dark:border-red-800 shadow-lg space-y-3">
            <h2 className="text-base font-bold text-red-700 dark:text-red-400">Something went wrong</h2>
            <p className="text-xs text-gray-600 dark:text-gray-300 font-mono break-all">{this.state.message}</p>
            <button
              onClick={() => window.location.reload()}
              className="px-4 py-2 rounded-lg bg-[#8a4b18] text-white text-xs font-semibold cursor-pointer"
            >
              Reload App
            </button>
          </div>
        </div>
      );
    }
    return this.props.children;
  }
}

export function App() {
  const basename = import.meta.env.BASE_URL.replace(/\/$/, '') || '/';
  return (
    <ErrorBoundary>
      <QueryClientProvider client={queryClient}>
        <AuthProvider>
          <BrowserRouter basename={basename}>
            <ProtectedRoutes />
          </BrowserRouter>
        </AuthProvider>
      </QueryClientProvider>
    </ErrorBoundary>
  );
}
