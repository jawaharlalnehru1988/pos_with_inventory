import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useSearchParams } from 'react-router-dom';
import { Plus, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import {
  compareValues,
  rsMoney,
  SortDir,
  SortTh,
  statusBadgeClass,
  TablePagination,
  TableToolbar,
} from '@/components/DataTableControls';

interface ExpenseRow {
  id: number;
  expense_no: string;
  expense_date: string;
  category_name?: string | null;
  account_name?: string | null;
  supplier_name?: string | null;
  amount: number;
  gst_amount: number;
  status: string;
}

function fmtDate(val: string | null | undefined): string {
  if (!val) return '-';
  const d = new Date(val);
  if (Number.isNaN(d.getTime())) return val;
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

export function ExpensesPage() {
  const qc = useQueryClient();
  const [searchParams] = useSearchParams();
  const preAccountId = searchParams.get('account_id') || '';

  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('expense_date');
  const [sortDir, setSortDir] = useState<SortDir>('desc');
  const [open, setOpen] = useState(false);
  const [error, setError] = useState('');
  const [feedback, setFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);

  const [form, setForm] = useState({
    expense_date: new Date().toISOString().slice(0, 10),
    category_id: '',
    account_id: preAccountId || '1',
    payment_method: 'cash',
    amount: '',
    gst_amount: '0',
    description: '',
  });

  useEffect(() => {
    if (preAccountId) {
      setForm((f) => ({ ...f, account_id: preAccountId }));
      setOpen(true);
    }
  }, [preAccountId]);

  const { data, isLoading } = useQuery({
    queryKey: ['finance'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          expenses: ExpenseRow[];
          expense_categories: Array<{ id: number; name: string }>;
          cash_accounts: Array<{ id: number; name: string; current_balance: number }>;
          permissions?: { expenses_create?: boolean; expenses_edit?: boolean };
        };
      }>('/api/v1/finance'),
  });

  const rows = data?.data.expenses ?? [];
  const categories = data?.data.expense_categories ?? [];
  const accounts = data?.data.cash_accounts ?? [];
  const canCreate = data?.data.permissions?.expenses_create ?? true;

  const createMut = useMutation({
    mutationFn: () => api.post<{ ok: boolean; message: string }>('/api/v1/expenses', form),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['finance'] });
      void qc.invalidateQueries({ queryKey: ['accounting'] });
      setOpen(false);
      setForm((f) => ({ ...f, amount: '', gst_amount: '0', description: '' }));
      setFeedback({ type: 'ok', text: res.message || 'Expense recorded.' });
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Expense could not be saved.'),
  });

  const cancelMut = useMutation({
    mutationFn: (id: number) => api.post<{ ok: boolean; message: string }>(`/api/v1/expenses/${id}/cancel`, {}),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['finance'] });
      void qc.invalidateQueries({ queryKey: ['accounting'] });
      setFeedback({ type: 'ok', text: res.message || 'Expense cancelled.' });
    },
    onError: (e) =>
      setFeedback({ type: 'err', text: e instanceof ApiError ? e.message : 'Expense could not be cancelled.' }),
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
            (r.expense_no ?? '').toLowerCase().includes(q) ||
            (r.category_name ?? '').toLowerCase().includes(q) ||
            (r.account_name ?? '').toLowerCase().includes(q) ||
            (r.supplier_name ?? '').toLowerCase().includes(q) ||
            (r.status ?? '').toLowerCase().includes(q)
        )
      : rows;
    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'expense_no':
          return compareValues(a.expense_no || '', b.expense_no || '', sortDir);
        case 'category_name':
          return compareValues(a.category_name || '', b.category_name || '', sortDir);
        case 'account_name':
          return compareValues(a.account_name || '', b.account_name || '', sortDir);
        case 'supplier_name':
          return compareValues(a.supplier_name || '', b.supplier_name || '', sortDir);
        case 'amount':
          return compareValues(Number(a.amount ?? 0), Number(b.amount ?? 0), sortDir);
        case 'gst_amount':
          return compareValues(Number(a.gst_amount ?? 0), Number(b.gst_amount ?? 0), sortDir);
        case 'status':
          return compareValues(a.status || '', b.status || '', sortDir);
        case 'expense_date':
        default:
          return compareValues(a.expense_date || '', b.expense_date || '', sortDir);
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

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">Expenses</h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Track shop expenses with cash/bank impact and audit.
          </div>
        </div>
        {canCreate && (
          <button
            type="button"
            onClick={() => {
              setError('');
              setOpen(true);
            }}
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs cursor-pointer"
          >
            <Plus className="w-3.5 h-3.5" /> New Expense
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
          <button type="button" onClick={() => setFeedback(null)} className="cursor-pointer">
            <X className="w-3.5 h-3.5" />
          </button>
        </div>
      )}

      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <TableToolbar pageSize={pageSize} onPageSize={setPageSize} search={tableSearch} onSearch={setTableSearch} />
        <div className="overflow-x-auto">
          <table className="w-full text-xs sm:text-sm">
            <thead className="bg-gray-50/70 dark:bg-gray-700/40 border-b border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <SortTh label="Date" sortKey="expense_date" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                <SortTh label="No." sortKey="expense_no" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Category" sortKey="category_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Account" sortKey="account_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Supplier" sortKey="supplier_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Amount" sortKey="amount" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="GST" sortKey="gst_amount" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Status" sortKey="status" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <th className="text-right px-4 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500" />
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={10} className="px-4 py-8 text-center text-gray-400">Loading expenses...</td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={10} className="px-4 py-6 text-center text-gray-500">No records found.</td>
                </tr>
              ) : (
                paginated.map((row, idx) => (
                  <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 whitespace-nowrap">{fmtDate(row.expense_date)}</td>
                    <td className="px-3 py-2.5 font-semibold whitespace-nowrap">{row.expense_no}</td>
                    <td className="px-3 py-2.5">{row.category_name || '-'}</td>
                    <td className="px-3 py-2.5">{row.account_name || '-'}</td>
                    <td className="px-3 py-2.5">{row.supplier_name || '-'}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">{rsMoney(row.amount)}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">{rsMoney(row.gst_amount)}</td>
                    <td className="px-3 py-2.5">
                      <span className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold capitalize ${statusBadgeClass(row.status)}`}>
                        {row.status}
                      </span>
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      {row.status !== 'cancelled' && (
                        <button
                          type="button"
                          disabled={cancelMut.isPending}
                          onClick={() => {
                            if (window.confirm('Cancel this expense?')) cancelMut.mutate(row.id);
                          }}
                          className="px-2.5 py-1 rounded border border-[#dc3545] text-[#dc3545] hover:bg-[#dc3545] hover:text-white text-xs font-medium transition-colors cursor-pointer"
                        >
                          Cancel
                        </button>
                      )}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
        <TablePagination showingFrom={showingFrom} showingTo={showingTo} totalEntries={totalEntries} safePage={safePage} totalPages={totalPages} onPage={setCurrentPage} />
      </div>

      {open && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="w-full max-w-lg bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden">
            <div className="px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700 flex justify-between items-center">
              <h3 className="font-bold text-sm">New Expense</h3>
              <button type="button" onClick={() => setOpen(false)} className="cursor-pointer"><X className="w-4 h-4" /></button>
            </div>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                setError('');
                createMut.mutate();
              }}
              className="p-5 space-y-3 text-xs"
            >
              {error && <div className="p-2 rounded bg-red-50 text-red-700">{error}</div>}
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="block font-medium mb-1">Date *</label>
                  <input type="date" required value={form.expense_date} onChange={(e) => setForm({ ...form, expense_date: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700" />
                </div>
                <div>
                  <label className="block font-medium mb-1">Category *</label>
                  <select required value={form.category_id} onChange={(e) => setForm({ ...form, category_id: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700">
                    <option value="">Select category</option>
                    {categories.map((c) => <option key={c.id} value={String(c.id)}>{c.name}</option>)}
                  </select>
                </div>
                <div>
                  <label className="block font-medium mb-1">Account *</label>
                  <select required value={form.account_id} onChange={(e) => setForm({ ...form, account_id: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700">
                    {accounts.map((a) => <option key={a.id} value={String(a.id)}>{a.name} ({rsMoney(a.current_balance)})</option>)}
                  </select>
                </div>
                <div>
                  <label className="block font-medium mb-1">Payment Method</label>
                  <select value={form.payment_method} onChange={(e) => setForm({ ...form, payment_method: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700">
                    <option value="cash">Cash</option>
                    <option value="upi">UPI</option>
                    <option value="bank">Bank</option>
                    <option value="card">Card</option>
                  </select>
                </div>
                <div>
                  <label className="block font-medium mb-1">Amount *</label>
                  <input type="number" step="0.01" min="0.01" required value={form.amount} onChange={(e) => setForm({ ...form, amount: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700" />
                </div>
                <div>
                  <label className="block font-medium mb-1">GST Amount</label>
                  <input type="number" step="0.01" min="0" value={form.gst_amount} onChange={(e) => setForm({ ...form, gst_amount: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700" />
                </div>
              </div>
              <div>
                <label className="block font-medium mb-1">Description</label>
                <input value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700" />
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-[#e6e8ee] dark:border-gray-700">
                <button type="button" onClick={() => setOpen(false)} className="px-3.5 py-1.5 rounded-md border border-gray-300 cursor-pointer">Cancel</button>
                <button type="submit" disabled={createMut.isPending} className="px-4 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white font-medium cursor-pointer">
                  {createMut.isPending ? 'Saving...' : 'Save Expense'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
