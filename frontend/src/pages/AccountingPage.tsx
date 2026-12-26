import React, { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api';
import { formatMoney } from '@/lib/pricing';

type AccTab = 'accounts' | 'daybook' | 'pnl' | 'balance' | 'ledgers';

interface AccountingData {
  cash_accounts: Array<{ id: number; name: string; current_balance: number }>;
  bank_accounts: Array<{ id: number; bank_name?: string; account_name?: string; account_number?: string; current_balance?: number }>;
  day_book: Array<Record<string, unknown>>;
  profit_loss: Record<string, unknown>;
  balance_sheet: Record<string, unknown>;
  customer_ledger: Array<Record<string, unknown>> | Record<string, unknown>;
  supplier_ledger: Array<Record<string, unknown>> | Record<string, unknown>;
}

export function AccountingPage() {
  const [tab, setTab] = useState<AccTab>('accounts');
  const [date, setDate] = useState(new Date().toISOString().slice(0, 10));

  const { data, isLoading } = useQuery({
    queryKey: ['accounting', date],
    queryFn: () => api.get<{ ok: boolean; data: AccountingData }>(`/api/v1/accounting?date=${date}`),
  });

  const d = data?.data;

  const renderKeyValues = (obj: Record<string, unknown> | undefined) => {
    if (!obj) return null;
    const entries = Object.entries(obj).filter(([, v]) => typeof v === 'number' || typeof v === 'string');
    return (
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 p-4">
        {entries.map(([k, v]) => (
          <div key={k} className="rounded-xl bg-[#f4f6f9] dark:bg-gray-900/60 p-3.5 border border-[#e6e8ee] dark:border-gray-700">
            <div className="text-[11px] uppercase text-gray-500">{k.replace(/_/g, ' ')}</div>
            <div className="text-lg font-extrabold text-[#8a4b18] dark:text-[#f6d365] mt-0.5">
              {typeof v === 'number' ? formatMoney(v) : String(v)}
            </div>
          </div>
        ))}
      </div>
    );
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex flex-wrap gap-2">
          {(
            [
              ['accounts', 'Cash & Bank Accounts'],
              ['daybook', 'Day Book'],
              ['pnl', 'Profit & Loss'],
              ['balance', 'Balance Sheet'],
              ['ledgers', 'Party Ledgers'],
            ] as Array<[AccTab, string]>
          ).map(([id, label]) => (
            <button
              key={id}
              onClick={() => setTab(id)}
              className={`px-3.5 py-2 rounded-lg text-xs font-bold cursor-pointer ${
                tab === id ? 'bg-[#8a4b18] text-white' : 'bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700'
              }`}
            >
              {label}
            </button>
          ))}
        </div>
        <input
          type="date"
          value={date}
          onChange={(e) => setDate(e.target.value)}
          className="px-3 py-1.5 text-xs rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700"
        />
      </div>

      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden shadow-xs">
        {isLoading ? (
          <div className="p-10 text-center text-gray-400 text-sm">Loading accounting data...</div>
        ) : tab === 'accounts' ? (
          <div className="p-5 grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <h3 className="text-xs font-bold uppercase text-gray-500 mb-2">Cash Accounts</h3>
              <div className="space-y-2">
                {(d?.cash_accounts ?? []).map((a) => (
                  <div key={a.id} className="p-3 rounded-lg bg-[#f4f6f9] dark:bg-gray-900/50 flex justify-between">
                    <span className="font-semibold text-sm">{a.name}</span>
                    <span className="font-bold text-[#8a4b18] dark:text-[#f6d365]">{formatMoney(a.current_balance)}</span>
                  </div>
                ))}
              </div>
            </div>
            <div>
              <h3 className="text-xs font-bold uppercase text-gray-500 mb-2">Bank Accounts</h3>
              <div className="space-y-2">
                {(d?.bank_accounts ?? []).length === 0 ? (
                  <div className="text-xs text-gray-400 p-3">No bank accounts configured.</div>
                ) : (
                  d!.bank_accounts.map((b) => (
                    <div key={b.id} className="p-3 rounded-lg bg-[#f4f6f9] dark:bg-gray-900/50 flex justify-between">
                      <div>
                        <div className="font-semibold text-sm">{b.bank_name || b.account_name}</div>
                        <div className="text-xs text-gray-500">{b.account_number || ''}</div>
                      </div>
                      <span className="font-bold text-[#8a4b18] dark:text-[#f6d365]">{formatMoney(b.current_balance ?? 0)}</span>
                    </div>
                  ))
                )}
              </div>
            </div>
          </div>
        ) : tab === 'daybook' ? (
          <div className="overflow-x-auto">
            {(d?.day_book ?? []).length === 0 ? (
              <div className="p-10 text-center text-gray-400 text-sm">No day book entries for {date}.</div>
            ) : (
              <table className="w-full text-xs">
                <thead className="bg-gray-50 dark:bg-gray-700/50 uppercase text-gray-500">
                  <tr>
                    <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                    {Object.keys(d!.day_book[0]).map((k) => (
                      <th key={k} className="text-left px-4 py-2.5">{k.replace(/_/g, ' ')}</th>
                    ))}
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
                  {d!.day_book.map((row, i) => (
                    <tr key={i}>
                      <td className="px-3 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{i + 1}</td>
                      {Object.values(row).map((v, j) => (
                        <td key={j} className="px-4 py-2">{String(v ?? '—')}</td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </div>
        ) : tab === 'pnl' ? (
          renderKeyValues(d?.profit_loss)
        ) : tab === 'balance' ? (
          renderKeyValues(d?.balance_sheet)
        ) : (
          <div className="p-5 grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
            <div className="p-4 rounded-xl bg-[#f4f6f9] dark:bg-gray-900/50">
              <div className="font-bold text-sm mb-2">Customer Ledger Summary</div>
              <pre className="whitespace-pre-wrap text-gray-600 dark:text-gray-300 max-h-80 overflow-auto">
                {JSON.stringify(d?.customer_ledger ?? {}, null, 2)}
              </pre>
            </div>
            <div className="p-4 rounded-xl bg-[#f4f6f9] dark:bg-gray-900/50">
              <div className="font-bold text-sm mb-2">Supplier Ledger Summary</div>
              <pre className="whitespace-pre-wrap text-gray-600 dark:text-gray-300 max-h-80 overflow-auto">
                {JSON.stringify(d?.supplier_ledger ?? {}, null, 2)}
              </pre>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}
