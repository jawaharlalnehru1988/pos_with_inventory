import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { AlertTriangle, ArrowLeft, Save } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { StockTabs } from '@/components/StockTabs';
import { fmtNum } from '@/components/DataTableControls';

interface MovementDetail {
  id: number;
  product_id: number;
  batch_id: number;
  movement_type: string;
  quantity: number;
  unit_cost: number;
  movement_date: string;
  notes?: string | null;
}

interface ProductOption {
  id: number;
  name: string;
  stock_qty?: number;
  unit_symbol?: string;
  unit_name?: string;
}

interface BatchOption {
  id: number;
  product_id: number;
  product_name: string;
  batch_no: string;
  quantity: number;
  location: string;
}

export function StockMovementFormPage() {
  const { id } = useParams<{ id: string }>();
  const movementId = Number(id ?? 0);
  const navigate = useNavigate();
  const qc = useQueryClient();

  const [productId, setProductId] = useState('');
  const [batchId, setBatchId] = useState('');
  const [movementType, setMovementType] = useState('');
  const [quantity, setQuantity] = useState('');
  const [movementDate, setMovementDate] = useState(new Date().toISOString().slice(0, 10));
  const [unitCost, setUnitCost] = useState('0');
  const [notes, setNotes] = useState('');
  const [loaded, setLoaded] = useState(0);
  const [error, setError] = useState('');

  const { data } = useQuery({
    queryKey: ['stock', 'movement', movementId],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          movement: MovementDetail;
          products: ProductOption[];
          batches: BatchOption[];
          movement_types: Record<string, string>;
        };
      }>(`/api/v1/stock/movements/${movementId}`),
    enabled: movementId > 0,
  });

  const movement = data?.data.movement;
  const products = data?.data.products ?? [];
  const batches = data?.data.batches ?? [];
  const movementTypes = data?.data.movement_types ?? {};

  useEffect(() => {
    if (!movement || loaded === movementId) return;
    setProductId(String(movement.product_id));
    setBatchId(String(movement.batch_id || ''));
    setMovementType(movement.movement_type || '');
    setQuantity(String(Math.abs(Number(movement.quantity ?? 0))));
    setUnitCost(String(movement.unit_cost ?? 0));
    setMovementDate(movement.movement_date ? movement.movement_date.slice(0, 10) : new Date().toISOString().slice(0, 10));
    setNotes(movement.notes || '');
    setLoaded(movementId);
  }, [movement, movementId, loaded]);

  const matchingBatches = batches.filter((b) => !productId || String(b.product_id) === productId);

  const saveMut = useMutation({
    mutationFn: () =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/stock/movements/${movementId}`, {
        product_id: Number(productId),
        batch_id: Number(batchId),
        movement_type: movementType,
        quantity: Number(quantity),
        unit_cost: Number(unitCost || 0),
        movement_date: movementDate,
        notes,
      }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      navigate('/stock/movements');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Movement could not be corrected.'),
  });

  return (
    <div className="space-y-4">
      <StockTabs active="movements" />

      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            Edit Stock Movement
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Correct a signed ledger entry. The original effect is reversed safely and retained for audit.
          </div>
        </div>
        <Link
          to="/stock/movements"
          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium text-gray-700 dark:text-gray-200"
        >
          <ArrowLeft className="w-3.5 h-3.5" /> Back
        </Link>
      </div>

      {error && (
        <div className="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs">{error}</div>
      )}

      <div className="px-4 py-3 rounded-lg bg-[#fff3cd] border border-[#ffecb5] text-[#664d03] text-xs flex items-center gap-2">
        <AlertTriangle className="w-4 h-4 shrink-0" />
        <span>
          Saving cancels the original movement, posts a reversal entry, then applies the corrected movement. If later stock activity makes the reversal unsafe, the correction is rejected with no partial changes.
        </span>
      </div>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setError('');
          saveMut.mutate();
        }}
      >
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">Movement details</h6>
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
                  setProductId(e.target.value);
                  setBatchId('');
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
                    {b.product_name} · {b.batch_no} · {fmtNum(b.quantity, 2)} on hand · {b.location}
                  </option>
                ))}
              </select>
            </div>
            <div className="md:col-span-2">
              <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">
                Movement type <span className="text-red-500">*</span>
              </label>
              <select
                required
                value={movementType}
                onChange={(e) => setMovementType(e.target.value)}
                className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              >
                {Object.entries(movementTypes).map(([val, lbl]) => (
                  <option key={val} value={val}>
                    {lbl}
                  </option>
                ))}
              </select>
            </div>
            <div className="md:col-span-2">
              <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">
                Quantity <span className="text-red-500">*</span>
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
              <div className="text-[11px] text-gray-500 mt-1">
                Enter a positive number; the selected type decides inward or outward.
              </div>
            </div>
            <div className="md:col-span-2">
              <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">
                Movement date <span className="text-red-500">*</span>
              </label>
              <input
                type="date"
                required
                value={movementDate}
                onChange={(e) => setMovementDate(e.target.value)}
                className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>
            <div className="md:col-span-2">
              <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">Unit cost</label>
              <input
                type="number"
                step="0.01"
                min="0"
                value={unitCost}
                onChange={(e) => setUnitCost(e.target.value)}
                className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>
            <div className="md:col-span-6">
              <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">Notes</label>
              <input
                type="text"
                maxLength={255}
                value={notes}
                onChange={(e) => setNotes(e.target.value)}
                placeholder="Correction reference"
                className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>
          </div>
          <div className="p-4 border-t border-[#e6e8ee] dark:border-gray-700">
            <button
              type="submit"
              disabled={saveMut.isPending}
              className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs cursor-pointer disabled:opacity-50"
            >
              <Save className="w-3.5 h-3.5" /> {saveMut.isPending ? 'Saving...' : 'Save Correction'}
            </button>
          </div>
        </div>
      </form>
    </div>
  );
}
