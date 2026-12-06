import React, { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api';
import { rsMoney } from '@/components/DataTableControls';

interface ProfitLossReport {
  sales: number;
  salesRet: number;
  cogs: number;
  gross: number;
  otherIncome: number;
  expenses: number;
  net: number;
}

export function ProfitLossPage() {
  const today = new Date().toISOString().slice(0, 10);
  const monthStart = `${today.slice(0, 7)}-01`;
  const [from, setFrom] = useState(monthStart);
  const [to, setTo] = useState(today);
  const [applied, setApplied] = useState({ from: monthStart, to: today });

  const { data, isLoading } = useQuery({
    queryKey: ['accounting', 'profit-loss', applied.from, applied.to],
    queryFn: () =>
      api.get<{ ok: boolean; data: { profit_loss: ProfitLossReport } }>(
        `/api/v1/accounting?from=${applied.from}&to=${applied.to}`
      ),
  });

  const report = data?.data.profit_loss;

  return (
    <div className="space-y-4">
      <div>
        <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
          Profit and Loss
        </h4>
        <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
          Sales, COGS, expenses and other income from real records.
        </div>
      </div>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setApplied({ from, to });
        }}
        className="grid grid-cols-1 sm:grid-cols-12 gap-2 text-xs"
      >
        <div className="sm:col-span-3">
          <input type="date" value={from} onChange={(e) => setFrom(e.target.value)} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-800" />
        </div>
        <div className="sm:col-span-3">
          <input type="date" value={to} onChange={(e) => setTo(e.target.value)} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-800" />
        </div>
        <div className="sm:col-span-2">
          <button type="submit" className="w-full h-9 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white font-medium cursor-pointer">
            Filter
          </button>
        </div>
      </form>

      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] p-4">
        {isLoading ? (
          <div className="py-8 text-center text-gray-400 text-sm">Loading profit and loss statement...</div>
        ) : (
          <table className="w-full text-sm">
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              <tr>
                <th className="text-left py-2.5 px-3 font-semibold">Sales</th>
                <td className="text-right py-2.5 px-3">{rsMoney(report?.sales)}</td>
              </tr>
              <tr>
                <th className="text-left py-2.5 px-3 font-semibold">Less: Sales Returns</th>
                <td className="text-right py-2.5 px-3">{rsMoney(report?.salesRet)}</td>
              </tr>
              <tr>
                <th className="text-left py-2.5 px-3 font-semibold">Less: Cost of Goods Sold</th>
                <td className="text-right py-2.5 px-3">{rsMoney(report?.cogs)}</td>
              </tr>
              <tr className="bg-gray-100/80 dark:bg-gray-700/40">
                <th className="text-left py-2.5 px-3 font-semibold">Gross Profit</th>
                <td className="text-right py-2.5 px-3 font-semibold">{rsMoney(report?.gross)}</td>
              </tr>
              <tr>
                <th className="text-left py-2.5 px-3 font-semibold">Other Income</th>
                <td className="text-right py-2.5 px-3">{rsMoney(report?.otherIncome)}</td>
              </tr>
              <tr>
                <th className="text-left py-2.5 px-3 font-semibold">Expenses</th>
                <td className="text-right py-2.5 px-3">{rsMoney(report?.expenses)}</td>
              </tr>
              <tr className="bg-[#cfe2ff] dark:bg-blue-900/40 text-gray-900 dark:text-white">
                <th className="text-left py-2.5 px-3 font-bold">Net Profit / Loss</th>
                <td className="text-right py-2.5 px-3 font-bold">{rsMoney(report?.net)}</td>
              </tr>
            </tbody>
          </table>
        )}
      </div>
    </div>
  );
}
