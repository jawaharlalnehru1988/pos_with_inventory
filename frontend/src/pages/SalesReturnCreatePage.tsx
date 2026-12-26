import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { ArrowLeft, RotateCcw } from 'lucide-react';
import { api, ApiError } from '@/lib/api';

interface ReturnableItem {
  sale_item_id: number;
  product_name: string;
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

export function SalesReturnCreatePage() {
  const qc = useQueryClient();
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const initialSaleId = searchParams.get('sale_id') || '';

  const [saleId, setSaleId] = useState(initialSaleId);
  const [returnDate, setReturnDate] = useState(new Date().toISOString().slice(0, 10));
  const [refundAmount, setRefundAmount] = useState('0');
  const [reason, setReason] = useState('');
  const [items, setItems] = useState<ReturnableItem[]>([]);
  const [loadingItems, setLoadingItems] = useState(false);
  const [error, setError] = useState('');

  const { data } = useQuery({
    queryKey: ['sales-returns'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          sales: Array<{
            id: number;
            invoice_no: string;
            sale_date: string;
            customer_name?: string | null;
            total: number;
          }>;
        };
      }>('/api/v1/sales-returns'),
  });

  const sales = data?.data.sales ?? [];

  useEffect(() => {
    if (!saleId) {
      setItems([]);
      return;
    }
    let cancelled = false;
    setLoadingItems(true);
    api
      .get<{
        ok: boolean;
        items: Array<Omit<ReturnableItem, 'return_qty'>>;
      }>(`/api/v1/sales-returns/items?sale_id=${encodeURIComponent(saleId)}`)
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
  }, [saleId]);

  const saveMut = useMutation({
    mutationFn: () =>
      api.post<{ ok: boolean; message: string; id: number }>('/api/v1/sales-returns', {
        sale_id: Number(saleId),
        return_date: returnDate,
        reason,
        refund_amount: Number(refundAmount || 0),
        items: items.map((it) => ({
          sale_item_id: it.sale_item_id,
          quantity: Number(it.return_qty || 0),
        })),
      }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['sales-returns'] });
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['dashboard'] });
      navigate('/sales-returns');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Return could not be saved.'),
  });

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/sales_returns/form.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">
            New Sales Return
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Return goods from a completed invoice. Stock is restored to its original batch.
          </div>
        </div>
        <Link
          to="/sales-returns"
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
                    Invoice
                  </label>
                  <select
                    required
                    value={saleId}
                    onChange={(e) => setSaleId(e.target.value)}
                    className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  >
                    <option value="">Select invoice</option>
                    {sales.map((s) => (
                      <option key={s.id} value={String(s.id)}>
                        {s.invoice_no} · {s.customer_name || 'Walk-in Customer'} · {rsMoney(s.total)}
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
                  placeholder="Customer changed mind, damaged item, weight mismatch..."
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
                    <th className="text-right px-3 py-2.5 font-semibold">Returnable</th>
                    <th className="text-right px-3 py-2.5 font-semibold">Price</th>
                    <th className="text-left px-4 py-2.5 font-semibold w-[18%]">Return qty</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {loadingItems ? (
                    <tr>
                      <td colSpan={5} className="px-4 py-6 text-center text-gray-400">
                        Loading invoice items...
                      </td>
                    </tr>
                  ) : !saleId ? (
                    <tr>
                      <td colSpan={5} className="px-4 py-6 text-center text-gray-400">
                        Select an invoice to see its items.
                      </td>
                    </tr>
                  ) : items.length === 0 ? (
                    <tr>
                      <td colSpan={5} className="px-4 py-6 text-center text-gray-400">
                        No returnable items found.
                      </td>
                    </tr>
                  ) : (
                    items.map((it, idx) => (
                      <tr key={it.sale_item_id}>
                        <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                        <td className="px-4 py-2.5">{it.product_name}</td>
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
                Return quantities cannot exceed the quantity sold minus any previous returns. Each return is audited.
              </div>
              <button
                type="submit"
                disabled={saveMut.isPending}
                className="w-full py-2.5 px-4 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-sm font-semibold inline-flex items-center justify-center gap-1.5 cursor-pointer"
              >
                <RotateCcw className="w-4 h-4" />
                {saveMut.isPending ? 'Recording...' : 'Record Sales Return'}
              </button>
            </div>
          </div>
        </div>
      </form>
    </div>
  );
}
