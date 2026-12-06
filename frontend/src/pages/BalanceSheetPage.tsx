import React from 'react';
import { useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api';
import { rsMoney } from '@/components/DataTableControls';

interface BalanceSheetReport {
  cash: number;
  receivable: number;
  inventory: number;
  assets: number;
  payable: number;
  liabilities: number;
  equity: number;
}

export function BalanceSheetPage() {
  const { data, isLoading } = useQuery({
    queryKey: ['accounting', 'balance-sheet'],
    queryFn: () =>
      api.get<{ ok: boolean; data: { balance_sheet: BalanceSheetReport } }>('/api/v1/accounting'),
  });

  const report = data?.data.balance_sheet;
  const totalLiabEquity = Number(report?.liabilities ?? 0) + Number(report?.equity ?? 0);

  return (
    <div className="space-y-4">
      <div>
        <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
          Balance Sheet
        </h4>
        <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
          Current balances from cash, receivables, inventory and payables.
        </div>
      </div>

      {isLoading ? (
        <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 p-8 text-center text-gray-400 text-sm">
          Loading balance sheet...
        </div>
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Assets</h6>
            </div>
            <div className="p-4">
              <table className="w-full text-sm">
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  <tr>
                    <th className="text-left py-2.5 px-3 font-semibold">Cash / Bank / UPI</th>
                    <td className="text-right py-2.5 px-3">{rsMoney(report?.cash)}</td>
                  </tr>
                  <tr>
                    <th className="text-left py-2.5 px-3 font-semibold">Accounts Receivable</th>
                    <td className="text-right py-2.5 px-3">{rsMoney(report?.receivable)}</td>
                  </tr>
                  <tr>
                    <th className="text-left py-2.5 px-3 font-semibold">Inventory Value</th>
                    <td className="text-right py-2.5 px-3">{rsMoney(report?.inventory)}</td>
                  </tr>
                  <tr className="bg-gray-100/80 dark:bg-gray-700/40">
                    <th className="text-left py-2.5 px-3 font-semibold">Total Assets</th>
                    <td className="text-right py-2.5 px-3 font-semibold">{rsMoney(report?.assets)}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
            <div className="px-4 py-3 border-b border-[#e6e8ee] dark:border-gray-700">
              <h6 className="text-sm font-bold text-gray-900 dark:text-white">Liabilities &amp; Equity</h6>
            </div>
            <div className="p-4">
              <table className="w-full text-sm">
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  <tr>
                    <th className="text-left py-2.5 px-3 font-semibold">Accounts Payable</th>
                    <td className="text-right py-2.5 px-3">{rsMoney(report?.payable)}</td>
                  </tr>
                  <tr className="bg-gray-100/80 dark:bg-gray-700/40">
                    <th className="text-left py-2.5 px-3 font-semibold">Total Liabilities</th>
                    <td className="text-right py-2.5 px-3 font-semibold">{rsMoney(report?.liabilities)}</td>
                  </tr>
                  <tr>
                    <th className="text-left py-2.5 px-3 font-semibold">Equity / Net Position</th>
                    <td className="text-right py-2.5 px-3">{rsMoney(report?.equity)}</td>
                  </tr>
                  <tr className="bg-[#cfe2ff] dark:bg-blue-900/40 text-gray-900 dark:text-white">
                    <th className="text-left py-2.5 px-3 font-bold">Total</th>
                    <td className="text-right py-2.5 px-3 font-bold">{rsMoney(totalLiabEquity)}</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
