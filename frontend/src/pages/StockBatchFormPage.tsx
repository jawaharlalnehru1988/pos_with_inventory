import React, { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { ArrowLeft, Info, Save } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { StockTabs } from '@/components/StockTabs';
import { fmtNum } from '@/components/DataTableControls';

interface BatchDetail {
  id: number;
  product_name?: string;
  batch_no: string;
  location: string;
  expiry_date?: string | null;
  quantity?: number;
  status: string;
}

export function StockBatchFormPage() {
  const { id } = useParams<{ id: string }>();
  const batchId = Number(id ?? 0);
  const navigate = useNavigate();
  const qc = useQueryClient();

  const [batchNo, setBatchNo] = useState('');
  const [location, setLocation] = useState('Main Store');
  const [expiryDate, setExpiryDate] = useState('');
  const [status, setStatus] = useState('active');
  const [loaded, setLoaded] = useState(0);
  const [error, setError] = useState('');

  const { data } = useQuery({
    queryKey: ['stock', 'batch', batchId],
    queryFn: () =>
      api.get<{ ok: boolean; data: { batch: BatchDetail } }>(`/api/v1/stock/batches/${batchId}`),
    enabled: batchId > 0,
  });

  const batch = data?.data.batch;

  useEffect(() => {
    if (!batch || loaded === batchId) return;
    setBatchNo(batch.batch_no || '');
    setLocation(batch.location || 'Main Store');
    setExpiryDate(batch.expiry_date ? batch.expiry_date.slice(0, 10) : '');
    setStatus(batch.status || 'active');
    setLoaded(batchId);
  }, [batch, batchId, loaded]);

  const saveMut = useMutation({
    mutationFn: () =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/stock/batches/${batchId}`, {
        batch_no: batchNo,
        location,
        expiry_date: expiryDate,
        status,
      }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['stock'] });
      navigate('/stock/batches');
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Batch could not be updated.'),
  });

  return (
    <div className="space-y-4">
      <StockTabs active="batches" />

      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            Edit Batch
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            {batch?.product_name || ''} · {batch?.batch_no || ''} · {fmtNum(batch?.quantity, 2)} available
          </div>
        </div>
        <Link
          to="/stock/batches"
          className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 hover:bg-gray-50 dark:hover:bg-gray-700 text-xs font-medium text-gray-700 dark:text-gray-200"
        >
          <ArrowLeft className="w-3.5 h-3.5" /> Back
        </Link>
      </div>

      {error && (
        <div className="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs">{error}</div>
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
            <h6 className="text-sm font-bold text-gray-900 dark:text-white">Batch details</h6>
          </div>
          <div className="p-4 space-y-4 text-xs">
            <div className="px-4 py-2.5 rounded-lg bg-[#cff4fc] dark:bg-sky-900/30 border border-[#9eeaf9] dark:border-sky-800 text-[#055160] dark:text-sky-200 flex items-center gap-2">
              <Info className="w-4 h-4 shrink-0" />
              <span>
                Quantity changes are made through stock adjustments so that every change has a movement and audit record.
              </span>
            </div>
            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div>
                <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">
                  Batch number <span className="text-red-500">*</span>
                </label>
                <input
                  type="text"
                  required
                  maxLength={80}
                  value={batchNo}
                  onChange={(e) => setBatchNo(e.target.value)}
                  className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>
              <div>
                <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">
                  Location <span className="text-red-500">*</span>
                </label>
                <input
                  type="text"
                  required
                  maxLength={120}
                  value={location}
                  onChange={(e) => setLocation(e.target.value)}
                  className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>
              <div>
                <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">Expiry date</label>
                <input
                  type="date"
                  value={expiryDate}
                  onChange={(e) => setExpiryDate(e.target.value)}
                  className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                />
              </div>
              <div>
                <label className="block font-medium text-gray-700 dark:text-gray-200 mb-1">Status</label>
                <select
                  value={status}
                  onChange={(e) => setStatus(e.target.value)}
                  className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700"
                >
                  {['active', 'expired', 'exhausted', 'damaged', 'negative'].map((st) => (
                    <option key={st} value={st}>
                      {st.charAt(0).toUpperCase() + st.slice(1)}
                    </option>
                  ))}
                </select>
              </div>
            </div>
          </div>
          <div className="p-4 border-t border-[#e6e8ee] dark:border-gray-700">
            <button
              type="submit"
              disabled={saveMut.isPending}
              className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs cursor-pointer disabled:opacity-50"
            >
              <Save className="w-3.5 h-3.5" /> {saveMut.isPending ? 'Saving...' : 'Save Batch'}
            </button>
          </div>
        </div>
      </form>
    </div>
  );
}
