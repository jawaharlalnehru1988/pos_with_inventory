import React, { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate } from 'react-router-dom';
import { ArrowLeft, Plus, Save, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';

interface NoteLine {
  description: string;
  product_id: string;
  quantity: string;
  amount: string;
}

const emptyLine = (): NoteLine => ({
  description: '',
  product_id: '',
  quantity: '0',
  amount: '0',
});

function rsMoney(value: number | string | null | undefined): string {
  const num = Number(value ?? 0);
  if (!Number.isFinite(num)) return 'Rs 0.00';
  return 'Rs ' + num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

export function CreditNoteCreatePage() {
  const qc = useQueryClient();
  const navigate = useNavigate();

  const [customerId, setCustomerId] = useState('');
  const [saleId, setSaleId] = useState('');
  const [noteDate, setNoteDate] = useState(new Date().toISOString().slice(0, 10));
  const [reason, setReason] = useState('');
  const [flatAmount, setFlatAmount] = useState('0');
  const [status, setStatus] = useState<'draft' | 'issued'>('draft');
  const [lines, setLines] = useState<NoteLine[]>([emptyLine()]);
  const [error, setError] = useState('');

  const { data } = useQuery({
    queryKey: ['credit-notes'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          customers: Array<{ id: number; name: string; phone?: string | null }>;
          sales: Array<{ id: number; invoice_no: string; total: number }>;
          products: Array<{ id: number; name: string; sku?: string | null }>;
        };
      }>('/api/v1/credit-notes'),
  });

  const customers = data?.data.customers ?? [];
  const sales = data?.data.sales ?? [];
  const products = data?.data.products ?? [];

  const computedTotal = useMemo(() => {
    const lineSum = lines.reduce((acc, l) => acc + (parseFloat(l.amount) || 0), 0);
    return lineSum > 0 ? lineSum : parseFloat(flatAmount) || 0;
  }, [lines, flatAmount]);

  const saveMut = useMutation({
    mutationFn: () =>
      api.post<{ ok: boolean; message: string; id: number }>('/api/v1/credit-notes', {
        customer_id: Number(customerId),
        sale_id: Number(saleId || 0),
        note_date: noteDate,
        reason,
        amount: Number(flatAmount || 0),
        status,
        items: lines
          .filter((l) => l.description.trim() !== '' || Number(l.amount || 0) > 0)
          .map((l) => ({
            description: l.description,
            product_id: Number(l.product_id || 0),
            quantity: Number(l.quantity || 0),
            amount: Number(l.amount || 0),
          })),
      }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['credit-notes'] });
      void qc.invalidateQueries({ queryKey: ['customers'] });
      navigate('/credit-notes');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Credit note could not be saved.'),
  });

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/credit_notes/form.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">New Credit Note</h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Issue a credit note against a customer. Issued notes reduce the customer balance.
          </div>
        </div>
        <Link
          to="/credit-notes"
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
        {/* Left 8 columns: Credit note details + Note lines */}
        <div className="lg:col-span-8 space-y-4">
          {/* Card 1: Credit note details */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Credit note details</h6>
            </div>
            <div className="p-4 space-y-3 text-sm">
              <div className="grid grid-cols-1 md:grid-cols-12 gap-3">
                <div className="md:col-span-5">
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Customer
                  </label>
                  <select
                    required
                    value={customerId}
                    onChange={(e) => setCustomerId(e.target.value)}
                    className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  >
                    <option value="">Select customer</option>
                    {customers.map((c) => (
                      <option key={c.id} value={String(c.id)}>
                        {c.name}
                        {c.phone ? ` · ${c.phone}` : ''}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="md:col-span-4">
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Invoice (optional)
                  </label>
                  <select
                    value={saleId}
                    onChange={(e) => setSaleId(e.target.value)}
                    className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  >
                    <option value="">Not linked</option>
                    {sales.map((s) => (
                      <option key={s.id} value={String(s.id)}>
                        {s.invoice_no} · {rsMoney(s.total)}
                      </option>
                    ))}
                  </select>
                </div>

                <div className="md:col-span-3">
                  <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Note date
                  </label>
                  <input
                    type="date"
                    required
                    value={noteDate}
                    onChange={(e) => setNoteDate(e.target.value)}
                    className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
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
                  placeholder="Price adjustment, damage allowance..."
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>
            </div>
          </div>

          {/* Card 2: Note lines */}
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex items-center justify-between">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Note lines</h6>
              <button
                type="button"
                onClick={() => setLines((prev) => [...prev, emptyLine()])}
                className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border border-[#0d6efd] text-[#0d6efd] hover:bg-blue-50 dark:hover:bg-blue-950/30 text-xs font-medium cursor-pointer"
              >
                <Plus className="w-3.5 h-3.5" /> Add line
              </button>
            </div>
            <div className="overflow-x-auto">
              <table className="w-full text-xs">
                <thead className="bg-gray-50 dark:bg-gray-700/40 text-[11px] uppercase text-gray-500 border-b border-[#e6e8ee] dark:border-gray-700">
                  <tr>
                    <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                    <th className="text-left px-3.5 py-2.5 font-semibold">DESCRIPTION</th>
                    <th className="text-left px-2 py-2.5 font-semibold w-44">PRODUCT (OPTIONAL)</th>
                    <th className="text-left px-2 py-2.5 font-semibold w-24">QTY</th>
                    <th className="text-left px-2 py-2.5 font-semibold w-28">AMOUNT</th>
                    <th className="w-12 px-2 py-2.5" />
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {lines.map((line, idx) => (
                    <tr key={idx}>
                      <td className="px-3 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-3.5 py-2">
                        <input
                          type="text"
                          value={line.description}
                          onChange={(e) =>
                            setLines((prev) =>
                              prev.map((r, i) => (i === idx ? { ...r, description: e.target.value } : r))
                            )
                          }
                          className="w-full h-8 px-2.5 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        />
                      </td>
                      <td className="px-2 py-2">
                        <select
                          value={line.product_id}
                          onChange={(e) =>
                            setLines((prev) =>
                              prev.map((r, i) => (i === idx ? { ...r, product_id: e.target.value } : r))
                            )
                          }
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        >
                          <option value="">None</option>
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
                          min="0"
                          value={line.quantity}
                          onChange={(e) =>
                            setLines((prev) =>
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
                          value={line.amount}
                          onChange={(e) =>
                            setLines((prev) =>
                              prev.map((r, i) => (i === idx ? { ...r, amount: e.target.value } : r))
                            )
                          }
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        />
                      </td>
                      <td className="px-2 py-2 text-center">
                        <button
                          type="button"
                          onClick={() =>
                            setLines((prev) =>
                              prev.length > 1 ? prev.filter((_, i) => i !== idx) : [emptyLine()]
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

        {/* Right 4 columns: Credit note summary */}
        <div className="lg:col-span-4">
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Credit note summary</h6>
            </div>
            <div className="p-4 space-y-3 text-sm">
              <div>
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Amount (used when no lines are entered)
                </label>
                <input
                  type="number"
                  step="0.01"
                  min="0"
                  value={flatAmount}
                  onChange={(e) => setFlatAmount(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>

              <div>
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Status
                </label>
                <select
                  value={status}
                  onChange={(e) => setStatus(e.target.value as 'draft' | 'issued')}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                >
                  <option value="draft">Draft (no balance change)</option>
                  <option value="issued">Issued (reduce customer balance)</option>
                </select>
              </div>

              <div className="px-3 py-2 bg-gray-200/80 dark:bg-gray-700 rounded flex items-center justify-between">
                <span className="font-bold text-sm text-gray-900 dark:text-white">Total</span>
                <span className="font-bold text-lg text-gray-900 dark:text-white">
                  {computedTotal.toFixed(2)}
                </span>
              </div>

              <button
                type="submit"
                disabled={saveMut.isPending}
                className="w-full py-2.5 px-4 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-sm font-semibold inline-flex items-center justify-center gap-1.5 cursor-pointer"
              >
                <Save className="w-4 h-4" />
                {saveMut.isPending ? 'Saving...' : 'Save Credit Note'}
              </button>
            </div>
          </div>
        </div>
      </form>
    </div>
  );
}
