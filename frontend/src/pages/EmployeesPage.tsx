import React, { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Edit2, Plus, Power, X } from 'lucide-react';
import { api } from '@/lib/api';
import {
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
  compareValues,
  rsMoney,
  statusBadgeClass,
} from '@/components/DataTableControls';

interface EmployeeRow {
  id: number;
  employee_code: string;
  user_id?: number | null;
  username?: string | null;
  name: string;
  phone?: string | null;
  email?: string | null;
  address?: string | null;
  designation?: string | null;
  department?: string | null;
  joining_date?: string | null;
  salary_monthly?: number | string;
  status: string;
}

interface UserOption {
  id: number;
  name: string;
  username: string;
}

interface EmployeesResponse {
  ok: boolean;
  data: {
    rows: EmployeeRow[];
    users: UserOption[];
    next_code: string;
    can_create: boolean;
    can_edit: boolean;
  };
}

type SortKey = 'employee_code' | 'name' | 'designation' | 'department' | 'phone' | 'username' | 'salary_monthly' | 'status';

export function EmployeesPage() {
  const qc = useQueryClient();
  const [search, setSearch] = useState('');
  const [perPage, setPerPage] = useState(25);
  const [page, setPage] = useState(1);
  const [sortKey, setSortKey] = useState<SortKey>('employee_code');
  const [sortDir, setSortDir] = useState<SortDir>('asc');

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<EmployeeRow | null>(null);
  const [formError, setFormError] = useState('');
  const [form, setForm] = useState({
    employee_code: '',
    user_id: '',
    name: '',
    phone: '',
    email: '',
    address: '',
    designation: '',
    department: '',
    joining_date: new Date().toISOString().slice(0, 10),
    salary_monthly: '0.00',
    status: 'active',
  });

  const { data, isLoading } = useQuery({
    queryKey: ['staff', 'employees'],
    queryFn: () => api.get<EmployeesResponse>('/api/v1/staff/employees'),
  });

  const rows = data?.data.rows ?? [];
  const users = data?.data.users ?? [];
  const nextCode = data?.data.next_code ?? 'EMP-001';
  const canCreate = data?.data.can_create ?? false;
  const canEdit = data?.data.can_edit ?? false;

  const saveMutation = useMutation({
    mutationFn: (payload: typeof form & { id?: number }) => {
      const { id, ...body } = payload;
      return id
        ? api.post<{ ok: boolean; message: string }>(`/api/v1/employees/${id}`, { ...body, user_id: Number(body.user_id || 0), salary_monthly: Number(body.salary_monthly || 0) })
        : api.post<{ ok: boolean; message: string }>('/api/v1/employees', { ...body, user_id: Number(body.user_id || 0), salary_monthly: Number(body.salary_monthly || 0) });
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['staff', 'employees'] });
      setModalOpen(false);
    },
    onError: (err: Error) => setFormError(err.message || 'Failed to save employee.'),
  });

  const toggleStatusMutation = useMutation({
    mutationFn: ({ id, status }: { id: number; status: string }) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/employees/${id}/status`, { status }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['staff', 'employees'] }),
  });

  const openCreate = () => {
    setEditing(null);
    setFormError('');
    setForm({
      employee_code: nextCode,
      user_id: '',
      name: '',
      phone: '',
      email: '',
      address: '',
      designation: '',
      department: '',
      joining_date: new Date().toISOString().slice(0, 10),
      salary_monthly: '0.00',
      status: 'active',
    });
    setModalOpen(true);
  };

  const openEdit = (row: EmployeeRow) => {
    setEditing(row);
    setFormError('');
    setForm({
      employee_code: row.employee_code || '',
      user_id: row.user_id ? String(row.user_id) : '',
      name: row.name || '',
      phone: row.phone || '',
      email: row.email || '',
      address: row.address || '',
      designation: row.designation || '',
      department: row.department || '',
      joining_date: row.joining_date || '',
      salary_monthly: String(row.salary_monthly ?? '0.00'),
      status: row.status || 'active',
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
          [r.employee_code, r.name, r.designation, r.department, r.phone, r.username, r.status]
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
        <h1 className="text-2xl font-bold text-gray-900 dark:text-white">Employees</h1>
        {canCreate && (
          <button
            type="button"
            onClick={openCreate}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium shadow-xs cursor-pointer"
          >
            <Plus className="w-4 h-4" /> New Employee
          </button>
        )}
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
                <th className="text-center px-3 py-3 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <SortTh label="Code" sortKey="employee_code" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Name" sortKey="name" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Designation" sortKey="designation" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Department" sortKey="department" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Phone" sortKey="phone" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="User" sortKey="username" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Monthly Salary" sortKey="salary_monthly" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" />
                <SortTh label="Status" sortKey="status" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <th className="px-4 py-3 text-right text-[11px] uppercase tracking-wide font-semibold text-gray-500">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={10} className="px-4 py-10 text-center text-gray-400">Loading employees...</td>
                </tr>
              ) : pageRows.length === 0 ? (
                <tr>
                  <td colSpan={10} className="px-4 py-10 text-center text-gray-400">No employees found.</td>
                </tr>
              ) : (
                pageRows.map((r, idx) => {
                  const nextStatus = r.status === 'active' ? 'inactive' : 'active';
                  return (
                    <tr key={r.id} className="hover:bg-gray-50/70 dark:hover:bg-gray-700/30">
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{(safePage - 1) * perPage + idx + 1}</td>
                      <td className="px-4 py-2.5 font-mono text-xs text-gray-700 dark:text-gray-200">{r.employee_code}</td>
                      <td className="px-4 py-2.5">
                        <div className="font-semibold text-gray-900 dark:text-white">{r.name}</div>
                        {r.joining_date && (
                          <div className="text-xs text-gray-500">Joined {r.joining_date}</div>
                        )}
                      </td>
                      <td className="px-4 py-2.5 text-gray-700 dark:text-gray-300">{r.designation || '—'}</td>
                      <td className="px-4 py-2.5 text-gray-700 dark:text-gray-300">{r.department || '—'}</td>
                      <td className="px-4 py-2.5 text-gray-700 dark:text-gray-300">{r.phone || '—'}</td>
                      <td className="px-4 py-2.5 text-gray-700 dark:text-gray-300">{r.username || '—'}</td>
                      <td className="px-4 py-2.5 text-right font-medium text-gray-900 dark:text-white">
                        {rsMoney(Number(r.salary_monthly || 0))}
                      </td>
                      <td className="px-4 py-2.5">
                        <span className={`inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold capitalize ${statusBadgeClass(r.status)}`}>
                          {r.status}
                        </span>
                      </td>
                      <td className="px-4 py-2.5 text-right whitespace-nowrap">
                        {canEdit && (
                          <div className="inline-flex items-center gap-1.5">
                            <button
                              type="button"
                              onClick={() => openEdit(r)}
                              title="Edit"
                              className="p-1.5 rounded border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer"
                            >
                              <Edit2 className="w-3.5 h-3.5" />
                            </button>
                            <button
                              type="button"
                              onClick={() => {
                                if (window.confirm(`Change status of ${r.name} to ${nextStatus}?`)) {
                                  toggleStatusMutation.mutate({ id: r.id, status: nextStatus });
                                }
                              }}
                              title="Change status"
                              className="p-1.5 rounded border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer"
                            >
                              <Power className="w-3.5 h-3.5" />
                            </button>
                          </div>
                        )}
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
          <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 w-full max-w-2xl shadow-xl overflow-hidden">
            <div className="flex items-center justify-between px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700">
              <h2 className="text-base font-bold text-gray-900 dark:text-white">
                {editing ? 'Edit Employee' : 'New Employee'}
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
              className="p-5 space-y-4 max-h-[80vh] overflow-y-auto"
            >
              {formError && (
                <div className="p-3 rounded-lg bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-300 text-xs">
                  {formError}
                </div>
              )}
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Employee Code *</label>
                  <input
                    required
                    value={form.employee_code}
                    onChange={(e) => setForm({ ...form, employee_code: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Full Name *</label>
                  <input
                    required
                    value={form.name}
                    onChange={(e) => setForm({ ...form, name: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Designation</label>
                  <input
                    value={form.designation}
                    onChange={(e) => setForm({ ...form, designation: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Department</label>
                  <input
                    value={form.department}
                    onChange={(e) => setForm({ ...form, department: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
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
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Email</label>
                  <input
                    type="email"
                    value={form.email}
                    onChange={(e) => setForm({ ...form, email: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Linked User Account</label>
                  <select
                    value={form.user_id}
                    onChange={(e) => setForm({ ...form, user_id: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  >
                    <option value="">None</option>
                    {users.map((u) => (
                      <option key={u.id} value={u.id}>
                        {u.name} ({u.username})
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Joining Date</label>
                  <input
                    type="date"
                    value={form.joining_date}
                    onChange={(e) => setForm({ ...form, joining_date: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Monthly Salary (Rs)</label>
                  <input
                    type="number"
                    step="0.01"
                    min="0"
                    value={form.salary_monthly}
                    onChange={(e) => setForm({ ...form, salary_monthly: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Status</label>
                  <select
                    value={form.status}
                    onChange={(e) => setForm({ ...form, status: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  >
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                  </select>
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
                  className="px-4 py-2 rounded-md border border-gray-300 dark:border-gray-600 text-sm font-medium text-gray-700 dark:text-gray-200 hover:bg-gray-50 dark:hover:bg-gray-700 cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={saveMutation.isPending}
                  className="px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium disabled:opacity-50 cursor-pointer"
                >
                  {saveMutation.isPending ? 'Saving...' : 'Save Employee'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
