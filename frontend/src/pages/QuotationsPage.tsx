import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Eye, Pen, Plus, Printer, X } from 'lucide-react';
import { api } from '@/lib/api';
import { TablePagination, TableToolbar, rsMoney } from '@/components/DataTableControls';

interface QuotationRow {
  id: number;
  quotation_no: string;
  quotation_date: string;
  expiry_date?: string | null;
  customer_id?: number | null;
  customer_name?: string | null;
  total: number;
  status: string;
  sale_invoice_no?: string | null;
  notes?: string | null;
}

const PRINT_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

function formatDateShort(dateStr: string | null | undefined): string {
  if (!dateStr) return '-';
  const d = new Date(dateStr.replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

export function QuotationsPage() {
  const qc = useQueryClient();
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [viewId, setViewId] = useState<number | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ['quotations'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          quotations: QuotationRow[];
          permissions: { create: boolean; edit: boolean };
        };
      }>('/api/v1/quotations'),
  });

  const { data: detailRes } = useQuery({
    queryKey: ['quotations', 'detail', viewId],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          quotation: QuotationRow;
          items: Array<{ id: number; product_id: number; product_name?: string; quantity: number; unit_price: number; discount_percent: number; total: number }>;
        };
      }>(`/api/v1/quotations/${viewId}`),
    enabled: viewId !== null,
  });

  const statusMut = useMutation({
    mutationFn: ({ id, status }: { id: number; status: string }) =>
      api.post(`/api/v1/quotations/${id}/status`, { status }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['quotations'] });
      void qc.invalidateQueries({ queryKey: ['quotations', 'detail', viewId] });
    },
  });

  const rows = data?.data.quotations ?? [];
  const perms = data?.data.permissions ?? { create: false, edit: false };

  const filtered = useMemo(() => {
    const q = tableSearch.trim().toLowerCase();
    if (!q) return rows;
    return rows.filter(
      (r) =>
        r.quotation_no.toLowerCase().includes(q) ||
        (r.customer_name || 'Cash Sales').toLowerCase().includes(q) ||
        r.status.toLowerCase().includes(q) ||
        (r.sale_invoice_no ?? '').toLowerCase().includes(q)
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

  const statusBadge = (st: string) => {
    switch (st) {
      case 'accepted':
      case 'converted':
        return 'bg-[#198754] text-white';
      case 'sent':
        return 'bg-[#0d6efd] text-white';
      case 'rejected':
      case 'cancelled':
        return 'bg-[#dc3545] text-white';
      default:
        return 'bg-[#6c757d] text-white';
    }
  };

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/quotations/index.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">Quotations</h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Prepare quotation estimates and convert accepted ones into sales.
          </div>
        </div>
        {perms.create && (
          <Link
            to="/quotations/create"
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-semibold shadow-xs"
          >
            <Plus className="w-3.5 h-3.5" /> New Quotation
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
                <th className="text-left px-4 py-2.5 font-semibold">Quotation</th>
                <th className="text-left px-3 py-2.5 font-semibold">Date</th>
                <th className="text-left px-3 py-2.5 font-semibold">Expiry</th>
                <th className="text-left px-3 py-2.5 font-semibold">Customer</th>
                <th className="text-right px-3 py-2.5 font-semibold">Total</th>
                <th className="text-left px-3 py-2.5 font-semibold">Status</th>
                <th className="text-left px-3 py-2.5 font-semibold">Converted invoice</th>
                <th className="px-4 py-2.5" />
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr><td colSpan={9} className="px-4 py-8 text-center text-gray-400">Loading quotations...</td></tr>
              ) : paginated.length === 0 ? (
                <tr><td colSpan={9} className="px-4 py-8 text-center text-gray-400">No quotations found.</td></tr>
              ) : (
                paginated.map((row, idx) => (
                  <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold whitespace-nowrap">{row.quotation_no}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{formatDateShort(row.quotation_date)}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{formatDateShort(row.expiry_date)}</td>
                    <td className="px-3 py-2.5">{row.customer_name || 'Cash Sales'}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">{rsMoney(row.total)}</td>
                    <td className="px-3 py-2.5">
                      <span className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold capitalize ${statusBadge(row.status)}`}>
                        {row.status}
                      </span>
                    </td>
                    <td className="px-3 py-2.5 text-xs">{row.sale_invoice_no || '-'}</td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      <div className="inline-flex items-center gap-1">
                        <button
                          type="button"
                          onClick={() => setViewId(row.id)}
                          className="p-1.5 rounded border border-blue-300 text-blue-600 hover:bg-blue-50 cursor-pointer"
                          title="View"
                        >
                          <Eye className="w-3.5 h-3.5" />
                        </button>
                        {perms.edit && (row.status === 'draft' || row.status === 'sent') && (
                          <Link
                            to={`/quotations/${row.id}/edit`}
                            className="p-1.5 rounded border border-gray-300 text-gray-600 hover:bg-gray-100 inline-flex items-center justify-center"
                            title="Edit"
                          >
                            <Pen className="w-3.5 h-3.5" />
                          </Link>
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

      {/* View Detail Modal */}
      {viewId !== null && detailRes?.data && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="w-full max-w-2xl bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden">
            <div className="px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700 flex justify-between items-center">
              <h3 className="font-bold text-sm">
                Quotation {detailRes.data.quotation.quotation_no}
              </h3>
              <button onClick={() => setViewId(null)} className="cursor-pointer"><X className="w-4 h-4" /></button>
            </div>
            <div className="p-5 space-y-3 text-xs">
              <div className="grid grid-cols-3 gap-2">
                <div><span className="text-gray-500">Customer:</span> {detailRes.data.quotation.customer_name || 'Cash Sales'}</div>
                <div><span className="text-gray-500">Date:</span> {formatDateShort(detailRes.data.quotation.quotation_date)}</div>
                <div className="text-right"><span className="text-gray-500">Total:</span> <strong>{rsMoney(detailRes.data.quotation.total)}</strong></div>
              </div>
              <table className="w-full border border-[#e6e8ee] dark:border-gray-700">
                <thead className="bg-gray-50 dark:bg-gray-700/50">
                  <tr>
                    <th className="text-center px-3 py-2 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                    <th className="text-left px-3 py-2">Item</th>
                    <th className="text-right px-2 py-2">Qty</th>
                    <th className="text-right px-2 py-2">Price</th>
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
                      <td className="px-3 py-2 text-right font-semibold">{rsMoney(it.total)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
              <div className="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-[#e6e8ee] dark:border-gray-700">
                {perms.edit && detailRes.data.quotation.status !== 'converted' && (
                  <div className="flex gap-1.5">
                    {(['sent', 'accepted', 'rejected', 'cancelled'] as const).map((st) => (
                      <button
                        key={st}
                        type="button"
                        onClick={() => statusMut.mutate({ id: detailRes.data.quotation.id, status: st })}
                        className="px-2.5 py-1 rounded border border-gray-300 dark:border-gray-600 hover:bg-gray-100 dark:hover:bg-gray-700 capitalize cursor-pointer"
                      >
                        Mark {st}
                      </button>
                    ))}
                  </div>
                )}
                <a
                  href={`${PRINT_ORIGIN}/quotations/${detailRes.data.quotation.id}/print`}
                  target="_blank"
                  rel="noreferrer"
                  className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded bg-[#8a4b18] text-white font-semibold ml-auto"
                >
                  <Printer className="w-3.5 h-3.5" /> Print
                </a>
              </div>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
