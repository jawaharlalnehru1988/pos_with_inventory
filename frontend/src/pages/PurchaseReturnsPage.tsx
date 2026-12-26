import React, { useEffect, useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Eye, Plus, X } from 'lucide-react';
import { api } from '@/lib/api';
import { TablePagination, TableToolbar, rsMoney } from '@/components/DataTableControls';

interface PurchaseReturnRow {
  id: number;
  return_no: string;
  return_date: string;
  purchase_no: string;
  supplier_name?: string | null;
  reason?: string | null;
  total: number;
  refund_amount: number;
  status: string;
}

function formatDateShort(dateStr: string | null | undefined): string {
  if (!dateStr) return '-';
  const d = new Date(dateStr.replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

function statusBadgeClass(st: string): string {
  const s = st.toLowerCase();
  if (s === 'completed' || s === 'approved') return 'bg-[#198754] text-white';
  if (s === 'cancelled' || s === 'rejected') return 'bg-[#dc3545] text-white';
  return 'bg-[#6c757d] text-white';
}

export function PurchaseReturnsPage() {
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [viewId, setViewId] = useState<number | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ['purchase-returns'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          rows: PurchaseReturnRow[];
          can_create: boolean;
        };
      }>('/api/v1/purchase-returns'),
  });

  const { data: detailRes } = useQuery({
    queryKey: ['purchase-returns', 'detail', viewId],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          return: PurchaseReturnRow;
          items: Array<{ id: number; product_name?: string; quantity: number; unit_price: number; total?: number }>;
        };
      }>(`/api/v1/purchase-returns/${viewId}`),
    enabled: viewId !== null,
  });

  const rows = data?.data.rows ?? [];
  const canCreate = data?.data.can_create ?? false;

  const filtered = useMemo(() => {
    const q = tableSearch.trim().toLowerCase();
    if (!q) return rows;
    return rows.filter(
      (r) =>
        r.return_no.toLowerCase().includes(q) ||
        r.purchase_no.toLowerCase().includes(q) ||
        (r.supplier_name ?? '').toLowerCase().includes(q) ||
        (r.reason ?? '').toLowerCase().includes(q)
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
      {/* Header Row (1:1 with resources/views/purchase_returns/index.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">
            Purchase Returns
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Return goods to suppliers. Stock and supplier balances are updated automatically.
          </div>
        </div>
        {canCreate && (
          <Link
            to="/purchase-returns/create"
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-semibold shadow-xs"
          >
            <Plus className="w-3.5 h-3.5" /> New Purchase Return
          </Link>
        )}
      </div>

      {/* DataTables Card */}
      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <TableToolbar pageSize={pageSize} onPageSize={setPageSize} search={tableSearch} onSearch={setTableSearch} />

        <div className="overflow-x-auto">
          <table className="w-full text-xs sm:text-sm">
            <thead className="bg-gray-50 dark:bg-gray-700/40 text-xs text-gray-500 dark:text-gray-400 border-b border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <th className="text-left px-4 py-2.5 font-semibold">Return</th>
                <th className="text-left px-3 py-2.5 font-semibold">Date</th>
                <th className="text-left px-3 py-2.5 font-semibold">Purchase</th>
                <th className="text-left px-3 py-2.5 font-semibold">Supplier</th>
                <th className="text-left px-3 py-2.5 font-semibold">Reason</th>
                <th className="text-right px-3 py-2.5 font-semibold">Total</th>
                <th className="text-right px-3 py-2.5 font-semibold">Refund</th>
                <th className="text-left px-3 py-2.5 font-semibold">Status</th>
                <th className="px-4 py-2.5" />
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={10} className="px-4 py-8 text-center text-gray-400">
                    Loading purchase returns...
                  </td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={10} className="px-4 py-8 text-center text-gray-400">
                    No purchase returns found.
                  </td>
                </tr>
              ) : (
                paginated.map((row, idx) => (
                  <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold whitespace-nowrap">{row.return_no}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{formatDateShort(row.return_date)}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{row.purchase_no}</td>
                    <td className="px-3 py-2.5">{row.supplier_name || '-'}</td>
                    <td className="px-3 py-2.5">{row.reason || '-'}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">{rsMoney(row.total)}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">{rsMoney(row.refund_amount)}</td>
                    <td className="px-3 py-2.5">
                      <span
                        className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold capitalize ${statusBadgeClass(
                          row.status
                        )}`}
                      >
                        {row.status}
                      </span>
                    </td>
                    <td className="px-4 py-2.5 text-right">
                      <button
                        type="button"
                        onClick={() => setViewId(row.id)}
                        className="p-1.5 rounded border border-blue-300 text-blue-600 hover:bg-blue-50 cursor-pointer"
                        title="View"
                      >
                        <Eye className="w-3.5 h-3.5" />
                      </button>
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

      {/* View Detail Modal */}
      {viewId !== null && detailRes?.data && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="w-full max-w-xl bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden">
            <div className="px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700 flex justify-between items-center">
              <h3 className="font-bold text-sm">
                Purchase Return {detailRes.data.return.return_no}
              </h3>
              <button onClick={() => setViewId(null)} className="cursor-pointer">
                <X className="w-4 h-4" />
              </button>
            </div>
            <div className="p-5 space-y-3 text-xs">
              <div className="grid grid-cols-3 gap-2">
                <div>
                  <span className="text-gray-500">Purchase:</span> {detailRes.data.return.purchase_no}
                </div>
                <div>
                  <span className="text-gray-500">Date:</span>{' '}
                  {formatDateShort(detailRes.data.return.return_date)}
                </div>
                <div className="text-right">
                  <span className="text-gray-500">Total:</span>{' '}
                  <strong>{rsMoney(detailRes.data.return.total)}</strong>
                </div>
              </div>
              <table className="w-full border border-[#e6e8ee] dark:border-gray-700">
                <thead className="bg-gray-50 dark:bg-gray-700/50">
                  <tr>
                    <th className="text-center px-3 py-2 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                    <th className="text-left px-3 py-2">Item</th>
                    <th className="text-right px-2 py-2">Qty</th>
                    <th className="text-right px-2 py-2">Rate</th>
                    <th className="text-right px-3 py-2">Total</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {detailRes.data.items.map((it, idx) => (
                    <tr key={it.id}>
                      <td className="px-3 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-3 py-2 font-medium">{it.product_name || 'Item'}</td>
                      <td className="px-2 py-2 text-right">{it.quantity}</td>
                      <td className="px-2 py-2 text-right">{rsMoney(it.unit_price)}</td>
                      <td className="px-3 py-2 text-right font-semibold">
                        {rsMoney(it.total ?? Number(it.quantity) * Number(it.unit_price))}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
