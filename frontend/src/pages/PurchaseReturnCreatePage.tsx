import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { ArrowLeft, RotateCcw } from 'lucide-react';
import { api, ApiError } from '@/lib/api';

interface ReturnablePurchaseItem {
  purchase_item_id: number;
  product_name: string;
  batch_no?: string;
  quantity: number;
  remaining: number;
  unit_price: number;
  return_qty: string;
}

function rsMoney(value: number | string | null | undefined): string {
  const num = Number(value ?? 0);
  if (!Number.isFinite(num)) return 'Rs 0.00';
  return 'Rs ' + num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function formatDateShort(dateStr: string | null | undefined): string {
  if (!dateStr) return '-';
  const d = new Date(dateStr.replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

export function PurchaseReturnCreatePage() {
  const qc = useQueryClient();
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const initialPurchaseId = searchParams.get('purchase_id') || '';

  const [purchaseId, setPurchaseId] = useState(initialPurchaseId);
  const [returnDate, setReturnDate] = useState(new Date().toISOString().slice(0, 10));
  const [refundAmount, setRefundAmount] = useState('0');
  const [reason, setReason] = useState('');
  const [items, setItems] = useState<ReturnablePurchaseItem[]>([]);
  const [loadingItems, setLoadingItems] = useState(false);
  const [error, setError] = useState('');

  const { data } = useQuery({
    queryKey: ['purchase-returns'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          purchases: Array<{ id: number; purchase_no: string; purchase_date: string }>;
        };
      }>('/api/v1/purchase-returns'),
  });

  const purchases = data?.data.purchases ?? [];

  useEffect(() => {
    if (!purchaseId) {
      setItems([]);
      return;
    }
    let cancelled = false;
    setLoadingItems(true);
    api
      .get<{
        ok: boolean;
        items: Array<Omit<ReturnablePurchaseItem, 'return_qty'>>;
      }>(`/api/v1/purchase-returns/items?purchase_id=${encodeURIComponent(purchaseId)}`)
      .then((res) => {
        if (cancelled) return;
        setItems((res.items ?? []).map((it) => ({ ...it, return_qty: '0' })));
      })
      .catch(() => {
        if (!cancelled) setItems([]);
      })
      .finally(() => {
        if (!cancelled) setLoadingItems(false);
      });
    return () => {
      cancelled = true;
    };
  }, [purchaseId]);

  const saveMut = useMutation({
    mutationFn: () =>
      api.post<{ ok: boolean; message: string; id: number }>('/api/v1/purchase-returns', {
        purchase_id: Number(purchaseId),
        return_date: returnDate,
        reason,
        refund_amount: Number(refundAmount || 0),
        items: items.map((it) => ({
          purchase_item_id: it.purchase_item_id,
          quantity: Number(it.return_qty || 0),
        })),
      }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['purchase-returns'] });
      void qc.invalidateQueries({ queryKey: ['purchases'] });
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['suppliers'] });
      navigate('/purchase-returns');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Return could not be saved.'),
  });

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/purchase_returns/form.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">
            New Purchase Return
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Return received goods to the supplier. Stock is deducted and the supplier balance is reduced.
          </div>
        </div>
        <Link
          to="/purchase-returns"
          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium text-gray-700 dark:text-gray-200"
        >
          <ArrowLeft className="w-3.5 h-3.5" /> Back
        </Link>
      </div>

      {error && (
        <div className="p-3 rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-xs">
          {error}
        </div>
      )}

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setError('');
          saveMut.mutate();
        }}
        className="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start"
      >
        {/* Left 8 columns: Return details + Items to return */}
        <div className="lg:col-span-8 space-y-4">
          {/* Card 1: Return details */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Return details</h6>
            </div>
            <div className="p-4 space-y-3 text-sm">
              <div className="grid grid-cols-1 md:grid-cols-12 gap-3">
                <div className="md:col-span-6">
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Purchase bill
                  </label>
                  <select
                    required
                    value={purchaseId}
                    onChange={(e) => setPurchaseId(e.target.value)}
                    className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  >
                    <option value="">Select purchase</option>
                    {purchases.map((p) => (
                      <option key={p.id} value={String(p.id)}>
                        {p.purchase_no} · {formatDateShort(p.purchase_date)}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="md:col-span-3">
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Return date
                  </label>
                  <input
                    type="date"
                    required
                    value={returnDate}
                    onChange={(e) => setReturnDate(e.target.value)}
                    className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>

                <div className="md:col-span-3">
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Refund amount
                  </label>
                  <input
                    type="number"
                    step="0.01"
                    min="0"
                    value={refundAmount}
                    onChange={(e) => setRefundAmount(e.target.value)}
                    className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Reason
                </label>
                <input
                  type="text"
                  maxLength={255}
                  value={reason}
                  onChange={(e) => setReason(e.target.value)}
                  placeholder="Damaged goods, wrong item, quality issue..."
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>
            </div>
          </div>

          {/* Card 2: Items to return */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Items to return</h6>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-xs sm:text-sm">
                <thead className="bg-gray-50 dark:bg-gray-700/40 text-xs text-gray-500 border-b border-[#e6e8ee] dark:border-gray-700">
                  <tr>
                    <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                    <th className="text-left px-4 py-2.5 font-semibold">Product</th>
                    <th className="text-left px-3 py-2.5 font-semibold">Batch</th>
                    <th className="text-right px-3 py-2.5 font-semibold">Purchased</th>
                    <th className="text-right px-3 py-2.5 font-semibold">Returnable</th>
                    <th className="text-right px-3 py-2.5 font-semibold">Price</th>
                    <th className="text-left px-4 py-2.5 font-semibold w-[14%]">Return qty</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {loadingItems ? (
                    <tr>
                      <td colSpan={7} className="px-4 py-6 text-center text-gray-400">
                        Loading purchase items...
                      </td>
                    </tr>
                  ) : !purchaseId ? (
                    <tr>
                      <td colSpan={7} className="px-4 py-6 text-center text-gray-400">
                        Select a received purchase to see its items.
                      </td>
                    </tr>
                  ) : items.length === 0 ? (
                    <tr>
                      <td colSpan={7} className="px-4 py-6 text-center text-gray-400">
                        No returnable items found.
                      </td>
                    </tr>
                  ) : (
                    items.map((it, idx) => (
                      <tr key={it.purchase_item_id}>
                        <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                        <td className="px-4 py-2.5">{it.product_name}</td>
                        <td className="px-3 py-2.5 whitespace-nowrap">{it.batch_no || '-'}</td>
                        <td className="px-3 py-2.5 text-right whitespace-nowrap">
                          {Number(it.quantity || 0).toFixed(4)}
                        </td>
                        <td className="px-3 py-2.5 text-right whitespace-nowrap">
                          {Number(it.remaining || 0).toFixed(4)}
                        </td>
                        <td className="px-3 py-2.5 text-right whitespace-nowrap">
                          {rsMoney(it.unit_price)}
                        </td>
                        <td className="px-4 py-2">
                          <input
                            type="number"
                            step="0.0001"
                            min="0"
                            max={it.remaining}
                            value={it.return_qty}
                            onChange={(e) =>
                              setItems((prev) =>
                                prev.map((r, i) => (i === idx ? { ...r, return_qty: e.target.value } : r))
                              )
                            }
                            className="w-full h-8 px-2 text-xs rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                          />
                        </td>
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </div>
        </div>

        {/* Right 4 columns: Confirm return */}
        <div className="lg:col-span-4">
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Confirm return</h6>
            </div>
            <div className="p-4 space-y-3">
              <div className="p-3 rounded-lg bg-[#cff4fc] dark:bg-sky-900/30 border border-[#9eeaf9] dark:border-sky-800 text-[#055160] dark:text-sky-200 text-xs leading-relaxed">
                Only quantities that have not already been returned can be selected. Returns are recorded permanently and audited.
              </div>
              <button
                type="submit"
                disabled={saveMut.isPending}
                className="w-full py-2.5 px-4 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-sm font-semibold inline-flex items-center justify-center gap-1.5 cursor-pointer"
              >
                <RotateCcw className="w-4 h-4" />
                {saveMut.isPending ? 'Recording...' : 'Record Purchase Return'}
              </button>
            </div>
          </div>
        </div>
      </form>
    </div>
  );
}
