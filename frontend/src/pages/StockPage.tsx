import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import {
  AlertTriangle,
  ArrowDown,
  ArrowLeft,
  ArrowLeftRight,
  ArrowRight,
  ArrowUp,
  ArrowUpDown,
  Boxes,
  CheckCircle2,
  Clock,
  Eye,
  Pen,
  SlidersHorizontal,
  Trash2,
  X,
} from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { StockTabs } from '@/components/StockTabs';

type StockTab = 'summary' | 'batches' | 'movements' | 'low';
type SortDir = 'asc' | 'desc';

interface PackedPackage {
  unit_symbol?: string | null;
  unit_name?: string | null;
  package_count?: number;
}

interface StockSummaryRow {
  id: number;
  name: string;
  sku?: string | null;
  unit_symbol?: string | null;
  unit_name?: string | null;
  bulk_qty?: number;
  packed_qty?: number;
  packed_packages?: PackedPackage[];
  stock_qty: number;
  min_stock: number;
  active_batches: number;
  batch_count: number;
  location_count: number;
  stock_value: number;
  nearest_expiry?: string | null;
}

interface LowStockRow {
  id: number;
  name: string;
  sku?: string | null;
  category_name?: string | null;
  stock_qty: number;
  min_stock: number;
  retail_price?: number;
  unit_symbol?: string | null;
  unit_name?: string | null;
}

interface BatchRow {
  id: number;
  product_id: number;
  product_name: string;
  sku?: string | null;
  batch_no: string;
  location: string;
  received_date?: string | null;
  expiry_date: string | null;
  expiry_days?: number | null;
  quantity: number;
  unit_symbol?: string | null;
  purchase_price: number;
  status: string;
  display_status?: string | null;
}

interface MovementRow {
  id: number;
  product_name: string;
  sku?: string | null;
  batch_no: string | null;
  movement_type: string;
  quantity: number;
  balance_after: number;
  unit_cost?: number;
  reference_type?: string | null;
  reference_id?: string | number | null;
  movement_date: string;
  notes: string | null;
}

interface TransferDetailRow {
  stock_transfer_id?: number;
  branch_transfer_id?: number;
  reference_no?: string | null;
  stock_transfer_no?: string | null;
  transfer_date?: string | null;
  from_location?: string | null;
  to_location?: string | null;
  product_name?: string | null;
  sku?: string | null;
  quantity?: number;
  base_quantity?: number;
  base_unit_symbol?: string | null;
  branch_transfer_status?: string | null;
  stock_status?: string | null;
}

interface StockOverview {
  summary: StockSummaryRow[];
  batches: BatchRow[];
  low_stock: LowStockRow[];
  movements: MovementRow[];
  transfer_details?: TransferDetailRow[];
  can_view_branch_transfers?: boolean;
  products: Array<{ id: number; name: string; purchase_price?: number }>;
  default_location: string;
  permissions: { adjust: boolean; transfer: boolean };
}

const LEGACY_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

function fmtNum(value: number | string | null | undefined, decimals = 2): string {
  const num = Number(value ?? 0);
  if (!Number.isFinite(num)) return (0).toFixed(decimals);
  return num.toLocaleString('en-US', {
    minimumFractionDigits: decimals,
    maximumFractionDigits: decimals,
  });
}

function rsMoney(value: number | string | null | undefined): string {
  return 'Rs ' + fmtNum(value, 2);
}

function statusBadgeClass(st: string): string {
  const s = st.toLowerCase();
  if (s === 'completed' || s === 'received' || s === 'active') return 'bg-[#198754] text-white';
  if (s === 'pending' || s === 'in_transit' || s === 'draft') return 'bg-[#ffc107] text-gray-900';
  if (s === 'cancelled' || s === 'rejected' || s === 'expired' || s === 'negative' || s === 'damaged') {
    return 'bg-[#dc3545] text-white';
  }
  return 'bg-[#6c757d] text-white';
}

function compareValues(a: string | number, b: string | number, dir: SortDir): number {
  let cmp = 0;
  if (typeof a === 'number' && typeof b === 'number') {
    cmp = a - b;
  } else {
    cmp = String(a).localeCompare(String(b), undefined, { numeric: true, sensitivity: 'base' });
  }
  return dir === 'asc' ? cmp : -cmp;
}

interface SortThProps {
  label: string;
  sortKey: string;
  activeKey: string;
  dir: SortDir;
  onSort: (key: string) => void;
  align?: 'left' | 'right' | 'center';
  className?: string;
}

function SortTh({ label, sortKey, activeKey, dir, onSort, align = 'left', className = '' }: SortThProps) {
  const isActive = activeKey === sortKey;
  const justify =
    align === 'right' ? 'justify-end' : align === 'center' ? 'justify-center' : 'justify-start';
  return (
    <th
      className={`py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 select-none ${className}`}
    >
      <button
        type="button"
        onClick={() => onSort(sortKey)}
        className={`w-full inline-flex items-center gap-1 uppercase tracking-wide ${justify} hover:text-gray-800 dark:hover:text-gray-200 cursor-pointer`}
      >
        <span>{label}</span>
        {isActive ? (
          dir === 'asc' ? (
            <ArrowUp className="w-3 h-3 text-[#0d6efd] shrink-0" />
          ) : (
            <ArrowDown className="w-3 h-3 text-[#0d6efd] shrink-0" />
          )
        ) : (
          <ArrowUpDown className="w-3 h-3 opacity-35 shrink-0" />
        )}
      </button>
    </th>
  );
}

interface TableToolbarProps {
  pageSize: number;
  onPageSize: (n: number) => void;
  search: string;
  onSearch: (v: string) => void;
}

function TableToolbar({ pageSize, onPageSize, search, onSearch }: TableToolbarProps) {
  return (
    <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-600 dark:text-gray-300">
      <label className="inline-flex items-center gap-2">
        <span>Show</span>
        <select
          aria-label="Entries per page"
          value={pageSize}
          onChange={(e) => onPageSize(Number(e.target.value))}
          className="h-8 px-2 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-gray-100"
        >
          {[10, 25, 50, 100].map((n) => (
            <option key={n} value={n}>
              {n}
            </option>
          ))}
        </select>
        <span>entries</span>
      </label>
      <div>
        <input
          type="search"
          aria-label="Search records"
          placeholder="Search records..."
          value={search}
          onChange={(e) => onSearch(e.target.value)}
          className="h-8 w-48 sm:w-56 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-gray-100 placeholder:text-gray-400 focus:outline-none focus:border-[#0d6efd]"
        />
      </div>
    </div>
  );
}

interface TablePaginationProps {
  showingFrom: number;
  showingTo: number;
  totalEntries: number;
  safePage: number;
  totalPages: number;
  onPage: (page: number) => void;
}

function TablePagination({
  showingFrom,
  showingTo,
  totalEntries,
  safePage,
  totalPages,
  onPage,
}: TablePaginationProps) {
  return (
    <div className="px-4 py-3 border-t border-[#e6e8ee] dark:border-gray-700 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-600 dark:text-gray-300">
      <div>
        Showing <strong>{showingFrom}</strong> to <strong>{showingTo}</strong> of{' '}
        <strong>{totalEntries}</strong> {totalEntries === 1 ? 'entry' : 'entries'}
      </div>
      <div className="inline-flex items-center gap-1">
        <button
          type="button"
          disabled={safePage <= 1}
          onClick={() => onPage(1)}
          className="px-2.5 py-1 rounded border border-[#d1d5db] dark:border-gray-600 disabled:opacity-40 hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
        >
          «
        </button>
        <button
          type="button"
          disabled={safePage <= 1}
          onClick={() => onPage(Math.max(1, safePage - 1))}
          className="px-2.5 py-1 rounded border border-[#d1d5db] dark:border-gray-600 disabled:opacity-40 hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
        >
          ‹
        </button>
        {Array.from({ length: totalPages }, (_, i) => i + 1)
          .slice(Math.max(0, safePage - 3), Math.min(totalPages, safePage + 2))
          .map((n) => (
            <button
              key={n}
              type="button"
              onClick={() => onPage(n)}
              className={`px-2.5 py-1 rounded border cursor-pointer ${
                n === safePage
                  ? 'bg-[#0d6efd] border-[#0d6efd] text-white font-semibold'
                  : 'border-[#d1d5db] dark:border-gray-600 hover:bg-gray-50 dark:hover:bg-gray-700'
              }`}
            >
              {n}
            </button>
          ))}
        <button
          type="button"
          disabled={safePage >= totalPages}
          onClick={() => onPage(Math.min(totalPages, safePage + 1))}
          className="px-2.5 py-1 rounded border border-[#d1d5db] dark:border-gray-600 disabled:opacity-40 hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
        >
          ›
        </button>
        <button
          type="button"
          disabled={safePage >= totalPages}
          onClick={() => onPage(totalPages)}
          className="px-2.5 py-1 rounded border border-[#d1d5db] dark:border-gray-600 disabled:opacity-40 hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
        >
          »
        </button>
      </div>
    </div>
  );
}

export function StockPage({ initialTab = 'summary' }: { initialTab?: StockTab }) {
  const qc = useQueryClient();
  const [tab, setTab] = useState<StockTab>(initialTab);
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [feedback, setFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);
  const [sortKey, setSortKey] = useState<string>(
    initialTab === 'movements'
      ? 'movement_date'
      : initialTab === 'batches'
      ? 'product_name'
      : initialTab === 'low'
      ? 'stock_qty'
      : 'name'
  );
  const [sortDir, setSortDir] = useState<SortDir>(initialTab === 'movements' ? 'desc' : 'asc');

  const deleteMovementMut = useMutation({
    mutationFn: (id: number) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/stock/movements/${id}/delete`, {
        reason: 'Cancelled from movement list',
      }),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      setFeedback({ type: 'ok', text: res.message || 'Stock movement cancelled and reversed safely.' });
    },
    onError: (e) =>
      setFeedback({
        type: 'err',
        text: e instanceof ApiError ? e.message : 'Stock movement could not be cancelled.',
      }),
  });

  useEffect(() => {
    setTab(initialTab);
    setTableSearch('');
    setCurrentPage(1);
    if (initialTab === 'movements') {
      setSortKey('movement_date');
      setSortDir('desc');
    } else if (initialTab === 'batches') {
      setSortKey('product_name');
      setSortDir('asc');
    } else if (initialTab === 'low') {
      setSortKey('stock_qty');
      setSortDir('asc');
    } else {
      setSortKey('name');
      setSortDir('asc');
    }
  }, [initialTab]);

  const { data, isLoading } = useQuery({
    queryKey: ['stock', 'overview'],
    queryFn: () => api.get<{ ok: boolean; data: StockOverview }>('/api/v1/stock/overview'),
  });

  const d = data?.data;
  const summaryRows = d?.summary ?? [];
  const lowStockRows = d?.low_stock ?? [];
  const batchRows = d?.batches ?? [];
  const movementRows = d?.movements ?? [];
  const transferDetails = d?.transfer_details ?? [];
  const canViewBranchTransfers = d?.can_view_branch_transfers ?? false;

  // Reset search, page, and default sort when switching tabs
  const switchTab = (next: StockTab) => {
    setTab(next);
    setTableSearch('');
    setCurrentPage(1);
    if (next === 'summary') {
      setSortKey('name');
      setSortDir('asc');
    } else if (next === 'low') {
      setSortKey('stock_qty');
      setSortDir('asc');
    } else if (next === 'batches') {
      setSortKey('product_name');
      setSortDir('asc');
    } else if (next === 'movements') {
      setSortKey('movement_date');
      setSortDir('desc');
    }
  };

  const handleSort = (key: string) => {
    if (sortKey === key) {
      setSortDir((prev) => (prev === 'asc' ? 'desc' : 'asc'));
    } else {
      setSortKey(key);
      setSortDir('asc');
    }
    setCurrentPage(1);
  };

  useEffect(() => {
    setCurrentPage(1);
  }, [tableSearch, pageSize]);

  const totals = useMemo(() => {
    let totalQty = 0;
    let totalBulk = 0;
    let totalPacked = 0;
    let totalValue = 0;
    let lowCount = 0;
    for (const r of summaryRows) {
      totalQty += Number(r.stock_qty ?? 0);
      totalBulk += Number(r.bulk_qty ?? 0);
      totalPacked += Number(r.packed_qty ?? 0);
      totalValue += Number(r.stock_value ?? 0);
      if (Number(r.stock_qty ?? 0) <= Number(r.min_stock ?? 0)) {
        lowCount++;
      }
    }
    return { totalQty, totalBulk, totalPacked, totalValue, lowCount };
  }, [summaryRows]);

  // Filtered + sorted Summary rows
  const processedSummary = useMemo(() => {
    const q = tableSearch.trim().toLowerCase();
    const filtered = q
      ? summaryRows.filter(
          (r) =>
            r.name.toLowerCase().includes(q) ||
            (r.sku ?? '').toLowerCase().includes(q) ||
            (r.unit_symbol ?? r.unit_name ?? '').toLowerCase().includes(q) ||
            (r.nearest_expiry ?? '').toLowerCase().includes(q)
        )
      : summaryRows;

    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'unit':
          return compareValues(a.unit_symbol || a.unit_name || '', b.unit_symbol || b.unit_name || '', sortDir);
        case 'bulk_qty':
          return compareValues(Number(a.bulk_qty ?? 0), Number(b.bulk_qty ?? 0), sortDir);
        case 'packed_qty':
          return compareValues(Number(a.packed_qty ?? 0), Number(b.packed_qty ?? 0), sortDir);
        case 'packs': {
          const aPacks = Array.isArray(a.packed_packages) ? a.packed_packages : Object.values(a.packed_packages ?? {});
          const bPacks = Array.isArray(b.packed_packages) ? b.packed_packages : Object.values(b.packed_packages ?? {});
          return compareValues(aPacks.length, bPacks.length, sortDir);
        }
        case 'stock_qty':
          return compareValues(Number(a.stock_qty ?? 0), Number(b.stock_qty ?? 0), sortDir);
        case 'min_stock':
          return compareValues(Number(a.min_stock ?? 0), Number(b.min_stock ?? 0), sortDir);
        case 'batches':
          return compareValues(Number(a.active_batches ?? 0), Number(b.active_batches ?? 0), sortDir);
        case 'locations':
          return compareValues(Number(a.location_count ?? 0), Number(b.location_count ?? 0), sortDir);
        case 'stock_value':
          return compareValues(Number(a.stock_value ?? 0), Number(b.stock_value ?? 0), sortDir);
        case 'nearest_expiry':
          return compareValues(a.nearest_expiry || '9999-99-99', b.nearest_expiry || '9999-99-99', sortDir);
        case 'name':
        default:
          return compareValues(a.name, b.name, sortDir);
      }
    });
  }, [summaryRows, tableSearch, sortKey, sortDir]);

  // Filtered + sorted Low Stock rows
  const processedLowStock = useMemo(() => {
    const q = tableSearch.trim().toLowerCase();
    const filtered = q
      ? lowStockRows.filter(
          (r) =>
            r.name.toLowerCase().includes(q) ||
            (r.sku ?? '').toLowerCase().includes(q) ||
            (r.category_name ?? '').toLowerCase().includes(q)
        )
      : lowStockRows;

    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'category':
          return compareValues(a.category_name || '', b.category_name || '', sortDir);
        case 'stock_qty':
          return compareValues(Number(a.stock_qty ?? 0), Number(b.stock_qty ?? 0), sortDir);
        case 'min_stock':
          return compareValues(Number(a.min_stock ?? 0), Number(b.min_stock ?? 0), sortDir);
        case 'shortfall':
          return compareValues(
            Math.max(0, Number(a.min_stock ?? 0) - Number(a.stock_qty ?? 0)),
            Math.max(0, Number(b.min_stock ?? 0) - Number(b.stock_qty ?? 0)),
            sortDir
          );
        case 'retail_price':
          return compareValues(Number(a.retail_price ?? 0), Number(b.retail_price ?? 0), sortDir);
        case 'name':
        default:
          return compareValues(a.name, b.name, sortDir);
      }
    });
  }, [lowStockRows, tableSearch, sortKey, sortDir]);

  // Filtered + sorted Batches rows
  const processedBatches = useMemo(() => {
    const q = tableSearch.trim().toLowerCase();
    const filtered = q
      ? batchRows.filter(
          (b) =>
            b.product_name.toLowerCase().includes(q) ||
            (b.sku ?? '').toLowerCase().includes(q) ||
            b.batch_no.toLowerCase().includes(q) ||
            (b.location ?? '').toLowerCase().includes(q) ||
            (b.display_status ?? b.status ?? '').toLowerCase().includes(q)
        )
      : batchRows;

    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'batch_no':
          return compareValues(a.batch_no, b.batch_no, sortDir);
        case 'location':
          return compareValues(a.location || '', b.location || '', sortDir);
        case 'received_date':
          return compareValues(a.received_date || '', b.received_date || '', sortDir);
        case 'expiry_date':
          return compareValues(a.expiry_date || '9999-99-99', b.expiry_date || '9999-99-99', sortDir);
        case 'quantity':
          return compareValues(Number(a.quantity ?? 0), Number(b.quantity ?? 0), sortDir);
        case 'value':
          return compareValues(
            Number(a.quantity ?? 0) * Number(a.purchase_price ?? 0),
            Number(b.quantity ?? 0) * Number(b.purchase_price ?? 0),
            sortDir
          );
        case 'status':
          return compareValues(a.display_status || a.status || '', b.display_status || b.status || '', sortDir);
        case 'product_name':
        default:
          return compareValues(a.product_name, b.product_name, sortDir);
      }
    });
  }, [batchRows, tableSearch, sortKey, sortDir]);

  // Filtered + sorted Movements rows
  const processedMovements = useMemo(() => {
    const q = tableSearch.trim().toLowerCase();
    const filtered = q
      ? movementRows.filter(
          (m) =>
            m.product_name.toLowerCase().includes(q) ||
            (m.sku ?? '').toLowerCase().includes(q) ||
            (m.batch_no ?? '').toLowerCase().includes(q) ||
            m.movement_type.replace(/_/g, ' ').toLowerCase().includes(q) ||
            (m.reference_type ?? '').toLowerCase().includes(q) ||
            (m.notes ?? '').toLowerCase().includes(q) ||
            (m.movement_date ?? '').toLowerCase().includes(q)
        )
      : movementRows;

    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'product_name':
          return compareValues(a.product_name, b.product_name, sortDir);
        case 'batch_no':
          return compareValues(a.batch_no || '', b.batch_no || '', sortDir);
        case 'movement_type':
          return compareValues(a.movement_type, b.movement_type, sortDir);
        case 'quantity':
          return compareValues(Number(a.quantity ?? 0), Number(b.quantity ?? 0), sortDir);
        case 'balance_after':
          return compareValues(Number(a.balance_after ?? 0), Number(b.balance_after ?? 0), sortDir);
        case 'unit_cost':
          return compareValues(Number(a.unit_cost ?? 0), Number(b.unit_cost ?? 0), sortDir);
        case 'reference':
          return compareValues(
            a.reference_type ? `${a.reference_type} #${a.reference_id ?? ''}` : '',
            b.reference_type ? `${b.reference_type} #${b.reference_id ?? ''}` : '',
            sortDir
          );
        case 'notes':
          return compareValues(a.notes || '', b.notes || '', sortDir);
        case 'movement_date':
        default:
          return compareValues(a.movement_date || '', b.movement_date || '', sortDir);
      }
    });
  }, [movementRows, tableSearch, sortKey, sortDir]);

  // Active dataset pagination
  const activeCount =
    tab === 'summary'
      ? processedSummary.length
      : tab === 'low'
      ? processedLowStock.length
      : tab === 'batches'
      ? processedBatches.length
      : processedMovements.length;

  const totalPages = Math.max(1, Math.ceil(activeCount / pageSize));
  const safePage = Math.min(currentPage, totalPages);
  const startIdx = (safePage - 1) * pageSize;
  const showingFrom = activeCount === 0 ? 0 : startIdx + 1;
  const showingTo = Math.min(startIdx + pageSize, activeCount);

  const paginatedSummary = processedSummary.slice(startIdx, startIdx + pageSize);
  const paginatedLowStock = processedLowStock.slice(startIdx, startIdx + pageSize);
  const paginatedBatches = processedBatches.slice(startIdx, startIdx + pageSize);
  const paginatedMovements = processedMovements.slice(startIdx, startIdx + pageSize);

  return (
    <div className="space-y-4">
      {/* 8-Pill Stock Nav Bar (1:1 with resources/views/stock/_tabs.php) */}
      <StockTabs
        active={tab === 'batches' ? 'batches' : tab === 'movements' ? 'movements' : 'summary'}
      />

      {feedback && (
        <div
          className={`p-3 rounded-lg text-xs flex items-center justify-between border ${
            feedback.type === 'ok'
              ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
              : 'bg-red-50 border-red-200 text-red-700'
          }`}
        >
          <span>{feedback.text}</span>
          <button type="button" onClick={() => setFeedback(null)} className="cursor-pointer">
            <X className="w-3.5 h-3.5" />
          </button>
        </div>
      )}

      {/* Header Row (1:1 with resources/views/stock/summary.php, low_stock.php, batches.php, movements.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            {tab === 'batches'
              ? 'Batch Management'
              : tab === 'movements'
              ? 'Stock Movements'
              : tab === 'low'
              ? 'Low Stock Alerts'
              : 'Stock Summary'}
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            {tab === 'batches'
              ? 'Track batch numbers, locations, expiry dates and remaining quantities.'
              : tab === 'movements'
              ? 'Signed stock ledger. Positive quantities are inward, negative quantities are outward.'
              : tab === 'low'
              ? 'Products at or below their minimum stock level, including products with no stock.'
              : 'Live quantities calculated from posted batches and stock movements.'}
          </div>
        </div>

        {tab === 'summary' && d?.permissions.adjust && (
          <Link
            to="/stock/opening"
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs transition-colors"
          >
            <Boxes className="w-3.5 h-3.5" /> Post Opening Stock
          </Link>
        )}

        {tab === 'low' && (
          <Link
            to="/stock"
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium text-gray-700 dark:text-gray-200"
          >
            <ArrowLeft className="w-3.5 h-3.5" /> Stock Summary
          </Link>
        )}

        {tab === 'batches' && (
          <Link
            to="/stock/expiry"
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-[#ffc107] text-[#997404] dark:text-amber-300 hover:bg-[#ffc107] hover:text-gray-900 text-xs font-medium transition-colors"
          >
            <Clock className="w-3.5 h-3.5" /> Expiry Management
          </Link>
        )}
      </div>

      {/* ========================= SUMMARY TAB ========================= */}
      {tab === 'summary' && (
        <>
          {/* 5 KPI Cards (matching 3 + 2 col-md-4 layout in summary.php) */}
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
              <div className="text-xs text-gray-500 dark:text-gray-400">Products with stock records</div>
              <div className="text-2xl font-bold text-gray-900 dark:text-white mt-1">
                {summaryRows.length}
              </div>
            </div>
            <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
              <div className="text-xs text-gray-500 dark:text-gray-400">Total quantity in base units</div>
              <div className="text-2xl font-bold text-gray-900 dark:text-white mt-1">
                {fmtNum(totals.totalQty)}
              </div>
            </div>
            <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
              <div className="text-xs text-gray-500 dark:text-gray-400">Bulk stock (base units)</div>
              <div className="text-2xl font-bold text-gray-900 dark:text-white mt-1">
                {fmtNum(totals.totalBulk)}
              </div>
            </div>
            <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
              <div className="text-xs text-gray-500 dark:text-gray-400">Packed stock (base units)</div>
              <div className="text-2xl font-bold text-gray-900 dark:text-white mt-1">
                {fmtNum(totals.totalPacked)}
              </div>
            </div>
            <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
              <div className="text-xs text-gray-500 dark:text-gray-400">Stock value at purchase rate</div>
              <div className="text-2xl font-bold text-gray-900 dark:text-white mt-1">
                {rsMoney(totals.totalValue)}
              </div>
            </div>
          </div>

          {/* Low Stock Warning Alert */}
          {totals.lowCount > 0 && (
            <div className="px-4 py-3 rounded-lg bg-[#fff3cd] dark:bg-amber-900/30 border border-[#ffecb5] dark:border-amber-800 text-[#664d03] dark:text-amber-200 text-xs flex items-center gap-2">
              <AlertTriangle className="w-4 h-4 shrink-0" />
              <span>
                {totals.lowCount} product{totals.lowCount === 1 ? '' : 's'} at or below the minimum stock
                level.{' '}
                <Link
                  to="/stock/low-stock"
                  className="font-bold underline"
                >
                  View alerts
                </Link>
              </span>
            </div>
          )}

          {/* 11-Column Stock Summary DataTables Card */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <TableToolbar
              pageSize={pageSize}
              onPageSize={setPageSize}
              search={tableSearch}
              onSearch={setTableSearch}
            />

            <div className="overflow-x-auto">
              <table className="w-full text-xs sm:text-sm">
                <thead className="bg-gray-50/70 dark:bg-gray-700/40 border-b border-[#e6e8ee] dark:border-gray-700">
                  <tr>
                    <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                    <SortTh label="Product" sortKey="name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                    <SortTh label="Base unit" sortKey="unit" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                    <SortTh label="Bulk" sortKey="bulk_qty" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                    <SortTh label="Packed" sortKey="packed_qty" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                    <SortTh label="Packs available" sortKey="packs" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                    <SortTh label="In stock" sortKey="stock_qty" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                    <SortTh label="Minimum" sortKey="min_stock" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                    <SortTh label="Batches" sortKey="batches" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="center" className="px-3" />
                    <SortTh label="Locations" sortKey="locations" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="center" className="px-3" />
                    <SortTh label="Stock value" sortKey="stock_value" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                    <SortTh label="Nearest expiry" sortKey="nearest_expiry" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {isLoading ? (
                    <tr>
                      <td colSpan={12} className="px-4 py-8 text-center text-gray-400">
                        Loading stock summary...
                      </td>
                    </tr>
                  ) : paginatedSummary.length === 0 ? (
                    <tr>
                      <td colSpan={12} className="px-4 py-8 text-center text-gray-400">
                        No stock records found.
                      </td>
                    </tr>
                  ) : (
                    paginatedSummary.map((row, rowIdx) => {
                      const low = Number(row.stock_qty ?? 0) <= Number(row.min_stock ?? 0);
                      const packs: PackedPackage[] = Array.isArray(row.packed_packages)
                        ? row.packed_packages
                        : Object.values(row.packed_packages ?? {});
                      return (
                        <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                          <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + rowIdx + 1}</td>
                          <td className="px-4 py-2.5">
                            <div className="font-semibold text-gray-900 dark:text-white">{row.name}</div>
                            {row.sku && (
                              <div className="text-[11px] text-gray-500 dark:text-gray-400">
                                SKU {row.sku}
                              </div>
                            )}
                          </td>
                          <td className="px-3 py-2.5 whitespace-nowrap">
                            {row.unit_symbol || row.unit_name || '-'}
                          </td>
                          <td className="px-3 py-2.5 text-right whitespace-nowrap">
                            {fmtNum(row.bulk_qty)}
                          </td>
                          <td className="px-3 py-2.5 text-right whitespace-nowrap">
                            {fmtNum(row.packed_qty)}
                          </td>
                          <td className="px-3 py-2.5 text-xs">
                            {packs.length === 0 ? (
                              <span className="text-gray-400">-</span>
                            ) : (
                              packs.map((p, idx) => (
                                <div key={idx}>
                                  <span className="text-gray-500">
                                    {p.unit_symbol || p.unit_name || 'Pack'}:
                                  </span>{' '}
                                  <strong>{fmtNum(p.package_count)}</strong> packs
                                </div>
                              ))
                            )}
                          </td>
                          <td
                            className={`px-3 py-2.5 text-right whitespace-nowrap ${
                              low ? 'text-[#dc3545] font-bold' : ''
                            }`}
                          >
                            {fmtNum(row.stock_qty)}
                          </td>
                          <td className="px-3 py-2.5 text-right whitespace-nowrap">
                            {fmtNum(row.min_stock)}
                          </td>
                          <td className="px-3 py-2.5 text-center whitespace-nowrap">
                            {Number(row.active_batches ?? 0)} / {Number(row.batch_count ?? 0)}
                          </td>
                          <td className="px-3 py-2.5 text-center whitespace-nowrap">
                            {Number(row.location_count ?? 0)}
                          </td>
                          <td className="px-3 py-2.5 text-right whitespace-nowrap">
                            {rsMoney(row.stock_value)}
                          </td>
                          <td className="px-4 py-2.5 whitespace-nowrap">
                            {row.nearest_expiry || '-'}
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>

            <TablePagination
              showingFrom={showingFrom}
              showingTo={showingTo}
              totalEntries={activeCount}
              safePage={safePage}
              totalPages={totalPages}
              onPage={setCurrentPage}
            />
          </div>

          {/* Recent Stock Transfers Card (1:1 with bottom of stock/summary.php) */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex flex-wrap items-center justify-between gap-2">
              <div>
                <h6 className="text-sm font-bold text-gray-900 dark:text-white">Recent Stock Transfers</h6>
                <div className="text-xs text-gray-500 dark:text-gray-400">
                  Product-level transfer details involving this location.
                </div>
              </div>
              <Link
                to="/stock/transfers"
                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium text-gray-700 dark:text-gray-200"
              >
                <ArrowLeftRight className="w-3.5 h-3.5" /> View all transfers
              </Link>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-xs sm:text-sm">
                <thead className="bg-gray-50/70 dark:bg-gray-700/40 text-[11px] uppercase tracking-wide text-gray-500 dark:text-gray-400 border-b border-[#e6e8ee] dark:border-gray-700">
                  <tr>
                    <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                    <th className="text-left px-4 py-2.5 font-semibold">Reference</th>
                    <th className="text-left px-3 py-2.5 font-semibold">Date</th>
                    <th className="text-left px-3 py-2.5 font-semibold">From / To</th>
                    <th className="text-left px-3 py-2.5 font-semibold">Product</th>
                    <th className="text-right px-3 py-2.5 font-semibold">Transfer qty</th>
                    <th className="text-right px-3 py-2.5 font-semibold">Base qty</th>
                    <th className="text-left px-3 py-2.5 font-semibold">Status</th>
                    <th className="text-right px-4 py-2.5 font-semibold">Actions</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {transferDetails.length === 0 ? (
                    <tr>
                      <td colSpan={9} className="px-4 py-6 text-gray-400">
                        No stock transfers recorded yet.
                      </td>
                    </tr>
                  ) : (
                    transferDetails.map((row, idx) => {
                      const isBranchTransfer = Number(row.branch_transfer_id ?? 0) > 0;
                      const st = String(row.branch_transfer_status || row.stock_status || '');
                      const detailUrl =
                        isBranchTransfer && canViewBranchTransfers
                          ? `${LEGACY_ORIGIN}/branches/transfers/${row.branch_transfer_id}`
                          : `${LEGACY_ORIGIN}/stock/transfers/${row.stock_transfer_id ?? 0}`;
                      return (
                        <tr key={idx} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                          <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                          <td className="px-4 py-2.5">
                            <div className="font-semibold">{row.reference_no || '-'}</div>
                            {isBranchTransfer && (
                              <div className="text-[11px] text-gray-500">
                                Branch transfer · {row.stock_transfer_no || ''}
                              </div>
                            )}
                          </td>
                          <td className="px-3 py-2.5 whitespace-nowrap">{row.transfer_date || '-'}</td>
                          <td className="px-3 py-2.5 whitespace-nowrap">
                            {row.from_location || '-'}{' '}
                            <ArrowRight className="w-3 h-3 inline mx-1 text-gray-400" />{' '}
                            {row.to_location || '-'}
                          </td>
                          <td className="px-3 py-2.5">
                            {row.product_name ? (
                              <>
                                <div className="font-semibold">{row.product_name}</div>
                                {row.sku && <div className="text-[11px] text-gray-500">SKU {row.sku}</div>}
                              </>
                            ) : (
                              <span className="text-gray-400">-</span>
                            )}
                          </td>
                          <td className="px-3 py-2.5 text-right whitespace-nowrap">
                            {fmtNum(row.quantity, 4)}
                          </td>
                          <td className="px-3 py-2.5 text-right whitespace-nowrap">
                            {fmtNum(row.base_quantity, 4)} {row.base_unit_symbol || ''}
                          </td>
                          <td className="px-3 py-2.5">
                            <span
                              className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold capitalize ${statusBadgeClass(
                                st
                              )}`}
                            >
                              {st || '-'}
                            </span>
                          </td>
                          <td className="px-4 py-2.5 text-right">
                            <a
                              href={detailUrl}
                              className="p-1.5 rounded border border-[#0d6efd] text-[#0d6efd] hover:bg-[#0d6efd] hover:text-white inline-flex items-center justify-center transition-colors"
                              title="View transfer details"
                            >
                              <Eye className="w-3.5 h-3.5" />
                            </a>
                          </td>
                        </tr>
                      );
                    })
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </>
      )}

      {/* ========================= LOW STOCK ALERTS TAB (1:1 with low_stock.php) ========================= */}
      {tab === 'low' && (
        <>
          {!isLoading && lowStockRows.length === 0 ? (
            <div className="px-4 py-3 rounded-lg bg-[#d1e7dd] border border-[#badbcc] text-[#0f5132] text-sm flex items-center gap-2">
              <CheckCircle2 className="w-4 h-4 shrink-0" />
              <span>No low-stock alerts at this time.</span>
            </div>
          ) : (
            <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
              <TableToolbar
                pageSize={pageSize}
                onPageSize={setPageSize}
                search={tableSearch}
                onSearch={setTableSearch}
              />

              <div className="overflow-x-auto">
                <table className="w-full text-xs sm:text-sm">
                  <thead className="bg-gray-50/70 dark:bg-gray-700/40 border-b border-[#e6e8ee] dark:border-gray-700">
                    <tr>
                      <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                      <SortTh label="Product" sortKey="name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                      <SortTh label="Category" sortKey="category" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                      <SortTh label="In stock" sortKey="stock_qty" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                      <SortTh label="Minimum" sortKey="min_stock" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                      <SortTh label="Shortfall" sortKey="shortfall" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                      <SortTh label="Retail price" sortKey="retail_price" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-4" />
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                    {isLoading ? (
                      <tr>
                        <td colSpan={7} className="px-4 py-8 text-center text-gray-400">
                          Loading low-stock alerts...
                        </td>
                      </tr>
                    ) : paginatedLowStock.length === 0 ? (
                      <tr>
                        <td colSpan={7} className="px-4 py-8 text-center text-gray-400">
                          No matching low-stock alerts.
                        </td>
                      </tr>
                    ) : (
                      paginatedLowStock.map((row, idx) => {
                        const shortfall = Math.max(0, Number(row.min_stock ?? 0) - Number(row.stock_qty ?? 0));
                        return (
                          <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                            <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                            <td className="px-4 py-2.5">
                              <div className="font-semibold text-gray-900 dark:text-white">{row.name}</div>
                              <div className="text-[11px] text-gray-500 dark:text-gray-400">
                                {row.sku || 'No SKU'}
                              </div>
                            </td>
                            <td className="px-3 py-2.5 whitespace-nowrap">{row.category_name || '-'}</td>
                            <td className="px-3 py-2.5 text-right whitespace-nowrap text-[#dc3545] font-bold">
                              {fmtNum(row.stock_qty)} {row.unit_symbol || row.unit_name || ''}
                            </td>
                            <td className="px-3 py-2.5 text-right whitespace-nowrap">{fmtNum(row.min_stock)}</td>
                            <td className="px-3 py-2.5 text-right whitespace-nowrap">{fmtNum(shortfall)}</td>
                            <td className="px-4 py-2.5 text-right whitespace-nowrap">
                              {rsMoney(row.retail_price)}
                            </td>
                          </tr>
                        );
                      })
                    )}
                  </tbody>
                </table>
              </div>

              <TablePagination
                showingFrom={showingFrom}
                showingTo={showingTo}
                totalEntries={activeCount}
                safePage={safePage}
                totalPages={totalPages}
                onPage={setCurrentPage}
              />
            </div>
          )}
        </>
      )}

      {/* ========================= BATCHES TAB (1:1 with batches.php) ========================= */}
      {tab === 'batches' && (
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <TableToolbar
            pageSize={pageSize}
            onPageSize={setPageSize}
            search={tableSearch}
            onSearch={setTableSearch}
          />

          <div className="overflow-x-auto">
            <table className="w-full text-xs sm:text-sm">
              <thead className="bg-gray-50/70 dark:bg-gray-700/40 border-b border-[#e6e8ee] dark:border-gray-700">
                <tr>
                  <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <SortTh label="Product" sortKey="product_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                  <SortTh label="Batch no" sortKey="batch_no" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                  <SortTh label="Location" sortKey="location" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                  <SortTh label="Received" sortKey="received_date" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                  <SortTh label="Expiry" sortKey="expiry_date" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                  <SortTh label="Quantity" sortKey="quantity" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                  <SortTh label="Value" sortKey="value" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                  <SortTh label="Status" sortKey="status" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                  <th className="text-right px-4 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400">
                    Actions
                  </th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {isLoading ? (
                  <tr>
                    <td colSpan={10} className="px-4 py-8 text-center text-gray-400">
                      Loading batches...
                    </td>
                  </tr>
                ) : paginatedBatches.length === 0 ? (
                  <tr>
                    <td colSpan={10} className="px-4 py-8 text-center text-gray-400">
                      No batches found.
                    </td>
                  </tr>
                ) : (
                  paginatedBatches.map((b, idx) => {
                    const expiryDays = b.expiry_days === null || b.expiry_days === undefined ? null : Number(b.expiry_days);
                    const expiryClass =
                      expiryDays !== null && expiryDays < 0
                        ? 'text-[#dc3545] font-bold'
                        : expiryDays !== null && expiryDays <= 30
                        ? 'text-[#b45309] font-bold'
                        : '';
                    const badgeStatus = b.display_status || b.status || 'active';
                    return (
                      <tr key={b.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                        <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                        <td className="px-4 py-2.5">
                          <div className="font-semibold text-gray-900 dark:text-white">{b.product_name}</div>
                          <div className="text-[11px] text-gray-500 dark:text-gray-400">{b.sku || 'No SKU'}</div>
                        </td>
                        <td className="px-3 py-2.5 whitespace-nowrap">{b.batch_no}</td>
                        <td className="px-3 py-2.5 whitespace-nowrap">{b.location}</td>
                        <td className="px-3 py-2.5 whitespace-nowrap">{b.received_date || '-'}</td>
                        <td className={`px-3 py-2.5 whitespace-nowrap ${expiryClass}`}>
                          {b.expiry_date || '-'}
                        </td>
                        <td className="px-3 py-2.5 text-right whitespace-nowrap">
                          {fmtNum(b.quantity)} {b.unit_symbol || ''}
                        </td>
                        <td className="px-3 py-2.5 text-right whitespace-nowrap">
                          {rsMoney(Number(b.quantity ?? 0) * Number(b.purchase_price ?? 0))}
                        </td>
                        <td className="px-3 py-2.5 whitespace-nowrap">
                          <span
                            className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold capitalize ${statusBadgeClass(
                              badgeStatus
                            )}`}
                          >
                            {badgeStatus}
                          </span>
                        </td>
                        <td className="px-4 py-2.5 text-right whitespace-nowrap">
                          <div className="inline-flex items-center gap-1">
                            <Link
                              to={`/stock/batches/${b.id}/edit`}
                              className="p-1.5 rounded border border-[#0d6efd] text-[#0d6efd] hover:bg-[#0d6efd] hover:text-white inline-flex items-center justify-center transition-colors"
                              title="Edit batch"
                            >
                              <Pen className="w-3.5 h-3.5" />
                            </Link>
                            <Link
                              to={`/stock/adjustments/create?product_id=${b.product_id}&batch_id=${b.id}`}
                              className="p-1.5 rounded border border-gray-400 text-gray-600 dark:text-gray-300 hover:bg-gray-600 hover:text-white inline-flex items-center justify-center transition-colors"
                              title="Adjust this batch"
                            >
                              <SlidersHorizontal className="w-3.5 h-3.5" />
                            </Link>
                          </div>
                        </td>
                      </tr>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>

          <TablePagination
            showingFrom={showingFrom}
            showingTo={showingTo}
            totalEntries={activeCount}
            safePage={safePage}
            totalPages={totalPages}
            onPage={setCurrentPage}
          />
        </div>
      )}

      {/* ========================= MOVEMENTS TAB (1:1 with movements.php) ========================= */}
      {tab === 'movements' && (
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <TableToolbar
            pageSize={pageSize}
            onPageSize={setPageSize}
            search={tableSearch}
            onSearch={setTableSearch}
          />

          <div className="overflow-x-auto">
            <table className="w-full text-xs sm:text-sm">
              <thead className="bg-gray-50/70 dark:bg-gray-700/40 border-b border-[#e6e8ee] dark:border-gray-700">
                <tr>
                  <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <SortTh label="Date" sortKey="movement_date" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                  <SortTh label="Product" sortKey="product_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                  <SortTh label="Batch" sortKey="batch_no" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                  <SortTh label="Type" sortKey="movement_type" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                  <SortTh label="Quantity" sortKey="quantity" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                  <SortTh label="Balance after" sortKey="balance_after" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                  <SortTh label="Unit cost" sortKey="unit_cost" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                  <SortTh label="Reference" sortKey="reference" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                  <SortTh label="Notes" sortKey="notes" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                  <th className="text-right px-4 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400">
                    Actions
                  </th>
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {isLoading ? (
                  <tr>
                    <td colSpan={11} className="px-4 py-8 text-center text-gray-400">
                      Loading stock movements...
                    </td>
                  </tr>
                ) : paginatedMovements.length === 0 ? (
                  <tr>
                    <td colSpan={11} className="px-4 py-8 text-center text-gray-400">
                      No stock movements found.
                    </td>
                  </tr>
                ) : (
                  paginatedMovements.map((m, idx) => {
                    const inward = Number(m.quantity ?? 0) > 0;
                    const refText = m.reference_type ? `${m.reference_type} #${m.reference_id ?? ''}` : '-';
                    return (
                      <tr key={m.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                        <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                        <td className="px-4 py-2.5 whitespace-nowrap">{m.movement_date}</td>
                        <td className="px-3 py-2.5">
                          <div className="font-semibold text-gray-900 dark:text-white">{m.product_name}</div>
                          <div className="text-[11px] text-gray-500 dark:text-gray-400">{m.sku || 'No SKU'}</div>
                        </td>
                        <td className="px-3 py-2.5 whitespace-nowrap">{m.batch_no || '-'}</td>
                        <td className="px-3 py-2.5 whitespace-nowrap">
                          {m.movement_type.replace(/_/g, ' ')}
                        </td>
                        <td
                          className={`px-3 py-2.5 text-right whitespace-nowrap font-bold ${
                            inward ? 'text-[#198754]' : 'text-[#dc3545]'
                          }`}
                        >
                          {inward ? '+' : ''}
                          {fmtNum(m.quantity)}
                        </td>
                        <td className="px-3 py-2.5 text-right whitespace-nowrap">
                          {fmtNum(m.balance_after)}
                        </td>
                        <td className="px-3 py-2.5 text-right whitespace-nowrap">
                          {rsMoney(m.unit_cost)}
                        </td>
                        <td className="px-3 py-2.5 whitespace-nowrap">{refText}</td>
                        <td className="px-3 py-2.5 text-xs text-gray-500 dark:text-gray-400">
                          {m.notes || '-'}
                        </td>
                        <td className="px-4 py-2.5 text-right whitespace-nowrap">
                          {d?.permissions.adjust && (
                            <div className="inline-flex items-center gap-1">
                              <Link
                                to={`/stock/movements/${m.id}/edit`}
                                className="p-1.5 rounded border border-[#0d6efd] text-[#0d6efd] hover:bg-[#0d6efd] hover:text-white inline-flex items-center justify-center transition-colors"
                                title="Edit movement"
                              >
                                <Pen className="w-3.5 h-3.5" />
                              </Link>
                              <button
                                type="button"
                                disabled={deleteMovementMut.isPending}
                                onClick={() => {
                                  if (
                                    window.confirm(
                                      `Cancel movement #${m.id}? Its stock effect will be reversed and the original row retained for audit.`
                                    )
                                  ) {
                                    deleteMovementMut.mutate(m.id);
                                  }
                                }}
                                className="p-1.5 rounded border border-[#dc3545] text-[#dc3545] hover:bg-[#dc3545] hover:text-white inline-flex items-center justify-center transition-colors cursor-pointer"
                                title="Cancel movement"
                              >
                                <Trash2 className="w-3.5 h-3.5" />
                              </button>
                            </div>
                          )}
                        </td>
                      </tr>
                    );
                  })
                )}
              </tbody>
            </table>
          </div>

          <TablePagination
            showingFrom={showingFrom}
            showingTo={showingTo}
            totalEntries={activeCount}
            safePage={safePage}
            totalPages={totalPages}
            onPage={setCurrentPage}
          />
        </div>
      )}
    </div>
  );
}
