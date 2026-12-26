import React, { useMemo, useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Database, Download, RotateCcw, Upload } from 'lucide-react';
import { api, getCsrfToken } from '@/lib/api';
import {
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
  compareValues,
  statusBadgeClass,
} from '@/components/DataTableControls';

interface BackupRow {
  id: number;
  filename: string;
  backup_type?: string;
  size_bytes?: number | string;
  file_size?: number | string;
  status: string;
  notes?: string | null;
  created_at: string;
}

interface BackupResponse {
  ok: boolean;
  data: {
    rows: BackupRow[];
    can_create: boolean;
    can_download: boolean;
    can_restore: boolean;
    retention_days: number;
    auto_backup: boolean;
  };
}

type SortKey = 'created_at' | 'filename' | 'backup_type' | 'size_bytes' | 'status';

function fmtBytes(n: number): string {
  if (!n || n <= 0) return '0 B';
  if (n < 1024) return `${n} B`;
  if (n < 1024 * 1024) return `${(n / 1024).toFixed(1)} KB`;
  return `${(n / (1024 * 1024)).toFixed(2)} MB`;
}

export function BackupRestorePage() {
  const qc = useQueryClient();
  const [notes, setNotes] = useState('');
  const [uploadNotes, setUploadNotes] = useState('');
  const [uploadFile, setUploadFile] = useState<File | null>(null);
  const fileInputRef = useRef<HTMLInputElement>(null);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');

  const [search, setSearch] = useState('');
  const [perPage, setPerPage] = useState(25);
  const [page, setPage] = useState(1);
  const [sortKey, setSortKey] = useState<SortKey>('created_at');
  const [sortDir, setSortDir] = useState<SortDir>('desc');

  const { data, isLoading } = useQuery({
    queryKey: ['system', 'backups'],
    queryFn: () => api.get<BackupResponse>('/api/v1/backup'),
  });

  const createMut = useMutation({
    mutationFn: () => api.post<{ ok: boolean; message: string }>('/api/v1/backup/create', { notes }),
    onSuccess: (res) => {
      qc.invalidateQueries({ queryKey: ['system', 'backups'] });
      setNotes('');
      setError('');
      setMessage(res.message);
    },
    onError: (err: Error) => {
      setMessage('');
      setError(err.message || 'Backup could not be created.');
    },
  });

  const restoreMut = useMutation({
    mutationFn: (id: number) => api.post<{ ok: boolean; message: string }>(`/api/v1/backup/${id}/restore`, { confirm: 'yes' }),
    onSuccess: (res) => {
      void qc.invalidateQueries();
      setError('');
      setMessage(res.message);
    },
    onError: (err: Error) => {
      setMessage('');
      setError(err.message || 'Restore failed.');
    },
  });

  const uploadMut = useMutation({
    mutationFn: async (restoreNow: boolean) => {
      if (!uploadFile) {
        throw new Error('Please choose a .sql backup file first.');
      }
      const fd = new FormData();
      fd.append('backup_file', uploadFile);
      if (uploadNotes.trim()) {
        fd.append('notes', uploadNotes.trim());
      }
      if (restoreNow) {
        fd.append('restore_now', '1');
        fd.append('confirm', 'yes');
      }
      const token = getCsrfToken();
      const res = await fetch('/api/v1/backup/upload', {
        method: 'POST',
        credentials: 'include',
        headers: token ? { 'X-CSRF-Token': token, Accept: 'application/json' } : { Accept: 'application/json' },
        body: fd,
      });
      const json = (await res.json().catch(() => ({}))) as { ok?: boolean; message?: string; restored?: boolean };
      if (!res.ok || json.ok === false) {
        throw new Error(json.message || 'Backup upload/restore failed.');
      }
      return json;
    },
    onSuccess: (res) => {
      if (res.restored) {
        void qc.invalidateQueries();
      } else {
        void qc.invalidateQueries({ queryKey: ['system', 'backups'] });
      }
      setUploadFile(null);
      setUploadNotes('');
      if (fileInputRef.current) fileInputRef.current.value = '';
      setError('');
      setMessage(res.message || 'Backup restored successfully.');
    },
    onError: (err: Error) => {
      setMessage('');
      setError(err.message || 'Backup upload/restore failed.');
    },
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
          [r.created_at, r.filename, r.backup_type, r.status, r.notes]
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
          <h1 className="text-2xl font-bold text-gray-900 dark:text-white">Backup and Restore</h1>
          <p className="text-sm text-gray-500">
            Retention: <strong>{d?.retention_days ?? 30} days</strong> · Auto backup:{' '}
            <strong>{d?.auto_backup ? 'Enabled' : 'Disabled'}</strong>
          </p>
        </div>
      </div>

      {message && (
        <div className="p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 text-sm">{message}</div>
      )}
      {error && (
        <div className="p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-sm">{error}</div>
      )}

      {d?.can_create && (
        <form
          onSubmit={(e) => {
            e.preventDefault();
            createMut.mutate();
          }}
          className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-4 shadow-xs flex flex-wrap gap-3 items-end"
        >
          <div className="flex-1 min-w-[220px]">
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Backup Notes (optional)</label>
            <input
              value={notes}
              onChange={(e) => setNotes(e.target.value)}
              placeholder="e.g. Before month-end closing"
              className="w-full px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
            />
          </div>
          <button
            type="submit"
            disabled={createMut.isPending}
            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium disabled:opacity-50 cursor-pointer"
          >
            <Database className="w-4 h-4" />
            {createMut.isPending ? 'Creating...' : 'Create Backup Now'}
          </button>
        </form>
      )}

      {d?.can_restore && (
        <form
          onSubmit={(e) => {
            e.preventDefault();
            if (!uploadFile) return;
            if (
              window.confirm(
                `Upload and restore database from "${uploadFile.name}"? This will replace all current database data with the contents of this SQL file.`
              )
            ) {
              uploadMut.mutate(true);
            }
          }}
          className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-4 shadow-xs flex flex-wrap gap-3 items-end"
        >
          <div className="min-w-[240px]">
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">
              Restore from SQL Backup File (.sql)
            </label>
            <input
              ref={fileInputRef}
              type="file"
              accept=".sql"
              onChange={(e) => setUploadFile(e.target.files?.[0] ?? null)}
              className="block w-full text-xs text-gray-700 dark:text-gray-200 file:mr-2 file:py-1.5 file:px-3 file:rounded file:border-0 file:text-xs file:font-semibold file:bg-amber-50 file:text-[#8a4b18] hover:file:bg-amber-100"
            />
          </div>
          <div className="flex-1 min-w-[180px]">
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">
              Restore Notes (optional)
            </label>
            <input
              value={uploadNotes}
              onChange={(e) => setUploadNotes(e.target.value)}
              placeholder="e.g. Restored from shop SQL backup"
              className="w-full px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
            />
          </div>
          <button
            type="submit"
            disabled={uploadMut.isPending || !uploadFile}
            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-md bg-[#8a4b18] hover:bg-[#693813] text-white text-sm font-medium disabled:opacity-50 cursor-pointer"
          >
            <Upload className="w-4 h-4" />
            {uploadMut.isPending ? 'Restoring Database...' : 'Upload & Restore Database'}
          </button>
        </form>
      )}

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
                <SortTh label="Created" sortKey="created_at" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Filename" sortKey="filename" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Type" sortKey="backup_type" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Size" sortKey="size_bytes" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" />
                <SortTh label="Status" sortKey="status" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <th className="px-4 py-2.5 text-left text-[11px] uppercase tracking-wide font-semibold text-gray-500">Notes</th>
                <th className="px-4 py-2.5 text-right text-[11px] uppercase tracking-wide font-semibold text-gray-500">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={8} className="px-4 py-10 text-center text-gray-400">Loading backups...</td>
                </tr>
              ) : pageRows.length === 0 ? (
                <tr>
                  <td colSpan={8} className="px-4 py-10 text-center text-gray-400">No database backups recorded yet.</td>
                </tr>
              ) : (
                pageRows.map((r, idx) => (
                  <tr key={r.id} className="hover:bg-gray-50/70 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{(safePage - 1) * perPage + idx + 1}</td>
                    <td className="px-4 py-2.5 whitespace-nowrap text-xs">{r.created_at}</td>
                    <td className="px-4 py-2.5 font-mono text-xs font-medium">{r.filename}</td>
                    <td className="px-4 py-2.5 capitalize">{r.backup_type || 'manual'}</td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap text-xs">
                      {fmtBytes(Number(r.size_bytes ?? r.file_size ?? 0))}
                    </td>
                    <td className="px-4 py-2.5">
                      <span className={`inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold capitalize ${statusBadgeClass(r.status)}`}>
                        {r.status}
                      </span>
                    </td>
                    <td className="px-4 py-2.5 text-xs text-gray-600 dark:text-gray-300">{r.notes || '—'}</td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      <div className="inline-flex items-center gap-1.5">
                        {d?.can_download && (
                          <a
                            href={`/backup/${r.id}/download`}
                            className="inline-flex items-center gap-1 px-2.5 py-1 rounded border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-200 hover:bg-gray-100 text-xs font-medium"
                          >
                            <Download className="w-3.5 h-3.5" /> Download
                          </a>
                        )}
                        {d?.can_restore && r.status !== 'failed' && (
                          <button
                            type="button"
                            disabled={restoreMut.isPending}
                            onClick={() => {
                              if (window.confirm(`Restore database from ${r.filename}? This will overwrite current data.`)) {
                                restoreMut.mutate(r.id);
                              }
                            }}
                            className="inline-flex items-center gap-1 px-2.5 py-1 rounded border border-amber-500 text-amber-700 dark:text-amber-300 hover:bg-amber-50 dark:hover:bg-amber-900/30 text-xs font-medium cursor-pointer disabled:opacity-50"
                          >
                            <RotateCcw className="w-3.5 h-3.5" /> {restoreMut.isPending ? 'Restoring...' : 'Restore'}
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
