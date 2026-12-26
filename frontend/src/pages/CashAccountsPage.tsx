import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { ArrowLeftRight, Pen, Plus, Receipt, Wallet, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import {
  compareValues,
  rsMoney,
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
} from '@/components/DataTableControls';

interface CashAccountRow {
  id: number;
  name: string;
  account_type: string;
  bank_name?: string | null;
  account_number?: string | null;
  opening_balance: number;
  current_balance: number;
  is_active: number;
}

export function CashAccountsPage() {
  const qc = useQueryClient();
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('name');
  const [sortDir, setSortDir] = useState<SortDir>('asc');
  const [feedback, setFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);
  const [error, setError] = useState('');

  const [editModal, setEditModal] = useState(false);
  const [form, setForm] = useState({
    id: 0,
    name: '',
    account_type: 'cash',
    bank_name: '',
    account_number: '',
    opening_balance: '0',
    is_active: 1,
  });

  const [transferModal, setTransferModal] = useState<{
    mode: 'deposit' | 'withdraw';
    source: CashAccountRow;
  } | null>(null);
  const [transferForm, setTransferForm] = useState({
    account_id: '',
    amount: '',
    transfer_date: new Date().toISOString().slice(0, 10),
    description: '',
  });

  const { data, isLoading } = useQuery({
    queryKey: ['accounting'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          cash_accounts: CashAccountRow[];
          permissions?: {
            accounts_manage?: boolean;
            expenses_create?: boolean;
            supplier_payments_create?: boolean;
          };
        };
      }>('/api/v1/accounting'),
  });

  const rows = data?.data.cash_accounts ?? [];
  const canManage = data?.data.permissions?.accounts_manage ?? true;
  const canExpense = data?.data.permissions?.expenses_create ?? true;
  const canPay = data?.data.permissions?.supplier_payments_create ?? true;

  const saveMut = useMutation({
    mutationFn: () => {
      const url = form.id ? `/api/v1/cash-accounts/${form.id}` : '/api/v1/cash-accounts';
      return api.post<{ ok: boolean; message: string }>(url, form);
    },
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['accounting'] });
      void qc.invalidateQueries({ queryKey: ['finance'] });
      setEditModal(false);
      setFeedback({ type: 'ok', text: res.message || 'Account saved.' });
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Account could not be saved.'),
  });

  const transferMut = useMutation({
    mutationFn: () => {
      if (!transferModal) throw new Error('No transfer target');
      const url = `/api/v1/cash-accounts/${transferModal.source.id}/${transferModal.mode}`;
      return api.post<{ ok: boolean; message: string }>(url, transferForm);
    },
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['accounting'] });
      void qc.invalidateQueries({ queryKey: ['finance'] });
      setTransferModal(null);
      setFeedback({ type: 'ok', text: res.message || 'Transfer completed.' });
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Transfer failed.'),
  });

  const handleSort = (key: string) => {
    if (sortKey === key) setSortDir((d) => (d === 'asc' ? 'desc' : 'asc'));
    else {
      setSortKey(key);
      setSortDir('asc');
    }
    setCurrentPage(1);
  };

  const processed = useMemo(() => {
    const q = tableSearch.trim().toLowerCase();
    const filtered = q
      ? rows.filter(
          (r) =>
            r.name.toLowerCase().includes(q) ||
            (r.account_type ?? '').toLowerCase().includes(q) ||
            (r.bank_name ?? '').toLowerCase().includes(q)
        )
      : rows;
    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'account_type':
          return compareValues(a.account_type || '', b.account_type || '', sortDir);
        case 'bank_name':
          return compareValues(a.bank_name || '', b.bank_name || '', sortDir);
        case 'opening_balance':
          return compareValues(Number(a.opening_balance ?? 0), Number(b.opening_balance ?? 0), sortDir);
        case 'current_balance':
          return compareValues(Number(a.current_balance ?? 0), Number(b.current_balance ?? 0), sortDir);
        case 'is_active':
          return compareValues(Number(a.is_active ?? 0), Number(b.is_active ?? 0), sortDir);
        case 'name':
        default:
          return compareValues(a.name, b.name, sortDir);
      }
    });
  }, [rows, tableSearch, sortKey, sortDir]);

  const totalEntries = processed.length;
  const totalPages = Math.max(1, Math.ceil(totalEntries / pageSize));
  const safePage = Math.min(currentPage, totalPages);
  const startIdx = (safePage - 1) * pageSize;
  const paginated = processed.slice(startIdx, startIdx + pageSize);
  const showingFrom = totalEntries === 0 ? 0 : startIdx + 1;
  const showingTo = Math.min(startIdx + pageSize, totalEntries);

  useEffect(() => {
    setCurrentPage(1);
  }, [tableSearch, pageSize]);

  const destOptions = transferModal
    ? rows.filter(
        (r) =>
          Number(r.is_active) === 1 &&
          r.id !== transferModal.source.id &&
          r.account_type === (transferModal.mode === 'deposit' ? 'bank' : 'cash')
      )
    : [];

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            Cash / Bank Accounts
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Operational money accounts used by sales, purchases, expenses and income.
          </div>
        </div>
        {canManage && (
          <button
            type="button"
            onClick={() => {
              setError('');
              setForm({ id: 0, name: '', account_type: 'cash', bank_name: '', account_number: '', opening_balance: '0', is_active: 1 });
              setEditModal(true);
            }}
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs cursor-pointer"
          >
            <Plus className="w-3.5 h-3.5" /> New Account
          </button>
        )}
      </div>

      {feedback && (
        <div
          className={`p-3 rounded-lg border text-xs flex items-center justify-between ${
            feedback.type === 'ok'
              ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
              : 'bg-red-50 border-red-200 text-red-700'
          }`}
        >
          <span>{feedback.text}</span>
          <button type="button" onClick={() => setFeedback(null)} className="cursor-pointer"><X className="w-3.5 h-3.5" /></button>
        </div>
      )}

      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <TableToolbar pageSize={pageSize} onPageSize={setPageSize} search={tableSearch} onSearch={setTableSearch} />
        <div className="overflow-x-auto">
          <table className="w-full text-xs sm:text-sm">
            <thead className="bg-gray-50/70 dark:bg-gray-700/40 border-b border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <SortTh label="Name" sortKey="name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                <SortTh label="Type" sortKey="account_type" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Bank" sortKey="bank_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Opening" sortKey="opening_balance" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Current" sortKey="current_balance" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Status" sortKey="is_active" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <th className="text-right px-4 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr><td colSpan={8} className="px-4 py-8 text-center text-gray-400">Loading accounts...</td></tr>
              ) : paginated.length === 0 ? (
                <tr><td colSpan={8} className="px-4 py-6 text-center text-gray-500">No records found.</td></tr>
              ) : (
                paginated.map((row, idx) => (
                  <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold text-gray-900 dark:text-white">{row.name}</td>
                    <td className="px-3 py-2.5 capitalize">{row.account_type}</td>
                    <td className="px-3 py-2.5">{row.bank_name || '-'}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">{rsMoney(row.opening_balance)}</td>
                    <td className="px-3 py-2.5 text-right font-semibold whitespace-nowrap">{rsMoney(row.current_balance)}</td>
                    <td className="px-3 py-2.5">
                      <span className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold ${Number(row.is_active) === 1 ? 'bg-[#198754] text-white' : 'bg-[#6c757d] text-white'}`}>
                        {Number(row.is_active) === 1 ? 'Active' : 'Inactive'}
                      </span>
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      <div className="inline-flex flex-wrap items-center justify-end gap-1">
                        {canManage && row.account_type === 'cash' && (
                          <button
                            type="button"
                            onClick={() => {
                              setError('');
                              setTransferForm({ account_id: '', amount: '', transfer_date: new Date().toISOString().slice(0, 10), description: '' });
                              setTransferModal({ mode: 'deposit', source: row });
                            }}
                            className="inline-flex items-center gap-1 px-2 py-1 rounded border border-[#198754] text-[#198754] hover:bg-[#198754] hover:text-white text-[11px] font-medium cursor-pointer"
                          >
                            <ArrowLeftRight className="w-3 h-3" /> Deposit to Bank
                          </button>
                        )}
                        {canManage && row.account_type === 'bank' && (
                          <button
                            type="button"
                            onClick={() => {
                              setError('');
                              setTransferForm({ account_id: '', amount: '', transfer_date: new Date().toISOString().slice(0, 10), description: '' });
                              setTransferModal({ mode: 'withdraw', source: row });
                            }}
                            className="inline-flex items-center gap-1 px-2 py-1 rounded border border-[#ffc107] text-[#997404] hover:bg-[#ffc107] hover:text-gray-900 text-[11px] font-medium cursor-pointer"
                          >
                            <ArrowLeftRight className="w-3 h-3" /> Withdraw to Cash
                          </button>
                        )}
                        {canExpense && (
                          <Link
                            to={`/expenses?account_id=${row.id}`}
                            className="inline-flex items-center gap-1 px-2 py-1 rounded border border-gray-400 text-gray-600 hover:bg-gray-600 hover:text-white text-[11px] font-medium"
                          >
                            <Receipt className="w-3 h-3" /> Expense
                          </Link>
                        )}
                        {canPay && (
                          <Link
                            to={`/supplier-payments/create?account_id=${row.id}`}
                            className="inline-flex items-center gap-1 px-2 py-1 rounded border border-[#0dcaf0] text-[#087990] hover:bg-[#0dcaf0] hover:text-gray-900 text-[11px] font-medium"
                          >
                            <Wallet className="w-3 h-3" /> Pay Purchase
                          </Link>
                        )}
                        {canManage && (
                          <button
                            type="button"
                            onClick={() => {
                              setError('');
                              setForm({
                                id: row.id,
                                name: row.name,
                                account_type: row.account_type,
                                bank_name: row.bank_name || '',
                                account_number: row.account_number || '',
                                opening_balance: String(row.opening_balance ?? 0),
                                is_active: Number(row.is_active ?? 1),
                              });
                              setEditModal(true);
                            }}
                            className="p-1.5 rounded border border-[#0d6efd] text-[#0d6efd] hover:bg-[#0d6efd] hover:text-white inline-flex items-center justify-center cursor-pointer"
                            title="Edit account"
                          >
                            <Pen className="w-3.5 h-3.5" />
                          </button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
        <TablePagination showingFrom={showingFrom} showingTo={showingTo} totalEntries={totalEntries} safePage={safePage} totalPages={totalPages} onPage={setCurrentPage} />
      </div>

      {editModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="w-full max-w-md bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden">
            <div className="px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700 flex justify-between items-center">
              <h3 className="font-bold text-sm">{form.id ? 'Edit Account' : 'New Account'}</h3>
              <button type="button" onClick={() => setEditModal(false)} className="cursor-pointer"><X className="w-4 h-4" /></button>
            </div>
            <form onSubmit={(e) => { e.preventDefault(); setError(''); saveMut.mutate(); }} className="p-5 space-y-3 text-xs">
              {error && <div className="p-2 rounded bg-red-50 text-red-700">{error}</div>}
              <div>
                <label className="block font-medium mb-1">Account Name *</label>
                <input required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700" />
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-medium mb-1">Type</label>
                  <select value={form.account_type} onChange={(e) => setForm({ ...form, account_type: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700">
                    <option value="cash">Cash</option>
                    <option value="bank">Bank</option>
                    <option value="upi">UPI</option>
                    <option value="card">Card</option>
                  </select>
                </div>
                <div>
                  <label className="block font-medium mb-1">Opening Balance</label>
                  <input type="number" step="0.01" value={form.opening_balance} onChange={(e) => setForm({ ...form, opening_balance: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700" />
                </div>
              </div>
              <div>
                <label className="block font-medium mb-1">Bank Name</label>
                <input value={form.bank_name} onChange={(e) => setForm({ ...form, bank_name: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700" />
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-[#e6e8ee] dark:border-gray-700">
                <button type="button" onClick={() => setEditModal(false)} className="px-3.5 py-1.5 rounded-md border border-gray-300 cursor-pointer">Cancel</button>
                <button type="submit" disabled={saveMut.isPending} className="px-4 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white font-medium cursor-pointer">
                  {saveMut.isPending ? 'Saving...' : 'Save Account'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {transferModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="w-full max-w-md bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden">
            <div className="px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700 flex justify-between items-center">
              <h3 className="font-bold text-sm">
                {transferModal.mode === 'deposit' ? 'Deposit to Bank' : 'Withdraw to Cash'} — {transferModal.source.name}
              </h3>
              <button type="button" onClick={() => setTransferModal(null)} className="cursor-pointer"><X className="w-4 h-4" /></button>
            </div>
            <form onSubmit={(e) => { e.preventDefault(); setError(''); transferMut.mutate(); }} className="p-5 space-y-3 text-xs">
              {error && <div className="p-2 rounded bg-red-50 text-red-700">{error}</div>}
              <div>
                <label className="block font-medium mb-1">Destination Account *</label>
                <select required value={transferForm.account_id} onChange={(e) => setTransferForm({ ...transferForm, account_id: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700">
                  <option value="">Select destination</option>
                  {destOptions.map((a) => <option key={a.id} value={String(a.id)}>{a.name} ({rsMoney(a.current_balance)})</option>)}
                </select>
              </div>
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-medium mb-1">Amount *</label>
                  <input type="number" step="0.01" min="0.01" required value={transferForm.amount} onChange={(e) => setTransferForm({ ...transferForm, amount: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700" />
                </div>
                <div>
                  <label className="block font-medium mb-1">Date *</label>
                  <input type="date" required value={transferForm.transfer_date} onChange={(e) => setTransferForm({ ...transferForm, transfer_date: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700" />
                </div>
              </div>
              <div>
                <label className="block font-medium mb-1">Description</label>
                <input value={transferForm.description} onChange={(e) => setTransferForm({ ...transferForm, description: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700" />
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-[#e6e8ee] dark:border-gray-700">
                <button type="button" onClick={() => setTransferModal(null)} className="px-3.5 py-1.5 rounded-md border border-gray-300 cursor-pointer">Cancel</button>
                <button type="submit" disabled={transferMut.isPending} className="px-4 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white font-medium cursor-pointer">
                  {transferMut.isPending ? 'Processing...' : 'Confirm Transfer'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
