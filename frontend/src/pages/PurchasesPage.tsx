import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Eye, FileUp, PenSquare, Plus, Printer, Trash2, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { TablePagination, TableToolbar, rsMoney } from '@/components/DataTableControls';

interface PurchaseRow {
  id: number;
  purchase_no: string;
  supplier_bill_no: string | null;
  supplier_name?: string | null;
  purchase_date: string;
  status: string;
  total: number;
  paid_amount: number;
  balance: number;
  payment_status: string;
}

const LEGACY_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

function formatDateShort(dateStr: string | null | undefined): string {
  if (!dateStr) return '-';
  const d = new Date(dateStr.replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

function statusBadgeClass(st: string): string {
  const s = st.toLowerCase();
  if (s === 'received' || s === 'paid' || s === 'completed') return 'bg-[#198754] text-white';
  if (s === 'partial' || s === 'draft' || s === 'pending') return 'bg-[#ffc107] text-gray-900';
  if (s === 'unpaid' || s === 'cancelled') return 'bg-[#dc3545] text-white';
  return 'bg-[#6c757d] text-white';
}

export function PurchasesPage({ initialView: _initialView = 'list' }: { initialView?: 'list' | 'new' }) {
  const qc = useQueryClient();
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [detailId, setDetailId] = useState<number | null>(null);
  const [feedback, setFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);

  const { data: listRes, isLoading } = useQuery({
    queryKey: ['purchases'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          purchases: PurchaseRow[];
          permissions: { create: boolean; edit: boolean; delete?: boolean };
        };
      }>('/api/v1/purchases'),
  });

  const { data: detailRes } = useQuery({
    queryKey: ['purchases', 'detail', detailId],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          purchase: PurchaseRow & {
            notes?: string;
            subtotal?: number;
            cgst_amount?: number;
            sgst_amount?: number;
            igst_amount?: number;
          };
          items: Array<{
            id: number;
            product_name?: string;
            quantity: number;
            unit_price: number;
            total: number;
            batch_no?: string;
          }>;
        };
      }>(`/api/v1/purchases/${detailId}`),
    enabled: detailId !== null,
  });

  const deleteMut = useMutation({
    mutationFn: (id: number) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/purchases/${id}/delete`, {
        reason: 'Deleted from purchase list',
      }),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['purchases'] });
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['suppliers'] });
      setFeedback({ type: 'ok', text: res.message || 'Purchase bill deleted.' });
    },
    onError: (e) =>
      setFeedback({ type: 'err', text: e instanceof ApiError ? e.message : 'Purchase bill could not be deleted.' }),
  });

  const purchases = listRes?.data.purchases ?? [];
  const perms = listRes?.data.permissions ?? { create: false, edit: false, delete: false };
  const canDelete = perms.delete ?? perms.edit;

  const filtered = useMemo(() => {
    const q = tableSearch.trim().toLowerCase();
    if (!q) return purchases;
    return purchases.filter(
      (p) =>
        p.purchase_no.toLowerCase().includes(q) ||
        (p.supplier_bill_no ?? '').toLowerCase().includes(q) ||
        (p.supplier_name || 'Walk-in Supplier').toLowerCase().includes(q) ||
        p.status.toLowerCase().includes(q) ||
        p.payment_status.toLowerCase().includes(q)
    );
  }, [purchases, tableSearch]);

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
      {/* Header Row (1:1 with resources/views/purchases/index.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">
            Purchase History
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            All supplier bills recorded in the system.
          </div>
        </div>
        {perms.create && (
          <div className="flex flex-wrap items-center gap-2">
            <Link
              to="/purchases/import"
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-[#0d6efd] text-[#0d6efd] hover:bg-blue-50 dark:hover:bg-blue-950/30 text-xs font-semibold"
            >
              <FileUp className="w-3.5 h-3.5" /> Import Supplier Bill
            </Link>
            <Link
              to="/purchases/new"
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-semibold shadow-xs"
            >
              <Plus className="w-3.5 h-3.5" /> New Purchase
            </Link>
          </div>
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

      {/* DataTables Card */}
      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <TableToolbar pageSize={pageSize} onPageSize={setPageSize} search={tableSearch} onSearch={setTableSearch} />

        <div className="overflow-x-auto">
          <table className="w-full text-xs sm:text-sm">
            <thead className="bg-gray-50 dark:bg-gray-700/40 text-xs text-gray-500 dark:text-gray-400 border-b border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <th className="text-left px-4 py-2.5 font-semibold">Purchase</th>
                <th className="text-left px-3 py-2.5 font-semibold">Supplier bill no.</th>
                <th className="text-left px-3 py-2.5 font-semibold">Date</th>
                <th className="text-left px-3 py-2.5 font-semibold">Supplier</th>
                <th className="text-right px-3 py-2.5 font-semibold">Total</th>
                <th className="text-right px-3 py-2.5 font-semibold">Paid</th>
                <th className="text-right px-3 py-2.5 font-semibold">Balance</th>
                <th className="text-left px-3 py-2.5 font-semibold">Status</th>
                <th className="text-left px-3 py-2.5 font-semibold">Payment</th>
                <th className="px-4 py-2.5" />
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={11} className="px-4 py-8 text-center text-gray-400">
                    Loading purchases...
                  </td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={11} className="px-4 py-8 text-center text-gray-400">
                    No purchases found.
                  </td>
                </tr>
              ) : (
                paginated.map((row, idx) => (
                  <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold whitespace-nowrap">{row.purchase_no}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{row.supplier_bill_no || '-'}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{formatDateShort(row.purchase_date)}</td>
                    <td className="px-3 py-2.5">{row.supplier_name || 'Walk-in Supplier'}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">{rsMoney(row.total)}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">{rsMoney(row.paid_amount)}</td>
                    <td className="px-3 py-2.5 text-right font-semibold whitespace-nowrap">
                      {rsMoney(row.balance)}
                    </td>
                    <td className="px-3 py-2.5">
                      <span
                        className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold capitalize ${statusBadgeClass(
                          row.status
                        )}`}
                      >
                        {row.status}
                      </span>
                    </td>
                    <td className="px-3 py-2.5">
                      <span
                        className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold capitalize ${statusBadgeClass(
                          row.payment_status
                        )}`}
                      >
                        {row.payment_status}
                      </span>
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      <div className="inline-flex items-center gap-1">
                        <button
                          type="button"
                          onClick={() => setDetailId(row.id)}
                          className="p-1.5 rounded border border-blue-300 text-blue-600 hover:bg-blue-50 cursor-pointer"
                          title="View"
                        >
                          <Eye className="w-3.5 h-3.5" />
                        </button>
                        <a
                          href={`${LEGACY_ORIGIN}/purchases/${row.id}/print`}
                          target="_blank"
                          rel="noreferrer"
                          className="p-1.5 rounded border border-gray-300 text-gray-600 hover:bg-gray-100 inline-flex items-center justify-center"
                          title="Print"
                        >
                          <Printer className="w-3.5 h-3.5" />
                        </a>
                        {perms.edit && (row.status === 'draft' || row.status === 'received') && (
                          <Link
                            to={`/purchases/${row.id}/edit`}
                            className="p-1.5 rounded border border-gray-300 text-gray-600 hover:bg-gray-100 inline-flex items-center justify-center"
                            title="Edit"
                          >
                            <PenSquare className="w-3.5 h-3.5" />
                          </Link>
                        )}
                        {canDelete &&
                          (row.status === 'draft' || row.status === 'received' || row.status === 'cancelled') && (
                            <button
                              type="button"
                              disabled={deleteMut.isPending}
                              onClick={() => {
                                if (
                                  window.confirm(
                                    `PERMANENTLY delete purchase bill ${row.purchase_no}? Stock, supplier balance and linked payments will be reversed. This cannot be undone.`
                                  )
                                ) {
                                  deleteMut.mutate(row.id);
                                }
                              }}
                              className="p-1.5 rounded border border-[#dc3545] text-[#dc3545] hover:bg-red-50 cursor-pointer disabled:opacity-50"
                              title="Delete"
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

      {/* View Detail Modal */}
      {detailId !== null && detailRes?.data && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="w-full max-w-2xl bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden">
            <div className="px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700 flex justify-between items-center">
              <h3 className="font-bold text-sm">
                {detailRes.data.purchase.purchase_no} · {detailRes.data.purchase.supplier_name || 'Walk-in Supplier'}
              </h3>
              <button onClick={() => setDetailId(null)} className="cursor-pointer">
                <X className="w-4 h-4" />
              </button>
            </div>
            <div className="p-5 space-y-3 text-xs">
              <div className="grid grid-cols-3 gap-2">
                <div>
                  <span className="text-gray-500">Date:</span>{' '}
                  {formatDateShort(detailRes.data.purchase.purchase_date)}
                </div>
                <div>
                  <span className="text-gray-500">Status:</span>{' '}
                  <strong className="capitalize">{detailRes.data.purchase.status}</strong>
                </div>
                <div className="text-right">
                  <span className="text-gray-500">Total:</span>{' '}
                  <strong>{rsMoney(detailRes.data.purchase.total)}</strong>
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
                      <td className="px-3 py-2 text-right font-semibold">{rsMoney(it.total)}</td>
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
