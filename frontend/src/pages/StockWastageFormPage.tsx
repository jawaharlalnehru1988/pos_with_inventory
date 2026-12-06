import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { AlertTriangle, ArrowLeft } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { StockTabs } from '@/components/StockTabs';
import { fmtNum } from '@/components/DataTableControls';

interface WastageUnit {
  unit_id: number;
  unit_name: string;
  unit_symbol: string;
  conversion_factor: number;
}

interface WastageProduct {
  id: number;
  name: string;
  stock_qty?: number;
  unit_symbol?: string;
  unit_name?: string;
  units: WastageUnit[];
}

interface WastageBatch {
  id: number;
  product_id: number;
  product_name: string;
  batch_no: string;
  location: string;
  quantity: number | string;
  pack_unit_name?: string | null;
}

interface ExistingWastage {
  id: number;
  product_id: number;
  batch_id: number;
  unit_id?: number | null;
  quantity: number;
  adjustment_date: string;
  reason: string;
}

export function StockWastageFormPage() {
  const qc = useQueryClient();
  const navigate = useNavigate();
  const { id } = useParams<{ id: string }>();
  const editId = id ? Number(id) : 0;
  const isEdit = editId > 0;

  const [productId, setProductId] = useState('');
  const [batchId, setBatchId] = useState('');
  const [unitId, setUnitId] = useState('');
  const [quantity, setQuantity] = useState('');
  const [adjustmentDate, setAdjustmentDate] = useState(new Date().toISOString().slice(0, 10));
  const [reason, setReason] = useState('');
  const [loadedEdit, setLoadedEdit] = useState(0);
  const [error, setError] = useState('');

  const { data } = useQuery({
    queryKey: ['stock', 'wastage'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          rows: ExistingWastage[];
          products: WastageProduct[];
          batches: WastageBatch[];
        };
      }>('/api/v1/stock/wastage'),
  });

  const products = data?.data.products ?? [];
  const batches = data?.data.batches ?? [];
  const existingRows = data?.data.rows ?? [];

  useEffect(() => {
    if (!isEdit || loadedEdit === editId || existingRows.length === 0) return;
    const found = existingRows.find((r) => r.id === editId);
    if (!found) return;
    setProductId(String(found.product_id));
    setBatchId(String(found.batch_id));
    setUnitId(found.unit_id ? String(found.unit_id) : '');
    setQuantity(String(found.quantity));
    setAdjustmentDate(found.adjustment_date ? found.adjustment_date.slice(0, 10) : new Date().toISOString().slice(0, 10));
    setReason(found.reason || '');
    setLoadedEdit(editId);
  }, [isEdit, editId, existingRows, loadedEdit]);

  const selectedProduct = products.find((p) => String(p.id) === productId);
  const matchingBatches = batches.filter((b) => String(b.product_id) === productId);
  const units = selectedProduct?.units ?? [];
  const selectedUnit = units.find((u) => String(u.unit_id) === unitId);
  const baseDeduction = Number(quantity || 0) * Number(selectedUnit?.conversion_factor ?? 1);

  const saveMut = useMutation({
    mutationFn: () => {
      const endpoint = isEdit ? `/api/v1/stock/wastage/${editId}` : '/api/v1/stock/wastage';
      return api.post<{ ok: boolean; message: string }>(endpoint, {
        product_id: Number(productId),
        batch_id: Number(batchId),
        unit_id: unitId ? Number(unitId) : null,
        quantity: Number(quantity),
        adjustment_date: adjustmentDate,
        reason,
      });
    },
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      navigate('/stock/wastage');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Wastage could not be recorded.'),
  });

  return (
    <div className="space-y-4">
      <StockTabs active="wastage" />

      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            {isEdit ? 'Edit Stock Wastage' : 'Record Wastage'}
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Record damaged, spoiled or wasted stock in the unit you counted. The system converts it to base stock and posts a wastage movement.
          </div>
        </div>
        <Link
          to="/stock/wastage"
          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium text-gray-700 dark:text-gray-200"
        >
          <ArrowLeft className="w-3.5 h-3.5" /> Back
        </Link>
      </div>

      {error && (
        <div className="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs">{error}</div>
      )}

      {isEdit && (
        <div className="px-4 py-3 rounded-lg bg-[#fff3cd] border border-[#ffecb5] text-[#664d03] text-xs flex items-center gap-2">
          <AlertTriangle className="w-4 h-4 shrink-0" />
          <span>
            Saving reverses this wastage record and applies the corrected quantity. Original ledger rows are retained for audit.
          </span>
        </div>
      )}

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setError('');
          saveMut.mutate();
        }}
      >
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">Wastage details</h6>
          </div>
          <div className="p-4 grid grid-cols-1 md:grid-cols-6 gap-4 text-xs">
            <div className="md:col-span-3">
              <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">
                Product <span className="text-red-500">*</span>
              </label>
              <select
                required
                value={productId}
                onChange={(e) => {
                  const next = products.find((p) => String(p.id) === e.target.value);
                  setProductId(e.target.value);
                  setBatchId('');
                  setUnitId(next?.units[0]?.unit_id ? String(next.units[0].unit_id) : '');
                }}
                className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              >
                <option value="">Select product</option>
                {products.map((p) => (
                  <option key={p.id} value={String(p.id)}>
                    {p.name} (stock {fmtNum(p.stock_qty, 2)} {p.unit_symbol || p.unit_name || ''})
                  </option>
                ))}
              </select>
            </div>
            <div className="md:col-span-3">
              <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">
                Batch <span className="text-red-500">*</span>
              </label>
              <select
                required
                value={batchId}
                onChange={(e) => setBatchId(e.target.value)}
                className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              >
                <option value="">Select batch</option>
                {matchingBatches.map((b) => (
                  <option key={b.id} value={String(b.id)}>
                    {b.product_name} · {b.batch_no} · {fmtNum(b.quantity, 2)} · {b.location}
                    {b.pack_unit_name ? ` · ${b.pack_unit_name} packs` : ''}
                  </option>
                ))}
              </select>
            </div>
            <div className="md:col-span-2">
              <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">
                Unit counted <span className="text-red-500">*</span>
              </label>
              <select
                required
                value={unitId}
                onChange={(e) => setUnitId(e.target.value)}
                className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              >
                <option value="">Select unit</option>
                {units.map((u) => (
                  <option key={u.unit_id} value={String(u.unit_id)}>
                    {u.unit_name} ({u.unit_symbol})
                  </option>
                ))}
              </select>
            </div>
            <div className="md:col-span-2">
              <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">
                Wastage quantity <span className="text-red-500">*</span>
              </label>
              <input
                type="number"
                step="0.0001"
                min="0.0001"
                required
                value={quantity}
                onChange={(e) => setQuantity(e.target.value)}
                className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>
            <div className="md:col-span-2">
              <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">
                Wastage date <span className="text-red-500">*</span>
              </label>
              <input
                type="date"
                required
                value={adjustmentDate}
                onChange={(e) => setAdjustmentDate(e.target.value)}
                className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>
            <div className="md:col-span-6">
              <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">
                Reason <span className="text-red-500">*</span>
              </label>
              <input
                type="text"
                required
                maxLength={255}
                value={reason}
                onChange={(e) => setReason(e.target.value)}
                placeholder="Spoilage, broken packs, moisture damage..."
                className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>
            <div className="md:col-span-6 text-gray-500">
              {selectedProduct && selectedUnit && Number(quantity) > 0
                ? `Will deduct ${fmtNum(baseDeduction, 4)} ${selectedProduct.unit_symbol || ''} from base stock.`
                : 'Select a unit and quantity to see the base-stock deduction.'}
            </div>
          </div>
          <div className="p-4 border-t border-[#e6e8ee] dark:border-gray-700">
            <button
              type="submit"
              disabled={saveMut.isPending}
              className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs cursor-pointer disabled:opacity-50"
            >
              <AlertTriangle className="w-3.5 h-3.5" />
              {saveMut.isPending ? 'Saving...' : isEdit ? 'Save Correction' : 'Record Wastage'}
            </button>
          </div>
        </div>
      </form>
    </div>
  );
}
