import React, { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate } from 'react-router-dom';
import { ArrowLeft, Barcode as BarcodeIcon } from 'lucide-react';
import { api, ApiError } from '@/lib/api';

interface BarcodeTarget {
  scope: 'product' | 'unit';
  target_id: number;
  name: string;
  unit_label: string;
  current_barcode?: string | null;
}

export function BarcodeCreatePage() {
  const qc = useQueryClient();
  const navigate = useNavigate();

  const [target, setTarget] = useState('');
  const [barcodeMode, setBarcodeMode] = useState<'auto' | 'custom'>('auto');
  const [barcode, setBarcode] = useState('');
  const [error, setError] = useState('');

  const { data } = useQuery({
    queryKey: ['barcodes'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: { targets: BarcodeTarget[] };
      }>('/api/v1/barcodes'),
  });

  const targets = data?.data.targets ?? [];

  const selectedTarget = useMemo(
    () => targets.find((t) => `${t.scope}:${t.target_id}` === target) ?? null,
    [targets, target]
  );

  const saveMut = useMutation({
    mutationFn: () =>
      api.post<{ ok: boolean; message: string }>('/api/v1/barcodes/save', {
        target,
        barcode_mode: barcodeMode,
        barcode: barcodeMode === 'custom' ? barcode : '',
      }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['barcodes'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      navigate('/barcodes');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Barcode could not be saved.'),
  });

  return (
    <div className="space-y-4">
      {/* Header Row (1:1 with resources/views/barcodes/form.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-xl font-bold text-gray-900 dark:text-white leading-tight">Assign Barcode</h4>
          <div className="text-xs text-gray-500 dark:text-gray-400">
            Set a unique barcode on a product base unit or an individual pack unit.
          </div>
        </div>
        <Link
          to="/barcodes"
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

      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
          <h6 className="text-sm font-bold text-gray-900 dark:text-white">Barcode details</h6>
        </div>
        <form
          onSubmit={(e) => {
            e.preventDefault();
            setError('');
            saveMut.mutate();
          }}
        >
          <div className="p-5 grid grid-cols-1 md:grid-cols-12 gap-4 text-sm">
            <div className="md:col-span-6 space-y-1">
              <label className="block text-xs font-medium text-gray-700 dark:text-gray-300">
                Product or unit <span className="text-red-600">*</span>
              </label>
              <select
                required
                value={target}
                onChange={(e) => setTarget(e.target.value)}
                className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
              >
                <option value="">Select target</option>
                {targets.map((t) => {
                  const val = `${t.scope}:${t.target_id}`;
                  const cur = (t.current_barcode ?? '').trim();
                  return (
                    <option key={val} value={val}>
                      {t.name} · {t.unit_label} · {cur !== '' ? 'Assigned' : 'Not assigned'}
                    </option>
                  );
                })}
              </select>
              <div className="text-xs text-gray-500 dark:text-gray-400">
                {selectedTarget
                  ? selectedTarget.current_barcode
                    ? `Current barcode: ${selectedTarget.current_barcode}`
                    : 'Current barcode: Not assigned'
                  : 'Select a target to see its current barcode.'}
              </div>
              <div className="text-xs text-gray-500 dark:text-gray-400">
                Base unit barcodes are also shown on the product screen. Pack units can have their own barcode.
              </div>
            </div>

            <div className="md:col-span-6 space-y-1.5">
              <label className="block text-xs font-medium text-gray-700 dark:text-gray-300">
                Barcode source
              </label>
              <div className="flex items-center gap-4 text-xs">
                <label className="inline-flex items-center gap-1.5 cursor-pointer">
                  <input
                    type="radio"
                    name="barcode_mode"
                    checked={barcodeMode === 'auto'}
                    onChange={() => setBarcodeMode('auto')}
                  />
                  Auto assign
                </label>
                <label className="inline-flex items-center gap-1.5 cursor-pointer">
                  <input
                    type="radio"
                    name="barcode_mode"
                    checked={barcodeMode === 'custom'}
                    onChange={() => setBarcodeMode('custom')}
                  />
                  Custom barcode
                </label>
              </div>
              {barcodeMode === 'auto' ? (
                <div className="text-xs text-gray-500 dark:text-gray-400">
                  Generates a unique EAN-13 value using the prefix in Barcode Settings.
                </div>
              ) : (
                <div className="space-y-1 pt-1">
                  <input
                    type="text"
                    maxLength={80}
                    required
                    placeholder="Enter barcode value"
                    value={barcode}
                    onChange={(e) => setBarcode(e.target.value)}
                    className="w-full h-9 px-3 text-sm rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                  <div className="text-xs text-gray-500 dark:text-gray-400">
                    Use the value already printed on your labels or packaging.
                  </div>
                </div>
              )}
            </div>
          </div>

          <div className="px-5 py-3 border-t border-[#e6e8ee] dark:border-gray-700 bg-gray-50/40 dark:bg-gray-800/50">
            <button
              type="submit"
              disabled={saveMut.isPending}
              className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] disabled:opacity-60 text-white text-sm font-semibold cursor-pointer"
            >
              <BarcodeIcon className="w-4 h-4" />
              {saveMut.isPending ? 'Assigning...' : 'Assign Barcode'}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}
