import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Plus, Save, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { StockTabs } from '@/components/StockTabs';

interface OpeningRowDraft {
  product_id: string;
  batch_no: string;
  quantity: string;
  purchase_price: string;
  expiry_date: string;
}

const emptyRow = (): OpeningRowDraft => ({
  product_id: '',
  batch_no: '',
  quantity: '',
  purchase_price: '0',
  expiry_date: '',
});

export function StockOpeningPage() {
  const qc = useQueryClient();
  const [receivedDate, setReceivedDate] = useState(new Date().toISOString().slice(0, 10));
  const [location, setLocation] = useState('Main Store');
  const [rows, setRows] = useState<OpeningRowDraft[]>([emptyRow()]);
  const [error, setError] = useState('');
  const [success, setSuccess] = useState('');

  const { data } = useQuery({
    queryKey: ['stock', 'overview'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          products: Array<{
            id: number;
            name: string;
            unit_symbol?: string | null;
            unit_name?: string | null;
            purchase_price?: number;
          }>;
          default_location?: string;
        };
      }>('/api/v1/stock/overview'),
  });

  const products = data?.data.products ?? [];

  useEffect(() => {
    if (data?.data.default_location) {
      setLocation(data.data.default_location);
    }
  }, [data?.data.default_location]);

  const saveMut = useMutation({
    mutationFn: () =>
      api.post<{ ok: boolean; message: string }>('/api/v1/stock/opening', {
        received_date: receivedDate,
        location,
        rows: rows.map((r) => ({
          product_id: Number(r.product_id),
          batch_no: r.batch_no,
          quantity: Number(r.quantity || 0),
          purchase_price: Number(r.purchase_price || 0),
          expiry_date: r.expiry_date,
        })),
      }),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      setRows([emptyRow()]);
      setError('');
      setSuccess(res.message || 'Opening stock posted successfully.');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Opening stock could not be posted.'),
  });

  return (
    <div className="space-y-4">
      <StockTabs active="opening" />

      {/* Header Row (1:1 with resources/views/stock/opening.php) */}
      <div>
        <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">Opening Stock</h4>
        <div className="text-xs text-gray-500 dark:text-gray-400">
          Post initial quantities by batch. Every row creates a stock batch and an opening movement.
        </div>
      </div>

      {success && (
        <div className="p-3 rounded-lg bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 text-xs flex items-center justify-between">
          <span>{success}</span>
          <button type="button" onClick={() => setSuccess('')} className="cursor-pointer">
            <X className="w-3.5 h-3.5" />
          </button>
        </div>
      )}

      {error && (
        <div className="p-3 rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-xs">
          {error}
        </div>
      )}

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setError('');
          setSuccess('');
          saveMut.mutate();
        }}
        className="space-y-4"
      >
        {/* Card 1: Receipt details */}
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">Receipt details</h6>
          </div>
          <div className="p-4 grid grid-cols-1 md:grid-cols-12 gap-4 text-sm">
            <div className="md:col-span-4">
              <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                Received date <span className="text-red-600">*</span>
              </label>
              <input
                type="date"
                required
                value={receivedDate}
                onChange={(e) => setReceivedDate(e.target.value)}
                className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>
            <div className="md:col-span-8">
              <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                Location <span className="text-red-600">*</span>
              </label>
              <input
                type="text"
                required
                maxLength={120}
                placeholder="Main Store, Godown, Shop..."
                value={location}
                onChange={(e) => setLocation(e.target.value)}
                className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>
          </div>
        </div>

        {/* Card 2: Stock rows */}
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex items-center justify-between">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">Stock rows</h6>
            <button
              type="button"
              onClick={() => setRows((prev) => [...prev, emptyRow()])}
              className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border border-[#0d6efd] text-[#0d6efd] hover:bg-blue-50 dark:hover:bg-blue-950/30 text-xs font-medium cursor-pointer"
            >
              <Plus className="w-3.5 h-3.5" /> Add row
            </button>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-xs sm:text-sm">
              <thead className="bg-gray-50 dark:bg-gray-700/40 text-xs text-gray-500 border-b border-[#e6e8ee] dark:border-gray-700">
                <tr>
                  <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-2.5 font-semibold min-w-[220px]">
                    Product <span className="text-red-600">*</span>
                  </th>
                  <th className="text-left px-2 py-2.5 font-semibold">
                    Batch no <span className="text-red-600">*</span>
                  </th>
                  <th className="text-right px-2 py-2.5 font-semibold">
                    Quantity <span className="text-red-600">*</span>
                  </th>
                  <th className="text-right px-2 py-2.5 font-semibold">Purchase rate</th>
                  <th className="text-left px-2 py-2.5 font-semibold">Expiry date</th>
                  <th className="w-12 px-3 py-2.5" />
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {rows.map((row, idx) => (
                  <tr key={idx}>
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                    <td className="px-4 py-2">
                      <select
                        required
                        value={row.product_id}
                        onChange={(e) => {
                          const pid = e.target.value;
                          const prod = products.find((p) => String(p.id) === pid);
                          setRows((prev) =>
                            prev.map((r, i) =>
                              i === idx
                                ? {
                                    ...r,
                                    product_id: pid,
                                    purchase_price:
                                      prod && (r.purchase_price === '0' || r.purchase_price === '')
                                        ? String(prod.purchase_price ?? '0')
                                        : r.purchase_price,
                                  }
                                : r
                            )
                          );
                        }}
                        className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                      >
                        <option value="">Select product</option>
                        {products.map((p) => (
                          <option key={p.id} value={String(p.id)}>
                            {p.name}
                            {p.unit_symbol || p.unit_name ? ` (${p.unit_symbol || p.unit_name})` : ''}
                          </option>
                        ))}
                      </select>
                    </td>
                    <td className="px-2 py-2">
                      <input
                        type="text"
                        required
                        maxLength={80}
                        placeholder="BATCH-001"
                        value={row.batch_no}
                        onChange={(e) =>
                          setRows((prev) =>
                            prev.map((r, i) => (i === idx ? { ...r, batch_no: e.target.value } : r))
                          )
                        }
                        className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                      />
                    </td>
                    <td className="px-2 py-2">
                      <input
                        type="number"
                        step="0.0001"
                        min="0.0001"
                        required
                        value={row.quantity}
                        onChange={(e) =>
                          setRows((prev) =>
                            prev.map((r, i) => (i === idx ? { ...r, quantity: e.target.value } : r))
                          )
                        }
                        className="w-full h-9 px-2.5 text-sm text-right rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                      />
                    </td>
                    <td className="px-2 py-2">
                      <input
                        type="number"
                        step="0.01"
                        min="0"
                        value={row.purchase_price}
                        onChange={(e) =>
                          setRows((prev) =>
                            prev.map((r, i) => (i === idx ? { ...r, purchase_price: e.target.value } : r))
                          )
                        }
                        className="w-full h-9 px-2.5 text-sm text-right rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                      />
                    </td>
                    <td className="px-2 py-2">
                      <input
                        type="date"
                        value={row.expiry_date}
                        onChange={(e) =>
                          setRows((prev) =>
                            prev.map((r, i) => (i === idx ? { ...r, expiry_date: e.target.value } : r))
                          )
                        }
                        className="w-full h-9 px-2 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                      />
                    </td>
                    <td className="px-3 py-2 text-right">
                      <button
                        type="button"
                        onClick={() =>
                          setRows((prev) =>
                            prev.length > 1 ? prev.filter((_, i) => i !== idx) : [emptyRow()]
                          )
                        }
                        className="w-8 h-8 rounded border border-red-300 text-red-600 hover:bg-red-50 inline-flex items-center justify-center cursor-pointer"
                        title="Remove row"
                      >
                        <X className="w-3.5 h-3.5" />
                      </button>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <div className="px-4 py-3 border-t border-[#e6e8ee] dark:border-gray-700 bg-gray-50/40 dark:bg-gray-800/50">
            <button
              type="submit"
              disabled={saveMut.isPending}
              className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-sm font-semibold cursor-pointer"
            >
              <Save className="w-4 h-4" />
              {saveMut.isPending ? 'Posting...' : 'Post Opening Stock'}
            </button>
          </div>
        </div>
      </form>
    </div>
  );
}
