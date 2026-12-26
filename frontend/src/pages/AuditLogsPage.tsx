import React, { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api';
import {
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
  compareValues,
} from '@/components/DataTableControls';

interface AuditRow {
  id: number;
  created_at: string;
  user_name?: string | null;
  username?: string | null;
  module: string;
  action: string;
  record_id?: string | null;
  details?: string | null;
  ip_address?: string | null;
}

interface AuditResponse {
  ok: boolean;
  data: {
    rows: AuditRow[];
    users: Array<{ id: number; name: string; username: string }>;
    actions: string[];
    modules: string[];
  };
}

type SortKey = 'created_at' | 'username' | 'module' | 'action' | 'record_id' | 'details';

export function AuditLogsPage() {
  const [draft, setDraft] = useState({ user_id: '', action: '', module: '', from: '', to: '' });
  const [filters, setFilters] = useState({ user_id: '', action: '', module: '', from: '', to: '' });

  const [search, setSearch] = useState('');
  const [perPage, setPerPage] = useState(25);
  const [page, setPage] = useState(1);
  const [sortKey, setSortKey] = useState<SortKey>('created_at');
  const [sortDir, setSortDir] = useState<SortDir>('desc');

  const qs = useMemo(() => {
    const p = new URLSearchParams();
    if (filters.user_id) p.set('user_id', filters.user_id);
    if (filters.action) p.set('action', filters.action);
    if (filters.module) p.set('module', filters.module);
    if (filters.from) p.set('from', filters.from);
    if (filters.to) p.set('to', filters.to);
    return p.toString();
  }, [filters]);

  const { data, isLoading } = useQuery({
    queryKey: ['system', 'audit-logs', qs],
    queryFn: () => api.get<AuditResponse>(`/api/v1/audit-logs${qs ? `?${qs}` : ''}`),
  });

  const d = data?.data;
  const rows = d?.rows ?? [];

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
          [r.created_at, r.user_name, r.username, r.module, r.action, r.record_id, r.details, r.ip_address]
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
      <div>
        <h1 className="text-2xl font-bold text-gray-900 dark:text-white">Audit Logs</h1>
        <p className="text-sm text-gray-500">Complete activity trail across users, modules, and records.</p>
      </div>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setFilters(draft);
          setPage(1);
        }}
        className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-4 shadow-xs"
      >
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
          <div>
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">User</label>
            <select
              value={draft.user_id}
              onChange={(e) => setDraft({ ...draft, user_id: e.target.value })}
              className="w-full px-2.5 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
            >
              <option value="">All users</option>
              {(d?.users ?? []).map((u) => (
                <option key={u.id} value={u.id}>
                  {u.name} ({u.username})
                </option>
              ))}
            </select>
          </div>
          <div>
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Module</label>
            <select
              value={draft.module}
              onChange={(e) => setDraft({ ...draft, module: e.target.value })}
              className="w-full px-2.5 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
            >
              <option value="">All modules</option>
              {(d?.modules ?? []).map((m) => (
                <option key={m} value={m}>{m}</option>
              ))}
            </select>
          </div>
          <div>
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Action</label>
            <select
              value={draft.action}
              onChange={(e) => setDraft({ ...draft, action: e.target.value })}
              className="w-full px-2.5 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
            >
              <option value="">All actions</option>
              {(d?.actions ?? []).map((a) => (
                <option key={a} value={a}>{a}</option>
              ))}
            </select>
          </div>
          <div>
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">From</label>
            <input
              type="date"
              value={draft.from}
              onChange={(e) => setDraft({ ...draft, from: e.target.value })}
              className="w-full px-2.5 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
            />
          </div>
          <div>
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">To</label>
            <input
              type="date"
              value={draft.to}
              onChange={(e) => setDraft({ ...draft, to: e.target.value })}
              className="w-full px-2.5 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
            />
          </div>
          <div className="flex gap-2">
            <button
              type="submit"
              className="px-3.5 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium cursor-pointer"
            >
              Filter
            </button>
            <button
              type="button"
              onClick={() => {
                const empty = { user_id: '', action: '', module: '', from: '', to: '' };
                setDraft(empty);
                setFilters(empty);
                setPage(1);
              }}
              className="px-3.5 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 text-sm font-medium cursor-pointer"
            >
              Reset
            </button>
          </div>
        </div>
      </form>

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
          <table className="w-full text-xs">
            <thead className="bg-gray-50 dark:bg-gray-700/50 border-y border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <SortTh label="Time" sortKey="created_at" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="User" sortKey="username" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Module" sortKey="module" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Action" sortKey="action" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Record" sortKey="record_id" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Details" sortKey="details" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <th className="px-4 py-2.5 text-left text-[11px] uppercase tracking-wide font-semibold text-gray-500">IP</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={8} className="px-4 py-10 text-center text-gray-400">Loading audit logs...</td>
                </tr>
              ) : pageRows.length === 0 ? (
                <tr>
                  <td colSpan={8} className="px-4 py-10 text-center text-gray-400">No audit logs found.</td>
                </tr>
              ) : (
                pageRows.map((r, idx) => (
                  <tr key={r.id} className="hover:bg-gray-50/70 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{(safePage - 1) * perPage + idx + 1}</td>
                    <td className="px-4 py-2 whitespace-nowrap text-gray-500">{r.created_at}</td>
                    <td className="px-4 py-2 font-medium text-gray-900 dark:text-white">{r.user_name || r.username || 'System'}</td>
                    <td className="px-4 py-2 capitalize font-semibold">{r.module}</td>
                    <td className="px-4 py-2 font-mono">{r.action}</td>
                    <td className="px-4 py-2 font-mono text-gray-500">{r.record_id || '—'}</td>
                    <td className="px-4 py-2 text-gray-700 dark:text-gray-300">{r.details || '—'}</td>
                    <td className="px-4 py-2 font-mono text-gray-500">{r.ip_address || '—'}</td>
                  </tr>
                ))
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
    </div>
  );
}
