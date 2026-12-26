import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Pen, Plus, Trash2, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import {
  compareValues,
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
} from '@/components/DataTableControls';

interface ExpenseCategoryRow {
  id: number;
  name: string;
  parent_id?: number | null;
  parent_name?: string | null;
  description?: string | null;
  is_active: number;
}

export function ExpenseCategoriesPage() {
  const qc = useQueryClient();
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('name');
  const [sortDir, setSortDir] = useState<SortDir>('asc');
  const [open, setOpen] = useState(false);
  const [error, setError] = useState('');
  const [feedback, setFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);
  const [form, setForm] = useState({ id: 0, name: '', parent_id: '', description: '', is_active: 1 });

  const { data, isLoading } = useQuery({
    queryKey: ['finance'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          expense_categories: ExpenseCategoryRow[];
          permissions?: { expenses_create?: boolean };
        };
      }>('/api/v1/finance'),
  });

  const rows = data?.data.expense_categories ?? [];
  const canCreate = data?.data.permissions?.expenses_create ?? true;

  const saveMut = useMutation({
    mutationFn: () => {
      const url = form.id ? `/api/v1/expense-categories/${form.id}` : '/api/v1/expense-categories';
      return api.post<{ ok: boolean; message: string }>(url, form);
    },
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['finance'] });
      setOpen(false);
      setFeedback({ type: 'ok', text: res.message || 'Expense category saved.' });
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Category could not be saved.'),
  });

  const deleteMut = useMutation({
    mutationFn: (id: number) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/expense-categories/${id}/delete`, {}),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['finance'] });
      setFeedback({ type: 'ok', text: res.message || 'Expense category deleted.' });
    },
    onError: (e) =>
      setFeedback({ type: 'err', text: e instanceof ApiError ? e.message : 'Category could not be deleted.' }),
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
            r.name.toLowerCase().includes(q) || (r.parent_name ?? '').toLowerCase().includes(q)
        )
      : rows;
    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'parent_name':
          return compareValues(a.parent_name || '', b.parent_name || '', sortDir);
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

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            Expense Categories
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Categorise shop expenses for reports and controls.
          </div>
        </div>
        {canCreate && (
          <button
            type="button"
            onClick={() => {
              setError('');
              setForm({ id: 0, name: '', parent_id: '', description: '', is_active: 1 });
              setOpen(true);
            }}
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs cursor-pointer"
          >
            <Plus className="w-3.5 h-3.5" /> New Category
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
                <SortTh label="Parent" sortKey="parent_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Status" sortKey="is_active" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <th className="text-right px-4 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr><td colSpan={5} className="px-4 py-8 text-center text-gray-400">Loading expense categories...</td></tr>
              ) : paginated.length === 0 ? (
                <tr><td colSpan={5} className="px-4 py-6 text-center text-gray-500">No records found.</td></tr>
              ) : (
                paginated.map((row, idx) => (
                  <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold text-gray-900 dark:text-white">{row.name}</td>
                    <td className="px-3 py-2.5">{row.parent_name || '-'}</td>
                    <td className="px-3 py-2.5">
                      <span className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold ${Number(row.is_active) === 1 ? 'bg-[#198754] text-white' : 'bg-[#6c757d] text-white'}`}>
                        {Number(row.is_active) === 1 ? 'Active' : 'Inactive'}
                      </span>
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      <div className="inline-flex items-center gap-1">
                        <button
                          type="button"
                          onClick={() => {
                            setError('');
                            setForm({
                              id: row.id,
                              name: row.name,
                              parent_id: row.parent_id ? String(row.parent_id) : '',
                              description: row.description || '',
                              is_active: Number(row.is_active ?? 1),
                            });
                            setOpen(true);
                          }}
                          className="p-1.5 rounded border border-[#0d6efd] text-[#0d6efd] hover:bg-[#0d6efd] hover:text-white inline-flex items-center justify-center transition-colors cursor-pointer"
                          title="Edit"
                        >
                          <Pen className="w-3.5 h-3.5" />
                        </button>
                        <button
                          type="button"
                          disabled={deleteMut.isPending}
                          onClick={() => {
                            if (window.confirm('Delete this expense category?')) deleteMut.mutate(row.id);
                          }}
                          className="p-1.5 rounded border border-[#dc3545] text-[#dc3545] hover:bg-[#dc3545] hover:text-white inline-flex items-center justify-center transition-colors cursor-pointer"
                          title="Delete"
                        >
                          <Trash2 className="w-3.5 h-3.5" />
                        </button>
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

      {open && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="w-full max-w-md bg-white dark:bg-gray-800 rounded-xl shadow-2xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden">
            <div className="px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700 flex justify-between items-center">
              <h3 className="font-bold text-sm">{form.id ? 'Edit Expense Category' : 'New Expense Category'}</h3>
              <button type="button" onClick={() => setOpen(false)} className="cursor-pointer"><X className="w-4 h-4" /></button>
            </div>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                setError('');
                saveMut.mutate();
              }}
              className="p-5 space-y-3 text-xs"
            >
              {error && <div className="p-2 rounded bg-red-50 text-red-700">{error}</div>}
              <div>
                <label className="block font-medium mb-1">Name *</label>
                <input required value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700" />
              </div>
              <div>
                <label className="block font-medium mb-1">Parent Category</label>
                <select value={form.parent_id} onChange={(e) => setForm({ ...form, parent_id: e.target.value })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700">
                  <option value="">None</option>
                  {rows.filter((r) => r.id !== form.id).map((r) => <option key={r.id} value={String(r.id)}>{r.name}</option>)}
                </select>
              </div>
              <div>
                <label className="block font-medium mb-1">Status</label>
                <select value={form.is_active} onChange={(e) => setForm({ ...form, is_active: Number(e.target.value) })} className="w-full h-9 px-2.5 rounded-md border border-[#d1d5db] dark:border-gray-600 bg-white dark:bg-gray-700">
                  <option value={1}>Active</option>
                  <option value={0}>Inactive</option>
                </select>
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-[#e6e8ee] dark:border-gray-700">
                <button type="button" onClick={() => setOpen(false)} className="px-3.5 py-1.5 rounded-md border border-gray-300 cursor-pointer">Cancel</button>
                <button type="submit" disabled={saveMut.isPending} className="px-4 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white font-medium cursor-pointer">
                  {saveMut.isPending ? 'Saving...' : 'Save Category'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
