import React, { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Edit2, Plus, X } from 'lucide-react';
import { api } from '@/lib/api';
import {
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
  compareValues,
  statusBadgeClass,
} from '@/components/DataTableControls';

interface LocationRow {
  id: number;
  name: string;
  code: string;
  type: string;
  address?: string | null;
  phone?: string | null;
  gstin?: string | null;
  status: number | string;
}

interface LocationsResponse {
  ok: boolean;
  data: {
    rows: LocationRow[];
  };
}

type SortKey = 'name' | 'code' | 'type' | 'address' | 'phone' | 'gstin' | 'status';

export function BranchLocationsPage() {
  const qc = useQueryClient();
  const [search, setSearch] = useState('');
  const [perPage, setPerPage] = useState(25);
  const [page, setPage] = useState(1);
  const [sortKey, setSortKey] = useState<SortKey>('name');
  const [sortDir, setSortDir] = useState<SortDir>('asc');

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<LocationRow | null>(null);
  const [formError, setFormError] = useState('');
  const [form, setForm] = useState({
    name: '',
    code: '',
    type: 'branch',
    address: '',
    phone: '',
    gstin: '',
    status: '1',
  });

  const { data, isLoading } = useQuery({
    queryKey: ['branches', 'locations'],
    queryFn: () => api.get<LocationsResponse>('/api/v1/branches/locations'),
  });

  const saveMutation = useMutation({
    mutationFn: (payload: typeof form & { id?: number }) => {
      const { id, ...body } = payload;
      const bodyPayload = { ...body, status: Number(body.status) === 1 ? 1 : 0 };
      return id
        ? api.post<{ ok: boolean; message: string }>(`/api/v1/branches/locations/${id}`, bodyPayload)
        : api.post<{ ok: boolean; message: string }>('/api/v1/branches/locations', bodyPayload);
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['branches', 'locations'] });
      qc.invalidateQueries({ queryKey: ['branches', 'index'] });
      setModalOpen(false);
    },
    onError: (err: Error) => setFormError(err.message || 'Failed to save location.'),
  });

  const rows = data?.data.rows ?? [];

  const openCreate = () => {
    setEditing(null);
    setFormError('');
    setForm({ name: '', code: '', type: 'branch', address: '', phone: '', gstin: '', status: '1' });
    setModalOpen(true);
  };

  const openEdit = (r: LocationRow) => {
    setEditing(r);
    setFormError('');
    setForm({
      name: r.name || '',
      code: r.code || '',
      type: r.type || 'branch',
      address: r.address || '',
      phone: r.phone || '',
      gstin: r.gstin || '',
      status: Number(r.status) === 1 ? '1' : '0',
    });
    setModalOpen(true);
  };

  const handleSort = (key: string) => {
    const k = key as SortKey;
    if (sortKey === k) setSortDir((d) => (d === 'asc' ? 'desc' : 'asc'));
    else {
      setSortKey(k);
      setSortDir('asc');
    }
    setPage(1);
  };

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    const list = q
      ? rows.filter((r) =>
          [r.name, r.code, r.type, r.address, r.phone, r.gstin]
            .filter(Boolean)
            .join(' ')
            .toLowerCase()
            .includes(q)
        )
      : rows;
    return [...list].sort((a, b) => compareValues(a[sortKey] ?? '', b[sortKey] ?? '', sortDir));
  }, [rows, search, sortKey, sortDir]);

  const totalPages = Math.max(1, Math.ceil(filtered.length / perPage));
  const safePage = Math.min(page, totalPages);
  const pageRows = filtered.slice((safePage - 1) * perPage, safePage * perPage);

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-gray-900 dark:text-white">Branch Locations</h1>
          <p className="text-sm text-gray-500 dark:text-gray-400">
            Hub, branch and internal stock locations used for transfers and login assignment.
          </p>
        </div>
        <div className="flex items-center gap-2">
          <Link
            to="/branches"
            className="px-3.5 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 text-sm font-medium"
          >
            Back
          </Link>
          <button
            type="button"
            onClick={openCreate}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium shadow-xs cursor-pointer"
          >
            <Plus className="w-4 h-4" /> New location
          </button>
        </div>
      </div>

      <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 shadow-xs overflow-hidden">
        <TableToolbar
          pageSize={perPage}
          onPageSize={(n) => {
            setPerPage(n);
            setPage(1);
          }}
          search={search}
          onSearch={(v) => {
            setSearch(v);
            setPage(1);
          }}
        />
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="bg-gray-50 dark:bg-gray-700/50 border-y border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <SortTh label="Name" sortKey="name" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Code" sortKey="code" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Type" sortKey="type" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Address" sortKey="address" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Phone" sortKey="phone" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="GSTIN" sortKey="gstin" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Status" sortKey="status" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <th className="px-4 py-2.5 text-right text-[11px] uppercase tracking-wide font-semibold text-gray-500">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={9} className="px-4 py-10 text-center text-gray-400">Loading locations...</td>
                </tr>
              ) : pageRows.length === 0 ? (
                <tr>
                  <td colSpan={9} className="px-4 py-10 text-center text-gray-400">No locations found.</td>
                </tr>
              ) : (
                pageRows.map((r, idx) => {
                  const isActive = Number(r.status) === 1;
                  return (
                    <tr key={r.id} className="hover:bg-gray-50/70 dark:hover:bg-gray-700/30">
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{(safePage - 1) * perPage + idx + 1}</td>
                      <td className="px-4 py-2.5 font-semibold text-gray-900 dark:text-white">{r.name}</td>
                      <td className="px-4 py-2.5 font-mono text-xs">{r.code}</td>
                      <td className="px-4 py-2.5 capitalize">{r.type}</td>
                      <td className="px-4 py-2.5 text-gray-600 dark:text-gray-300">{r.address || '—'}</td>
                      <td className="px-4 py-2.5 text-gray-600 dark:text-gray-300">{r.phone || '—'}</td>
                      <td className="px-4 py-2.5 font-mono text-xs text-gray-600 dark:text-gray-300">{r.gstin || '—'}</td>
                      <td className="px-4 py-2.5">
                        <span className={`inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold ${statusBadgeClass(isActive ? 'active' : 'inactive')}`}>
                          {isActive ? 'Active' : 'Inactive'}
                        </span>
                      </td>
                      <td className="px-4 py-2.5 text-right">
                        <button
                          type="button"
                          onClick={() => openEdit(r)}
                          className="inline-flex items-center gap-1 px-2.5 py-1 rounded border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700 text-xs font-medium cursor-pointer"
                        >
                          <Edit2 className="w-3.5 h-3.5" /> Edit
                        </button>
                      </td>
                    </tr>
                  );
                })
              )}
            </tbody>
          </table>
        </div>
        <TablePagination
          showingFrom={filtered.length === 0 ? 0 : (safePage - 1) * perPage + 1}
          showingTo={Math.min(safePage * perPage, filtered.length)}
          totalEntries={filtered.length}
          safePage={safePage}
          totalPages={totalPages}
          onPage={setPage}
        />
      </div>

      {modalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 w-full max-w-xl shadow-xl overflow-hidden">
            <div className="flex items-center justify-between px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700">
              <h2 className="text-base font-bold text-gray-900 dark:text-white">
                {editing ? 'Edit Location' : 'New Location'}
              </h2>
              <button type="button" onClick={() => setModalOpen(false)} className="text-gray-400 hover:text-gray-600 cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                setFormError('');
                saveMutation.mutate(editing ? { ...form, id: editing.id } : form);
              }}
              className="p-5 space-y-4"
            >
              {formError && (
                <div className="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs">{formError}</div>
              )}
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Location Name *</label>
                  <input
                    required
                    value={form.name}
                    onChange={(e) => setForm({ ...form, name: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Code *</label>
                  <input
                    required
                    value={form.code}
                    onChange={(e) => setForm({ ...form, code: e.target.value.toUpperCase() })}
                    placeholder="e.g. BR-01"
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm font-mono uppercase"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Type *</label>
                  <select
                    value={form.type}
                    onChange={(e) => setForm({ ...form, type: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  >
                    <option value="branch">Branch</option>
                    <option value="hub">Hub</option>
                    <option value="internal">Internal</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Status</label>
                  <select
                    value={form.status}
                    onChange={(e) => setForm({ ...form, status: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  >
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Phone</label>
                  <input
                    value={form.phone}
                    onChange={(e) => setForm({ ...form, phone: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">GSTIN</label>
                  <input
                    value={form.gstin}
                    onChange={(e) => setForm({ ...form, gstin: e.target.value.toUpperCase() })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm font-mono uppercase"
                  />
                </div>
                <div className="sm:col-span-2">
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Address</label>
                  <textarea
                    rows={2}
                    value={form.address}
                    onChange={(e) => setForm({ ...form, address: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
              </div>
              <div className="flex justify-end gap-2 pt-2 border-t border-[#e6e8ee] dark:border-gray-700">
                <button
                  type="button"
                  onClick={() => setModalOpen(false)}
                  className="px-4 py-2 rounded-md border border-gray-300 dark:border-gray-600 text-sm font-medium cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={saveMutation.isPending}
                  className="px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium disabled:opacity-50 cursor-pointer"
                >
                  {saveMutation.isPending ? 'Saving...' : 'Save Location'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
