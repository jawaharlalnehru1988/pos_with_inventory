import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Pen, Plus, Trash2, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { StockTabs } from '@/components/StockTabs';
import {
  compareValues,
  fmtNum,
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
} from '@/components/DataTableControls';

interface AdjustmentRow {
  id: number;
  adjustment_no: string;
  adjustment_date: string;
  product_id: number;
  product_name: string;
  batch_id?: number;
  batch_no?: string | null;
  adjustment_type: string;
  quantity: number;
  base_quantity: number;
  reason: string;
  user_name?: string | null;
}

export function StockAdjustmentsPage() {
  const qc = useQueryClient();
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('adjustment_date');
  const [sortDir, setSortDir] = useState<SortDir>('desc');
  const [feedback, setFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ['stock', 'adjustments'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          rows: AdjustmentRow[];
          can_edit: boolean;
          can_delete: boolean;
        };
      }>('/api/v1/stock/adjustments'),
  });

  const deleteMut = useMutation({
    mutationFn: (id: number) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/stock/adjustments/${id}/delete`, {
        reason: 'Cancelled from adjustment list',
      }),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      setFeedback({ type: 'ok', text: res.message || 'Stock adjustment cancelled.' });
    },
    onError: (e) =>
      setFeedback({ type: 'err', text: e instanceof ApiError ? e.message : 'Adjustment could not be cancelled.' }),
  });

  const rows = data?.data.rows ?? [];
  const canEdit = data?.data.can_edit ?? false;
  const canDelete = data?.data.can_delete ?? false;

  const handleSort = (key: string) => {
    if (sortKey === key) setSortDir((d) => (d === 'asc' ? 'desc' : 'asc'));
    else {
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
            r.adjustment_no.toLowerCase().includes(q) ||
            (r.product_name ?? '').toLowerCase().includes(q) ||
            (r.batch_no ?? '').toLowerCase().includes(q) ||
            (r.reason ?? '').toLowerCase().includes(q) ||
            (r.user_name ?? '').toLowerCase().includes(q)
        )
      : rows;

    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'adjustment_no':
          return compareValues(a.adjustment_no, b.adjustment_no, sortDir);
        case 'product_name':
          return compareValues(a.product_name, b.product_name, sortDir);
        case 'batch_no':
          return compareValues(a.batch_no || '', b.batch_no || '', sortDir);
        case 'adjustment_type':
          return compareValues(a.adjustment_type, b.adjustment_type, sortDir);
        case 'quantity':
          return compareValues(Number(a.quantity ?? 0), Number(b.quantity ?? 0), sortDir);
        case 'base_quantity':
          return compareValues(Number(a.base_quantity ?? 0), Number(b.base_quantity ?? 0), sortDir);
        case 'reason':
          return compareValues(a.reason || '', b.reason || '', sortDir);
        case 'user_name':
          return compareValues(a.user_name || 'System', b.user_name || 'System', sortDir);
        case 'adjustment_date':
        default:
          return compareValues(a.adjustment_date || '', b.adjustment_date || '', sortDir);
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

  return (
    <div className="space-y-4">
      <StockTabs active="adjustments" />

      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            Stock Adjustments
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Audited quantity corrections posted to batches and stock movements.
          </div>
        </div>
        {canEdit && (
          <Link
            to="/stock/adjustments/create"
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs transition-colors"
          >
            <Plus className="w-3.5 h-3.5" /> New Adjustment
          </Link>
        )}
      </div>

      {feedback && (
        <div
          className={`p-3 rounded-lg border text-xs flex items-center justify-between ${
            feedback.type === 'ok'
              ? 'bg-emerald-50 border-emerald-200 text-emerald-800 dark:bg-emerald-900/20 dark:border-emerald-800 dark:text-emerald-300'
              : 'bg-red-50 border-red-200 text-red-700 dark:bg-red-900/20 dark:border-red-800 dark:text-red-300'
          }`}
        >
          <span>{feedback.text}</span>
          <button type="button" onClick={() => setFeedback(null)} className="cursor-pointer">
            <X className="w-3.5 h-3.5" />
          </button>
        </div>
      )}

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
                <SortTh label="Adjustment no" sortKey="adjustment_no" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                <SortTh label="Date" sortKey="adjustment_date" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Product" sortKey="product_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Batch" sortKey="batch_no" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Type" sortKey="adjustment_type" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Quantity" sortKey="quantity" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Base stock" sortKey="base_quantity" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Reason" sortKey="reason" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="User" sortKey="user_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <th className="text-right px-4 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400">
                  Actions
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={11} className="px-4 py-8 text-center text-gray-400">
                    Loading stock adjustments...
                  </td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={11} className="px-4 py-6 text-center text-gray-500 dark:text-gray-400">
                    No records found.
                  </td>
                </tr>
              ) : (
                paginated.map((row, idx) => (
                  <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold whitespace-nowrap">{row.adjustment_no}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{row.adjustment_date}</td>
                    <td className="px-3 py-2.5">{row.product_name}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{row.batch_no || '-'}</td>
                    <td className="px-3 py-2.5">
                      <span
                        className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold ${
                          row.adjustment_type === 'add'
                            ? 'bg-[#198754] text-white'
                            : 'bg-[#dc3545] text-white'
                        }`}
                      >
                        {row.adjustment_type === 'add' ? 'Add' : 'Deduct'}
                      </span>
                    </td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">
                      {fmtNum(row.quantity, 2)}
                    </td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">
                      {fmtNum(row.base_quantity, 4)}
                    </td>
                    <td className="px-3 py-2.5">{row.reason}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{row.user_name || 'System'}</td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      <div className="inline-flex items-center gap-1">
                        {canEdit && (
                          <Link
                            to={`/stock/adjustments/${row.id}/edit`}
                            className="p-1.5 rounded border border-[#0d6efd] text-[#0d6efd] hover:bg-[#0d6efd] hover:text-white inline-flex items-center justify-center transition-colors"
                            title="Edit adjustment"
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
                                  `Cancel adjustment "${row.adjustment_no}"? Its stock effect will be reversed and the record hidden from normal screens.`
                                )
                              ) {
                                deleteMut.mutate(row.id);
                              }
                            }}
                            className="p-1.5 rounded border border-[#dc3545] text-[#dc3545] hover:bg-[#dc3545] hover:text-white inline-flex items-center justify-center transition-colors cursor-pointer disabled:opacity-50"
                            title="Cancel adjustment"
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

        <TablePagination
          showingFrom={showingFrom}
          showingTo={showingTo}
          totalEntries={totalEntries}
          safePage={safePage}
          totalPages={totalPages}
          onPage={setCurrentPage}
        />
      </div>
    </div>
  );
}
