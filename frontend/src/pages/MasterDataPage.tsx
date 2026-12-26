import React, { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Plus, Trash2 } from 'lucide-react';
import { api, ApiError } from '@/lib/api';

type Tab = 'categories' | 'brands' | 'units';

interface MasterDataResponse {
  ok: boolean;
  data: {
    categories: Array<{ id: number; name: string; label_discount_percent: number; status: number }>;
    brands: Array<{ id: number; name: string; description: string | null; status: number }>;
    units: Array<{ id: number; name: string; symbol: string; conversion_to_base: number; status: number }>;
  };
}

export function MasterDataPage({ initialTab = 'categories' }: { initialTab?: Tab }) {
  const qc = useQueryClient();
  const [tab, setTab] = useState<Tab>(initialTab);
  const [name, setName] = useState('');
  const [discount, setDiscount] = useState('0');
  const [symbol, setSymbol] = useState('');
  const [conversion, setConversion] = useState('1');
  const [error, setError] = useState('');
  const [toast, setToast] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['master-data'],
    queryFn: () => api.get<MasterDataResponse>('/api/v1/master-data'),
  });

  const showToast = (msg: string) => {
    setToast(msg);
    setTimeout(() => setToast(''), 3000);
  };

  const addMut = useMutation({
    mutationFn: () => {
      if (tab === 'categories') {
        return api.post<{ ok: boolean; message: string }>('/api/v1/categories', {
          name,
          label_discount_percent: Number(discount || 0),
        });
      }
      if (tab === 'brands') {
        return api.post<{ ok: boolean; message: string }>('/api/v1/brands', { name });
      }
      return api.post<{ ok: boolean; message: string }>('/api/v1/units', {
        name,
        symbol,
        conversion_to_base: Number(conversion || 1),
      });
    },
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['master-data'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      setName('');
      setDiscount('0');
      setSymbol('');
      setConversion('1');
      setError('');
      showToast(res.message);
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Failed to save.'),
  });

  const delMut = useMutation({
    mutationFn: ({ kind, id }: { kind: Tab; id: number }) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/${kind}/${id}/delete`),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['master-data'] });
      showToast(res.message);
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Cannot delete.'),
  });

  const categories = data?.data.categories ?? [];
  const brands = data?.data.brands ?? [];
  const units = data?.data.units ?? [];

  return (
    <div className="space-y-4">
      {toast && (
        <div className="fixed bottom-5 right-5 z-50 px-4 py-2.5 rounded-xl bg-[#4b260d] text-white text-sm shadow-xl">
          {toast}
        </div>
      )}

      {/* Tabs */}
      <div className="flex gap-2">
        {(['categories', 'brands', 'units'] as Tab[]).map((t) => (
          <button
            key={t}
            onClick={() => {
              setTab(t);
              setError('');
            }}
            className={`px-4 py-2 rounded-lg text-xs font-bold uppercase tracking-wide cursor-pointer ${
              tab === t
                ? 'bg-[#8a4b18] text-white'
                : 'bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700 text-gray-600 dark:text-gray-300'
            }`}
          >
            {t}
          </button>
        ))}
      </div>

      {/* Quick Add Bar */}
      <form
        onSubmit={(e) => {
          e.preventDefault();
          addMut.mutate();
        }}
        className="bg-white dark:bg-gray-800 rounded-xl p-4 border border-[#e6e8ee] dark:border-gray-700 flex flex-wrap items-end gap-3"
      >
        <div className="flex-1 min-w-[200px]">
          <label className="block text-xs font-semibold mb-1 capitalize">New {tab.slice(0, -1)} Name *</label>
          <input
            required
            value={name}
            onChange={(e) => setName(e.target.value)}
            className="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700"
            placeholder={`Enter ${tab.slice(0, -1)} name`}
          />
        </div>

        {tab === 'categories' && (
          <div className="w-36">
            <label className="block text-xs font-semibold mb-1">Default Disc %</label>
            <input
              type="number"
              min="0"
              max="100"
              step="0.5"
              value={discount}
              onChange={(e) => setDiscount(e.target.value)}
              className="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700"
            />
          </div>
        )}

        {tab === 'units' && (
          <>
            <div className="w-28">
              <label className="block text-xs font-semibold mb-1">Symbol *</label>
              <input
                required
                value={symbol}
                onChange={(e) => setSymbol(e.target.value)}
                placeholder="e.g. 250g"
                className="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>
            <div className="w-36">
              <label className="block text-xs font-semibold mb-1">To Base (g) *</label>
              <input
                type="number"
                min="0.001"
                step="any"
                required
                value={conversion}
                onChange={(e) => setConversion(e.target.value)}
                className="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700"
              />
            </div>
          </>
        )}

        <button
          type="submit"
          disabled={addMut.isPending}
          className="inline-flex items-center gap-1.5 px-4 py-2 rounded-lg bg-[#8a4b18] hover:bg-[#693813] text-white text-sm font-semibold cursor-pointer"
        >
          <Plus className="w-4 h-4" /> Add
        </button>
      </form>

      {error && (
        <div className="p-3 rounded-lg bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-xs">
          {error}
        </div>
      )}

      {/* List */}
      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden shadow-xs">
        <table className="w-full text-sm">
          <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
            <tr>
              <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
              <th className="text-left px-4 py-3 font-semibold">Name</th>
              {tab === 'categories' && <th className="text-right px-4 py-3 font-semibold">Category Discount</th>}
              {tab === 'units' && (
                <>
                  <th className="text-left px-4 py-3 font-semibold">Symbol</th>
                  <th className="text-right px-4 py-3 font-semibold">Conversion to Base</th>
                </>
              )}
              <th className="text-right px-4 py-3 font-semibold">Action</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
            {isLoading ? (
              <tr>
                <td colSpan={tab === 'units' ? 5 : tab === 'categories' ? 4 : 3} className="px-4 py-8 text-center text-gray-400">Loading...</td>
              </tr>
            ) : tab === 'categories' ? (
              categories.map((c, idx) => (
                <tr key={c.id}>
                  <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                  <td className="px-4 py-2.5 font-semibold">{c.name}</td>
                  <td className="px-4 py-2.5 text-right">{Number(c.label_discount_percent ?? 0)}%</td>
                  <td className="px-4 py-2.5 text-right">
                    <button
                      onClick={() => delMut.mutate({ kind: 'categories', id: c.id })}
                      className="p-1.5 text-red-600 hover:bg-red-50 dark:hover:bg-red-900/30 rounded cursor-pointer"
                    >
                      <Trash2 className="w-4 h-4" />
                    </button>
                  </td>
                </tr>
              ))
            ) : tab === 'brands' ? (
              brands.map((b, idx) => (
                <tr key={b.id}>
                  <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                  <td className="px-4 py-2.5 font-semibold">{b.name}</td>
                  <td className="px-4 py-2.5 text-right">
                    <button
                      onClick={() => delMut.mutate({ kind: 'brands', id: b.id })}
                      className="p-1.5 text-red-600 hover:bg-red-50 dark:hover:bg-red-900/30 rounded cursor-pointer"
                    >
                      <Trash2 className="w-4 h-4" />
                    </button>
                  </td>
                </tr>
              ))
            ) : (
              units.map((u, idx) => (
                <tr key={u.id}>
                  <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                  <td className="px-4 py-2.5 font-semibold">{u.name}</td>
                  <td className="px-4 py-2.5 font-mono text-xs">{u.symbol}</td>
                  <td className="px-4 py-2.5 text-right">{Number(u.conversion_to_base)} g</td>
                  <td className="px-4 py-2.5 text-right">
                    <button
                      onClick={() => delMut.mutate({ kind: 'units', id: u.id })}
                      className="p-1.5 text-red-600 hover:bg-red-50 dark:hover:bg-red-900/30 rounded cursor-pointer"
                    >
                      <Trash2 className="w-4 h-4" />
                    </button>
                  </td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
}
