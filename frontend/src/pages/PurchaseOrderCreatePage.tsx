import React, { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate } from 'react-router-dom';
import { ArrowLeft, Plus, Save, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';

interface OrderItemDraft {
  product_id: string;
  unit_id: string;
  quantity: string;
  unit_price: string;
}

function num(v: string | number | undefined): number {
  const n = parseFloat(String(v ?? '0'));
  return Number.isFinite(n) ? n : 0;
}

const emptyItem = (defaultUnitId = '1'): OrderItemDraft => ({
  product_id: '',
  unit_id: defaultUnitId,
  quantity: '1',
  unit_price: '0',
});

export function PurchaseOrderCreatePage() {
  const qc = useQueryClient();
  const navigate = useNavigate();

  const [supplierId, setSupplierId] = useState('0');
  const [orderDate, setOrderDate] = useState(new Date().toISOString().slice(0, 10));
  const [expectedDate, setExpectedDate] = useState('');
  const [status, setStatus] = useState<'draft' | 'ordered'>('draft');
  const [notes, setNotes] = useState('');
  const [items, setItems] = useState<OrderItemDraft[]>([emptyItem()]);
  const [error, setError] = useState('');

  const { data } = useQuery({
    queryKey: ['purchase-orders'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          suppliers: Array<{ id: number; name: string }>;
          products: Array<{
            id: number;
            name: string;
            sku?: string | null;
            purchase_price: number;
            base_unit_id?: number;
          }>;
          units: Array<{ id: number; name: string }>;
        };
      }>('/api/v1/purchase-orders'),
  });

  const suppliers = data?.data.suppliers ?? [];
  const products = data?.data.products ?? [];
  const units = data?.data.units ?? [];
  const defaultUnitId = units[0] ? String(units[0].id) : '1';

  const orderTotal = useMemo(
    () => items.reduce((sum, r) => sum + num(r.quantity) * num(r.unit_price), 0),
    [items]
  );

  const saveMut = useMutation({
    mutationFn: () =>
      api.post<{ ok: boolean; message: string; id: number }>('/api/v1/purchase-orders', {
        supplier_id: Number(supplierId || 0),
        order_date: orderDate,
        expected_date: expectedDate,
        status,
        notes,
        items: items
          .filter((i) => Number(i.product_id) > 0)
          .map((i) => ({
            product_id: Number(i.product_id),
            unit_id: Number(i.unit_id || defaultUnitId),
            quantity: num(i.quantity),
            unit_price: num(i.unit_price),
          })),
      }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['purchase-orders'] });
      navigate('/purchase-orders');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Purchase order could not be saved.'),
  });

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/purchase_orders/form.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">
            New Purchase Order
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Prepare an order. Stock is only affected when the order is received.
          </div>
        </div>
        <Link
          to="/purchase-orders"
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
        {/* Left 8 columns: Order details + Order items */}
        <div className="lg:col-span-8 space-y-4">
          {/* Card 1: Order details */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Order details</h6>
            </div>
            <div className="p-4">
              <div className="grid grid-cols-1 md:grid-cols-12 gap-3 text-sm">
                <div className="md:col-span-5">
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Supplier
                  </label>
                  <select
                    value={supplierId}
                    onChange={(e) => setSupplierId(e.target.value)}
                    className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  >
                    <option value="0">Walk-in Supplier</option>
                    {suppliers.map((s) => (
                      <option key={s.id} value={String(s.id)}>
                        {s.name}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="md:col-span-3">
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Order date
                  </label>
                  <input
                    type="date"
                    required
                    value={orderDate}
                    onChange={(e) => setOrderDate(e.target.value)}
                    className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>

                <div className="md:col-span-2">
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Expected date
                  </label>
                  <input
                    type="date"
                    value={expectedDate}
                    onChange={(e) => setExpectedDate(e.target.value)}
                    className="w-full h-9 px-2 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>

                <div className="md:col-span-2">
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Status
                  </label>
                  <select
                    value={status}
                    onChange={(e) => setStatus(e.target.value as 'draft' | 'ordered')}
                    className="w-full h-9 px-2 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  >
                    <option value="draft">Draft</option>
                    <option value="ordered">Ordered</option>
                  </select>
                </div>
              </div>
            </div>
          </div>

          {/* Card 2: Order items */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex items-center justify-between">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Order items</h6>
              <button
                type="button"
                onClick={() => setItems((prev) => [...prev, emptyItem(defaultUnitId)])}
                className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border border-[#0d6efd] text-[#0d6efd] hover:bg-blue-50 dark:hover:bg-blue-950/30 text-xs font-medium cursor-pointer"
              >
                <Plus className="w-3.5 h-3.5" /> Add item
              </button>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-xs">
                <thead className="bg-gray-50 dark:bg-gray-700/40 text-xs text-gray-500 border-b border-[#e6e8ee] dark:border-gray-700">
                  <tr>
                    <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                    <th className="text-left px-3.5 py-2.5 font-semibold">Product</th>
                    <th className="text-left px-2 py-2.5 font-semibold w-[16%]">Unit</th>
                    <th className="text-left px-2 py-2.5 font-semibold w-[12%]">Qty</th>
                    <th className="text-left px-2 py-2.5 font-semibold w-[16%]">Price</th>
                    <th className="text-right px-2 py-2.5 font-semibold w-[16%]">Amount</th>
                    <th className="w-10 px-2 py-2.5" />
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {items.map((row, idx) => (
                    <tr key={idx}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-3.5 py-2">
                        <select
                          required
                          value={row.product_id}
                          onChange={(e) => {
                            const pid = e.target.value;
                            const prod = products.find((p) => String(p.id) === pid);
                            setItems((prev) =>
                              prev.map((r, i) =>
                                i === idx
                                  ? {
                                      ...r,
                                      product_id: pid,
                                      unit_price:
                                        prod && num(r.unit_price) === 0
                                          ? String(prod.purchase_price ?? 0)
                                          : r.unit_price,
                                      unit_id: prod?.base_unit_id ? String(prod.base_unit_id) : r.unit_id,
                                    }
                                  : r
                              )
                            );
                          }}
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        >
                          <option value="">Select product</option>
                          {products.map((p) => (
                            <option key={p.id} value={String(p.id)}>
                              {p.name}
                              {p.sku ? ` (${p.sku})` : ''}
                            </option>
                          ))}
                        </select>
                      </td>
                      <td className="px-2 py-2">
                        <select
                          value={row.unit_id}
                          onChange={(e) =>
                            setItems((prev) =>
                              prev.map((r, i) => (i === idx ? { ...r, unit_id: e.target.value } : r))
                            )
                          }
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        >
                          {units.map((u) => (
                            <option key={u.id} value={String(u.id)}>
                              {u.name}
                            </option>
                          ))}
                        </select>
                      </td>
                      <td className="px-2 py-2">
                        <input
                          type="number"
                          step="0.0001"
                          min="0.0001"
                          required
                          value={row.quantity}
                          onChange={(e) =>
                            setItems((prev) =>
                              prev.map((r, i) => (i === idx ? { ...r, quantity: e.target.value } : r))
                            )
                          }
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        />
                      </td>
                      <td className="px-2 py-2">
                        <input
                          type="number"
                          step="0.01"
                          min="0"
                          required
                          value={row.unit_price}
                          onChange={(e) =>
                            setItems((prev) =>
                              prev.map((r, i) => (i === idx ? { ...r, unit_price: e.target.value } : r))
                            )
                          }
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        />
                      </td>
                      <td className="px-2 py-2 text-right font-semibold whitespace-nowrap">
                        {(num(row.quantity) * num(row.unit_price)).toFixed(2)}
                      </td>
                      <td className="px-2 py-2 text-center">
                        <button
                          type="button"
                          onClick={() =>
                            setItems((prev) =>
                              prev.length > 1 ? prev.filter((_, i) => i !== idx) : [emptyItem(defaultUnitId)]
                            )
                          }
                          className="w-7 h-7 rounded border border-red-300 text-red-600 hover:bg-red-50 inline-flex items-center justify-center cursor-pointer"
                          title="Remove"
                        >
                          <X className="w-3.5 h-3.5" />
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </div>

        {/* Right 4 columns: Order summary */}
        <div className="lg:col-span-4">
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Order summary</h6>
            </div>
            <div className="p-4 space-y-3 text-sm">
              <div className="px-3 py-2 bg-gray-200/80 dark:bg-gray-700 rounded flex items-center justify-between">
                <span className="font-bold text-sm text-gray-900 dark:text-white">Order total</span>
                <span className="font-bold text-lg text-gray-900 dark:text-white">
                  {orderTotal.toFixed(2)}
                </span>
              </div>

              <div>
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Notes
                </label>
                <textarea
                  rows={3}
                  maxLength={500}
                  value={notes}
                  onChange={(e) => setNotes(e.target.value)}
                  className="w-full p-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>

              <button
                type="submit"
                disabled={saveMut.isPending}
                className="w-full py-2.5 px-4 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-sm font-semibold inline-flex items-center justify-center gap-1.5 cursor-pointer"
              >
                <Save className="w-4 h-4" />
                {saveMut.isPending ? 'Saving...' : 'Save Purchase Order'}
              </button>
            </div>
          </div>
        </div>
      </form>
    </div>
  );
}
