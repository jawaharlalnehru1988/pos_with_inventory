import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Play, Plus, Trash2 } from 'lucide-react';
import { api } from '@/lib/api';
import { TablePagination, TableToolbar, rsMoney } from '@/components/DataTableControls';

interface HeldBillRow {
  id: number;
  invoice_no: string;
  sale_date: string;
  customer_name?: string | null;
  customer_phone?: string | null;
  sale_type: string;
  total: number;
  user_name?: string | null;
}

function formatHeldAt(dateStr: string | null | undefined): string {
  if (!dateStr) return '-';
  const d = new Date(dateStr.replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return dateStr;
  const datePart = d.toLocaleDateString('en-GB', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  });
  const timePart = d.toLocaleTimeString('en-US', {
    hour: '2-digit',
    minute: '2-digit',
    hour12: true,
  });
  return `${datePart}, ${timePart}`;
}

export function HoldBillsPage() {
  const qc = useQueryClient();
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);

  const { data, isLoading } = useQuery({
    queryKey: ['hold-bills'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          held: HeldBillRow[];
        };
      }>('/api/v1/sales/held'),
  });

  const discardMut = useMutation({
    mutationFn: (id: number) => api.post(`/api/v1/sales/${id}/discard-hold`, {}),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['hold-bills'] });
      void qc.invalidateQueries({ queryKey: ['sales'] });
    },
  });

  const rows = data?.data.held ?? [];

  const filtered = useMemo(() => {
    const q = tableSearch.trim().toLowerCase();
    if (!q) return rows;
    return rows.filter(
      (r) =>
        r.invoice_no.toLowerCase().includes(q) ||
        (r.customer_name || 'Cash Sales').toLowerCase().includes(q) ||
        (r.customer_phone ?? '').toLowerCase().includes(q) ||
        (r.sale_type ?? '').toLowerCase().includes(q) ||
        (r.user_name ?? '').toLowerCase().includes(q)
    );
  }, [rows, tableSearch]);

  const totalEntries = filtered.length;
  const totalPages = Math.max(1, Math.ceil(totalEntries / pageSize));
  const safePage = Math.min(currentPage, totalPages);
  const startIdx = (safePage - 1) * pageSize;
  const paginated = filtered.slice(startIdx, startIdx + pageSize);
  const showingFrom = totalEntries === 0 ? 0 : startIdx + 1;
  const showingTo = Math.min(startIdx + pageSize, totalEntries);

  useEffect(() => {
    setCurrentPage(1);
  }, [tableSearch, pageSize]);

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/sales/hold_bills.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">Hold Bills</h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Bills saved without posting stock or payments. Resume to complete, or discard to remove.
          </div>
        </div>
        <Link
          to="/pos"
          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-semibold shadow-xs"
        >
          <Plus className="w-3.5 h-3.5" /> New Sale
        </Link>
      </div>

      {/* DataTables Card */}
      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <TableToolbar pageSize={pageSize} onPageSize={setPageSize} search={tableSearch} onSearch={setTableSearch} />

        {/* 7-column Hold Bills table */}
        <div className="overflow-x-auto">
          <table className="w-full text-xs sm:text-sm">
            <thead className="bg-gray-50 dark:bg-gray-700/40 text-xs text-gray-500 dark:text-gray-400 border-b border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <th className="text-left px-4 py-2.5 font-semibold">Invoice</th>
                <th className="text-left px-3 py-2.5 font-semibold">Held at</th>
                <th className="text-left px-3 py-2.5 font-semibold">Customer</th>
                <th className="text-left px-3 py-2.5 font-semibold">Type</th>
                <th className="text-right px-3 py-2.5 font-semibold">Total</th>
                <th className="text-left px-3 py-2.5 font-semibold">User</th>
                <th className="text-right px-4 py-2.5 font-semibold">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={8} className="px-4 py-8 text-center text-gray-400">
                    Loading held bills...
                  </td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={8} className="px-4 py-8 text-center text-gray-400">
                    No held bills.
                  </td>
                </tr>
              ) : (
                paginated.map((row, idx) => (
                  <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold whitespace-nowrap">{row.invoice_no}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{formatHeldAt(row.sale_date)}</td>
                    <td className="px-3 py-2.5">
                      <div>{row.customer_name || 'Cash Sales'}</div>
                      {row.customer_phone && (
                        <div className="text-[11px] text-gray-500 dark:text-gray-400">{row.customer_phone}</div>
                      )}
                    </td>
                    <td className="px-3 py-2.5">
                      <span className="inline-block px-2 py-0.5 rounded text-[11px] font-medium capitalize bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200 border border-gray-300 dark:border-gray-600">
                        {row.sale_type}
                      </span>
                    </td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">{rsMoney(row.total)}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{row.user_name || '-'}</td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      <div className="inline-flex items-center gap-1.5">
                        <Link
                          to={`/pos?resume=${row.id}`}
                          className="inline-flex items-center gap-1 px-2.5 py-1 rounded border border-[#0d6efd] text-[#0d6efd] hover:bg-blue-50 dark:hover:bg-blue-950/30 text-xs font-medium"
                          title="Resume"
                        >
                          <Play className="w-3 h-3 fill-current" /> Resume
                        </Link>
                        <button
                          type="button"
                          disabled={discardMut.isPending}
                          onClick={() => {
                            if (window.confirm('Discard this held bill? This cannot be undone.')) {
                              discardMut.mutate(row.id);
                            }
                          }}
                          className="p-1.5 rounded border border-[#dc3545] text-[#dc3545] hover:bg-red-50 dark:hover:bg-red-950/30 cursor-pointer disabled:opacity-50"
                          title="Discard"
                        >
                          <Trash2 className="w-3.5 h-3.5" />
                        </button>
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
