import React, { useEffect, useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Info, Pen, Plus, Trash2, X } from 'lucide-react';
import { api, ApiError } from '@/lib/api';
import {
  compareValues,
  SortDir,
  SortTh,
  TablePagination,
  TableToolbar,
} from '@/components/DataTableControls';

interface UnitRow {
  id: number;
  name: string;
  symbol: string;
  conversion_to_base: number | string;
  description?: string | null;
  usage_count?: number;
  status: number;
}

function formatTrimmedNumber(val: number | string | null | undefined): string {
  const s = String(val ?? '0');
  if (!s.includes('.')) return s;
  return s.replace(/0+$/, '').replace(/\.$/, '');
}

export function UnitsPage() {
  const qc = useQueryClient();
  const [pageSize, setPageSize] = useState(25);
  const [tableSearch, setTableSearch] = useState('');
  const [currentPage, setCurrentPage] = useState(1);
  const [sortKey, setSortKey] = useState<string>('name');
  const [sortDir, setSortDir] = useState<SortDir>('asc');
  const [feedback, setFeedback] = useState<{ type: 'ok' | 'err'; text: string } | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ['master-data'],
    queryFn: () =>
      api.get<{
        ok: boolean;
        data: {
          units: UnitRow[];
          permissions: { units: boolean };
        };
      }>('/api/v1/master-data'),
  });

  const deleteMut = useMutation({
    mutationFn: (id: number) =>
      api.post<{ ok: boolean; message: string }>(`/api/v1/units/${id}/delete`, {}),
    onSuccess: (res) => {
      void qc.invalidateQueries({ queryKey: ['master-data'] });
      void qc.invalidateQueries({ queryKey: ['products'] });
      setFeedback({ type: 'ok', text: res.message || 'Unit deleted.' });
    },
    onError: (e) =>
      setFeedback({ type: 'err', text: e instanceof ApiError ? e.message : 'Unit could not be deleted.' }),
  });

  const rows = data?.data.units ?? [];
  const canManage = data?.data.permissions?.units ?? true;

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
            r.name.toLowerCase().includes(q) ||
            r.symbol.toLowerCase().includes(q)
        )
      : rows;

    return [...filtered].sort((a, b) => {
      switch (sortKey) {
        case 'symbol':
          return compareValues(a.symbol, b.symbol, sortDir);
        case 'conversion_to_base':
          return compareValues(Number(a.conversion_to_base ?? 0), Number(b.conversion_to_base ?? 0), sortDir);
        case 'usage_count':
          return compareValues(Number(a.usage_count ?? 0), Number(b.usage_count ?? 0), sortDir);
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

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h4 className="text-[1.45rem] font-semibold text-gray-900 dark:text-white leading-tight">Units</h4>
          <div className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
            Weight, pack and piece units used by products.
          </div>
        </div>
        {canManage && (
          <Link
            to="/units/create"
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-[#0d6efd] hover:bg-[#0b5ed7] text-white text-xs font-medium shadow-xs transition-colors"
          >
            <Plus className="w-3.5 h-3.5" /> New Unit
          </Link>
        )}
      </div>

      <div className="px-4 py-3 rounded-lg bg-[#cff4fc] dark:bg-sky-900/30 border border-[#9eeaf9] dark:border-sky-800 text-[#055160] dark:text-sky-200 text-xs flex items-start gap-2">
        <Info className="w-4 h-4 shrink-0 mt-0.5" />
        <span>
          <strong>conversion to base</strong> tells the system how many base units (normally grams) one unit
          represents. Product-specific pack conversions are entered on the product form.
        </span>
      </div>

      {feedback && (
        <div
          className={`p-3 rounded-lg border text-xs flex items-center justify-between ${
            feedback.type === 'ok'
              ? 'bg-emerald-50 border-emerald-200 text-emerald-800 dark:bg-emerald-900/20 dark:border-emerald-800 dark:text-emerald-300'
              : 'bg-red-50 border-red-200 text-red-700 dark:bg-red-900/20 dark:border-red-800 dark:text-red-300'
          }`}
        >
          <span>{feedback.text}</span>
          <button type="button" onClick={() => setFeedback(null)} className="cursor-pointer">
            <X className="w-3.5 h-3.5" />
          </button>
        </div>
      )}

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
                <SortTh label="Unit" sortKey="name" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-4" />
                <SortTh label="Symbol" sortKey="symbol" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Conversion to base" sortKey="conversion_to_base" activeKey={sortKey} dir={sortDir} onSort={handleSort} align="right" className="px-3" />
                <SortTh label="Used by" sortKey="usage_count" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <SortTh label="Status" sortKey="status" activeKey={sortKey} dir={sortDir} onSort={handleSort} className="px-3" />
                <th className="text-right px-4 py-2.5 text-[11px] uppercase tracking-wide font-semibold text-gray-500 dark:text-gray-400">
                  Actions
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#e6e8ee] dark:divide-gray-700">
              {isLoading ? (
                <tr>
                  <td colSpan={7} className="px-4 py-8 text-center text-gray-400">
                    Loading units...
                  </td>
                </tr>
              ) : paginated.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-4 py-6 text-center text-gray-500 dark:text-gray-400">
                    No records found.
                  </td>
                </tr>
              ) : (
                paginated.map((row, idx) => (
                  <tr key={row.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                    <td className="px-3 py-2.5 text-center text-xs font-semibold text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{startIdx + idx + 1}</td>
                    <td className="px-4 py-2.5 font-semibold text-gray-900 dark:text-white">{row.name}</td>
                    <td className="px-3 py-2.5">{row.symbol}</td>
                    <td className="px-3 py-2.5 text-right whitespace-nowrap">
                      {formatTrimmedNumber(row.conversion_to_base)}
                    </td>
                    <td className="px-3 py-2.5">{Number(row.usage_count ?? 0)}</td>
                    <td className="px-3 py-2.5">
                      <span
                        className={`inline-block px-2 py-0.5 rounded text-[11px] font-semibold ${
                          Number(row.status) === 1 ? 'bg-[#198754] text-white' : 'bg-[#6c757d] text-white'
                        }`}
                      >
                        {Number(row.status) === 1 ? 'Active' : 'Inactive'}
                      </span>
                    </td>
                    <td className="px-4 py-2.5 text-right whitespace-nowrap">
                      {canManage && (
                        <div className="inline-flex items-center gap-1">
                          <Link
                            to={`/units/${row.id}/edit`}
                            className="p-1.5 rounded border border-[#0d6efd] text-[#0d6efd] hover:bg-[#0d6efd] hover:text-white inline-flex items-center justify-center transition-colors"
                            title="Edit"
                          >
                            <Pen className="w-3.5 h-3.5" />
                          </Link>
                          <button
                            type="button"
                            disabled={deleteMut.isPending}
                            onClick={() => {
                              if (window.confirm(`Delete unit "${row.name}"?`)) {
                                deleteMut.mutate(row.id);
                              }
                            }}
                            className="p-1.5 rounded border border-[#dc3545] text-[#dc3545] hover:bg-[#dc3545] hover:text-white inline-flex items-center justify-center transition-colors cursor-pointer"
                            title="Delete"
                          >
                            <Trash2 className="w-3.5 h-3.5" />
                          </button>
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
    </div>
  );
}
