import React, { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Edit2, Key, Plus, X } from 'lucide-react';
import { api } from '@/lib/api';
import {
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
  compareValues,
  fmtNum,
} from '@/components/DataTableControls';

interface RoleRow {
  id: number;
  name: string;
  description?: string | null;
  permission_count?: number | string;
  user_count?: number | string;
  is_system?: number | string;
}

interface RolesResponse {
  ok: boolean;
  data: {
    rows: RoleRow[];
    can_edit: boolean;
  };
}

interface PermissionItem {
  id: number;
  code: string;
  name?: string;
  label?: string;
  description?: string;
}

interface RolePermissionsResponse {
  ok: boolean;
  data: {
    role: RoleRow;
    groups: Record<string, PermissionItem[]>;
    assigned: number[];
    can_edit: boolean;
    is_administrator: boolean;
  };
}

type SortKey = 'name' | 'description' | 'permission_count' | 'user_count' | 'is_system';

export function RolesPage() {
  const qc = useQueryClient();
  const [search, setSearch] = useState('');
  const [perPage, setPerPage] = useState(25);
  const [page, setPage] = useState(1);
  const [sortKey, setSortKey] = useState<SortKey>('name');
  const [sortDir, setSortDir] = useState<SortDir>('asc');

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<RoleRow | null>(null);
  const [formError, setFormError] = useState('');
  const [form, setForm] = useState({ name: '', description: '' });

  const [permRoleId, setPermRoleId] = useState<number | null>(null);
  const [selectedPerms, setSelectedPerms] = useState<Set<number>>(new Set());
  const [permSyncedForId, setPermSyncedForId] = useState<number | null>(null);
  const [permError, setPermError] = useState('');

  const { data, isLoading } = useQuery({
    queryKey: ['staff', 'roles'],
    queryFn: () => api.get<RolesResponse>('/api/v1/staff/roles'),
  });

  const { data: permRes, isLoading: permLoading } = useQuery({
    queryKey: ['staff', 'role-permissions', permRoleId],
    queryFn: () => api.get<RolePermissionsResponse>(`/api/v1/roles/${permRoleId}/permissions`),
    enabled: permRoleId !== null,
  });

  if (permRes?.data && permRoleId !== null && permSyncedForId !== permRoleId) {
    setSelectedPerms(new Set(permRes.data.assigned.map(Number)));
    setPermSyncedForId(permRoleId);
  }

  const rows = data?.data.rows ?? [];
  const canEdit = data?.data.can_edit ?? false;

  const saveRoleMutation = useMutation({
    mutationFn: (payload: { id?: number; name: string; description: string }) => {
      const { id, ...body } = payload;
      return id
        ? api.post<{ ok: boolean; id: number; message: string }>(`/api/v1/roles/${id}`, body)
        : api.post<{ ok: boolean; id: number; message: string }>('/api/v1/roles', body);
    },
    onSuccess: (res, vars) => {
      qc.invalidateQueries({ queryKey: ['staff', 'roles'] });
      setModalOpen(false);
      if (!vars.id && res.id) {
        setPermSyncedForId(null);
        setPermRoleId(res.id);
      }
    },
    onError: (err: Error) => setFormError(err.message || 'Failed to save role.'),
  });

  const savePermsMutation = useMutation({
    mutationFn: ({ id, permissions }: { id: number; permissions: number[] }) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/roles/${id}/permissions`, { permissions }),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['staff', 'roles'] });
      qc.invalidateQueries({ queryKey: ['staff', 'role-permissions', permRoleId] });
      setPermRoleId(null);
      setPermSyncedForId(null);
    },
    onError: (err: Error) => setPermError(err.message || 'Failed to save permissions.'),
  });

  const openCreate = () => {
    setEditing(null);
    setFormError('');
    setForm({ name: '', description: '' });
    setModalOpen(true);
  };

  const openEdit = (r: RoleRow) => {
    setEditing(r);
    setFormError('');
    setForm({ name: r.name || '', description: r.description || '' });
    setModalOpen(true);
  };

  const openPermissions = (id: number) => {
    setPermError('');
    setPermSyncedForId(null);
    setPermRoleId(id);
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
          [r.name, r.description, Number(r.is_system) === 1 ? 'system' : 'custom']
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

  const togglePerm = (id: number) => {
    setSelectedPerms((prev) => {
      const next = new Set(prev);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  };

  const toggleGroup = (items: PermissionItem[]) => {
    const ids = items.map((i) => Number(i.id));
    const allChecked = ids.every((id) => selectedPerms.has(id));
    setSelectedPerms((prev) => {
      const next = new Set(prev);
      ids.forEach((id) => {
        if (allChecked) next.delete(id);
        else next.add(id);
      });
      return next;
    });
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-bold text-gray-900 dark:text-white">Roles and Permissions</h1>
        {canEdit && (
          <button
            type="button"
            onClick={openCreate}
            className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium shadow-xs cursor-pointer"
          >
            <Plus className="w-4 h-4" /> New Role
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
                <SortTh label="Role" sortKey="name" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Description" sortKey="description" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Permissions" sortKey="permission_count" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" />
                <SortTh label="Users" sortKey="user_count" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" />
                <SortTh label="Type" sortKey="is_system" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <th className="px-4 py-3 text-right text-[11px] uppercase tracking-wide font-semibold text-gray-500">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={7} className="px-4 py-10 text-center text-gray-400">Loading roles...</td>
                </tr>
              ) : pageRows.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-4 py-10 text-center text-gray-400">No roles found.</td>
                </tr>
              ) : (
                pageRows.map((r, idx) => {
                  const isSystem = Number(r.is_system || 0) === 1;
                  return (
                    <tr key={r.id} className="hover:bg-gray-50/70 dark:hover:bg-gray-700/30">
                      <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{(safePage - 1) * perPage + idx + 1}</td>
                      <td className="px-4 py-2.5 font-semibold text-gray-900 dark:text-white">{r.name}</td>
                      <td className="px-4 py-2.5 text-gray-600 dark:text-gray-300">{r.description || '—'}</td>
                      <td className="px-4 py-2.5 text-right">{fmtNum(Number(r.permission_count || 0), 0)}</td>
                      <td className="px-4 py-2.5 text-right">{fmtNum(Number(r.user_count || 0), 0)}</td>
                      <td className="px-4 py-2.5">
                        <span
                          className={`inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold ${
                            isSystem
                              ? 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200'
                              : 'bg-sky-100 text-sky-800 dark:bg-sky-900/40 dark:text-sky-300'
                          }`}
                        >
                          {isSystem ? 'System' : 'Custom'}
                        </span>
                      </td>
                      <td className="px-4 py-2.5 text-right whitespace-nowrap">
                        <div className="inline-flex items-center gap-1.5">
                          <button
                            type="button"
                            onClick={() => openPermissions(r.id)}
                            title="Permissions"
                            className="inline-flex items-center gap-1 px-2.5 py-1 rounded border border-[#0d6efd] text-[#0d6efd] hover:bg-blue-50 dark:hover:bg-blue-900/20 text-xs font-medium cursor-pointer"
                          >
                            <Key className="w-3.5 h-3.5" /> Permissions
                          </button>
                          {canEdit && (
                            <button
                              type="button"
                              onClick={() => openEdit(r)}
                              title="Edit"
                              className="p-1.5 rounded border border-gray-300 dark:border-gray-600 text-gray-600 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 cursor-pointer"
                            >
                              <Edit2 className="w-3.5 h-3.5" />
                            </button>
                          )}
                        </div>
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

      {/* Create / Edit Role Modal */}
      {modalOpen && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 w-full max-w-md shadow-xl overflow-hidden">
            <div className="flex items-center justify-between px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700">
              <h2 className="text-base font-bold text-gray-900 dark:text-white">
                {editing ? 'Edit Role' : 'New Role'}
              </h2>
              <button type="button" onClick={() => setModalOpen(false)} className="text-gray-400 hover:text-gray-600 cursor-pointer">
                <X className="w-5 h-5" />
              </button>
            </div>
            <form
              onSubmit={(e) => {
                e.preventDefault();
                setFormError('');
                saveRoleMutation.mutate(editing ? { ...form, id: editing.id } : form);
              }}
              className="p-5 space-y-4"
            >
              {formError && (
                <div className="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs">{formError}</div>
              )}
              <div>
                <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Role Name *</label>
                <input
                  required
                  disabled={editing?.name?.toLowerCase() === 'administrator'}
                  value={form.name}
                  onChange={(e) => setForm({ ...form, name: e.target.value })}
                  className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm disabled:opacity-60"
                />
              </div>
              <div>
                <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Description</label>
                <textarea
                  rows={3}
                  value={form.description}
                  onChange={(e) => setForm({ ...form, description: e.target.value })}
                  className="w-full px-3 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
                />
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
                  disabled={saveRoleMutation.isPending}
                  className="px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium disabled:opacity-50 cursor-pointer"
                >
                  {saveRoleMutation.isPending ? 'Saving...' : 'Save Role'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Permissions Matrix Modal */}
      {permRoleId !== null && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
          <div className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 w-full max-w-4xl shadow-xl overflow-hidden flex flex-col max-h-[85vh]">
            <div className="flex items-center justify-between px-5 py-3.5 border-b border-[#e6e8ee] dark:border-gray-700">
              <h2 className="text-base font-bold text-gray-900 dark:text-white">
                Permissions {permRes?.data.role ? `- ${permRes.data.role.name}` : ''}
              </h2>
              <button
                type="button"
                onClick={() => {
                  setPermRoleId(null);
                  setPermSyncedForId(null);
                }}
                className="text-gray-400 hover:text-gray-600 cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>
            <div className="p-5 overflow-y-auto space-y-4 flex-1">
              {permError && (
                <div className="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs">{permError}</div>
              )}
              {permLoading ? (
                <div className="py-10 text-center text-gray-400 text-sm">Loading permissions...</div>
              ) : permRes?.data ? (
                <>
                  {permRes.data.is_administrator && (
                    <div className="p-3 rounded-lg bg-blue-50 dark:bg-blue-900/30 border border-blue-200 dark:border-blue-800 text-blue-800 dark:text-blue-200 text-xs">
                      Administrator has full access to all permissions and cannot be modified.
                    </div>
                  )}
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    {Object.entries(permRes.data.groups).map(([groupName, items]) => {
                      const allChecked = items.every((i) => selectedPerms.has(Number(i.id)));
                      return (
                        <div
                          key={groupName}
                          className="rounded-lg border border-[#e6e8ee] dark:border-gray-700 p-3.5 space-y-2"
                        >
                          <div className="flex items-center justify-between border-b border-gray-100 dark:border-gray-700 pb-2">
                            <span className="text-xs font-bold uppercase tracking-wide text-gray-700 dark:text-gray-200">
                              {groupName}
                            </span>
                            {permRes.data.can_edit && (
                              <button
                                type="button"
                                onClick={() => toggleGroup(items)}
                                className="text-[11px] font-medium text-[#0d6efd] hover:underline cursor-pointer"
                              >
                                {allChecked ? 'Clear all' : 'Select all'}
                              </button>
                            )}
                          </div>
                          <div className="space-y-1.5">
                            {items.map((p) => {
                              const pid = Number(p.id);
                              const checked = permRes.data.is_administrator || selectedPerms.has(pid);
                              return (
                                <label key={pid} className="flex items-start gap-2 text-xs text-gray-700 dark:text-gray-300 cursor-pointer">
                                  <input
                                    type="checkbox"
                                    disabled={!permRes.data.can_edit}
                                    checked={checked}
                                    onChange={() => togglePerm(pid)}
                                    className="mt-0.5 rounded border-gray-300"
                                  />
                                  <span>
                                    <span className="font-medium text-gray-900 dark:text-white">
                                      {p.label || p.name || p.code}
                                    </span>
                                    <span className="ml-1.5 font-mono text-[11px] text-gray-400">{p.code}</span>
                                  </span>
                                </label>
                              );
                            })}
                          </div>
                        </div>
                      );
                    })}
                  </div>
                </>
              ) : null}
            </div>
            <div className="flex justify-end gap-2 px-5 py-3.5 border-t border-[#e6e8ee] dark:border-gray-700">
              <button
                type="button"
                onClick={() => {
                  setPermRoleId(null);
                  setPermSyncedForId(null);
                }}
                className="px-4 py-2 rounded-md border border-gray-300 dark:border-gray-600 text-sm font-medium cursor-pointer"
              >
                Close
              </button>
              {permRes?.data.can_edit && (
                <button
                  type="button"
                  disabled={savePermsMutation.isPending}
                  onClick={() => {
                    setPermError('');
                    savePermsMutation.mutate({ id: permRoleId, permissions: Array.from(selectedPerms) });
                  }}
                  className="px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium disabled:opacity-50 cursor-pointer"
                >
                  {savePermsMutation.isPending ? 'Saving...' : 'Save Permissions'}
                </button>
              )}
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
