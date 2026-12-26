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
  statusBadgeClass,
} from '@/components/DataTableControls';

interface UserRow {
  id: number;
  name: string;
  username: string;
  email?: string | null;
  phone?: string | null;
  role_id: number;
  role_name?: string | null;
  location_id?: number | null;
  location_name?: string | null;
  status: number | string;
  allow_multiple_logins?: number | string;
  last_login_at?: string | null;
}

interface RoleOption {
  id: number;
  name: string;
}

interface LocationOption {
  id: number;
  name: string;
  code?: string;
}

interface UsersResponse {
  ok: boolean;
  data: {
    rows: UserRow[];
    roles: RoleOption[];
    locations: LocationOption[];
    active_counts: Record<string, number>;
    current_user_id: number;
    current_location_id: number | null;
    can_create: boolean;
    can_edit: boolean;
    can_choose_location: boolean;
    can_approve_multi_login: boolean;
  };
}

type SortKey = 'name' | 'username' | 'location_name' | 'email' | 'phone' | 'role_name' | 'status' | 'last_login_at';

export function UsersPage() {
  const qc = useQueryClient();
  const [search, setSearch] = useState('');
  const [perPage, setPerPage] = useState(25);
  const [page, setPage] = useState(1);
  const [sortKey, setSortKey] = useState<SortKey>('name');
  const [sortDir, setSortDir] = useState<SortDir>('asc');

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<UserRow | null>(null);
  const [formError, setFormError] = useState('');
  const [form, setForm] = useState({
    name: '',
    username: '',
    email: '',
    phone: '',
    password: '',
    role_id: '',
    location_id: '',
    status: '1',
    allow_multiple_logins: false,
  });

  const { data, isLoading } = useQuery({
    queryKey: ['staff', 'users'],
    queryFn: () => api.get<UsersResponse>('/api/v1/staff/users'),
  });

  const d = data?.data;
  const rows = d?.rows ?? [];
  const roles = d?.roles ?? [];
  const locations = d?.locations ?? [];
  const activeCounts = d?.active_counts ?? {};
  const currentUserId = d?.current_user_id ?? 0;
  const canCreate = d?.can_create ?? false;
  const canEdit = d?.can_edit ?? false;
  const canChooseLocation = d?.can_choose_location ?? false;
  const canApproveMultiLogin = d?.can_approve_multi_login ?? false;

  const saveMutation = useMutation({
    mutationFn: (payload: typeof form & { id?: number }) => {
      const { id, ...body } = payload;
      const bodyPayload = {
        ...body,
        role_id: Number(body.role_id || 0),
        location_id: Number(body.location_id || 0),
        status: Number(body.status) === 1 ? 1 : 0,
        allow_multiple_logins: body.allow_multiple_logins ? 1 : 0,
      };
      return id
        ? api.post<{ ok: boolean; message: string }>(`/api/v1/users/${id}`, bodyPayload)
        : api.post<{ ok: boolean; message: string }>('/api/v1/users', bodyPayload);
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['staff', 'users'] });
      setModalOpen(false);
    },
    onError: (err: Error) => setFormError(err.message || 'Failed to save user.'),
  });

  const toggleStatusMutation = useMutation({
    mutationFn: ({ id, status }: { id: number; status: number }) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/users/${id}/status`, { status }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['staff', 'users'] }),
  });

  const openCreate = () => {
    setEditing(null);
    setFormError('');
    setForm({
      name: '',
      username: '',
      email: '',
      phone: '',
      password: '',
      role_id: roles[0] ? String(roles[0].id) : '',
      location_id: d?.current_location_id ? String(d.current_location_id) : '',
      status: '1',
      allow_multiple_logins: false,
    });
    setModalOpen(true);
  };

  const openEdit = (r: UserRow) => {
    setEditing(r);
    setFormError('');
    setForm({
      name: r.name || '',
      username: r.username || '',
      email: r.email || '',
      phone: r.phone || '',
      password: '',
      role_id: String(r.role_id || ''),
      location_id: r.location_id ? String(r.location_id) : '',
      status: Number(r.status) === 1 ? '1' : '0',
      allow_multiple_logins: Number(r.allow_multiple_logins || 0) === 1,
    });
    setModalOpen(true);
  };

  const handleSort = (key: string) => {
    const k = key as SortKey;
    if (sortKey === k) setSortDir((dir) => (dir === 'asc' ? 'desc' : 'asc'));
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
          [r.name, r.username, r.location_name || 'Head office', r.email, r.phone, r.role_name]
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

  const isEditingSelf = editing !== null && editing.id === currentUserId;

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-bold text-gray-900 dark:text-white">User Management</h1>
        {canCreate && (
          <button
            type="button"
            onClick={openCreate}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium shadow-xs cursor-pointer"
          >
            <Plus className="w-4 h-4" /> New User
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
                <SortTh label="Name" sortKey="name" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Username" sortKey="username" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Branch" sortKey="location_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Email" sortKey="email" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Phone" sortKey="phone" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Role" sortKey="role_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Status" sortKey="status" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <th className="px-4 py-3 text-left text-[11px] uppercase tracking-wide font-semibold text-gray-500">Active logins</th>
                <SortTh label="Last login" sortKey="last_login_at" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <th className="px-4 py-3 text-right text-[11px] uppercase tracking-wide font-semibold text-gray-500">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={11} className="px-4 py-10 text-center text-gray-400">Loading users...</td>
                </tr>
              ) : pageRows.length === 0 ? (
                <tr>
                  <td colSpan={11} className="px-4 py-10 text-center text-gray-400">No users found.</td>
                </tr>
              ) : (
                pageRows.map((r, idx) => {
                  const isActive = Number(r.status) === 1;
                  const activeCount = Number(activeCounts[String(r.id)] ?? 0);
                  const multiApproved = Number(r.allow_multiple_logins || 0) === 1;
                  return (
                    <tr key={r.id} className="hover:bg-gray-50/70 dark:hover:bg-gray-700/30">
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{(safePage - 1) * perPage + idx + 1}</td>
                      <td className="px-4 py-2.5 font-semibold text-gray-900 dark:text-white">{r.name}</td>
                      <td className="px-4 py-2.5 font-mono text-xs text-gray-700 dark:text-gray-200">{r.username}</td>
                      <td className="px-4 py-2.5 text-gray-700 dark:text-gray-300">{r.location_name || 'Head office'}</td>
                      <td className="px-4 py-2.5 text-gray-700 dark:text-gray-300">{r.email || '—'}</td>
                      <td className="px-4 py-2.5 text-gray-700 dark:text-gray-300">{r.phone || '—'}</td>
                      <td className="px-4 py-2.5 text-gray-700 dark:text-gray-300">{r.role_name || '—'}</td>
                      <td className="px-4 py-2.5">
                        <span className={`inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold ${statusBadgeClass(isActive ? 'active' : 'inactive')}`}>
                          {isActive ? 'Active' : 'Inactive'}
                        </span>
                      </td>
                      <td className="px-4 py-2.5">
                        <div className="flex flex-wrap items-center gap-1">
                          <span className={`inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold ${activeCount > 0 ? 'bg-blue-100 text-blue-800 dark:bg-blue-900/40 dark:text-blue-300' : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'}`}>
                            {activeCount}
                          </span>
                          {multiApproved && (
                            <span className="inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300">
                              Multi-login approved
                            </span>
                          )}
                        </div>
                      </td>
                      <td className="px-4 py-2.5 text-xs text-gray-600 dark:text-gray-300 whitespace-nowrap">
                        {r.last_login_at || 'Never'}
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
                            {r.id !== currentUserId && (
                              <button
                                type="button"
                                onClick={() => {
                                  const next = isActive ? 0 : 1;
                                  if (window.confirm(`Set ${r.username} to ${next ? 'Active' : 'Inactive'}?`)) {
                                    toggleStatusMutation.mutate({ id: r.id, status: next });
                                  }
                                }}
                                title="Change status"
                                className="p-1.5 rounded border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer"
                              >
                                <Power className="w-3.5 h-3.5" />
                              </button>
                            )}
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
                {editing ? 'Edit User' : 'New User'}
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
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Full Name *</label>
                  <input
                    required
                    value={form.name}
                    onChange={(e) => setForm({ ...form, name: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Username *</label>
                  <input
                    required
                    value={form.username}
                    onChange={(e) => setForm({ ...form, username: e.target.value })}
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
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Phone</label>
                  <input
                    value={form.phone}
                    onChange={(e) => setForm({ ...form, phone: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">
                    Password {editing ? '(leave blank to keep)' : '*'}
                  </label>
                  <input
                    type="password"
                    required={!editing}
                    minLength={editing ? undefined : 6}
                    value={form.password}
                    onChange={(e) => setForm({ ...form, password: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                  />
                </div>
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Role *</label>
                  <select
                    required
                    disabled={isEditingSelf}
                    value={form.role_id}
                    onChange={(e) => setForm({ ...form, role_id: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm disabled:opacity-60"
                  >
                    <option value="">Select role</option>
                    {roles.map((r) => (
                      <option key={r.id} value={r.id}>{r.name}</option>
                    ))}
                  </select>
                </div>
                {canChooseLocation && (
                  <div>
                    <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Branch / Location</label>
                    <select
                      disabled={isEditingSelf}
                      value={form.location_id}
                      onChange={(e) => setForm({ ...form, location_id: e.target.value })}
                      className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm disabled:opacity-60"
                    >
                      <option value="">Head office</option>
                      {locations.map((l) => (
                        <option key={l.id} value={l.id}>{l.name}</option>
                      ))}
                    </select>
                  </div>
                )}
                <div>
                  <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Status</label>
                  <select
                    disabled={isEditingSelf}
                    value={form.status}
                    onChange={(e) => setForm({ ...form, status: e.target.value })}
                    className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm disabled:opacity-60"
                  >
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                  </select>
                </div>
                {canApproveMultiLogin && !isEditingSelf && (
                  <div className="sm:col-span-2 pt-1">
                    <label className="inline-flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200 cursor-pointer">
                      <input
                        type="checkbox"
                        checked={form.allow_multiple_logins}
                        onChange={(e) => setForm({ ...form, allow_multiple_logins: e.target.checked })}
                        className="rounded border-gray-300"
                      />
                      Approve multiple concurrent logins for this user
                    </label>
                  </div>
                )}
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
                  {saveMutation.isPending ? 'Saving...' : 'Save User'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
}
