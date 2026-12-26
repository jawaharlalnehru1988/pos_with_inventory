import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { AlertTriangle, ArrowLeft, PackageCheck, Plus, Printer, X } from 'lucide-react';
import { api, ApiError, getCsrfToken } from '@/lib/api';
import { StockTabs } from '@/components/StockTabs';

interface PackingProductUnit {
  unit_id: number;
  unit_name: string;
  unit_symbol: string;
  conversion_factor: number;
}

interface PackingProduct {
  id: number;
  name: string;
  unit_symbol?: string;
  units: PackingProductUnit[];
  packed_packages?: Record<string, { package_count?: number }>;
}

interface PackingBatch {
  id: number;
  product_id: number;
  batch_no: string;
  location: string;
  quantity: number | string;
}

interface PackingRowDraft {
  product_id: string;
  unit_id: string;
  quantity: string;
  batch_id: string;
}

const emptyRow = (): PackingRowDraft => ({
  product_id: '',
  unit_id: '',
  quantity: '',
  batch_id: '',
});

const LEGACY_ORIGIN = import.meta.env.DEV ? 'http://localhost:8088' : '';

function num(v: string | number | undefined): number {
  const n = parseFloat(String(v ?? '0'));
  return Number.isFinite(n) ? n : 0;
}

export function StockPackingFormPage() {
  const qc = useQueryClient();
  const navigate = useNavigate();
  const { id } = useParams<{ id: string }>();
  const [searchParams] = useSearchParams();
  const editId = id ? Number(id) : 0;
  const isEdit = editId > 0;

  const prefillProductId = searchParams.get('product_id') || '';
  const prefillUnitId = searchParams.get('unit_id') || '';
  const prefillQty = searchParams.get('qty') || '';
  const prefillBarcodeTarget = searchParams.get('barcode_target') || '';
  const prefillHasBarcode = searchParams.get('has_barcode') !== '0';

  const [fromLocation, setFromLocation] = useState('Main Store');
  const [packingDate, setPackingDate] = useState(new Date().toISOString().slice(0, 10));
  const [notes, setNotes] = useState('');
  const [rows, setRows] = useState<PackingRowDraft[]>(() => [
    !isEdit && prefillProductId
      ? {
          product_id: prefillProductId,
          unit_id: prefillUnitId,
          quantity: prefillQty && num(prefillQty) > 0 ? prefillQty : '1',
          batch_id: '',
        }
      : emptyRow(),
  ]);
  const [loadedEditId, setLoadedEditId] = useState(0);
  const [error, setError] = useState('');
  const [prefillNotice, setPrefillNotice] = useState('');

  const { data } = useQuery({
    queryKey: ['stock', 'packing'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          products: PackingProduct[];
          batches: PackingBatch[];
          default_from_location?: string;
        };
      }>('/api/v1/stock/packing'),
  });

  const { data: editRes } = useQuery({
    queryKey: ['stock', 'packing', 'detail', editId],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          transfer: {
            from_location: string;
            transfer_date: string;
            notes?: string | null;
          };
          items: Array<{
            product_id: number;
            unit_id: number;
            quantity: number;
            batch_id?: number | null;
          }>;
        };
      }>(`/api/v1/stock/packing/${editId}`),
    enabled: isEdit,
  });

  const products = data?.data.products ?? [];
  const batches = data?.data.batches ?? [];

  useEffect(() => {
    if (!isEdit && data?.data.default_from_location) {
      setFromLocation(data.data.default_from_location);
    }
  }, [isEdit, data?.data.default_from_location]);

  useEffect(() => {
    if (isEdit || !prefillProductId || products.length === 0) return;
    const matched = products.find((p) => String(p.id) === prefillProductId);
    if (!matched) {
      setPrefillNotice(
        'This product does not have any active additional pack units configured yet. Edit the product under Inventory → Products to add pack units (e.g., 100g, 250g, 500g) before packing.'
      );
      return;
    }
    setPrefillNotice('');
    setRows((prev) => {
      if (prev.length !== 1 || prev[0].product_id !== prefillProductId) return prev;
      const validUnit =
        prefillUnitId && matched.units.some((u) => String(u.unit_id) === prefillUnitId)
          ? prefillUnitId
          : matched.units.length === 1
          ? String(matched.units[0].unit_id)
          : prev[0].unit_id;
      if (validUnit === prev[0].unit_id) return prev;
      return [{ ...prev[0], unit_id: validUnit }];
    });
  }, [isEdit, prefillProductId, prefillUnitId, products]);

  useEffect(() => {
    if (!isEdit || !editRes?.data || loadedEditId === editId) return;
    const t = editRes.data.transfer;
    setFromLocation(t.from_location || 'Main Store');
    setPackingDate(t.transfer_date ? t.transfer_date.slice(0, 10) : new Date().toISOString().slice(0, 10));
    setNotes(t.notes ?? '');
    setRows(
      editRes.data.items.length > 0
        ? editRes.data.items.map((it) => ({
            product_id: String(it.product_id),
            unit_id: String(it.unit_id),
            quantity: String(it.quantity),
            batch_id: it.batch_id ? String(it.batch_id) : '',
          }))
        : [emptyRow()]
    );
    setLoadedEditId(editId);
  }, [isEdit, editId, editRes, loadedEditId]);

  const computeEffect = (row: PackingRowDraft): string => {
    const product = products.find((p) => String(p.id) === row.product_id);
    if (!product) return '-';
    const unit = product.units.find((u) => String(u.unit_id) === row.unit_id);
    if (!unit) return '-';
    const factor = Math.max(0.000001, num(unit.conversion_factor));
    let baseQty = 0;
    if (row.batch_id) {
      const selected = batches.find((b) => String(b.id) === row.batch_id);
      baseQty = selected ? num(selected.quantity) : 0;
    } else {
      const loc = fromLocation.trim().toLowerCase();
      baseQty = batches
        .filter((b) => String(b.product_id) === row.product_id && b.location.trim().toLowerCase() === loc)
        .reduce((sum, b) => sum + num(b.quantity), 0);
    }
    const packs = num(row.quantity);
    const needed = packs * factor;
    const availablePacks = baseQty / factor;
    const readyPacks = num(product.packed_packages?.[String(unit.unit_id)]?.package_count ?? 0);
    let text = `${readyPacks.toFixed(2)} ${unit.unit_symbol} already packed · ${availablePacks.toFixed(2)} possible`;
    if (needed > 0) {
      text += ` · uses ${needed.toFixed(4)} ${product.unit_symbol || ''}`;
    }
    return text;
  };

  const submitBarcodePrint = (targetKey: string, copies: number) => {
    const form = document.createElement('form');
    form.method = 'post';
    form.action = `${LEGACY_ORIGIN}/barcodes/print?autoprint=1`;
    form.target = '_blank';

    const csrfToken =
      getCsrfToken() ||
      document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ||
      '';
    if (csrfToken) {
      const csrf = document.createElement('input');
      csrf.type = 'hidden';
      csrf.name = 'csrf_token';
      csrf.value = csrfToken;
      form.appendChild(csrf);
    }

    const idInput = document.createElement('input');
    idInput.type = 'hidden';
    idInput.name = 'ids[]';
    idInput.value = targetKey;
    form.appendChild(idInput);

    const copyInput = document.createElement('input');
    copyInput.type = 'hidden';
    copyInput.name = `copies[${targetKey}]`;
    copyInput.value = String(Math.max(1, Math.min(50, Math.round(copies) || 1)));
    form.appendChild(copyInput);

    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
  };

  const saveMut = useMutation({
    mutationFn: async (shouldPrintLabels: boolean) => {
      const url = isEdit ? `/api/v1/stock/packing/${editId}` : '/api/v1/stock/packing';
      const res = await api.post<{ ok: boolean; message: string }>(url, {
        from_location: fromLocation,
        packing_date: packingDate,
        notes,
        items: rows.map((r) => ({
          product_id: Number(r.product_id),
          unit_id: Number(r.unit_id),
          quantity: num(r.quantity),
          batch_id: r.batch_id ? Number(r.batch_id) : 0,
        })),
      });
      if (shouldPrintLabels && prefillBarcodeTarget && !prefillHasBarcode) {
        await api
          .post('/api/v1/barcodes/save', {
            target: prefillBarcodeTarget,
            barcode_mode: 'auto',
          })
          .catch(() => null);
      }
      return { res, shouldPrintLabels };
    },
    onSuccess: ({ shouldPrintLabels }) => {
      void qc.invalidateQueries({ queryKey: ['stock'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      void qc.invalidateQueries({ queryKey: ['barcodes'] });
      if (shouldPrintLabels && prefillBarcodeTarget) {
        const copies = num(rows[0]?.quantity) || num(prefillQty) || 1;
        submitBarcodePrint(prefillBarcodeTarget, copies);
      }
      navigate(prefillBarcodeTarget ? '/barcodes' : '/stock/packing');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Packing could not be recorded.'),
  });

  return (
    <div className="space-y-4">
      <StockTabs active="packing" />

      {/* Header Row (1:1 with resources/views/stock/packing_form.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">
            {isEdit ? 'Edit Packing' : 'New Packing'}
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Enter the number of packs made. Example: 10 × 100 g consumes 1 kg from bulk stock and creates 10 sellable packs in Packed Stock.
          </div>
        </div>
        <Link
          to={prefillBarcodeTarget ? '/barcodes' : '/stock/packing'}
          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium text-gray-700 dark:text-gray-200"
        >
          <ArrowLeft className="w-3.5 h-3.5" /> {prefillBarcodeTarget ? 'Back to Barcodes' : 'Back'}
        </Link>
      </div>

      {prefillNotice && (
        <div className="p-3 rounded-lg bg-[#fff3cd] dark:bg-amber-900/30 border border-[#ffecb5] dark:border-amber-800 text-[#664d03] dark:text-amber-200 text-xs flex items-start gap-2">
          <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5" />
          <span>{prefillNotice}</span>
        </div>
      )}

      {isEdit && (
        <div className="p-3 rounded-lg bg-[#fff3cd] dark:bg-amber-900/30 border border-[#ffecb5] dark:border-amber-800 text-[#664d03] dark:text-amber-200 text-xs flex items-start gap-2">
          <AlertTriangle className="w-4 h-4 shrink-0 mt-0.5" />
          <span>
            Saving will reverse this packing record, restore the original bulk batches, then repack the corrected quantity. Original ledger rows are retained for audit.
          </span>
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
          saveMut.mutate(false);
        }}
        className="space-y-4"
      >
        {/* Card 1: Packing details */}
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">Packing details</h6>
          </div>
          <div className="p-4 space-y-2 text-sm">
            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div>
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Source bulk location <span className="text-red-600">*</span>
                </label>
                <input
                  type="text"
                  required
                  maxLength={120}
                  value={fromLocation}
                  onChange={(e) => setFromLocation(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>
              <div>
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Packing date <span className="text-red-600">*</span>
                </label>
                <input
                  type="date"
                  required
                  value={packingDate}
                  onChange={(e) => setPackingDate(e.target.value)}
                  className="w-full h-9 px-2.5 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>
              <div>
                <label className="block text-xs font-medium text-gray-700 dark:text-gray-300 mb-1">
                  Notes
                </label>
                <input
                  type="text"
                  maxLength={255}
                  placeholder="Optional batch/reference note"
                  value={notes}
                  onChange={(e) => setNotes(e.target.value)}
                  className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>
            </div>
            <div className="text-xs text-gray-500 dark:text-gray-400">
              Destination is always <strong>Packed Stock</strong>. Product base stock is reduced by packs × pack size.
            </div>
          </div>
        </div>

        {/* Card 2: Packing rows */}
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
          <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700 flex items-center justify-between">
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">Packing rows</h6>
            <button
              type="button"
              onClick={() => setRows((prev) => [...prev, emptyRow()])}
              className="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border border-[#0d6efd] text-[#0d6efd] hover:bg-blue-50 dark:hover:bg-blue-950/30 text-xs font-medium cursor-pointer"
            >
              <Plus className="w-3.5 h-3.5" /> Add row
            </button>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-xs">
              <thead className="bg-gray-50 dark:bg-gray-700/40 text-xs text-gray-500 border-b border-[#e6e8ee] dark:border-gray-700">
                <tr>
                  <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                  <th className="text-left px-4 py-2.5 font-semibold min-w-[200px]">Product <span className="text-red-600">*</span></th>
                  <th className="text-left px-2 py-2.5 font-semibold min-w-[160px]">Pack unit <span className="text-red-600">*</span></th>
                  <th className="text-right px-2 py-2.5 font-semibold w-32">Packs made <span className="text-red-600">*</span></th>
                  <th className="text-left px-2 py-2.5 font-semibold min-w-[180px]">Source batch</th>
                  <th className="text-left px-2 py-2.5 font-semibold">Stock effect</th>
                  <th className="w-10 px-2 py-2.5" />
                </tr>
              </thead>
              <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                {rows.map((row, idx) => {
                  const prod = products.find((p) => String(p.id) === row.product_id);
                  const prodBatches = batches.filter((b) => String(b.product_id) === row.product_id);
                  return (
                    <tr key={idx}>
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                      <td className="px-4 py-2">
                        <select
                          required
                          value={row.product_id}
                          onChange={(e) =>
                            setRows((prev) =>
                              prev.map((r, i) =>
                                i === idx ? { ...r, product_id: e.target.value, unit_id: '', batch_id: '' } : r
                              )
                            )
                          }
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        >
                          <option value="">Select product</option>
                          {products.map((p) => (
                            <option key={p.id} value={String(p.id)}>{p.name}</option>
                          ))}
                        </select>
                      </td>
                      <td className="px-2 py-2">
                        <select
                          required
                          value={row.unit_id}
                          onChange={(e) =>
                            setRows((prev) =>
                              prev.map((r, i) => (i === idx ? { ...r, unit_id: e.target.value } : r))
                            )
                          }
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        >
                          <option value="">Select pack unit</option>
                          {(prod?.units ?? []).map((u) => (
                            <option key={u.unit_id} value={String(u.unit_id)}>
                              {u.unit_name} ({u.unit_symbol}) ·{' '}
                              {Number(u.conversion_factor).toFixed(u.conversion_factor < 1 ? 3 : 0)}{' '}
                              {prod?.unit_symbol || ''}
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
                            setRows((prev) =>
                              prev.map((r, i) => (i === idx ? { ...r, quantity: e.target.value } : r))
                            )
                          }
                          className="w-full h-8 px-2 text-right rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        />
                      </td>
                      <td className="px-2 py-2">
                        <select
                          value={row.batch_id}
                          onChange={(e) =>
                            setRows((prev) =>
                              prev.map((r, i) => (i === idx ? { ...r, batch_id: e.target.value } : r))
                            )
                          }
                          className="w-full h-8 px-2 rounded border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                        >
                          <option value="">Auto (oldest first)</option>
                          {prodBatches.map((b) => (
                            <option key={b.id} value={String(b.id)}>
                              {b.batch_no} ({b.location})
                            </option>
                          ))}
                        </select>
                      </td>
                      <td className="px-2 py-2 text-xs text-gray-500 dark:text-gray-400">
                        {computeEffect(row)}
                      </td>
                      <td className="px-2 py-2 text-right">
                        <button
                          type="button"
                          onClick={() =>
                            setRows((prev) =>
                              prev.length > 1 ? prev.filter((_, i) => i !== idx) : [emptyRow()]
                            )
                          }
                          className="w-7 h-7 rounded border border-red-300 text-red-600 hover:bg-red-50 inline-flex items-center justify-center cursor-pointer"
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
          <div className="px-4 py-3 border-t border-[#e6e8ee] dark:border-gray-700 bg-gray-50/40 dark:bg-gray-800/50 flex flex-wrap items-center gap-2.5">
            <button
              type="submit"
              disabled={saveMut.isPending}
              className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-sm font-semibold cursor-pointer"
            >
              <PackageCheck className="w-4 h-4" />
              {saveMut.isPending ? 'Recording...' : isEdit ? 'Update Packing' : 'Record Packing'}
            </button>
            {!isEdit && prefillBarcodeTarget && prefillBarcodeTarget.startsWith('unit:') && (
              <button
                type="button"
                disabled={saveMut.isPending}
                onClick={(e) => {
                  const formEl = e.currentTarget.form;
                  if (formEl && !formEl.reportValidity()) {
                    return;
                  }
                  setError('');
                  saveMut.mutate(true);
                }}
                className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-[#198754] hover:bg-[#157347] disabled:opacity-60 text-white text-sm font-semibold cursor-pointer"
              >
                <Printer className="w-4 h-4" />
                {saveMut.isPending ? 'Recording...' : 'Record Packing & Print Labels'}
              </button>
            )}
          </div>
        </div>
      </form>
    </div>
  );
}
