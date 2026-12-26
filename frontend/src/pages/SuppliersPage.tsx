import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Archive, Pen, Plus, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import {
  compareValues,
  rsMoney,
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
} from '@/components/DataTableControls';

interface SupplierRow {
  id: number;
  name: string;
  phone: string | null;
  email: string | null;
  address: string | null;
  gstin: string | null;
  state: string | null;
  state_code: string | null;
  city: string | null;
  opening_balance: number;
  balance: number;
  status: number;
}

const emptySupplier = () => ({
  id: null as number | null,
  name: '',
  phone: '',
  email: '',
  address: '',
  gstin: '',
  state: '',
  state_code: '',
  city: '',
  opening_balance: '0',
  status: 1,
});

export function SuppliersPage() {
  const qc = useQueryClient();
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('name');
  const [sortDir, setSortDir] = useState<SortDir>('asc');
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState(emptySupplier());
  const [error, setError] = useState('');
  const [toast, setToast] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['suppliers'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: { suppliers: SupplierRow[]; permissions: { create: boolean; edit: boolean } };
      }>('/api/v1/suppliers'),
  });

  const rows = data?.data.suppliers ?? [];
  const perms = data?.data.permissions ?? { create: false, edit: false };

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
          (s) =>
            s.name.toLowerCase().includes(q) ||
            (s.phone ?? '').toLowerCase().includes(q) ||
            (s.email ?? '').toLowerCase().includes(q) ||
            (s.gstin ?? '').toLowerCase().includes(q)
        )
      : rows;

    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'phone':
          return compareValues(a.phone || '', b.phone || '', sortDir);
        case 'email':
          return compareValues(a.email || '', b.email || '', sortDir);
        case 'gstin':
          return compareValues(a.gstin || '', b.gstin || '', sortDir);
        case 'balance':
          return compareValues(Number(a.balance ?? 0), Number(b.balance ?? 0), sortDir);
        case 'status':
          return compareValues(Number(a.status ?? 0), Number(b.status ?? 0), sortDir);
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

  const showToast = (m: string) => {
    setToast(m);
    setTimeout(() => setToast(''), 3000);
  };

  const saveMut = useMutation({
    mutationFn: () => {
      const url = form.id ? `/api/v1/suppliers/${form.id}` : '/api/v1/suppliers';
      return api.post<{ ok: boolean; message: string }>(url, form);
    },
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['suppliers'] });
      setOpen(false);
      showToast(res.message);
    },
    onError: (e) => setError(e instanceof ApiError ? e.message : 'Save failed.'),
  });

  const archiveMut = useMutation({
    mutationFn: (id: number) => api.post<{ ok: boolean; message: string }>(`/api/v1/suppliers/${id}/archive`),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['suppliers'] });
      showToast(res.message);
    },
  });

  return (
    <div className="space-y-4">
      {toast && (
        <div className="fixed bottom-5 right-5 z-50 px-4 py-2.5 rounded-xl bg-[#4b260d] text-white text-sm shadow-xl">
          {toast}
        </div>
      )}

      {/* Header Row (1:1 with resources/views/suppliers/index.php) */}
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">
            Suppliers
          </h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Sources for purchases and supplier outstanding balances.
          </div>
        </div>
        {perms.create && (
          <button
            type="button"
            onClick={() => {
              setError('');
              setForm(emptySupplier());
              setOpen(true);
            }}
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs transition-colors cursor-pointer"
          >
            <Plus className="w-3.5 h-3.5" /> New Supplier
          </button>
        )}
      </div>

      {/* DataTables Card */}
      <div className="bg-white dark:bg-gray-800 rounded-[14px] border border-[#e6e8ee] dark:border-gray-700 shadow-[0_8px_24px_rgba(15,23,42,0.07)] overflow-hidden">
        <TableToolbar
          pageSize={pageSize}
          onPageSize={setPageSize}
          search={tableSearch}
          onSearch={setTableSearch}
        />

        <div className="overflow-x-auto">
          <table className="w-full text-xs sm:text-sm">
            <thead className="bg-gray-50/70 dark:bg-gray-700/40 border-b border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <SortTh label="Name" sortKey="name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                <SortTh label="Phone" sortKey="phone" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Email" sortKey="email" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="GSTIN" sortKey="gstin" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Balance" sortKey="balance" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Status" sortKey="status" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <th className="text-right px-4 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400">
                  Actions
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={8} className="px-4 py-8 text-center text-gray-400">
                    Loading suppliers...
                  </td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={8} className="px-4 py-6 text-center text-gray-500 dark:text-gray-400">
                    No records found.
                  </td>
                </tr>
              ) : (
                paginated.map((s, idx) => (
                  <tr key={s.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold text-gray-900 dark:text-white">{s.name}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{s.phone || '-'}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{s.email || '-'}</td>
                    <td className="px-3 py-2.5 whitespace-nowrap">{s.gstin || '-'}</td>
                    <td
                      className={`px-3 py-2.5 text-right whitespace-nowrap ${
                        Number(s.balance ?? 0) > 0 ? 'text-[#dc3545] font-bold' : ''
                      }`}
                    >
                      {rsMoney(s.balance)}
                    </td>
                    <td className="px-3 py-2.5 whitespace-nowrap">
                      <span
                        className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold ${
                          Number(s.status) === 1
                            ? 'bg-[#198754] text-white'
                            : 'bg-[#6c757d] text-white'
                        }`}
                      >
                        {Number(s.status) === 1 ? 'Active' : 'Inactive'}
                      </span>
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      {perms.edit && (
                        <div className="inline-flex items-center gap-1">
                          <button
                            type="button"
                            onClick={() => {
                              setError('');
                              setForm({
                                id: s.id,
                                name: s.name,
                                phone: s.phone ?? '',
                                email: s.email ?? '',
                                address: s.address ?? '',
                                gstin: s.gstin ?? '',
                                state: s.state ?? '',
                                state_code: s.state_code ?? '',
                                city: s.city ?? '',
                                opening_balance: String(s.opening_balance ?? 0),
                                status: Number(s.status ?? 1),
                              });
                              setOpen(true);
                            }}
                            className="p-1.5 rounded border border-[#0d6efd] text-[#0d6efd] hover:bg-[#0d6efd] hover:text-white inline-flex items-center justify-center transition-colors cursor-pointer"
                            title="Edit"
                          >
                            <Pen className="w-3.5 h-3.5" />
                          </button>
                          {Number(s.status) === 1 && (
                            <button
                              type="button"
                              onClick={() => {
                                if (window.confirm(`Archive supplier "${s.name}"?`)) archiveMut.mutate(s.id);
                              }}
                              className="p-1.5 rounded border border-gray-400 text-gray-600 dark:text-gray-300 hover:bg-gray-600 hover:text-white inline-flex items-center justify-center transition-colors cursor-pointer"
                              title="Archive"
                            >
                              <Archive className="w-3.5 h-3.5" />
                            </button>
                          )}
                        </div>
                      )}
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>

        <TablePagination
          showingFrom={showingFrom}
          showingTo={showingTo}
          totalEntries={totalEntries}
          safePage={safePage}
          totalPages={totalPages}
          onPage={setCurrentPage}
        />
      </div>

      {open && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="w-full max-w-xl bg-white dark:bg-gray-800 rounded-2xl shadow-2xl border border-[#e6e8ee] dark:border-gray-700 overflow-hidden">
            <div className="px-6 py-4 border-b border-[#e6e8ee] dark:border-gray-700 flex justify-between items-center">
              <h3 className="font-bold">{form.id ? 'Edit Supplier' : 'Add Supplier'}</h3>
              <button onClick={() => setOpen(false)} className="p-1 cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                setError('');
                saveMut.mutate();
              }}
              className="p-6 space-y-3"
            >
              {error && <div className="p-2.5 rounded-lg bg-red-50 text-red-700 text-xs">{error}</div>}
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div className="sm:col-span-2">
                  <label className="block text-xs font-semibold mb-1">Supplier Name *</label>
                  <input
                    required
                    value={form.name}
                    onChange={(e) => setForm({ ...form, name: e.target.value })}
                    className="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">Phone</label>
                  <input
                    value={form.phone}
                    onChange={(e) => setForm({ ...form, phone: e.target.value })}
                    className="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">GSTIN</label>
                  <input
                    value={form.gstin}
                    onChange={(e) => setForm({ ...form, gstin: e.target.value.toUpperCase() })}
                    className="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 font-mono"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold mb-1">State</label>
                  <input
                    value={form.state}
                    onChange={(e) => setForm({ ...form, state: e.target.value })}
                    className="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>
                <div className="grid grid-cols-2 gap-2">
                  <div>
                    <label className="block text-xs font-semibold mb-1">State Code</label>
                    <input
                      value={form.state_code}
                      onChange={(e) => setForm({ ...form, state_code: e.target.value.toUpperCase() })}
                      className="w-full px-2.5 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700"
                    />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold mb-1">Opening Bal</label>
                    <input
                      type="number"
                      step="0.01"
                      value={form.opening_balance}
                      onChange={(e) => setForm({ ...form, opening_balance: e.target.value })}
                      className="w-full px-2.5 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700"
                    />
                  </div>
                </div>
                <div className="sm:col-span-2">
                  <label className="block text-xs font-semibold mb-1">Address</label>
                  <input
                    value={form.address}
                    onChange={(e) => setForm({ ...form, address: e.target.value })}
                    className="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700"
                  />
                </div>
              </div>
              <div className="flex justify-end gap-2 pt-3 border-t border-[#e6e8ee] dark:border-gray-700">
                <button type="button" onClick={() => setOpen(false)} className="px-4 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 cursor-pointer">
                  Cancel
                </button>
                <button type="submit" disabled={saveMut.isPending} className="px-5 py-2 text-sm rounded-lg bg-[#8a4b18] hover:bg-[#693813] text-white font-semibold cursor-pointer">
                  {saveMut.isPending ? 'Saving...' : 'Save'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
