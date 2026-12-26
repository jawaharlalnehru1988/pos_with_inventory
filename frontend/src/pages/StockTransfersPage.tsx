import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import {
  ArrowDown,
  ArrowLeftRight,
  ArrowUp,
  ArrowUpDown,
  Eye,
  Pen,
  Trash2,
  X,
} from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { StockTabs } from '@/components/StockTabs';

type SortDir = 'asc' | 'desc';

interface TransferRow {
  id: number;
  transfer_no: string;
  transfer_date: string;
  from_location: string;
  to_location: string;
  item_count: number;
  total_quantity: number;
  status: string;
  notes?: string | null;
}

function fmtNum(value: number | string | null | undefined, decimals = 2): string {
  const num = Number(value ?? 0);
  if (!Number.isFinite(num)) return (0).toFixed(decimals);
  return num.toLocaleString('en-US', {
    minimumFractionDigits: decimals,
    maximumFractionDigits: decimals,
  });
}

function statusBadgeClass(st: string): string {
  const s = st.toLowerCase();
  if (s === 'completed' || s === 'received' || s === 'active') return 'bg-[#198754] text-white';
  if (s === 'pending' || s === 'in_transit' || s === 'draft') return 'bg-[#ffc107] text-gray-900';
  if (s === 'cancelled' || s === 'rejected') return 'bg-[#dc3545] text-white';
  return 'bg-[#6c757d] text-white';
}

function compareValues(a: string | number, b: string | number, dir: SortDir): number {
  const cmp =
    typeof a === 'number' && typeof b === 'number'
      ? a - b
      : String(a).localeCompare(String(b), undefined, { numeric: true, sensitivity: 'base' });
  return dir === 'asc' ? cmp : -cmp;
}

export function StockTransfersPage() {
  const qc = useQueryClient();
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('transfer_date');
  const [sortDir, setSortDir] = useState<SortDir>('desc');
  const [feedback, setFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ['stock', 'transfer-list'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          rows: TransferRow[];
          can_edit: boolean;
          can_delete: boolean;
        };
      }>('/api/v1/stock/transfer-list'),
  });

  const deleteMut = useMutation({
    mutationFn: (id: number) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/stock/transfers/${id}/delete`, {
        reason: 'Cancelled from transfer list',
      }),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      setFeedback({ type: 'ok', text: res.message || 'Stock transfer cancelled and stock restored.' });
    },
    onError: (e) =>
      setFeedback({
        type: 'err',
        text: e instanceof ApiError ? e.message : 'Stock transfer could not be cancelled.',
      }),
  });

  const rows = data?.data.rows ?? [];
  const canEdit = data?.data.can_edit ?? false;
  const canDelete = data?.data.can_delete ?? false;

  const handleSort = (key: string) => {
    if (sortKey === key) {
      setSortDir((prev) => (prev === 'asc' ? 'desc' : 'asc'));
    } else {
      setSortKey(key);
      setSortDir('asc');
    }
    setCurrentPage(1);
  };

  const processed = useMemo(() => {
    const q = tableSearch.trim().toLowerCase();
    const filtered = q
      ? rows.filter(
          (r) =>
            r.transfer_no.toLowerCase().includes(q) ||
            (r.transfer_date ?? '').toLowerCase().includes(q) ||
            (r.from_location ?? '').toLowerCase().includes(q) ||
            (r.to_location ?? '').toLowerCase().includes(q) ||
            (r.status ?? '').toLowerCase().includes(q)
        )
      : rows;

    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'transfer_no':
          return compareValues(a.transfer_no, b.transfer_no, sortDir);
        case 'from_location':
          return compareValues(a.from_location || '', b.from_location || '', sortDir);
        case 'to_location':
          return compareValues(a.to_location || '', b.to_location || '', sortDir);
        case 'item_count':
          return compareValues(Number(a.item_count ?? 0), Number(b.item_count ?? 0), sortDir);
        case 'total_quantity':
          return compareValues(Number(a.total_quantity ?? 0), Number(b.total_quantity ?? 0), sortDir);
        case 'status':
          return compareValues(a.status || '', b.status || '', sortDir);
        case 'transfer_date':
        default:
          return compareValues(a.transfer_date || '', b.transfer_date || '', sortDir);
      }
    });
  }, [rows, tableSearch, sortKey, sortDir]);

  const totalEntries = processed.length;
  const totalPages = Math.max(1, Math.ceil(totalEntries / pageSize));
  const safePage = Math.min(currentPage, totalPages);
  const startIdx = (safePage - 1) * pageSize;
  const paginated = processed.slice(startIdx, startIdx + pageSize);
  const showingFrom = totalEntries === 0 ? 0 : startIdx + 1;
  const showingTo = Math.min(startIdx + pageSize, totalEntries);

  useEffect(() => {
    setCurrentPage(1);
  }, [tableSearch, pageSize]);

  const renderSortTh = (
    label: string,
    key: string,
    align: 'left' | 'right' | 'center' = 'left',
    extraClass = ''
  ) => {
    const isActive = sortKey === key;
    const justify =
      align === 'right' ? 'justify-end' : align === 'center' ? 'justify-center' : 'justify-start';
    return (
      <th
        className={`py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 select-none ${extraClass}`}
      >
        <button
          type="button"
          onClick={() => handleSort(key)}
          className={`w-full inline-flex items-center gap-1 uppercase tracking-wide ${justify} hover:text-gray-800 dark:hover:text-gray-200 cursor-pointer`}
        >
          <span>{label}</span>
          {isActive ? (
            sortDir === 'asc' ? (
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
  };

  return (
    <div className="space-y-4">
      <StockTabs active="transfers" />

      {/* Header Row (1:1 with resources/views/stock/transfers.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            Stock Transfers
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Move batch quantities between locations with paired inward and outward movements.
          </div>
        </div>
        <Link
          to="/stock/transfers/create"
          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs transition-colors"
        >
          <ArrowLeftRight className="w-3.5 h-3.5" /> New Transfer
        </Link>
      </div>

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

      {/* Transfers DataTable Card (1:1 with resources/views/stock/transfers.php) */}
      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-600 dark:text-gray-300">
          <label className="inline-flex items-center gap-2">
            <span>Show</span>
            <select
              aria-label="Entries per page"
              value={pageSize}
              onChange={(e) => setPageSize(Number(e.target.value))}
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
              value={tableSearch}
              onChange={(e) => setTableSearch(e.target.value)}
              className="h-8 w-48 sm:w-56 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-gray-100 placeholder:text-gray-400 focus:outline-none focus:border-[#0d6efd]"
            />
          </div>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-xs sm:text-sm">
            <thead className="bg-gray-50/70 dark:bg-gray-700/40 border-b border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                {renderSortTh('Transfer no', 'transfer_no', 'left', 'px-4')}
                {renderSortTh('Date', 'transfer_date', 'left', 'px-3')}
                {renderSortTh('From', 'from_location', 'left', 'px-3')}
                {renderSortTh('To', 'to_location', 'left', 'px-3')}
                {renderSortTh('Items', 'item_count', 'center', 'px-3')}
                {renderSortTh('Quantity', 'total_quantity', 'right', 'px-3')}
                {renderSortTh('Status', 'status', 'left', 'px-3')}
                <th className="text-right px-4 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400">
                  Actions
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={9} className="px-4 py-8 text-center text-gray-400">
                    Loading transfers...
                  </td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={9} className="px-4 py-6 text-center text-gray-500 dark:text-gray-400">
                    No records found.
                  </td>
                </tr>
              ) : (
                paginated.map((row, idx) => (
                  <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold text-gray-900 dark:text-white whitespace-nowrap">
                      {row.transfer_no}
                    </td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{row.transfer_date}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{row.from_location}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{row.to_location}</td>
                    <td className="px-3 py-2.5 text-center whitespace-nowrap">{Number(row.item_count ?? 0)}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">
                      {fmtNum(row.total_quantity, 2)}
                    </td>
                    <td className="px-3 py-2.5 whitespace-nowrap">
                      <span
                        className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold capitalize ${statusBadgeClass(
                          row.status || ''
                        )}`}
                      >
                        {row.status || '-'}
                      </span>
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      <div className="inline-flex items-center gap-1">
                        <Link
                          to={`/stock/transfers/${row.id}`}
                          className="p-1.5 rounded border border-[#0d6efd] text-[#0d6efd] hover:bg-[#0d6efd] hover:text-white inline-flex items-center justify-center transition-colors"
                          title="View transfer"
                        >
                          <Eye className="w-3.5 h-3.5" />
                        </Link>
                        {canEdit && (
                          <Link
                            to={`/stock/transfers/${row.id}/edit`}
                            className="p-1.5 rounded border border-gray-400 text-gray-600 dark:text-gray-300 hover:bg-gray-600 hover:text-white inline-flex items-center justify-center transition-colors"
                            title="Edit transfer"
                          >
                            <Pen className="w-3.5 h-3.5" />
                          </Link>
                        )}
                        {canDelete && (
                          <button
                            type="button"
                            disabled={deleteMut.isPending}
                            onClick={() => {
                              if (
                                window.confirm(
                                  `Cancel transfer "${row.transfer_no}"? Source and destination stock will be restored and the record hidden from normal screens.`
                                )
                              ) {
                                deleteMut.mutate(row.id);
                              }
                            }}
                            className="p-1.5 rounded border border-[#dc3545] text-[#dc3545] hover:bg-[#dc3545] hover:text-white inline-flex items-center justify-center transition-colors cursor-pointer"
                            title="Cancel transfer"
                          >
                            <Trash2 className="w-3.5 h-3.5" />
                          </button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>

        <div className="px-4 py-3 border-t border-[#e6e8ee] dark:border-gray-700 flex flex-wrap items-center justify-between gap-2 text-xs text-gray-600 dark:text-gray-300">
          <div>
            Showing <strong>{showingFrom}</strong> to <strong>{showingTo}</strong> of{' '}
            <strong>{totalEntries}</strong> {totalEntries === 1 ? 'entry' : 'entries'}
          </div>
          <div className="inline-flex items-center gap-1">
            <button
              type="button"
              disabled={safePage <= 1}
              onClick={() => setCurrentPage(1)}
              className="px-2.5 py-1 rounded border border-[#d1d5db] dark:border-gray-600 disabled:opacity-40 hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
            >
              «
            </button>
            <button
              type="button"
              disabled={safePage <= 1}
              onClick={() => setCurrentPage((p) => Math.max(1, p - 1))}
              className="px-2.5 py-1 rounded border border-[#d1d5db] dark:border-gray-600 disabled:opacity-40 hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
            >
              ‹
            </button>
            {totalEntries > 0 &&
              Array.from({ length: totalPages }, (_, i) => i + 1)
                .slice(Math.max(0, safePage - 3), Math.min(totalPages, safePage + 2))
                .map((n) => (
                  <button
                    key={n}
                    type="button"
                    onClick={() => setCurrentPage(n)}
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
              onClick={() => setCurrentPage((p) => Math.min(totalPages, p + 1))}
              className="px-2.5 py-1 rounded border border-[#d1d5db] dark:border-gray-600 disabled:opacity-40 hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
            >
              ›
            </button>
            <button
              type="button"
              disabled={safePage >= totalPages}
              onClick={() => setCurrentPage(totalPages)}
              className="px-2.5 py-1 rounded border border-[#d1d5db] dark:border-gray-600 disabled:opacity-40 hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
            >
              »
            </button>
          </div>
        </div>
      </div>
    </div>
  );
}
