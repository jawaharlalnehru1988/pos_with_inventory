import React, { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { ArrowLeft, Pen, Trash2 } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { StockTabs } from '@/components/StockTabs';

interface TransferDetail {
  id: number;
  transfer_no: string;
  transfer_date: string;
  from_location: string;
  to_location: string;
  status: string;
  notes?: string | null;
}

interface TransferItem {
  id: number;
  product_name: string;
  sku?: string | null;
  batch_no?: string | null;
  allocation_summary?: string | null;
  source_location?: string | null;
  quantity: number;
  unit_symbol?: string | null;
  base_quantity?: number;
  base_unit_symbol?: string | null;
  conversion_factor?: number;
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

export function StockTransferViewPage() {
  const { id } = useParams<{ id: string }>();
  const transferId = Number(id ?? 0);
  const navigate = useNavigate();
  const qc = useQueryClient();
  const [error, setError] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['stock', 'transfers', 'detail', transferId],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          transfer: TransferDetail;
          items: TransferItem[];
          can_edit: boolean;
          can_delete: boolean;
        };
      }>(`/api/v1/stock/transfers/${transferId}`),
    enabled: transferId > 0,
  });

  const deleteMut = useMutation({
    mutationFn: () =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/stock/transfers/${transferId}/delete`, {
        reason: 'Cancelled from transfer detail',
      }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      navigate('/stock/transfers');
    },
    onError: (e) =>
      setError(e instanceof ApiError ? e.message : 'Stock transfer could not be cancelled.'),
  });

  const transfer = data?.data.transfer;
  const items = data?.data.items ?? [];
  const canEdit = data?.data.can_edit ?? false;
  const canDelete = data?.data.can_delete ?? false;

  return (
    <div className="space-y-4">
      <StockTabs active="transfers" />

      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            {transfer?.transfer_no || 'Stock Transfer'}
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Completed stock transfer record.
          </div>
        </div>
        <div className="flex items-center gap-2">
          {canEdit && transfer && (
            <Link
              to={`/stock/transfers/${transfer.id}/edit`}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-[#0d6efd] text-[#0d6efd] hover:bg-[#0d6efd] hover:text-white text-xs font-medium transition-colors"
            >
              <Pen className="w-3.5 h-3.5" /> Edit transfer
            </Link>
          )}
          {canDelete && transfer && (
            <button
              type="button"
              disabled={deleteMut.isPending}
              onClick={() => {
                if (
                  window.confirm(
                    `Cancel transfer "${transfer.transfer_no}"? Source and destination stock will be restored and the record hidden from normal screens.`
                  )
                ) {
                  deleteMut.mutate();
                }
              }}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-[#dc3545] text-[#dc3545] hover:bg-[#dc3545] hover:text-white text-xs font-medium transition-colors cursor-pointer"
            >
              <Trash2 className="w-3.5 h-3.5" /> Cancel transfer
            </button>
          )}
          <Link
            to="/stock/transfers"
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium text-gray-700 dark:text-gray-200"
          >
            <ArrowLeft className="w-3.5 h-3.5" /> Back
          </Link>
        </div>
      </div>

      {error && (
        <div className="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs">
          {error}
        </div>
      )}

      {isLoading ? (
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 p-6 text-center text-gray-400 text-sm">
          Loading transfer details...
        </div>
      ) : !transfer ? (
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 p-6 text-center text-gray-400 text-sm">
          Stock transfer not found.
        </div>
      ) : (
        <>
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
              <div>
                <div className="text-xs text-gray-500">Date</div>
                <strong className="text-gray-900 dark:text-white">{transfer.transfer_date}</strong>
              </div>
              <div>
                <div className="text-xs text-gray-500">From</div>
                <strong className="text-gray-900 dark:text-white">{transfer.from_location}</strong>
              </div>
              <div>
                <div className="text-xs text-gray-500">To</div>
                <strong className="text-gray-900 dark:text-white">{transfer.to_location}</strong>
              </div>
              <div>
                <div className="text-xs text-gray-500 mb-0.5">Status</div>
                <span
                  className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold capitalize ${statusBadgeClass(
                    transfer.status
                  )}`}
                >
                  {transfer.status}
                </span>
              </div>
              {transfer.notes && (
                <div className="sm:col-span-2 lg:col-span-4">
                  <div className="text-xs text-gray-500">Notes</div>
                  <div className="text-gray-800 dark:text-gray-200">{transfer.notes}</div>
                </div>
              )}
            </div>
          </div>

          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="overflow-x-auto">
              <table className="w-full text-xs sm:text-sm">
                <thead className="bg-gray-50/70 dark:bg-gray-700/40 text-[11px] uppercase tracking-wide text-gray-500 border-b border-[#e6e8ee] dark:border-gray-700">
                  <tr>
                    <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                    <th className="text-left px-4 py-2.5 font-semibold">Product</th>
                    <th className="text-left px-3 py-2.5 font-semibold">Batch</th>
                    <th className="text-left px-3 py-2.5 font-semibold">Source location</th>
                    <th className="text-right px-3 py-2.5 font-semibold">Transferred</th>
                    <th className="text-right px-4 py-2.5 font-semibold">Base stock used</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {items.map((item, idx) => (
                    <tr key={item.id}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2.5">
                        <div className="font-semibold text-gray-900 dark:text-white">{item.product_name}</div>
                        <div className="text-[11px] text-gray-500">{item.sku || 'No SKU'}</div>
                      </td>
                      <td className="px-3 py-2.5">
                        <div>{item.batch_no || '-'}</div>
                        {item.allocation_summary && (
                          <div className="text-[11px] text-gray-500">From: {item.allocation_summary}</div>
                        )}
                      </td>
                      <td className="px-3 py-2.5">{item.source_location || '-'}</td>
                      <td className="px-3 py-2.5 text-right whitespace-nowrap">
                        {fmtNum(item.quantity, 2)} {item.unit_symbol || ''}
                      </td>
                      <td className="px-4 py-2.5 text-right whitespace-nowrap">
                        {Number(item.base_quantity ?? 0) > 0 ? (
                          <>
                            <div>
                              {fmtNum(item.base_quantity, 4)} {item.base_unit_symbol || ''}
                            </div>
                            <div className="text-[11px] text-gray-500">
                              factor {fmtNum(item.conversion_factor, 4)}
                            </div>
                          </>
                        ) : (
                          <span className="text-gray-400">-</span>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </>
      )}
    </div>
  );
}
