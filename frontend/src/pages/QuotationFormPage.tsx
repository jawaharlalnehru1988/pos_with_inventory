import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { ArrowLeft, Plus, Save, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';

interface QuotationItemDraft {
  product_id: string;
  quantity: string;
  unit_price: string;
  discount_percent: string;
}

const emptyItem = (): QuotationItemDraft => ({
  product_id: '',
  quantity: '1',
  unit_price: '0',
  discount_percent: '0',
});

function num(v: string | number | undefined): number {
  const n = parseFloat(String(v ?? '0'));
  return Number.isFinite(n) ? n : 0;
}

function calcLineAmount(item: QuotationItemDraft): number {
  const qty = num(item.quantity);
  const price = num(item.unit_price);
  const disc = Math.min(100, Math.max(0, num(item.discount_percent)));
  const gross = Math.round(qty * price * 100) / 100;
  return Math.round(gross * (1 - disc / 100) * 100) / 100;
}

export function QuotationFormPage() {
  const qc = useQueryClient();
  const navigate = useNavigate();
  const { id } = useParams<{ id: string }>();
  const editId = id ? Number(id) : 0;
  const isEdit = editId > 0;

  const [customerId, setCustomerId] = useState('0');
  const [quotationDate, setQuotationDate] = useState(new Date().toISOString().slice(0, 10));
  const [expiryDate, setExpiryDate] = useState('');
  const [billDiscount, setBillDiscount] = useState('0');
  const [notes, setNotes] = useState('');
  const [items, setItems] = useState<QuotationItemDraft[]>([emptyItem()]);
  const [loadedEditId, setLoadedEditId] = useState(0);
  const [error, setError] = useState('');

  const { data } = useQuery({
    queryKey: ['quotations'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          customers: Array<{ id: number; name: string; phone?: string | null }>;
          products: Array<{ id: number; name: string; sku?: string | null; retail_price: number }>;
        };
      }>('/api/v1/quotations'),
  });

  const { data: editData } = useQuery({
    queryKey: ['quotations', 'detail', editId],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          quotation: {
            id: number;
            customer_id?: number | null;
            quotation_date: string;
            expiry_date?: string | null;
            notes?: string | null;
          };
          items: Array<{
            product_id: number;
            quantity: number;
            unit_price: number;
            discount_percent: number;
          }>;
        };
      }>(`/api/v1/quotations/${editId}`),
    enabled: isEdit,
  });

  useEffect(() => {
    if (!isEdit || !editData?.data || loadedEditId === editId) return;
    const q = editData.data.quotation;
    setCustomerId(q.customer_id ? String(q.customer_id) : '0');
    setQuotationDate(q.quotation_date ? q.quotation_date.slice(0, 10) : new Date().toISOString().slice(0, 10));
    setExpiryDate(q.expiry_date ? q.expiry_date.slice(0, 10) : '');
    setNotes(q.notes ?? '');
    setBillDiscount('0');
    setItems(
      editData.data.items.length > 0
        ? editData.data.items.map((it) => ({
            product_id: String(it.product_id),
            quantity: String(it.quantity),
            unit_price: String(it.unit_price),
            discount_percent: String(it.discount_percent),
          }))
        : [emptyItem()]
    );
    setLoadedEditId(editId);
  }, [isEdit, editId, editData, loadedEditId]);

  const customers = data?.data.customers ?? [];
  const products = data?.data.products ?? [];

  const { itemsSubtotal, estimatedTotal } = useMemo(() => {
    const subtotal = items.reduce((sum, row) => sum + calcLineAmount(row), 0);
    const bill = Math.max(0, num(billDiscount));
    return {
      itemsSubtotal: subtotal,
      estimatedTotal: Math.max(0, subtotal - bill),
    };
  }, [items, billDiscount]);

  const saveMut = useMutation({
    mutationFn: () => {
      const url = isEdit ? `/api/v1/quotations/${editId}` : '/api/v1/quotations';
      return api.post<{ ok: boolean; message: string; id: number }>(url, {
        customer_id: Number(customerId || 0),
        quotation_date: quotationDate,
        expiry_date: expiryDate,
        bill_discount: Math.max(0, num(billDiscount)),
        notes,
        items: items
          .filter((i) => Number(i.product_id) > 0)
          .map((i) => ({
            product_id: Number(i.product_id),
            quantity: Number(i.quantity || 0),
            unit_price: Number(i.unit_price || 0),
            discount_percent: Number(i.discount_percent || 0),
          })),
      });
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['quotations'] });
      navigate('/quotations');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Quotation could not be saved.'),
  });

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/quotations/form.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">
            {isEdit ? 'Edit Quotation' : 'New Quotation'}
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Item-level discounts and bill discount are calculated with GST.
          </div>
        </div>
        <Link
          to="/quotations"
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
        {/* Left 8 columns: Quotation details + Items */}
        <div className="lg:col-span-8 space-y-4">
          {/* Card 1: Quotation details */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Quotation details</h6>
            </div>
            <div className="p-4">
              <div className="grid grid-cols-1 md:grid-cols-12 gap-3 text-sm">
                <div className="md:col-span-6">
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Customer
                  </label>
                  <select
                    value={customerId}
                    onChange={(e) => setCustomerId(e.target.value)}
                    className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  >
                    <option value="0">Cash Sales</option>
                    {customers.map((c) => (
                      <option key={c.id} value={String(c.id)}>
                        {c.name}
                        {c.phone ? ` - ${c.phone}` : ''}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="md:col-span-3">
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Quotation date
                  </label>
                  <input
                    type="date"
                    required
                    value={quotationDate}
                    onChange={(e) => setQuotationDate(e.target.value)}
                    className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>

                <div className="md:col-span-3">
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Expiry date
                  </label>
                  <input
                    type="date"
                    value={expiryDate}
                    onChange={(e) => setExpiryDate(e.target.value)}
                    className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>
              </div>
            </div>
          </div>

          {/* Card 2: Items */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex items-center justify-between">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Items</h6>
              <button
                type="button"
                onClick={() => setItems((prev) => [...prev, emptyItem()])}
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
                    <th className="text-left px-3.5 py-2.5 font-semibold w-[38%]">Product</th>
                    <th className="text-left px-2 py-2.5 font-semibold w-[14%]">Qty</th>
                    <th className="text-left px-2 py-2.5 font-semibold w-[18%]">Sale price</th>
                    <th className="text-left px-2 py-2.5 font-semibold w-[14%]">Disc %</th>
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
                                        prod && num(r.unit_price) <= 0
                                          ? String(prod.retail_price ?? 0)
                                          : r.unit_price,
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
                      <td className="px-2 py-2">
                        <input
                          type="number"
                          step="0.01"
                          min="0"
                          max="100"
                          value={row.discount_percent}
                          onChange={(e) =>
                            setItems((prev) =>
                              prev.map((r, i) =>
                                i === idx ? { ...r, discount_percent: e.target.value } : r
                              )
                            )
                          }
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        />
                      </td>
                      <td className="px-2 py-2 text-right font-semibold whitespace-nowrap">
                        {calcLineAmount(row).toFixed(2)}
                      </td>
                      <td className="px-2 py-2 text-center">
                        <button
                          type="button"
                          onClick={() =>
                            setItems((prev) =>
                              prev.length > 1 ? prev.filter((_, i) => i !== idx) : [emptyItem()]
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

        {/* Right 4 columns: Totals + Notes + Save */}
        <div className="lg:col-span-4 space-y-4">
          {/* Card 1: Totals */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Totals</h6>
            </div>
            <div className="p-4 space-y-3 text-sm">
              <div>
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Bill discount (amount)
                </label>
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  value={billDiscount}
                  onChange={(e) => setBillDiscount(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>

              <div className="divide-y divide-[#e6e8ee] dark:divide-gray-700 text-xs">
                <div className="py-1.5 flex items-center justify-between">
                  <span className="text-gray-500 dark:text-gray-400">Items total</span>
                  <span>{itemsSubtotal.toFixed(2)}</span>
                </div>
                <div className="px-2.5 py-2 bg-gray-200/80 dark:bg-gray-700 rounded flex items-center justify-between">
                  <span className="font-bold text-sm text-gray-900 dark:text-white">Estimated total</span>
                  <span className="font-bold text-lg text-gray-900 dark:text-white">
                    {estimatedTotal.toFixed(2)}
                  </span>
                </div>
              </div>

              <div className="text-xs text-gray-500 dark:text-gray-400">
                Final total includes GST and is calculated when the quotation is saved.
              </div>
            </div>
          </div>

          {/* Card 2: Notes */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Notes</h6>
            </div>
            <div className="p-4">
              <textarea
                rows={3}
                maxLength={500}
                value={notes}
                onChange={(e) => setNotes(e.target.value)}
                className="w-full p-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>
          </div>

          {/* Card 3: Save button */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
            <button
              type="submit"
              disabled={saveMut.isPending}
              className="w-full py-2.5 px-4 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-sm font-semibold inline-flex items-center justify-center gap-1.5 cursor-pointer"
            >
              <Save className="w-4 h-4" />
              {saveMut.isPending ? 'Saving...' : isEdit ? 'Update Quotation' : 'Save Quotation'}
            </button>
          </div>
        </div>
      </form>
    </div>
  );
}
