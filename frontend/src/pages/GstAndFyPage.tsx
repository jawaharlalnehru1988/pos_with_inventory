import React, { useEffect, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Calendar, FileSpreadsheet } from 'lucide-react';
import { api } from '@/lib/api';
import { formatMoney } from '@/lib/pricing';

export function GstAndFyPage({ initialTab = 'gst' }: { initialTab?: 'gst' | 'fy' }) {
  const [tab, setTab] = useState<'gst' | 'fy'>(initialTab);
  const [period, setPeriod] = useState(new Date().toISOString().slice(0, 7));

  useEffect(() => {
    setTab(initialTab);
  }, [initialTab]);

  const { data: gstRes, isLoading: gstLoading } = useQuery({
    queryKey: ['gst-returns', period],
    queryFn: () => api.get<{ ok: boolean; data: Record<string, unknown> }>(`/api/v1/gst-returns?period=${period}`),
    enabled: tab === 'gst',
  });

  const { data: fyRes, isLoading: fyLoading } = useQuery({
    queryKey: ['financial-year'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          current: { label?: string; start_date?: string; end_date?: string; status?: string };
          years: Array<{ id: number; label: string; start_date: string; end_date: string; status: string }>;
        };
      }>('/api/v1/financial-year'),
    enabled: tab === 'fy',
  });

  const gstSummary = (gstRes?.data?.summary ?? gstRes?.data ?? {}) as Record<string, unknown>;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex gap-2">
          <button
            onClick={() => setTab('gst')}
            className={`inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-bold cursor-pointer ${
              tab === 'gst' ? 'bg-[#8a4b18] text-white' : 'bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700'
            }`}
          >
            <FileSpreadsheet className="w-3.5 h-3.5" /> GST Returns (GSTR-1 / 3B)
          </button>
          <button
            onClick={() => setTab('fy')}
            className={`inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-bold cursor-pointer ${
              tab === 'fy' ? 'bg-[#8a4b18] text-white' : 'bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700'
            }`}
          >
            <Calendar className="w-3.5 h-3.5" /> Financial Year (1 Apr – 31 Mar)
          </button>
        </div>

        {tab === 'gst' && (
          <input
            type="month"
            value={period}
            onChange={(e) => setPeriod(e.target.value)}
            className="px-3 py-1.5 text-xs rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700"
          />
        )}
      </div>

      {tab === 'gst' ? (
        <div className="bg-white dark:bg-gray-800 rounded-xl p-5 border border-[#e6e8ee] dark:border-gray-700 shadow-xs">
          {gstLoading ? (
            <div className="py-8 text-center text-gray-400 text-sm">Computing GST return for {period}...</div>
          ) : (
            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
              {Object.entries(gstSummary)
                .filter(([, v]) => typeof v === 'number' || typeof v === 'string')
                .map(([k, v]) => (
                  <div key={k} className="p-3.5 rounded-xl bg-[#f4f6f9] dark:bg-gray-900/50 border border-[#e6e8ee] dark:border-gray-700">
                    <div className="text-[11px] uppercase text-gray-500">{k.replace(/_/g, ' ')}</div>
                    <div className="text-lg font-extrabold text-[#8a4b18] dark:text-[#f6d365] mt-0.5">
                      {typeof v === 'number' ? formatMoney(v) : String(v)}
                    </div>
                  </div>
                ))}
            </div>
          )}
        </div>
      ) : (
        <div className="space-y-4">
          {fyLoading ? (
            <div className="p-10 text-center text-gray-400 text-sm bg-white dark:bg-gray-800 rounded-xl">Loading financial years...</div>
          ) : (
            <>
              <div className="bg-white dark:bg-gray-800 rounded-xl p-5 border border-[#e6e8ee] dark:border-gray-700">
                <div className="text-xs text-gray-500">Active Financial Year</div>
                <div className="text-2xl font-extrabold text-[#8a4b18] dark:text-[#f6d365] mt-1">
                  {fyRes?.data.current?.label || 'Current FY'}
                </div>
                <div className="text-xs text-gray-500 mt-1">
                  {fyRes?.data.current?.start_date} to {fyRes?.data.current?.end_date} · Status:{' '}
                  <strong className="capitalize">{fyRes?.data.current?.status}</strong>
                </div>
              </div>

              <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden">
                <table className="w-full text-sm">
                  <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
                    <tr>
                      <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                      <th className="text-left px-4 py-3 font-semibold">Financial Year</th>
                      <th className="text-left px-4 py-3 font-semibold">Start</th>
                      <th className="text-left px-4 py-3 font-semibold">End</th>
                      <th className="text-center px-4 py-3 font-semibold">Status</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                    {(fyRes?.data.years ?? []).map((y, idx) => (
                      <tr key={y.id}>
                        <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                        <td className="px-4 py-2.5 font-semibold">{y.label}</td>
                        <td className="px-4 py-2.5 text-xs">{y.start_date}</td>
                        <td className="px-4 py-2.5 text-xs">{y.end_date}</td>
                        <td className="px-4 py-2.5 text-center capitalize text-xs">{y.status}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            </>
          )}
        </div>
      )}
    </div>
  );
}
