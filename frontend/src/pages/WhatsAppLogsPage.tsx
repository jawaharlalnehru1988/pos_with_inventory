import React, { useMemo, useState } from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api';
import {
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
  compareValues,
  statusBadgeClass,
} from '@/components/DataTableControls';

interface WhatsAppLogRow {
  id: number;
  created_at: string;
  recipient_phone?: string | null;
  message_type?: string | null;
  template_name?: string | null;
  status: string;
  provider_message_id?: string | null;
  error_message?: string | null;
}

interface WhatsAppLogsResponse {
  ok: boolean;
  data: {
    rows: WhatsAppLogRow[];
  };
}

type SortKey = 'created_at' | 'recipient_phone' | 'message_type' | 'template_name' | 'status';

export function WhatsAppLogsPage() {
  const [draftStatus, setDraftStatus] = useState('');
  const [draftType, setDraftType] = useState('');
  const [status, setStatus] = useState('');
  const [type, setType] = useState('');

  const [search, setSearch] = useState('');
  const [perPage, setPerPage] = useState(25);
  const [page, setPage] = useState(1);
  const [sortKey, setSortKey] = useState<SortKey>('created_at');
  const [sortDir, setSortDir] = useState<SortDir>('desc');

  const qs = useMemo(() => {
    const p = new URLSearchParams();
    if (status) p.set('status', status);
    if (type) p.set('type', type);
    return p.toString();
  }, [status, type]);

  const { data, isLoading } = useQuery({
    queryKey: ['whatsapp', 'logs', qs],
    queryFn: () => api.get<WhatsAppLogsResponse>(`/api/v1/whatsapp/logs${qs ? `?${qs}` : ''}`),
  });

  const rows = data?.data.rows ?? [];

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
          [r.created_at, r.recipient_phone, r.message_type, r.template_name, r.status, r.provider_message_id, r.error_message]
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
          <h1 className="text-2xl font-bold text-gray-900 dark:text-white">WhatsApp Delivery Logs</h1>
          <p className="text-sm text-gray-500">Outbound WhatsApp Cloud API messages and delivery statuses.</p>
        </div>
        <Link
          to="/whatsapp/settings"
          className="px-3.5 py-2 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 text-gray-700 dark:text-gray-200 hover:bg-gray-50 text-sm font-medium"
        >
          WhatsApp Settings
        </Link>
      </div>

      <form
        onSubmit={(e) => {
          e.preventDefault();
          setStatus(draftStatus);
          setType(draftType);
          setPage(1);
        }}
        className="bg-white dark:bg-gray-800 rounded-xl border border-[#e6e8ee] dark:border-gray-700 p-4 shadow-xs"
      >
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
          <div>
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Status</label>
            <select
              value={draftStatus}
              onChange={(e) => setDraftStatus(e.target.value)}
              className="w-full px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
            >
              <option value="">All statuses</option>
              <option value="sent">Sent</option>
              <option value="delivered">Delivered</option>
              <option value="read">Read</option>
              <option value="failed">Failed</option>
              <option value="pending">Pending</option>
            </select>
          </div>
          <div>
            <label className="block text-xs font-semibold text-gray-600 dark:text-gray-300 mb-1">Message Type</label>
            <select
              value={draftType}
              onChange={(e) => setDraftType(e.target.value)}
              className="w-full px-3 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-900 text-sm"
            >
              <option value="">All types</option>
              <option value="sale">Sale</option>
              <option value="purchase">Purchase</option>
              <option value="offer">Offer</option>
              <option value="test">Test</option>
            </select>
          </div>
          <div className="flex gap-2">
            <button
              type="submit"
              className="px-4 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-sm font-medium cursor-pointer"
            >
              Filter
            </button>
            <button
              type="button"
              onClick={() => {
                setDraftStatus('');
                setDraftType('');
                setStatus('');
                setType('');
                setPage(1);
              }}
              className="px-4 py-1.5 rounded-md border border-gray-300 dark:border-gray-600 text-sm font-medium cursor-pointer"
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
          <table className="w-full text-sm">
            <thead className="bg-gray-50 dark:bg-gray-700/50 border-y border-[#e6e8ee] dark:border-gray-700">
              <tr>
                <th className="text-center px-3 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400 w-12">S.No</th>
                <SortTh label="Time" sortKey="created_at" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Recipient" sortKey="recipient_phone" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Type" sortKey="message_type" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Template" sortKey="template_name" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <SortTh label="Status" sortKey="status" activeKey={sortKey} dir={sortDir} onSort={handleSort} />
                <th className="px-4 py-2.5 text-left text-[11px] uppercase tracking-wide font-semibold text-gray-500">Details / Error</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={7} className="px-4 py-10 text-center text-gray-400">Loading WhatsApp logs...</td>
                </tr>
              ) : pageRows.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-4 py-10 text-center text-gray-400">No WhatsApp messages logged yet.</td>
                </tr>
              ) : (
                pageRows.map((r, idx) => (
                  <tr key={r.id} className="hover:bg-gray-50/70 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{(safePage - 1) * perPage + idx + 1}</td>
                    <td className="px-4 py-2.5 whitespace-nowrap text-xs">{r.created_at}</td>
                    <td className="px-4 py-2.5 font-mono text-xs">{r.recipient_phone || '—'}</td>
                    <td className="px-4 py-2.5 capitalize">{r.message_type || '—'}</td>
                    <td className="px-4 py-2.5 font-mono text-xs">{r.template_name || '—'}</td>
                    <td className="px-4 py-2.5">
                      <span className={`inline-block px-2 py-0.5 rounded-full text-[11px] font-semibold capitalize ${statusBadgeClass(r.status)}`}>
                        {r.status}
                      </span>
                    </td>
                    <td className="px-4 py-2.5 text-xs text-gray-600 dark:text-gray-300">
                      {r.error_message || r.provider_message_id || '—'}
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
