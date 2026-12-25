import React, { useEffect, useRef, useState } from 'react';
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom';
import {
  AlertTriangle,
  Bell,
  ChevronDown,
  Clock,
  LogOut,
  Menu,
  Moon,
  Search,
  Sprout,
  Sun,
  X,
} from 'lucide-react';
import { useAuth } from '@/contexts/AuthContext';

interface NavItem {
  label: string;
  to: string;
  external?: boolean;
}

const LEGACY_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

interface NavGroup {
  title: string;
  items: NavItem[];
}

const NAV_GROUPS: NavGroup[] = [
  {
    title: 'DASHBOARD',
    items: [
      { label: 'Business Overview', to: '/dashboard' },
      { label: 'Daily Summary', to: '/dashboard/daily' },
    ],
  },
  {
    title: 'SALES',
    items: [
      { label: 'POS New Sale', to: '/pos' },
      { label: 'Retail Sales', to: '/sales/retail' },
      { label: 'Wholesale Sales', to: '/sales/wholesale' },
      { label: 'Sales History', to: '/sales' },
      { label: 'Quotations', to: '/quotations' },
      { label: 'Sales Returns', to: '/sales-returns' },
      { label: 'Credit Notes', to: '/credit-notes' },
      { label: 'Hold Bills', to: '/hold-bills' },
      { label: 'Customer Payments', to: '/customer-payments' },
      { label: 'Reward Claims', to: '/reward-claims' },
    ],
  },
  {
    title: 'PURCHASE',
    items: [
      { label: 'New Purchase', to: '/purchases/new' },
      { label: 'Import Supplier Bill', to: '/purchases/import' },
      { label: 'Purchase History', to: '/purchases' },
      { label: 'Purchase Orders', to: '/purchase-orders' },
      { label: 'Purchase Returns', to: '/purchase-returns' },
      { label: 'Supplier Payments', to: '/supplier-payments' },
    ],
  },
  {
    title: 'INVENTORY',
    items: [
      { label: 'Products', to: '/products' },
      { label: 'Categories', to: '/categories' },
      { label: 'Brands', to: '/brands' },
      { label: 'Units', to: '/units' },
      { label: 'Barcode Management', to: '/barcodes' },
      { label: 'Stock Summary', to: '/stock' },
      { label: 'Opening Stock', to: '/stock/opening' },
      { label: 'Stock Adjustment', to: '/stock/adjustments' },
      { label: 'Stock Packing', to: '/stock/packing' },
      { label: 'Stock Wastage', to: '/stock/wastage' },
      { label: 'Stock Transfer', to: '/stock/transfers' },
      { label: 'Batch Management', to: '/stock/batches' },
      { label: 'Expiry Management', to: '/stock/expiry' },
      { label: 'Low Stock Alerts', to: '/stock/low-stock' },
      { label: 'Stock Valuation', to: '/stock/valuation' },
      { label: 'Stock Movements', to: '/stock/movements' },
    ],
  },
  {
    title: 'PARTIES',
    items: [
      { label: 'Customers', to: '/customers' },
      { label: 'Suppliers', to: '/suppliers' },
      { label: 'Customer Ledger', to: '/customer-ledger' },
      { label: 'Supplier Ledger', to: '/supplier-ledger' },
    ],
  },
  {
    title: 'EXPENSES & ACCOUNTS',
    items: [
      { label: 'Expenses', to: '/expenses' },
      { label: 'Expense Categories', to: '/expense-categories' },
      { label: 'Income', to: '/income' },
      { label: 'Cash Accounts', to: '/cash-accounts' },
      { label: 'Bank Accounts', to: '/bank-accounts' },
      { label: 'Payments', to: '/payments' },
      { label: 'Receipts', to: '/receipts' },
      { label: 'Day Book', to: '/day-book' },
      { label: 'General Ledger', to: '/general-ledger' },
      { label: 'Profit and Loss', to: '/profit-loss' },
      { label: 'Balance Sheet', to: '/balance-sheet' },
    ],
  },
  {
    title: 'REPORTS',
    items: [
      { label: 'Sales Reports', to: '/report-sales' },
      { label: 'Purchase Reports', to: '/report-purchase' },
      { label: 'Retail Sales Reports', to: '/report-retail' },
      { label: 'Wholesale Sales Reports', to: '/report-wholesale' },
      { label: 'Product-wise Reports', to: '/report-products' },
      { label: 'Profit Reports', to: '/report-profit' },
      { label: 'Bill-wise Profit and Loss', to: '/report-bill-profit' },
      { label: 'Inventory Reports', to: '/report-inventory' },
      { label: 'GST Reports', to: '/report-gst' },
      { label: 'GST Returns', to: '/gst-returns' },
      { label: 'Expense Reports', to: '/report-expense' },
      { label: 'Customer Outstanding', to: '/report-customer-outstanding' },
      { label: 'Supplier Outstanding', to: '/report-supplier-outstanding' },
      { label: 'Cash Flow', to: '/report-cash-flow' },
    ],
  },
  {
    title: 'STAFF',
    items: [
      { label: 'Employees', to: '/employees' },
      { label: 'Attendance', to: '/attendance' },
      { label: 'Salary', to: '/salary' },
      { label: 'User Management', to: '/users' },
      { label: 'Roles and Permissions', to: '/roles' },
    ],
  },
  {
    title: 'BRANCHES',
    items: [
      { label: 'Branch Operations', to: '/branches' },
      { label: 'Branch Stock Transfers', to: '/branches/transfers' },
      { label: 'Branch Locations', to: '/branches/locations' },
    ],
  },
  {
    title: 'SETTINGS',
    items: [
      { label: 'Shop Profile', to: '/settings/shop' },
      { label: 'Financial Year', to: '/settings/financial-year' },
      { label: 'Email Settings', to: '/settings/email' },
      { label: 'Invoice Settings', to: '/settings/invoice' },
      { label: 'GST Settings', to: '/settings/gst' },
      { label: 'Barcode Settings', to: '/settings/barcode' },
      { label: 'Best Before Alerts', to: '/settings/best-before' },
      { label: 'Reward Points', to: '/settings/rewards' },
      { label: 'Printer Settings', to: '/settings/printer' },
      { label: 'Payment Methods', to: '/settings/payment-methods' },
      { label: 'AI Bill Reader', to: '/settings/ai' },
      { label: 'WhatsApp Cloud API', to: '/whatsapp/settings' },
      { label: 'WhatsApp Delivery Logs', to: '/whatsapp/logs' },
      { label: 'Backup and Restore', to: '/backup' },
      { label: 'Audit Logs', to: '/audit-logs' },
    ],
  },
];

const ROUTE_META: Array<{ prefix: string; section: string; title: string }> = [
  { prefix: '/dashboard/daily', section: 'DASHBOARD', title: 'Daily Summary' },
  { prefix: '/dashboard', section: 'DASHBOARD', title: 'Business Overview' },
  { prefix: '/pos', section: 'SALES', title: 'New Sale' },
  { prefix: '/sales/retail', section: 'SALES', title: 'Sale Invoices' },
  { prefix: '/sales/wholesale', section: 'SALES', title: 'Sale Invoices' },
  { prefix: '/sales-returns/create', section: 'SALES', title: 'New Sales Return' },
  { prefix: '/sales-returns', section: 'SALES', title: 'Sales Returns' },
  { prefix: '/sales', section: 'SALES', title: 'Sale Invoices' },
  { prefix: '/hold-bills', section: 'SALES', title: 'Hold Bills' },
  { prefix: '/quotations/create', section: 'SALES', title: 'New Quotation' },
  { prefix: '/quotations', section: 'SALES', title: 'Quotations' },
  { prefix: '/credit-notes/create', section: 'SALES', title: 'New Credit Note' },
  { prefix: '/credit-notes', section: 'SALES', title: 'Credit Notes' },
  { prefix: '/customer-payments/create', section: 'SALES', title: 'Record Customer Payment' },
  { prefix: '/customer-payments', section: 'SALES', title: 'Customer Payments' },
  { prefix: '/reward-claims/create', section: 'SALES', title: 'New Reward Claim' },
  { prefix: '/reward-claims', section: 'SALES', title: 'Reward Claims' },
  { prefix: '/purchases/new', section: 'PURCHASE', title: 'New Purchase' },
  { prefix: '/purchases/create', section: 'PURCHASE', title: 'New Purchase' },
  { prefix: '/purchases/import', section: 'PURCHASE', title: 'Import Supplier Bill' },
  { prefix: '/purchases', section: 'PURCHASE', title: 'Purchase History' },
  { prefix: '/purchase-orders/create', section: 'PURCHASE', title: 'New Purchase Order' },
  { prefix: '/purchase-orders', section: 'PURCHASE', title: 'Purchase Orders' },
  { prefix: '/purchase-order', section: 'PURCHASE', title: 'Purchase Orders' },
  { prefix: '/purchase-returns/create', section: 'PURCHASE', title: 'New Purchase Return' },
  { prefix: '/purchase-returns', section: 'PURCHASE', title: 'Purchase Returns' },
  { prefix: '/supplier-payments/create', section: 'PURCHASE', title: 'Record Supplier Payment' },
  { prefix: '/supplier-payments', section: 'PURCHASE', title: 'Supplier Payments' },
  { prefix: '/purchase-extras', section: 'PURCHASE', title: 'POs, Returns & Payments' },
  { prefix: '/products/create', section: 'INVENTORY', title: 'New Product' },
  { prefix: '/products', section: 'INVENTORY', title: 'Products' },
  { prefix: '/categories/create', section: 'INVENTORY', title: 'New Category' },
  { prefix: '/categories', section: 'INVENTORY', title: 'Categories' },
  { prefix: '/brands/create', section: 'INVENTORY', title: 'New Brand' },
  { prefix: '/brands', section: 'INVENTORY', title: 'Brands' },
  { prefix: '/units/create', section: 'INVENTORY', title: 'New Unit' },
  { prefix: '/units', section: 'INVENTORY', title: 'Units' },
  { prefix: '/master-data', section: 'INVENTORY', title: 'Categories, Brands & Units' },
  { prefix: '/barcodes/create', section: 'INVENTORY', title: 'Assign Barcode' },
  { prefix: '/barcodes', section: 'INVENTORY', title: 'Barcode Management' },
  { prefix: '/stock/opening', section: 'INVENTORY', title: 'Opening Stock' },
  { prefix: '/stock/adjustments/create', section: 'INVENTORY', title: 'New Stock Adjustment' },
  { prefix: '/stock/adjustments', section: 'INVENTORY', title: 'Stock Adjustments' },
  { prefix: '/stock/packing/create', section: 'INVENTORY', title: 'New Packing' },
  { prefix: '/stock/packing', section: 'INVENTORY', title: 'Stock Packing' },
  { prefix: '/stock/transfers/create', section: 'INVENTORY', title: 'New Stock Transfer' },
  { prefix: '/stock/transfers', section: 'INVENTORY', title: 'Stock Transfers' },
  { prefix: '/stock/wastage/create', section: 'INVENTORY', title: 'Record Wastage' },
  { prefix: '/stock/wastage', section: 'INVENTORY', title: 'Stock Wastage' },
  { prefix: '/stock/batches', section: 'INVENTORY', title: 'Batch Management' },
  { prefix: '/stock/expiry', section: 'INVENTORY', title: 'Expiry Management' },
  { prefix: '/stock/low-stock', section: 'INVENTORY', title: 'Low Stock Alerts' },
  { prefix: '/stock/valuation', section: 'INVENTORY', title: 'Stock Valuation' },
  { prefix: '/stock/movements', section: 'INVENTORY', title: 'Stock Movements' },
  { prefix: '/stock', section: 'INVENTORY', title: 'Stock Summary' },
  { prefix: '/transfers', section: 'INVENTORY', title: 'Stock & Branch Transfers' },
  { prefix: '/customers', section: 'PARTIES', title: 'Customers' },
  { prefix: '/suppliers', section: 'PARTIES', title: 'Suppliers' },
  { prefix: '/customer-ledger', section: 'PARTIES', title: 'Customer Ledger' },
  { prefix: '/supplier-ledger', section: 'PARTIES', title: 'Supplier Ledger' },
  { prefix: '/expenses', section: 'EXPENSES & ACCOUNTS', title: 'Expenses' },
  { prefix: '/expense-categories', section: 'EXPENSES & ACCOUNTS', title: 'Expense Categories' },
  { prefix: '/income', section: 'EXPENSES & ACCOUNTS', title: 'Income' },
  { prefix: '/cash-accounts', section: 'EXPENSES & ACCOUNTS', title: 'Cash Accounts' },
  { prefix: '/bank-accounts', section: 'EXPENSES & ACCOUNTS', title: 'Bank Accounts' },
  { prefix: '/payments', section: 'EXPENSES & ACCOUNTS', title: 'Payments' },
  { prefix: '/receipts', section: 'EXPENSES & ACCOUNTS', title: 'Receipts' },
  { prefix: '/day-book', section: 'EXPENSES & ACCOUNTS', title: 'Day Book' },
  { prefix: '/general-ledger', section: 'EXPENSES & ACCOUNTS', title: 'General Ledger' },
  { prefix: '/profit-loss', section: 'EXPENSES & ACCOUNTS', title: 'Profit and Loss' },
  { prefix: '/balance-sheet', section: 'EXPENSES & ACCOUNTS', title: 'Balance Sheet' },
  { prefix: '/finance', section: 'EXPENSES & ACCOUNTS', title: 'Expenses & Income' },
  { prefix: '/accounting', section: 'EXPENSES & ACCOUNTS', title: 'Accounting & Ledgers' },
  { prefix: '/report-sales', section: 'REPORTS', title: 'Sales Reports' },
  { prefix: '/report-purchase', section: 'REPORTS', title: 'Purchase Reports' },
  { prefix: '/report-retail', section: 'REPORTS', title: 'Retail Sales Reports' },
  { prefix: '/report-wholesale', section: 'REPORTS', title: 'Wholesale Sales Reports' },
  { prefix: '/report-products', section: 'REPORTS', title: 'Product-wise Reports' },
  { prefix: '/report-profit', section: 'REPORTS', title: 'Profit Reports' },
  { prefix: '/report-bill-profit', section: 'REPORTS', title: 'Bill-wise Profit and Loss' },
  { prefix: '/report-inventory', section: 'REPORTS', title: 'Inventory Reports' },
  { prefix: '/report-gst', section: 'REPORTS', title: 'GST Reports' },
  { prefix: '/report-expense', section: 'REPORTS', title: 'Expense Reports' },
  { prefix: '/report-customer-outstanding', section: 'REPORTS', title: 'Customer Outstanding' },
  { prefix: '/report-supplier-outstanding', section: 'REPORTS', title: 'Supplier Outstanding' },
  { prefix: '/report-cash-flow', section: 'REPORTS', title: 'Cash Flow' },
  { prefix: '/reports', section: 'REPORTS', title: 'Sales Reports' },
  { prefix: '/gst-returns', section: 'REPORTS', title: 'GST Returns' },
  { prefix: '/financial-year', section: 'SETTINGS', title: 'Financial Year' },
  { prefix: '/employees', section: 'STAFF', title: 'Employees' },
  { prefix: '/attendance', section: 'STAFF', title: 'Attendance' },
  { prefix: '/salary', section: 'STAFF', title: 'Salary' },
  { prefix: '/users', section: 'STAFF', title: 'User Management' },
  { prefix: '/roles', section: 'STAFF', title: 'Roles and Permissions' },
  { prefix: '/admin', section: 'STAFF', title: 'Users, Employees & Audit Logs' },
  { prefix: '/branches/transfers', section: 'BRANCHES', title: 'Branch Stock Transfers' },
  { prefix: '/branches/locations', section: 'BRANCHES', title: 'Branch Locations' },
  { prefix: '/branches', section: 'BRANCHES', title: 'Branch Operations' },
  { prefix: '/hr-system', section: 'STAFF', title: 'Roles, HR, WhatsApp & Backups' },
  { prefix: '/settings/shop', section: 'SETTINGS', title: 'Shop Profile' },
  { prefix: '/settings/financial-year', section: 'SETTINGS', title: 'Financial Year' },
  { prefix: '/settings/email', section: 'SETTINGS', title: 'Email Settings' },
  { prefix: '/settings/invoice', section: 'SETTINGS', title: 'Invoice Settings' },
  { prefix: '/settings/gst', section: 'SETTINGS', title: 'GST Settings' },
  { prefix: '/settings/barcode', section: 'SETTINGS', title: 'Barcode Settings' },
  { prefix: '/settings/best-before', section: 'SETTINGS', title: 'Best Before Alerts' },
  { prefix: '/settings/rewards', section: 'SETTINGS', title: 'Reward Points' },
  { prefix: '/settings/printer', section: 'SETTINGS', title: 'Printer Settings' },
  { prefix: '/settings/payment-methods', section: 'SETTINGS', title: 'Payment Methods' },
  { prefix: '/settings/ai', section: 'SETTINGS', title: 'AI Bill Reader' },
  { prefix: '/whatsapp/settings', section: 'SETTINGS', title: 'WhatsApp Cloud API' },
  { prefix: '/whatsapp/logs', section: 'SETTINGS', title: 'WhatsApp Delivery Logs' },
  { prefix: '/backup', section: 'SETTINGS', title: 'Backup and Restore' },
  { prefix: '/audit-logs', section: 'SETTINGS', title: 'Audit Logs' },
  { prefix: '/settings', section: 'SETTINGS', title: 'Shop Profile' },
];

export function AppLayout() {
  const { user, shop, alerts, theme, toggleTheme, logout } = useAuth();
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [notifOpen, setNotifOpen] = useState(false);
  const [userMenuOpen, setUserMenuOpen] = useState(false);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [search, setSearch] = useState('');
  const [logoBroken, setLogoBroken] = useState(false);
  const navRef = useRef<HTMLDivElement>(null);

  useEffect(() => {
    setLogoBroken(false);
  }, [shop?.logo_path]);

  const rawLogoPath = (shop?.logo_path ?? '').trim().replace(/^\/+/, '');
  const shopLogoUrl = rawLogoPath
    ? /^https?:\/\//i.test(rawLogoPath)
      ? rawLogoPath
      : rawLogoPath.startsWith('assets/')
      ? `${LEGACY_ORIGIN}/${rawLogoPath}`
      : `${LEGACY_ORIGIN}/assets/${rawLogoPath}`
    : '';
  const headerRef = useRef<HTMLElement>(null);
  const location = useLocation();
  const navigate = useNavigate();

  // Close menus on route change
  useEffect(() => {
    setOpenMenu(null);
    setNotifOpen(false);
    setUserMenuOpen(false);
    setMobileOpen(false);
    setSearch('');
  }, [location.pathname]);

  // Close dropdowns on outside click or Escape
  useEffect(() => {
    const onClick = (e: MouseEvent) => {
      const target = e.target as Node;
      if (navRef.current && !navRef.current.contains(target)) {
        setOpenMenu(null);
      }
      if (headerRef.current && !headerRef.current.contains(target)) {
        setNotifOpen(false);
        setUserMenuOpen(false);
      }
    };
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        setOpenMenu(null);
        setNotifOpen(false);
        setUserMenuOpen(false);
      }
    };
    document.addEventListener('mousedown', onClick);
    document.addEventListener('keydown', onKey);
    return () => {
      document.removeEventListener('mousedown', onClick);
      document.removeEventListener('keydown', onKey);
    };
  }, []);

  const meta =
    ROUTE_META.find((m) => location.pathname.startsWith(m.prefix)) ?? {
      section: 'DASHBOARD',
      title: 'Dry Fruits POS',
    };

  useEffect(() => {
    const shopName = shop?.shop_name || 'Sri Raani Dry Fruits Traders';
    document.title = `${meta.title} - ${shopName}`;
  }, [meta.title, shop?.shop_name]);

  const searchMatches = search.trim()
    ? NAV_GROUPS.flatMap((g) =>
        g.items
          .filter((it) => it.label.toLowerCase().includes(search.trim().toLowerCase()))
          .map((it) => ({ ...it, group: g.title }))
      )
    : [];

  const totalAlerts = (alerts?.total ?? 0) + (alerts?.credit_sales ?? 0);
  const userInitial = (user?.name || 'U').trim().charAt(0).toUpperCase();

  return (
    <div className="min-h-screen flex flex-col bg-[#f4f6f9] dark:bg-gray-900 text-gray-800 dark:text-gray-100">
      {/* Top Brown Navbar (1:1 with original HTML app-topmenu) */}
      <nav
        ref={navRef}
        aria-label="Main navigation"
        className="sticky top-0 z-40 sidebar-gradient text-[#f8fafc] shadow-md"
      >
        <div className="px-3.5 min-h-[58px] py-1.5 flex items-center gap-2">
          {/* Brand */}
          <Link to="/dashboard" className="flex items-center gap-2 shrink-0">
            {shopLogoUrl && !logoBroken ? (
              <span className="w-8 h-8 rounded-[9px] bg-white p-0.5 flex items-center justify-center shadow overflow-hidden">
                <img
                  src={shopLogoUrl}
                  alt={shop?.shop_name || 'Shop logo'}
                  onError={() => setLogoBroken(true)}
                  className="w-full h-full object-contain"
                />
              </span>
            ) : (
              <span className="w-8 h-8 rounded-[9px] brand-mark-gradient text-[#3b1f0a] flex items-center justify-center shadow">
                <Sprout className="w-4 h-4" />
              </span>
            )}
            <span className="leading-tight">
              <strong className="block text-[12px] font-bold text-white whitespace-nowrap leading-[1.15]">
                {shop?.shop_name || 'Sri Raani Dry Fruits Traders'}
              </strong>
              <small className="block text-[8.5px] uppercase tracking-[0.3px] text-[#d6b895] whitespace-nowrap">
                Local Business System
              </small>
            </span>
          </Link>

          {/* Search menu */}
          <div className="relative hidden sm:block w-[135px] xl:w-[148px] shrink-0">
            <Search className="w-3 h-3 text-[#d6a970] absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
            <input
              type="search"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Search menu..."
              className="w-full h-8 pl-7 pr-2 text-[11.5px] rounded-lg bg-white/10 border border-white/20 text-white placeholder:text-white/60 focus:outline-none focus:bg-white/15 focus:border-[#c47a2c]"
            />
            {search.trim() !== '' && (
              <div className="absolute left-0 top-full mt-1.5 w-64 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-100 rounded-xl shadow-xl border border-[#e6e8ee] dark:border-gray-700 py-1.5 z-50 max-h-80 overflow-y-auto">
                {searchMatches.length === 0 ? (
                  <div className="px-3 py-2 text-xs text-gray-400">No menu items found.</div>
                ) : (
                  searchMatches.map((m, idx) => (
                    <button
                      key={`${m.to}-${idx}`}
                      type="button"
                      onClick={() => {
                        if (m.external) {
                          window.location.href = m.to;
                        } else {
                          navigate(m.to);
                        }
                      }}
                      className="w-full text-left px-3 py-2 hover:bg-[#fff3e0] hover:text-[#693813] dark:hover:bg-gray-700 dark:hover:text-white flex items-center justify-between gap-2 text-xs cursor-pointer"
                    >
                      <span className="font-medium">{m.label}</span>
                      <span className="text-[10px] text-gray-400">{m.group}</span>
                    </button>
                  ))
                )}
              </div>
            )}
          </div>

          {/* Horizontal Top Dropdown Menus */}
          <ul className="hidden lg:flex items-center gap-[1px] ml-auto flex-nowrap">
            {NAV_GROUPS.map((group, idx) => {
              const isActiveGroup = meta.section === group.title;
              const isOpen = openMenu === group.title;
              const alignRight = idx >= NAV_GROUPS.length - 3;

              return (
                <li key={group.title} className="relative shrink-0">
                  <button
                    type="button"
                    onClick={() => setOpenMenu(isOpen ? null : group.title)}
                    className={`inline-flex items-center gap-0.5 px-[7px] py-[6px] rounded-[8px] text-[11px] font-semibold tracking-[0.2px] uppercase whitespace-nowrap transition-colors cursor-pointer ${
                      isActiveGroup || isOpen
                        ? 'bg-[#c47a2c]/35 text-white'
                        : 'text-[#f1e8df] hover:bg-[#c47a2c]/30 hover:text-white'
                    }`}
                  >
                    <span>{group.title}</span>
                    <ChevronDown className="w-2.5 h-2.5 opacity-80" />
                  </button>

                  {isOpen && (
                    <div
                      className={`absolute top-full mt-1.5 min-w-[215px] max-h-[75vh] overflow-y-auto bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-100 rounded-[10px] shadow-xl border border-[#e6e8ee] dark:border-gray-700 p-1.5 z-50 ${
                        alignRight ? 'right-0' : 'left-0'
                      }`}
                    >
                      {group.items.map((item) =>
                        item.external ? (
                          <a
                            key={`${group.title}-${item.label}`}
                            href={item.to}
                            className="block px-2.5 py-1.5 rounded-[7px] text-[12.5px] transition-colors text-gray-700 dark:text-gray-200 hover:bg-[#fff3e0] hover:text-[#693813] dark:hover:bg-gray-700 dark:hover:text-white"
                          >
                            {item.label}
                          </a>
                        ) : (
                          <NavLink
                            key={`${group.title}-${item.label}`}
                            to={item.to}
                            end={item.to === '/dashboard' || item.to === '/purchases' || item.to === '/stock'}
                            className={({ isActive }) =>
                              `block px-2.5 py-1.5 rounded-[7px] text-[12.5px] transition-colors ${
                                isActive
                                  ? 'bg-[#8a4b18] text-white font-semibold'
                                  : 'text-gray-700 dark:text-gray-200 hover:bg-[#fff3e0] hover:text-[#693813] dark:hover:bg-gray-700 dark:hover:text-white'
                              }`
                            }
                          >
                            {item.label}
                          </NavLink>
                        )
                      )}
                    </div>
                  )}
                </li>
              );
            })}
          </ul>

          {/* Mobile Menu Button */}
          <button
            type="button"
            onClick={() => setMobileOpen((v) => !v)}
            className="lg:hidden ml-auto p-2 rounded-lg text-white hover:bg-white/10"
            aria-label="Toggle navigation"
          >
            {mobileOpen ? <X className="w-5 h-5" /> : <Menu className="w-5 h-5" />}
          </button>
        </div>

        {/* Mobile Drawer */}
        {mobileOpen && (
          <div className="lg:hidden border-t border-white/10 px-4 py-3 space-y-3 max-h-[75vh] overflow-y-auto">
            {NAV_GROUPS.map((group) => (
              <div key={group.title}>
                <div className="text-[10px] font-bold tracking-wider uppercase text-[#e8c9a4] mb-1">
                  {group.title}
                </div>
                <div className="grid grid-cols-2 gap-1">
                  {group.items.map((item) =>
                    item.external ? (
                      <a
                        key={item.label}
                        href={item.to}
                        className="px-2.5 py-1.5 rounded-lg text-xs text-[#f1e8df] hover:bg-white/10"
                      >
                        {item.label}
                      </a>
                    ) : (
                      <NavLink
                        key={item.label}
                        to={item.to}
                        className="px-2.5 py-1.5 rounded-lg text-xs text-[#f1e8df] hover:bg-white/10"
                      >
                        {item.label}
                      </NavLink>
                    )
                  )}
                </div>
              </div>
            ))}
          </div>
        )}
      </nav>

      {/* Secondary White Breadcrumb & Utility Bar (1:1 with app-header) */}
      <header
        ref={headerRef}
        className="h-12 bg-white dark:bg-gray-800 border-b border-[#e6e8ee] dark:border-gray-700 px-4 lg:px-6 flex items-center justify-between gap-4"
      >
        <nav aria-label="breadcrumb" className="text-xs sm:text-sm flex items-center gap-2 min-w-0">
          <span className="font-semibold text-gray-500 dark:text-gray-400 uppercase tracking-wide text-[11px]">
            {meta.section}
          </span>
          <span className="text-gray-300 dark:text-gray-600">/</span>
          <span className="font-semibold text-gray-800 dark:text-gray-100 truncate">
            {meta.title}
          </span>
        </nav>

        <div className="flex items-center gap-2">
          {/* Notifications Bell Dropdown */}
          <div className="relative">
            <button
              type="button"
              onClick={() => {
                setNotifOpen((v) => !v);
                setUserMenuOpen(false);
              }}
              className="relative w-8 h-8 rounded-lg border border-[#e6e8ee] dark:border-gray-600 flex items-center justify-center hover:bg-gray-50 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 cursor-pointer"
              aria-label="Notifications"
            >
              <Bell className="w-4 h-4" />
              {totalAlerts > 0 && (
                <span
                  className={`absolute -top-1.5 -right-1.5 min-w-[18px] h-[18px] px-1 rounded-full text-[10px] font-bold flex items-center justify-center ${
                    (alerts?.credit_sales ?? 0) > 0
                      ? 'bg-amber-400 text-gray-900'
                      : 'bg-red-600 text-white'
                  }`}
                >
                  {totalAlerts}
                </span>
              )}
            </button>

            {notifOpen && (
              <div className="absolute right-0 top-full mt-1.5 w-72 bg-white dark:bg-gray-800 rounded-xl shadow-xl border border-[#e6e8ee] dark:border-gray-700 py-2 z-50 text-xs">
                <div className="px-3.5 py-1.5 font-bold text-gray-500 dark:text-gray-400 uppercase text-[10px]">
                  Notifications
                </div>
                <Link
                  to="/stock"
                  className="flex items-center gap-2 px-3.5 py-2 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 dark:hover:text-white"
                >
                  <AlertTriangle className="w-4 h-4 text-amber-500 shrink-0" />
                  <span>
                    <strong className="text-red-600 dark:text-red-400">{alerts?.low_stock ?? 0}</strong> product(s) at or
                    below minimum stock
                  </span>
                </Link>
                {(alerts?.credit_sales ?? 0) > 0 && (
                  <Link
                    to="/sales"
                    className="flex items-center gap-2 px-3.5 py-2 text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 dark:hover:text-white"
                  >
                    <Clock className="w-4 h-4 text-orange-500 shrink-0" />
                    <span>
                      <strong className="text-orange-600 dark:text-orange-400">{alerts?.credit_sales}</strong> pay-later
                      bill(s) awaiting payment
                    </span>
                  </Link>
                )}
              </div>
            )}
          </div>

          {/* Theme Toggle */}
          <button
            type="button"
            onClick={toggleTheme}
            className="w-8 h-8 rounded-lg border border-[#e6e8ee] dark:border-gray-600 flex items-center justify-center hover:bg-gray-50 dark:hover:bg-gray-700 text-gray-600 dark:text-gray-300 cursor-pointer"
            aria-label="Toggle theme"
          >
            {theme === 'dark' ? <Sun className="w-4 h-4" /> : <Moon className="w-4 h-4" />}
          </button>

          {/* User Avatar Dropdown */}
          <div className="relative">
            <button
              type="button"
              onClick={() => {
                setUserMenuOpen((v) => !v);
                setNotifOpen(false);
              }}
              className="inline-flex items-center gap-2 pl-1 pr-2.5 py-1 rounded-full border border-[#e6e8ee] dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
            >
              <span className="w-6 h-6 rounded-full bg-[#f3e5d8] text-[#8a4b18] font-bold text-xs flex items-center justify-center">
                {userInitial}
              </span>
              <span className="hidden md:inline text-xs font-semibold text-gray-700 dark:text-gray-200">
                {user?.name || 'User'}
              </span>
            </button>

            {userMenuOpen && (
              <div className="absolute right-0 top-full mt-1.5 w-52 bg-white dark:bg-gray-800 rounded-xl shadow-xl border border-[#e6e8ee] dark:border-gray-700 py-1.5 z-50 text-xs">
                <div className="px-3.5 py-2 border-b border-[#e6e8ee] dark:border-gray-700">
                  <div className="font-bold text-gray-900 dark:text-white">{user?.name}</div>
                  <div className="text-gray-500 dark:text-gray-400">
                    Role: {user?.role_name}
                    {user?.location_name ? ` · ${user.location_name}` : ''}
                  </div>
                </div>
                <Link
                  to="/settings"
                  className="block px-3.5 py-2 hover:bg-gray-50 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-200 dark:hover:text-white"
                >
                  Shop & GST Settings
                </Link>
                <button
                  type="button"
                  onClick={() => void logout()}
                  className="w-full text-left px-3.5 py-2 hover:bg-red-50 dark:hover:bg-red-900/30 text-red-600 dark:text-red-400 font-semibold flex items-center gap-2 cursor-pointer"
                >
                  <LogOut className="w-3.5 h-3.5" /> Logout
                </button>
              </div>
            )}
          </div>
        </div>
      </header>

      {/* Main Page Content */}
      <main className="flex-1 p-4 lg:p-6 max-w-[1600px] w-full mx-auto">
        <Outlet />
      </main>

      {/* Footer (1:1 with resources/views/partials/footer.php) */}
      <footer className="px-4 lg:px-6 py-3 border-t border-[#e6e8ee] dark:border-gray-700 bg-white dark:bg-gray-800 text-xs text-gray-500 dark:text-gray-400 flex items-center justify-between">
        <span>{shop?.shop_name || 'Sri Raani Dry Fruits Traders'}</span>
        <span>Local LAN installation &nbsp;|&nbsp; {new Date().getFullYear()}</span>
      </footer>
    </div>
  );
}
