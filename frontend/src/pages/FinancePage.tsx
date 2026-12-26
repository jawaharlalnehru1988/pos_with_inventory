import React, { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Ban, Plus, Wallet } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import { formatMoney } from '@/lib/pricing';

interface FinanceResponse {
  ok: boolean;
  data: {
    expenses: Array<{
      id: number;
      expense_no: string;
      expense_date: string;
      category_name?: string;
      amount: number;
      gst_amount: number;
      payment_method?: string;
      description?: string;
      status: string;
    }>;
    income: Array<{
      id: number;
      income_no: string;
      income_date: string;
      source: string;
      amount: number;
      payment_method?: string;
      description?: string;
      status: string;
    }>;
    expense_categories: Array<{ id: number; name: string }>;
    cash_accounts: Array<{ id: number; name: string; current_balance: number }>;
  };
}

export function FinancePage() {
  const qc = useQueryClient();
  const [tab, setTab] = useState<'expenses' | 'income'>('expenses');
  const [error, setError] = useState('');
  const [toast, setToast] = useState('');

  const [expForm, setExpForm] = useState({
    expense_date: new Date().toISOString().slice(0, 10),
    category_id: '',
    amount: '',
    gst_amount: '0',
    payment_method: 'cash',
    account_id: '1',
    description: '',
  });

  const [incForm, setIncForm] = useState({
    income_date: new Date().toISOString().slice(0, 10),
    source: '',
    amount: '',
    payment_method: 'cash',
    account_id: '1',
    description: '',
  });

  const { data, isLoading } = useQuery({
    queryKey: ['finance'],
    queryFn: () => api.get<FinanceResponse>('/api/v1/finance'),
  });

  const showToast = (msg: string) => {
    setToast(msg);
    setTimeout(() => setToast(''), 3000);
  };

  const addExpMut = useMutation({
    mutationFn: () => api.post<{ ok: boolean; message: string }>('/api/v1/expenses', expForm),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['finance'] });
      setExpForm({ ...expForm, amount: '', description: '' });
      setError('');
      showToast(res.message);
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Failed to save expense.'),
  });

  const addIncMut = useMutation({
    mutationFn: () => api.post<{ ok: boolean; message: string }>('/api/v1/income', incForm),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['finance'] });
      setIncForm({ ...incForm, source: '', amount: '', description: '' });
      setError('');
      showToast(res.message);
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Failed to save income.'),
  });

  const cancelMut = useMutation({
    mutationFn: ({ kind, id }: { kind: 'expenses' | 'income'; id: number }) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/${kind}/${id}/cancel`),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['finance'] });
      showToast(res.message);
    },
  });

  const d = data?.data;

  return (
    <div className="space-y-4">
      {toast && (
        <div className="fixed bottom-5 right-5 z-50 px-4 py-2.5 rounded-xl bg-[#4b260d] text-white text-sm shadow-xl">
          {toast}
        </div>
      )}

      {/* Cash Accounts strip */}
      {(d?.cash_accounts?.length ?? 0) > 0 && (
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
          {d!.cash_accounts.map((acc) => (
            <div
              key={acc.id}
              className="bg-white dark:bg-gray-800 rounded-xl p-4 border border-[#e6e8ee] dark:border-gray-700 flex items-center justify-between"
            >
              <div>
                <div className="text-xs text-gray-500">{acc.name}</div>
                <div className="text-lg font-extrabold text-[#8a4b18] dark:text-[#f6d365]">
                  {formatMoney(acc.current_balance)}
                </div>
              </div>
              <Wallet className="w-5 h-5 text-[#c47a2c]" />
            </div>
          ))}
        </div>
      )}

      <div className="flex gap-2">
        <button
          onClick={() => { setTab('expenses'); setError(''); }}
          className={`px-4 py-2 rounded-lg text-xs font-bold cursor-pointer ${
            tab === 'expenses'
              ? 'bg-[#8a4b18] text-white'
              : 'bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700'
          }`}
        >
          Expenses ({d?.expenses.length ?? 0})
        </button>
        <button
          onClick={() => { setTab('income'); setError(''); }}
          className={`px-4 py-2 rounded-lg text-xs font-bold cursor-pointer ${
            tab === 'income'
              ? 'bg-[#8a4b18] text-white'
              : 'bg-white dark:bg-gray-800 border border-[#e6e8ee] dark:border-gray-700'
          }`}
        >
          Other Income ({d?.income.length ?? 0})
        </button>
      </div>

      {error && (
        <div className="p-3 rounded-lg bg-red-50 text-red-700 text-xs">{error}</div>
      )}

      {/* Quick Entry Form */}
      {tab === 'expenses' ? (
        <form
          onSubmit={(e) => { e.preventDefault(); addExpMut.mutate(); }}
          className="bg-white dark:bg-gray-800 rounded-xl p-4 border border-[#e6e8ee] dark:border-gray-700 grid grid-cols-1 sm:grid-cols-6 gap-3 items-end"
        >
          <div>
            <label className="block text-xs font-semibold mb-1">Date</label>
            <input type="date" value={expForm.expense_date} onChange={(e) => setExpForm({ ...expForm, expense_date: e.target.value })} className="w-full px-2.5 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700" />
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">Category</label>
            <select value={expForm.category_id} onChange={(e) => setExpForm({ ...expForm, category_id: e.target.value })} className="w-full px-2.5 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700">
              <option value="">General</option>
              {(d?.expense_categories ?? []).map((c) => <option key={c.id} value={String(c.id)}>{c.name}</option>)}
            </select>
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">Amount (₹) *</label>
            <input type="number" required min="0.01" step="0.01" value={expForm.amount} onChange={(e) => setExpForm({ ...expForm, amount: e.target.value })} className="w-full px-2.5 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700" />
          </div>
          <div className="sm:col-span-2">
            <label className="block text-xs font-semibold mb-1">Description</label>
            <input value={expForm.description} onChange={(e) => setExpForm({ ...expForm, description: e.target.value })} placeholder="Rent, electricity, packing..." className="w-full px-2.5 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700" />
          </div>
          <button type="submit" disabled={addExpMut.isPending} className="inline-flex items-center justify-center gap-1 px-3.5 py-2 rounded-lg bg-[#8a4b18] hover:bg-[#693813] text-white text-xs font-semibold cursor-pointer">
            <Plus className="w-3.5 h-3.5" /> Record
          </button>
        </form>
      ) : (
        <form
          onSubmit={(e) => { e.preventDefault(); addIncMut.mutate(); }}
          className="bg-white dark:bg-gray-800 rounded-xl p-4 border border-[#e6e8ee] dark:border-gray-700 grid grid-cols-1 sm:grid-cols-6 gap-3 items-end"
        >
          <div>
            <label className="block text-xs font-semibold mb-1">Date</label>
            <input type="date" value={incForm.income_date} onChange={(e) => setIncForm({ ...incForm, income_date: e.target.value })} className="w-full px-2.5 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700" />
          </div>
          <div className="sm:col-span-2">
            <label className="block text-xs font-semibold mb-1">Income Source *</label>
            <input required value={incForm.source} onChange={(e) => setIncForm({ ...incForm, source: e.target.value })} placeholder="Scrap sale, commission..." className="w-full px-2.5 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700" />
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">Amount (₹) *</label>
            <input type="number" required min="0.01" step="0.01" value={incForm.amount} onChange={(e) => setIncForm({ ...incForm, amount: e.target.value })} className="w-full px-2.5 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700" />
          </div>
          <div>
            <label className="block text-xs font-semibold mb-1">Notes</label>
            <input value={incForm.description} onChange={(e) => setIncForm({ ...incForm, description: e.target.value })} className="w-full px-2.5 py-2 text-xs rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700" />
          </div>
          <button type="submit" disabled={addIncMut.isPending} className="inline-flex items-center justify-center gap-1 px-3.5 py-2 rounded-lg bg-[#8a4b18] hover:bg-[#693813] text-white text-xs font-semibold cursor-pointer">
            <Plus className="w-3.5 h-3.5" /> Record
          </button>
        </form>
      )}

      {/* Table */}
      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden shadow-xs">
        <table className="w-full text-sm">
          <thead className="bg-gray-50 dark:bg-gray-700/50 text-xs text-gray-500 uppercase">
            <tr>
              <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
              <th className="text-left px-4 py-3 font-semibold">Voucher #</th>
              <th className="text-left px-4 py-3 font-semibold">Date</th>
              <th className="text-left px-4 py-3 font-semibold">{tab === 'expenses' ? 'Category / Description' : 'Source'}</th>
              <th className="text-right px-4 py-3 font-semibold">Amount</th>
              <th className="text-center px-4 py-3 font-semibold">Status</th>
              <th className="text-right px-4 py-3 font-semibold">Action</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
            {isLoading ? (
              <tr><td colSpan={7} className="px-4 py-8 text-center text-gray-400">Loading...</td></tr>
            ) : tab === 'expenses' ? (
              (d?.expenses ?? []).length === 0 ? (
                <tr><td colSpan={7} className="px-4 py-8 text-center text-gray-400">No expenses recorded.</td></tr>
              ) : (
                d!.expenses.map((e, idx) => (
                  <tr key={e.id}>
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold text-[#8a4b18] dark:text-[#f6d365]">{e.expense_no}</td>
                    <td className="px-4 py-2.5 text-xs">{e.expense_date}</td>
                    <td className="px-4 py-2.5 text-xs">
                      <div className="font-semibold">{e.category_name || 'General'}</div>
                      <div className="text-gray-500">{e.description || '—'}</div>
                    </td>
                    <td className="px-4 py-2.5 text-right font-bold">{formatMoney(Number(e.amount) + Number(e.gst_amount || 0))}</td>
                    <td className="px-4 py-2.5 text-center capitalize text-xs">{e.status}</td>
                    <td className="px-4 py-2.5 text-right">
                      {e.status !== 'cancelled' && (
                        <button onClick={() => cancelMut.mutate({ kind: 'expenses', id: e.id })} className="p-1 text-red-600 hover:bg-red-50 rounded cursor-pointer" title="Cancel">
                          <Ban className="w-4 h-4" />
                        </button>
                      )}
                    </td>
                  </tr>
                ))
              )
            ) : (d?.income ?? []).length === 0 ? (
              <tr><td colSpan={7} className="px-4 py-8 text-center text-gray-400">No income recorded.</td></tr>
            ) : (
              d!.income.map((i, idx) => (
                <tr key={i.id}>
                  <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{idx + 1}</td>
                  <td className="px-4 py-2.5 font-semibold text-[#8a4b18] dark:text-[#f6d365]">{i.income_no}</td>
                  <td className="px-4 py-2.5 text-xs">{i.income_date}</td>
                  <td className="px-4 py-2.5 text-xs">
                    <div className="font-semibold">{i.source}</div>
                    <div className="text-gray-500">{i.description || '—'}</div>
                  </td>
                  <td className="px-4 py-2.5 text-right font-bold">{formatMoney(i.amount)}</td>
                  <td className="px-4 py-2.5 text-center capitalize text-xs">{i.status}</td>
                  <td className="px-4 py-2.5 text-right">
                    {i.status !== 'cancelled' && (
                      <button onClick={() => cancelMut.mutate({ kind: 'income', id: i.id })} className="p-1 text-red-600 hover:bg-red-50 rounded cursor-pointer" title="Cancel">
                        <Ban className="w-4 h-4" />
                      </button>
                    )}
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
