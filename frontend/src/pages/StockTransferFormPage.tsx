import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { AlertTriangle, ArrowLeft, ArrowLeftRight, Plus, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { StockTabs } from '@/components/StockTabs';

interface TransferProductUnit {
  unit_id: number;
  unit_name: string;
  unit_symbol: string;
  conversion_factor: number;
}

interface TransferProduct {
  id: number;
  name: string;
  unit_symbol?: string;
  units: TransferProductUnit[];
}

interface TransferBatch {
  id: number;
  product_id: number;
  batch_no: string;
  location: string;
  quantity: number | string;
}

interface LocationOption {
  id: number;
  name: string;
  type: string;
}

interface TransferRowDraft {
  product_id: string;
  unit_id: string;
  quantity: string;
  batch_id: string;
}

const emptyRow = (): TransferRowDraft => ({
  product_id: '',
  unit_id: '',
  quantity: '',
  batch_id: '',
});

function num(v: string | number | undefined): number {
  const n = parseFloat(String(v ?? '0'));
  return Number.isFinite(n) ? n : 0;
}

export function StockTransferFormPage() {
  const qc = useQueryClient();
  const navigate = useNavigate();
  const { id } = useParams<{ id: string }>();
  const editId = id ? Number(id) : 0;
  const isEdit = editId > 0;

  const [fromLocation, setFromLocation] = useState('Main Store');
  const [toLocation, setToLocation] = useState('');
  const [transferDate, setTransferDate] = useState(new Date().toISOString().slice(0, 10));
  const [notes, setNotes] = useState('');
  const [rows, setRows] = useState<TransferRowDraft[]>([emptyRow()]);
  const [loadedEditId, setLoadedEditId] = useState(0);
  const [error, setError] = useState('');

  const { data } = useQuery({
    queryKey: ['stock', 'transfer-list'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          products: TransferProduct[];
          batches: TransferBatch[];
          locations: LocationOption[];
        };
      }>('/api/v1/stock/transfer-list'),
  });

  const { data: editRes } = useQuery({
    queryKey: ['stock', 'transfers', 'detail', editId],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          transfer: {
            from_location: string;
            to_location: string;
            transfer_date: string;
            notes?: string | null;
          };
          form_rows: Array<{
            product_id: number;
            unit_id: number;
            quantity: number;
            batch_id?: number | null;
          }>;
          batches: TransferBatch[];
        };
      }>(`/api/v1/stock/transfers/${editId}`),
    enabled: isEdit,
  });

  const products = data?.data.products ?? [];
  const batches = isEdit && editRes?.data.batches ? editRes.data.batches : data?.data.batches ?? [];
  const locations = data?.data.locations ?? [];

  useEffect(() => {
    if (!isEdit || !editRes?.data || loadedEditId === editId) return;
    const t = editRes.data.transfer;
    setFromLocation(t.from_location || 'Main Store');
    setToLocation(t.to_location || '');
    setTransferDate(t.transfer_date ? t.transfer_date.slice(0, 10) : new Date().toISOString().slice(0, 10));
    setNotes(t.notes ?? '');
    setRows(
      editRes.data.form_rows.length > 0
        ? editRes.data.form_rows.map((it) => ({
            product_id: String(it.product_id),
            unit_id: String(it.unit_id),
            quantity: String(it.quantity),
            batch_id: it.batch_id ? String(it.batch_id) : '',
          }))
        : [emptyRow()]
    );
    setLoadedEditId(editId);
  }, [isEdit, editRes, editId, loadedEditId]);

  const saveMut = useMutation({
    mutationFn: () => {
      const endpoint = isEdit ? `/api/v1/stock/transfers/${editId}` : '/api/v1/stock/transfers';
      return api.post<{ ok: boolean; message: string; id: number }>(endpoint, {
        from_location: fromLocation,
        to_location: toLocation,
        transfer_date: transferDate,
        notes,
        items: rows.map((r) => ({
          product_id: Number(r.product_id),
          unit_id: Number(r.unit_id),
          quantity: Number(r.quantity),
          batch_id: r.batch_id ? Number(r.batch_id) : null,
        })),
      });
    },
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      navigate(res.id ? `/stock/transfers/${res.id}` : '/stock/transfers');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Stock transfer could not be saved.'),
  });

  const updateRow = (idx: number, patch: Partial<TransferRowDraft>) => {
    setRows((prev) => prev.map((r, i) => (i === idx ? { ...r, ...patch } : r)));
  };

  const fromInList = locations.some((l) => l.name === fromLocation);
  const toInList = locations.some((l) => l.name === toLocation);

  return (
    <div className="space-y-4">
      <StockTabs active="transfers" />

      {/* Header */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            {isEdit ? 'Edit Stock Transfer' : 'New Stock Transfer'}
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Choose Almond, then pick 100g / 250g / 500g as the unit. Enter the number of packs; the equivalent kilograms are deducted from the source batch. Example: 10 × 250g deducts 2.5 kg.
          </div>
        </div>
        <Link
          to="/stock/transfers"
          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium text-gray-700 dark:text-gray-200"
        >
          <ArrowLeft className="w-3.5 h-3.5" /> Back
        </Link>
      </div>

      {error && (
        <div className="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs">
          {error}
        </div>
      )}

      {isEdit && (
        <div className="px-4 py-3 rounded-lg bg-[#fff3cd] border border-[#ffecb5] text-[#664d03] text-xs flex items-center gap-2">
          <AlertTriangle className="w-4 h-4 shrink-0" />
          <span>
            Saving will restore the original source batches, reverse the original destination batches, then post this corrected transfer. The original ledger rows are retained for audit.
          </span>
        </div>
      )}

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setError('');
          saveMut.mutate();
        }}
        className="space-y-4"
      >
        {/* Transfer details */}
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">Transfer details</h6>
          </div>
          <div className="p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
            <div>
              <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">
                From location <span className="text-red-500">*</span>
              </label>
              <select
                required
                value={fromLocation}
                onChange={(e) => setFromLocation(e.target.value)}
                className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              >
                {locations.map((loc) => (
                  <option key={loc.id} value={loc.name}>
                    {loc.name} ({loc.type.charAt(0).toUpperCase() + loc.type.slice(1)})
                  </option>
                ))}
                {!fromInList && fromLocation && (
                  <option value={fromLocation}>{fromLocation} (legacy)</option>
                )}
              </select>
            </div>
            <div>
              <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">
                To location <span className="text-red-500">*</span>
              </label>
              <select
                required
                value={toLocation}
                onChange={(e) => setToLocation(e.target.value)}
                className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              >
                <option value="">Select destination</option>
                {locations.map((loc) => (
                  <option key={loc.id} value={loc.name}>
                    {loc.name} ({loc.type.charAt(0).toUpperCase() + loc.type.slice(1)})
                  </option>
                ))}
                {!toInList && toLocation && (
                  <option value={toLocation}>{toLocation} (legacy)</option>
                )}
              </select>
            </div>
            <div>
              <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">
                Transfer date <span className="text-red-500">*</span>
              </label>
              <input
                type="date"
                required
                value={transferDate}
                onChange={(e) => setTransferDate(e.target.value)}
                className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>
            <div>
              <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">Notes</label>
              <input
                type="text"
                maxLength={255}
                value={notes}
                onChange={(e) => setNotes(e.target.value)}
                placeholder="Optional reference"
                className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>
          </div>
        </div>

        {/* Transfer rows */}
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex items-center justify-between">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">Transfer rows</h6>
            <button
              type="button"
              onClick={() => setRows((prev) => [...prev, emptyRow()])}
              className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-md border border-[#0d6efd] text-[#0d6efd] hover:bg-[#0d6efd] hover:text-white text-xs font-medium transition-colors cursor-pointer"
            >
              <Plus className="w-3.5 h-3.5" /> Add row
            </button>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-xs">
              <thead className="bg-gray-50/70 dark:bg-gray-700/40 text-[11px] uppercase tracking-wide text-gray-500 border-b border-[#e6e8ee] dark:border-gray-700">
                <tr>
                  <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-2.5 min-w-[220px]">
                    Product <span className="text-red-500">*</span>
                  </th>
                  <th className="text-left px-3 py-2.5 min-w-[150px]">
                    Unit <span className="text-red-500">*</span>
                  </th>
                  <th className="text-right px-3 py-2.5 w-[150px]">
                    Quantity <span className="text-red-500">*</span>
                  </th>
                  <th className="text-left px-3 py-2.5 min-w-[210px]">Source batch</th>
                  <th className="text-left px-3 py-2.5">Available</th>
                  <th className="px-3 py-2.5" />
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {rows.map((row, idx) => {
                  const prod = products.find((p) => String(p.id) === row.product_id);
                  const units = prod?.units ?? [];
                  const matchingBatches = batches.filter(
                    (b) =>
                      String(b.product_id) === row.product_id &&
                      (!fromLocation || b.location.toLowerCase() === fromLocation.toLowerCase())
                  );
                  const selectedBatch = matchingBatches.find((b) => String(b.id) === row.batch_id);
                  const availBase = selectedBatch
                    ? num(selectedBatch.quantity)
                    : matchingBatches.reduce((sum, b) => sum + num(b.quantity), 0);
                  const unit = units.find((u) => String(u.unit_id) === row.unit_id);
                  const factor = Math.max(0.000001, num(unit?.conversion_factor || 1));
                  const neededBase = num(row.quantity) * factor;

                  return (
                    <tr key={idx}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2">
                        <select
                          required
                          value={row.product_id}
                          onChange={(e) => {
                            const nextProd = products.find((p) => String(p.id) === e.target.value);
                            const defaultUnit = nextProd?.units[0]?.unit_id ? String(nextProd.units[0].unit_id) : '';
                            updateRow(idx, { product_id: e.target.value, unit_id: defaultUnit, batch_id: '' });
                          }}
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        >
                          <option value="">Select product</option>
                          {products.map((p) => (
                            <option key={p.id} value={String(p.id)}>
                              {p.name}
                            </option>
                          ))}
                        </select>
                      </td>
                      <td className="px-3 py-2">
                        <select
                          required
                          value={row.unit_id}
                          onChange={(e) => updateRow(idx, { unit_id: e.target.value })}
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        >
                          <option value="">Select unit</option>
                          {units.map((u) => (
                            <option key={u.unit_id} value={String(u.unit_id)}>
                              {u.unit_symbol || u.unit_name}
                            </option>
                          ))}
                        </select>
                      </td>
                      <td className="px-3 py-2">
                        <input
                          type="number"
                          step="0.0001"
                          min="0.0001"
                          required
                          value={row.quantity}
                          onChange={(e) => updateRow(idx, { quantity: e.target.value })}
                          className="w-full h-8 px-2 text-right rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        />
                      </td>
                      <td className="px-3 py-2">
                        <select
                          value={row.batch_id}
                          onChange={(e) => updateRow(idx, { batch_id: e.target.value })}
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        >
                          <option value="">Auto (oldest first)</option>
                          {matchingBatches.map((b) => (
                            <option key={b.id} value={String(b.id)}>
                              {b.batch_no} ({num(b.quantity).toFixed(2)} {prod?.unit_symbol || ''})
                            </option>
                          ))}
                        </select>
                      </td>
                      <td className="px-3 py-2 text-gray-500 whitespace-nowrap">
                        {prod ? (
                          <span className={neededBase > availBase ? 'text-red-600 font-semibold' : ''}>
                            {availBase.toFixed(2)} {prod.unit_symbol || ''}
                            {neededBase > 0 && ` (needs ${neededBase.toFixed(2)})`}
                          </span>
                        ) : (
                          '-'
                        )}
                      </td>
                      <td className="px-3 py-2 text-right">
                        <button
                          type="button"
                          disabled={rows.length <= 1}
                          onClick={() => setRows((prev) => prev.filter((_, i) => i !== idx))}
                          className="p-1.5 rounded border border-[#dc3545] text-[#dc3545] hover:bg-[#dc3545] hover:text-white disabled:opacity-40 cursor-pointer"
                          title="Remove row"
                        >
                          <X className="w-3.5 h-3.5" />
                        </button>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
          <div className="p-4 border-t border-[#e6e8ee] dark:border-gray-700">
            <button
              type="submit"
              disabled={saveMut.isPending}
              className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs cursor-pointer disabled:opacity-50"
            >
              <ArrowLeftRight className="w-3.5 h-3.5" />
              {saveMut.isPending ? 'Saving...' : isEdit ? 'Save Correction' : 'Complete Transfer'}
            </button>
          </div>
        </div>
      </form>
    </div>
  );
}
