import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { AlertTriangle, ArrowLeft, Save } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { StockTabs } from '@/components/StockTabs';

export function StockAdjustmentFormPage() {
  const qc = useQueryClient();
  const navigate = useNavigate();
  const { id } = useParams<{ id: string }>();
  const [searchParams] = useSearchParams();
  const editId = id ? Number(id) : 0;
  const isEdit = editId > 0;

  const [productId, setProductId] = useState(searchParams.get('product_id') || '');
  const [batchId, setBatchId] = useState(searchParams.get('batch_id') || '');
  const [adjustmentType, setAdjustmentType] = useState<'deduct' | 'add'>('deduct');
  const [quantity, setQuantity] = useState('');
  const [adjustmentDate, setAdjustmentDate] = useState(new Date().toISOString().slice(0, 10));
  const [reason, setReason] = useState('');
  const [loadedEditId, setLoadedEditId] = useState(0);
  const [error, setError] = useState('');

  const { data } = useQuery({
    queryKey: ['stock', 'adjustments'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          rows: Array<{
            id: number;
            product_id: number;
            batch_id: number;
            adjustment_type: string;
            quantity: number;
            reason: string;
            adjustment_date: string;
          }>;
          products: Array<{
            id: number;
            name: string;
            stock_qty?: number;
            unit_symbol?: string | null;
            unit_name?: string | null;
          }>;
          batches: Array<{
            id: number;
            product_id: number;
            product_name: string;
            batch_no: string;
            quantity: number;
            location: string;
          }>;
        };
      }>('/api/v1/stock/adjustments'),
  });

  const rows = data?.data.rows ?? [];
  const products = data?.data.products ?? [];
  const allBatches = data?.data.batches ?? [];

  useEffect(() => {
    if (!isEdit || rows.length === 0 || loadedEditId === editId) return;
    const found = rows.find((r) => r.id === editId);
    if (!found) return;
    setProductId(String(found.product_id));
    setBatchId(String(found.batch_id));
    setAdjustmentType(found.adjustment_type === 'add' ? 'add' : 'deduct');
    setQuantity(String(found.quantity));
    setAdjustmentDate(found.adjustment_date.slice(0, 10));
    setReason(found.reason ?? '');
    setLoadedEditId(editId);
  }, [isEdit, editId, rows, loadedEditId]);

  const filteredBatches = useMemo(() => {
    if (!productId) return allBatches;
    return allBatches.filter((b) => String(b.product_id) === productId);
  }, [allBatches, productId]);

  const selectedBatch = useMemo(
    () => allBatches.find((b) => String(b.id) === batchId) ?? null,
    [allBatches, batchId]
  );

  const saveMut = useMutation({
    mutationFn: () => {
      const url = isEdit ? `/api/v1/stock/adjustments/${editId}` : '/api/v1/stock/adjust';
      return api.post<{ ok: boolean; message: string }>(url, {
        product_id: Number(productId),
        batch_id: Number(batchId),
        adjustment_type: adjustmentType,
        quantity: Number(quantity || 0),
        adjustment_date: adjustmentDate,
        reason,
      });
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      navigate('/stock/adjustments');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Stock adjustment could not be saved.'),
  });

  return (
    <div className="space-y-4">
      <StockTabs active="adjustments" />

      {/* Header Row (1:1 with resources/views/stock/adjustment_form.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">
            {isEdit ? 'Edit Stock Adjustment' : 'New Stock Adjustment'}
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Select a batch, then add or deduct a quantity with a recorded reason.
          </div>
        </div>
        <Link
          to="/stock/adjustments"
          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium text-gray-700 dark:text-gray-200"
        >
          <ArrowLeft className="w-3.5 h-3.5" /> Back
        </Link>
      </div>

      {isEdit && (
        <div className="p-3 rounded-lg bg-[#fff3cd] dark:bg-amber-900/30 border border-[#ffecb5] dark:border-amber-800 text-[#664d03] dark:text-amber-200 text-xs flex items-start gap-2">
          <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5" />
          <span>
            Saving will reverse this adjustment&apos;s original stock effect, then apply the corrected quantity.
            The original ledger row is retained for audit.
          </span>
        </div>
      )}

      {error && (
        <div className="p-3 rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-xs">
          {error}
        </div>
      )}

      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
          <h6 className="text-sm font-bold text-gray-900 dark:text-white">Adjustment details</h6>
        </div>
        <form
          onSubmit={(e) => {
            e.preventDefault();
            setError('');
            saveMut.mutate();
          }}
        >
          <div className="p-5 grid grid-cols-1 md:grid-cols-12 gap-4 text-sm">
            <div className="md:col-span-6">
              <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                Product <span className="text-red-600">*</span>
              </label>
              <select
                required
                value={productId}
                onChange={(e) => {
                  setProductId(e.target.value);
                  setBatchId('');
                }}
                className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              >
                <option value="">Select product</option>
                {products.map((p) => (
                  <option key={p.id} value={String(p.id)}>
                    {p.name} (stock {Number(p.stock_qty ?? 0).toFixed(2)}{' '}
                    {p.unit_symbol || p.unit_name || ''})
                  </option>
                ))}
              </select>
            </div>

            <div className="md:col-span-6">
              <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                Batch <span className="text-red-600">*</span>
              </label>
              <select
                required
                value={batchId}
                onChange={(e) => setBatchId(e.target.value)}
                className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              >
                <option value="">Select batch</option>
                {filteredBatches.map((b) => (
                  <option key={b.id} value={String(b.id)}>
                    {b.product_name} · {b.batch_no} · {Number(b.quantity ?? 0).toFixed(2)} available ·{' '}
                    {b.location}
                  </option>
                ))}
              </select>
              <div className="text-xs text-gray-500 dark:text-gray-400 mt-1">
                {selectedBatch
                  ? `Available in selected batch: ${Number(selectedBatch.quantity ?? 0).toFixed(2)}`
                  : 'Available quantity is shown on each batch.'}
              </div>
            </div>

            <div className="md:col-span-4">
              <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                Adjustment type <span className="text-red-600">*</span>
              </label>
              <select
                required
                value={adjustmentType}
                onChange={(e) => setAdjustmentType(e.target.value as 'deduct' | 'add')}
                className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              >
                <option value="deduct">Deduct stock</option>
                <option value="add">Add stock</option>
              </select>
            </div>

            <div className="md:col-span-4">
              <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                Quantity <span className="text-red-600">*</span>
              </label>
              <input
                type="number"
                step="0.0001"
                min="0.0001"
                required
                value={quantity}
                onChange={(e) => setQuantity(e.target.value)}
                className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>

            <div className="md:col-span-4">
              <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                Adjustment date <span className="text-red-600">*</span>
              </label>
              <input
                type="date"
                required
                value={adjustmentDate}
                onChange={(e) => setAdjustmentDate(e.target.value)}
                className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>

            <div className="md:col-span-12">
              <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                Reason <span className="text-red-600">*</span>
              </label>
              <input
                type="text"
                required
                maxLength={255}
                placeholder="Damage, weight correction, physical count..."
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>
          </div>

          <div className="px-5 py-3 border-t border-[#e6e8ee] dark:border-gray-700 bg-gray-50/40 dark:bg-gray-800/50">
            <button
              type="submit"
              disabled={saveMut.isPending}
              className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-sm font-semibold cursor-pointer"
            >
              <Save className="w-4 h-4" />
              {saveMut.isPending ? 'Saving...' : isEdit ? 'Update Adjustment' : 'Save Adjustment'}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
