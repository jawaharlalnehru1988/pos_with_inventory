import React, { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeftRight } from 'lucide-react';
import { api } from '@/lib/api';

interface TransfersData {
  stock_transfers: Array<{ id: number; transfer_no: string; from_location: string; to_location: string; transfer_date: string; status: string }>;
  branch_transfers: Array<{ id: number; transfer_no: string; from_location?: string; to_location?: string; created_at?: string; status: string }>;
}

export function TransfersPage() {
  const [tab, setTab] = useState<'stock' | 'branch'>('stock');

  const { data, isLoading } = useQuery({
    queryKey: ['stock', 'transfers'],
    queryFn: () => api.get<{ ok: boolean; data: TransfersData }>('/api/v1/stock/transfers'),
  });

  const d = data?.data;

  return (
    <div className="space-y-4">
      <div className="flex gap-2">
        <button
          onClick={() => setTab('stock')}
          className={`px-3.5 py-2 rounded-lg text-xs font-bold cursor-pointer ${
            tab === 'stock' ? 'bg-[#8a4b18] text-white' : 'bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700'
          }`}
        >
          Internal Stock Transfers ({d?.stock_transfers.length ?? 0})
        </button>
        <button
          onClick={() => setTab('branch')}
          className={`px-3.5 py-2 rounded-lg text-xs font-bold cursor-pointer ${
            tab === 'branch' ? 'bg-[#8a4b18] text-white' : 'bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700'
          }`}
        >
          Branch Stock Transfers ({d?.branch_transfers.length ?? 0})
        </button>
      </div>

      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden shadow-xs">
        <table className="w-full text-sm">
          <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
            <tr>
              <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
              <th className="text-left px-4 py-3 font-semibold">Transfer #</th>
              <th className="text-left px-4 py-3 font-semibold">From</th>
              <th className="text-left px-4 py-3 font-semibold">To</th>
              <th className="text-left px-4 py-3 font-semibold">Date</th>
              <th className="text-center px-4 py-3 font-semibold">Status</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
            {isLoading ? (
              <tr><td colSpan={6} className="px-4 py-8 text-center text-gray-400">Loading transfers...</td></tr>
            ) : tab === 'stock' ? (
              (d?.stock_transfers ?? []).length === 0 ? (
                <tr>
                  <td colSpan={6} className="px-4 py-10 text-center text-gray-400">
                    <ArrowLeftRight className="w-7 h-7 mx-auto mb-1 opacity-40" /> No stock transfers recorded yet.
                  </td>
                </tr>
              ) : (
                d!.stock_transfers.map((t, idx) => (
                  <tr key={t.id}>
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold text-[#8a4b18] dark:text-[#f6d365]">{t.transfer_no}</td>
                    <td className="px-4 py-2.5">{t.from_location}</td>
                    <td className="px-4 py-2.5">{t.to_location}</td>
                    <td className="px-4 py-2.5 text-xs">{t.transfer_date}</td>
                    <td className="px-4 py-2.5 text-center capitalize text-xs">{t.status}</td>
                  </tr>
                ))
              )
            ) : (d?.branch_transfers ?? []).length === 0 ? (
              <tr>
                <td colSpan={6} className="px-4 py-10 text-center text-gray-400">
                  <ArrowLeftRight className="w-7 h-7 mx-auto mb-1 opacity-40" /> No branch transfers recorded yet.
                </td>
              </tr>
            ) : (
              d!.branch_transfers.map((t, idx) => (
                <tr key={t.id}>
                  <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                  <td className="px-4 py-2.5 font-semibold text-[#8a4b18] dark:text-[#f6d365]">{t.transfer_no}</td>
                  <td className="px-4 py-2.5">{t.from_location || 'Hub'}</td>
                  <td className="px-4 py-2.5">{t.to_location || 'Branch'}</td>
                  <td className="px-4 py-2.5 text-xs">{t.created_at || '—'}</td>
                  <td className="px-4 py-2.5 text-center capitalize text-xs">{t.status}</td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>
    </div>
  );
}
